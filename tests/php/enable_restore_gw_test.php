<?php
require_once(__DIR__ . '/_boot.php');
/* activating a tunnel whose gateway was removed outside the package re-adds it */
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');
ob_start();
vcm_paths_execute(vcm_monitor_plan(array('t1' => '9.9.9.9')), 'x');
vcm_paths_execute(vcm_action_plan('disable', array('t1')), 'x');
ob_end_clean();
$gws = config_get_path('gateways/gateway_item');
$gws = array_values(array_filter($gws, function ($g) use ($t1) { return $g['name'] !== $t1['gw_name']; }));
$gws[] = array('name' => 'GWV4_PIAVPN_AMS', 'interface' => $t1['if_key'], 'gateway' => 'dynamic', 'monitor' => '1.1.1.4', 'descr' => 'foreign');
config_set_path('gateways/gateway_item', $gws);
config_set_path("interfaces/{$t1['if_key']}/gateway", 'GWV4_PIAVPN_AMS');

$p = vcm_action_plan('enable', array('t1'));
check($p['blocked'] === array() && $p['done'] === array('t1'), 'enable allowed: ' . json_encode($p['blocked']));
$labels = array_map(function ($c) { return $c['kind'] . ':' . $c['action']; }, $p['changes']);
check(in_array('gateway:new', $labels, true) && in_array('interface:update', $labels, true), 'confirmation lists the re-added gateway and the interface gateway');
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
$g = null;
foreach (config_get_path('gateways/gateway_item') as $x) {
	if ($x['name'] === $t1['gw_name']) {
		$g = $x;
	}
}
check($g !== null && $g['interface'] === $t1['if_key'] && ($g['monitor'] ?? '') === '9.9.9.9' && !isset($g['disabled']) && strpos($g['descr'], '[VCM:t1]') === 0, 'gateway back as before (monitor IP kept)');
check(config_get_path("interfaces/{$t1['if_key']}/gateway") === $t1['gw_name'] && isset($GLOBALS['config']['interfaces'][$t1['if_key']]['enable']), 'interface points to it again and is on');
check(in_array('GWV4_PIAVPN_AMS', array_column(config_get_path('gateways/gateway_item'), 'name'), true), 'foreign gateway stays');
check(!isset(vcm_soll_diff(vcm_tunnel('t1'))['gateway']), 'gateway not marked as manually changed any more');

// a foreign gateway with the same name still blocks
$gws = config_get_path('gateways/gateway_item');
foreach ($gws as $i => $x) {
	if ($x['name'] === $t1['gw_name']) {
		$gws[$i]['descr'] = 'mine now';
		$gws[$i]['disabled'] = '';
	}
}
config_set_path('gateways/gateway_item', $gws);
check(isset(vcm_action_plan('enable', array('t1'))['blocked']['t1']), 'gateway with the name changed outside: blocked');

// new interface numbers skip keys that old gateways still point to
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'), array(array('name' => 'OLD', 'interface' => 'opt9', 'gateway' => 'dynamic'))));
$used = array_keys(config_get_path('interfaces'));
$want = vcm_next_free($used, 'opt', 1);
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'), array(array('name' => 'OLD2', 'interface' => $want, 'gateway' => 'dynamic'))));
check(vcm_alloc_names(0, 0, 1)['if'][0] !== $want, 'interface number still used by an old gateway is skipped');
