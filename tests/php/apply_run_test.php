<?php
// env: DEFAULT_GW=GW_WANDVB
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u1', 'ovpn_pass' => 'pw1'));
ob_end_clean();
config_set_path('gateways/gateway_item', array(array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic')));
function batch($files) {
	global $F;
	$up = array();
	foreach ($files as $n) {
		$up[] = array('name' => $n, 'content' => file_get_contents("$F/$n"));
	}
	$b = vcm_batch_create('e1', $up);
	foreach ($b['rows'] as $i => $r) {
		$b['rows'][$i]['include'] = true;
	}
	$b['options']['vlans'] = array('lan', 'opt1');
	vcm_batch_save($b);
	return $b;
}

// execute_writes_once / objects / reload order
$GLOBALS['vcm_call_log'] = array();
$b = batch(array('de-fra.conf', 'us_nyc.ovpn'));
ob_start();
$res = vcm_batch_execute($b);
$out = ob_get_clean();
check($res['ok'] === true && substr_count($out, 'WRITE_CONFIG:') === 1, 'one write_config');
check($res['tunnels'] === array('t1', 't2') && count(vcm_tunnels()) === 2 && config_get_path(VCM_CFG . '/counters/t') === '2', 'tunnel records and counter');
foreach (array('installedpackages/wireguard/tunnels/item', 'installedpackages/wireguard/peers/item', 'openvpn/openvpn-client', 'ca',
	'interfaces/opt3', 'interfaces/opt4', 'gateways/gateway_item', 'nat/outbound/rule') as $path) {
	check(config_get_path($path) !== null, "config has $path");
}
check(config_get_path('nat/outbound/mode') === 'hybrid' && config_get_path('gateways/defaultgw4') === 'GW_WANDVB', 'mode and default gateway');
check(count(config_get_path('nat/outbound/rule')) === 8, 'eight nat rules');
$e = vcm_entry('e1');
check($e['last_vlans'] === 'lan,opt1' && $e['last_vlans_mode'] === 'same', 'entry last vlans');
$log = implode("\n", $GLOBALS['vcm_call_log']);
$pos = function ($fn) use ($log) { return strpos($log, $fn . '('); };
check($pos('wg_resync') !== false && $pos('wg_resync') < $pos('wg_service_fpm_restart') && $pos('wg_service_fpm_restart') < $pos('openvpn_resync')
	&& $pos('openvpn_resync') < $pos('interface_configure') && $pos('interface_configure') < $pos('setup_gateways_monitor')
	&& $pos('setup_gateways_monitor') < $pos('system_routing_configure') && $pos('system_routing_configure') < $pos('filter_configure'), 'reload order');
check(strpos($log, 'wg_tunnel_sync(') === false, 'service not running: restart instead of sync');
check(vcm_batch_load($b['id']) === null, 'batch deleted');
check(strpos(json_encode($res), 'pw1') === false && strpos(json_encode($res), '1+eFaDLhwFgG') === false, 'no secrets in result');

// execute_twice_no_duplicate (update)
$b = batch(array('de-fra.conf'));
check($b['rows'][0]['dup_tunnel'] === 't1', 'second import is a duplicate');
ob_start();
$res = vcm_batch_execute($b);
ob_end_clean();
check($res['ok'] && count(vcm_tunnels()) === 2 && count(config_get_path('installedpackages/wireguard/tunnels/item')) === 1 && count(config_get_path('nat/outbound/rule')) === 8, 'update: nothing duplicated');

// execute_reload_error_continues
putenv('FAIL_openvpn_resync=1');
putenv('WG_RUNNING=1');
$GLOBALS['vcm_call_log'] = array();
$b = batch(array('us_nyc.ovpn'));
ob_start();
$res = vcm_batch_execute($b);
ob_end_clean();
putenv('FAIL_openvpn_resync');
check($res['ok'] === true && count($res['reload_errors']) === 1 && strpos($res['reload_errors'][0], 'openvpn_resync') !== false, 'reload error reported');
check(strpos(implode("\n", $GLOBALS['vcm_call_log']), 'filter_configure(') !== false, 'reload continues after error');

// execute_aborts_on_plan_error
$b = batch(array('de-fra.conf'));
$b['options']['vlans'] = array();
ob_start();
$res = vcm_batch_execute($b);
$out = ob_get_clean();
check($res['ok'] === false && $res['errors'] !== array() && strpos($out, 'WRITE_CONFIG') === false, 'plan error: nothing written');
