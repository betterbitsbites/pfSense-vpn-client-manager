<?php
require_once(__DIR__ . '/_boot.php');
/* a gateway left over from an earlier interface hangs on a tunnel interface */
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'),
	array(array('name' => 'GWV4_PIAVPN_AMS', 'interface' => $t1['if_key'], 'gateway' => 'dynamic', 'monitor' => '1.1.1.4', 'descr' => 'old'))));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(strpos($o, 'GWV4_PIAVPN_AMS') !== false && strpos($o, 'confirm=foreigngw&amp;ids=t1') !== false, 'overview names the foreign gateway with a remove link');

$p = vcm_action_plan('foreigngw', array('t1'));
check($p['done'] === array('t1') && $p['changes'][0]['kind'] === 'gateway' && $p['changes'][0]['action'] === 'remove', 'plan removes it');
$names = array_column($p['paths']['gateways/gateway_item'], 'name');
check(!in_array('GWV4_PIAVPN_AMS', $names, true) && in_array($t1['gw_name'], $names, true) && in_array('GW_WANDVB', $names, true), 'only the foreign gateway goes');
check(vcm_action_plan('foreigngw', array('t2'))['errors'] !== array(), 'nothing to do on t2');

// still used: stays
config_set_path('filter/rule', array(array('interface' => 'lan', 'gateway' => 'GWV4_PIAVPN_AMS', 'descr' => 'old PIA rule')));
$p = vcm_action_plan('foreigngw', array('t1'));
check(isset($p['blocked']['t1']) && strpos(implode(' ', $p['blocked']['t1']), 'old PIA rule') !== false, 'used foreign gateway stays, reason named');

// confirmation page and execute
$GLOBALS['config'] = $cfg;
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'foreigngw', 'ids' => 't1'), $cfg);
check(strpos($o, 'name="execute"') !== false && strpos($o, 'GWV4_PIAVPN_AMS') !== false && strpos($o, 'WRITE_CONFIG') === false, 'confirmation');
$o = render_page('vpn_vcm_overview.php', array('execute' => '1'), array('confirm' => 'foreigngw', 'ids' => 't1'), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && !in_array('GWV4_PIAVPN_AMS', array_column($GLOBALS['page_cfg']['gateways']['gateway_item'], 'name'), true), 'executed');
