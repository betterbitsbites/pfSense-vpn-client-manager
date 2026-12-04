<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels();
$gw = function ($n) {
	return array_column(config_get_path('gateways/gateway_item'), null, 'name')[$n] ?? null;
};
$g1 = vcm_tunnel('t1')['gw_name'];
$g2 = vcm_tunnel('t2')['gw_name'];
vcm_pool_set(array(array('ip' => '9.9.9.1'), array('ip' => '9.9.9.2'), array('ip' => '9.9.9.3')));
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'),
	array(array('name' => 'GW_FOREIGN', 'interface' => 'opt1', 'gateway' => '10.9.0.1', 'monitor' => '9.9.9.1'))));

// empty = next free pool IP, distinct per tunnel
$p = vcm_monitor_plan(array('t1' => '', 't2' => ''));
check($p['errors'] === array() && $p['assign'] === array('t1' => '9.9.9.2', 't2' => '9.9.9.3'), 'next free IPs, never twice (got ' . json_encode($p['assign']) . ')');
ob_start();
$r = vcm_paths_execute($p, 'x');
ob_end_clean();
check($gw($g1)['monitor'] === '9.9.9.2' && !isset($gw($g1)['monitor_disable']) && vcm_tunnel('t1')['monitor'] === '9.9.9.2', 'gateway and tunnel record updated');
check(in_array('setup_gateways_monitor([])', $GLOBALS['vcm_call_log'], true), 'gateway monitor reloaded');

// errors: used by another gateway, invalid, the gateway's own address
check(vcm_monitor_plan(array('t1' => '9.9.9.1'))['errors'] !== array(), 'IP of a foreign gateway refused');
check(vcm_monitor_plan(array('t1' => 'x'))['errors'] !== array(), 'invalid IP refused');
check(vcm_monitor_plan(array('t1' => explode('/', vcm_tunnel('t1')['wg_address'])[0]))['errors'] !== array(), 'own gateway address refused');
check(vcm_monitor_plan(array('t1' => '9.9.9.9', 't2' => '9.9.9.9'))['errors'] !== array(), 'same IP twice refused');
// change: old IP becomes free
$p = vcm_monitor_plan(array('t1' => '9.9.9.8'));
check($p['errors'] === array(), 'IP outside the pool allowed');
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
check(in_array('9.9.9.2', vcm_pool_free(), true), 'old IP free again');

// protection: monitor IP in a firewall rule blocks deactivate/delete and changing it
config_set_path('filter/rule', array(array('interface' => 'lan', 'destination' => array('address' => '9.9.9.8'), 'descr' => 'to monitor')));
$p = vcm_action_plan('disable', array('t1'));
check(isset($p['blocked']['t1']) && strpos(implode(' ', $p['blocked']['t1']), 'to monitor') !== false, 'deactivate blocked by rule on the monitor IP');
check(isset(vcm_action_plan('delete', array('t1'))['blocked']['t1']), 'delete blocked too');
check(vcm_monitor_plan(array('t1' => '9.9.9.2'))['errors'] !== array(), 'changing a monitor IP used in a rule refused');
config_set_path('aliases/alias', array(array('name' => 'MONS', 'type' => 'host', 'address' => '1.1.1.1 9.9.9.3')));
config_set_path('filter/rule', array(array('interface' => 'lan', 'source' => array('any' => ''), 'destination' => array('address' => 'MONS'), 'descr' => 'alias rule')));
check(vcm_monitor_usage('9.9.9.3') !== array() && isset(vcm_action_plan('disable', array('t2'))['blocked']['t2']), 'host alias containing the IP counts');
config_set_path('filter/rule', array());

// page: per-row button, form, execute
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(strpos($o, 'value="monitor:t1"') !== false && strpos($o, 'value="monitor"') !== false, 'monitor buttons per row and for the selection');
$o = render_page('vpn_vcm_overview.php', array('act' => 'monitor:t2'), array(), $cfg);
check(strpos($o, 'HEADER: Location: vpn_vcm_overview.php?monitor=t2') !== false, 'button leads to the form');
$o = render_page('vpn_vcm_overview.php', array(), array('monitor' => 't2'), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'name="mon[t2]"') !== false && strpos($o, 'name="execute_monitor"') !== false, 'form with one field per tunnel');
$o = render_page('vpn_vcm_overview.php', array('execute_monitor' => '1', 'mon' => array('t2' => '9.9.9.2')), array('monitor' => 't2'), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && $GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['tunnels']['item'][1]['monitor'] === '9.9.9.2', 'executed');
$o = render_page('vpn_vcm_overview.php', array('execute_monitor' => '1', 'mon' => array('t2' => '9.9.9.1')), array('monitor' => 't2'), $cfg);
check(strpos($o, 'WRITE_CONFIG') === false && strpos($o, 'GW_FOREIGN') !== false, 'refused with reason');
