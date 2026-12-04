<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');
$t2 = vcm_tunnel('t2');
$gwi = function ($name) {
	foreach (config_get_path('gateways/gateway_item') as $i => $g) {
		if ($g['name'] === $name) {
			return $i;
		}
	}
	return null;
};
$parts = function ($tid) {
	return array_keys(vcm_soll_diff(vcm_tunnel($tid)));
};
$fields = function ($tid, $part) {
	return array_column(vcm_soll_diff(vcm_tunnel($tid))[$part] ?? array(), 0);
};

check($parts('t1') === array() && $parts('t2') === array(), 'fresh tunnels: no difference');
$raw = base64_decode((string)vcm_tunnel('t1')['soll']);
$priv = config_get_path('installedpackages/wireguard/tunnels/item/0/privatekey');
check($raw !== '' && strpos($raw, $priv) === false && strpos(base64_decode((string)vcm_tunnel('t2')['soll']), 'pw1') === false, 'no secrets in the snapshot');

// GUI "save without change": flags as '1'/true, empty fields added
$snap = $GLOBALS['config'];
$i = $gwi($t1['gw_name']);
config_set_path("gateways/gateway_item/{$i}/latencylow", '');
config_set_path("interfaces/{$t1['if_key']}/enable", '1');
config_set_path("interfaces/{$t1['if_key']}/blockpriv", '');
check($parts('t1') === array(), 'GUI save without change: no difference');

// manual changes
config_set_path("gateways/gateway_item/{$i}/monitor", '8.8.8.8');
config_set_path("gateways/gateway_item/{$i}/latencyhigh", '900');
check($fields('t1', 'gateway') === array('monitor', 'latencyhigh') || $fields('t1', 'gateway') === array('latencyhigh', 'monitor'), 'gateway monitor and threshold');
config_set_path('installedpackages/wireguard/peers/item/0/endpoint', 'evil.example');
check(in_array('peer', $parts('t1'), true) && $fields('t1', 'peer') === array('endpoint'), 'peer endpoint');
config_set_path("interfaces/{$t2['if_key']}/descr", 'MINE');
check($fields('t2', 'interface') === array('descr'), 'interface description');
config_set_path('openvpn/openvpn-client/0/auth_pass', 'other');
$d = vcm_soll_diff(vcm_tunnel('t2'));
check(isset($d['tunnel']) && $d['tunnel'][0][0] === 'auth_pass' && strpos(json_encode($d), 'other') === false, 'changed password: named, not shown');
$nat = config_get_path('nat/outbound/rule');
foreach ($nat as $k => $r) {
	if (vcm_marker_parse((string)($r['descr'] ?? '')) === 't2') {
		unset($nat[$k]);
		break;
	}
}
config_set_path('nat/outbound/rule', array_values($nat));
check(in_array('nat', $parts('t2'), true), 'own NAT rule deleted');
// NAT order does not count
$GLOBALS['config'] = $snap;
config_set_path('nat/outbound/rule', array_reverse(config_get_path('nat/outbound/rule')));
check($parts('t1') === array() && $parts('t2') === array(), 'NAT order does not count');
// missing gateway
$GLOBALS['config'] = $snap;
$g = config_get_path('gateways/gateway_item');
unset($g[$gwi($t2['gw_name'])]);
config_set_path('gateways/gateway_item', array_values($g));
check(vcm_soll_diff(vcm_tunnel('t2'))['gateway'][0][0] === '*', 'missing gateway reported');

// package actions keep manual marks of other fields, take over their own
$GLOBALS['config'] = $snap;
$i = $gwi($t1['gw_name']);
config_set_path("gateways/gateway_item/{$i}/latencyhigh", '900');
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t1')), 'x');
ob_end_clean();
check($parts('t1') === array('gateway') && $fields('t1', 'gateway') === array('latencyhigh'), 'disable: own changes taken over, manual threshold still marked');
config_set_path("gateways/gateway_item/{$i}/monitor", '8.8.8.8');
check(in_array('monitor', $fields('t1', 'gateway'), true), 'manual monitor marked');
vcm_pool_set(array(array('ip' => '9.9.9.9')));
ob_start();
vcm_paths_execute(vcm_monitor_plan(array('t1' => '9.9.9.9')), 'x');
ob_end_clean();
check($fields('t1', 'gateway') === array('latencyhigh'), 'monitor set by the package: monitor mark gone');

// baseline for tunnels from older versions
$ts = vcm_tunnels();
foreach ($ts as $k => $t) {
	unset($ts[$k]['soll']);
}
vcm_list_set('tunnels', $ts);
check(vcm_soll_diff(vcm_tunnel('t1')) === array(), 'no snapshot: nothing reported');
ob_start();
vcm_install();
ob_end_clean();
check(($t = vcm_tunnel('t1'))['soll'] !== '' && vcm_soll_diff($t) === array(), 'install takes the current state as baseline');
