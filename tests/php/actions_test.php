<?php
require_once(__DIR__ . '/_boot.php');
function own_rules($tid) {
	return array_values(array_filter(config_get_path('nat/outbound/rule', array()), function ($r) use ($tid) {
		return vcm_marker_parse((string)($r['descr'] ?? '')) === $tid;
	}));
}
function gw($name) {
	foreach (config_get_path('gateways/gateway_item', array()) as $g) {
		if ($g['name'] === $name) {
			return $g;
		}
	}
	return null;
}
function run($plan, $msg = 'test') {
	ob_start();
	$r = vcm_paths_execute($plan, $msg);
	$o = ob_get_clean();
	return array($r, $o);
}
vcm_test_two_tunnels();
$foreign = array('interface' => 'wan', 'source' => array('network' => 'lan'), 'descr' => 'foreign rule');
config_set_path('nat/outbound/rule', array_merge(config_get_path('nat/outbound/rule'), array($foreign)));

// disable
$p = vcm_action_plan('disable', array('t1'));
check($p['errors'] === array() && $p['blocked'] === array() && $p['done'] === array('t1'), 'disable planned');
check(count(array_filter($p['changes'], function ($c) { return $c['action'] === 'disable'; })) >= 3, 'disable lists changes');
check(strpos(json_encode(vcm_tunnel('t1')), 'disabled') === false && config_get_path('interfaces/opt3/enable') !== null, 'plan writes nothing');
list($r, $o) = run($p);
check(substr_count($o, 'WRITE_CONFIG:') === 1, 'one write_config');
check(config_get_path('interfaces/opt3/enable') === null && isset(gw('GWV4_WVPN_FRA_PRIV')['disabled']), 'interface off, gateway disabled');
check(config_get_path('installedpackages/wireguard/peers/item/0/enabled') === 'no' && config_get_path('installedpackages/wireguard/tunnels/item/0/enabled') === 'yes', 'wireguard peer off, assigned tunnel stays enabled');
check(count(own_rules('t1')) === 4 && count(array_filter(own_rules('t1'), function ($r) { return isset($r['disabled']); })) === 4, 'own NAT rules disabled');
check(count(array_filter(own_rules('t2'), function ($r) { return isset($r['disabled']); })) === 0, 'other tunnel untouched');
$nat = config_get_path('nat/outbound/rule');
check(end($nat) === $foreign, 'foreign rule untouched');
check(strpos(implode(' ', $GLOBALS['vcm_call_log']), 'interface_bring_down(["opt3",false,') !== false, 'interface taken down');

// enable again
list($r, $o) = run(vcm_action_plan('enable', array('t1')));
check(config_get_path('interfaces/opt3/enable') !== null && !isset(gw('GWV4_WVPN_FRA_PRIV')['disabled']) &&
	config_get_path('installedpackages/wireguard/tunnels/item/0/enabled') === 'yes' &&
	count(array_filter(own_rules('t1'), function ($r) { return isset($r['disabled']); })) === 0, 'enabled again');

// openvpn disable / enable
list($r, $o) = run(vcm_action_plan('disable', array('t2')));
check(isset(config_get_path('openvpn/openvpn-client/0')['disable']), 'openvpn client disabled');
check(strpos(implode(' ', $GLOBALS['vcm_call_log']), 'openvpn_resync') !== false, 'openvpn resynced');
list($r, $o) = run(vcm_action_plan('enable', array('t2')));
check(!isset(config_get_path('openvpn/openvpn-client/0')['disable']), 'openvpn client enabled');

// nothing to do
check(vcm_action_plan('enable', array('t1'))['errors'] !== array(), 'enable an active tunnel: nothing to do');

// blocked by policy rule; batch with t2 runs
config_set_path('filter/rule', array(array('interface' => 'lan', 'gateway' => 'GWV4_WVPN_FRA_PRIV', 'descr' => 'LAN via FRA')));
$p = vcm_action_plan('disable', array('t1', 't2'));
check(isset($p['blocked']['t1']) && strpos(implode(' ', $p['blocked']['t1']), 'LAN via FRA') !== false, 't1 blocked with place');
check($p['done'] === array('t2') && $p['errors'] === array(), 't2 still disabled');
$p = vcm_action_plan('disable', array('t1'));
check($p['errors'] !== array() && $p['paths'] === array(), 'only blocked: error, nothing to write');
check(vcm_action_plan('delete', array('t1'))['done'] === array(), 'delete blocked too');
config_set_path('filter/rule', array(array('interface' => 'opt3', 'descr' => 'rule on vpn if')));
$p = vcm_action_plan('delete', array('t1'));
check(isset($p['blocked']['t1']) && strpos(implode(' ', $p['blocked']['t1']), 'rule on vpn if') !== false, 'delete blocked by rule on interface');
config_set_path('filter/rule', array());

// delete
$GLOBALS['vcm_call_log'] = array();
list($r, $o) = run(vcm_action_plan('delete', array('t2')));
check(config_get_path('interfaces/opt4') === null && gw('GWV4_OVPN_NYC_PRIV') === null && own_rules('t2') === array(), 'interface, gateway, NAT rules gone');
check(config_get_path('openvpn/openvpn-client') === array() && vcm_tunnel('t2') === null, 'client and tunnel record gone');
check(count(config_get_path('cert', array())) === 0 && count(config_get_path('ca', array())) === 0, 'own certificate and unused CA gone');
check(strpos(implode(' ', $GLOBALS['vcm_call_log']), 'openvpn_delete') !== false, 'openvpn_delete called');
check((int)config_get_path(VCM_CFG . '/counters/t') === 2, 'id counter unchanged');
$nat = config_get_path('nat/outbound/rule');
check(end($nat) === $foreign && count(own_rules('t1')) === 4, 'other rules stay');

// delete with missing interface
config_del_path('interfaces/opt3');
$p = vcm_action_plan('delete', array('t1'));
check($p['errors'] === array() && $p['done'] === array('t1'), 'delete with missing interface planned');
list($r, $o) = run($p);
check(config_get_path('installedpackages/wireguard/tunnels/item') === array() && config_get_path('installedpackages/wireguard/peers/item') === array() && vcm_tunnels() === array(), 'rest removed');

// restart openvpn
vcm_test_two_tunnels();
$GLOBALS['vcm_call_log'] = array();
$ov = array_column(vcm_tunnels(), 'id', 'type')['ovpn'];
$r = vcm_restart(array($ov));
check($r['restarted'] === array($ov) && strpos(implode(' ', $GLOBALS['vcm_call_log']), 'openvpn_restart_by_vpnid(["client","1"])') !== false, 'openvpn restart');
