<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$gw = function ($name) {
	foreach (config_get_path('gateways/gateway_item', array()) as $g) {
		if ($g['name'] === $name) {
			return $g;
		}
	}
	return null;
};

// I2: activate blocked when tunnel or gateway is missing
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t1', 't2')), 'x');
ob_end_clean();
$save = $GLOBALS['config'];
config_set_path('installedpackages/wireguard/tunnels/item', array());
$p = vcm_action_plan('enable', array('t1'));
check(isset($p['blocked']['t1']) && $p['done'] === array(), 'I2 activate blocked: WireGuard tunnel missing');
$GLOBALS['config'] = $save;
config_set_path('gateways/gateway_item', array_values(array_filter(config_get_path('gateways/gateway_item'), function ($g) {
	return $g['name'] !== 'GWV4_OVPN_NYC_PRIV';
})));
$p = vcm_action_plan('enable', array('t2'));
check($p['blocked'] === array() && in_array('GWV4_OVPN_NYC_PRIV', array_column($p['paths']['gateways/gateway_item'] ?? array(), 'name'), true), 'I2 activate: missing gateway is added again');
$GLOBALS['config'] = $save;
ob_start();
vcm_paths_execute(vcm_action_plan('enable', array('t1', 't2')), 'x');
ob_end_clean();
$save = $GLOBALS['config'];

// I3: delete protection for references outside the interface field
$cases = array(
	'rule destination' => array('filter/rule', array(array('interface' => 'lan', 'destination' => array('network' => 'opt3'), 'descr' => 'block to vpn'))),
	'rule source ip' => array('filter/rule', array(array('interface' => 'lan', 'source' => array('network' => 'opt3ip'), 'descr' => 'from vpn ip'))),
	'port forward destination' => array('nat/rule', array(array('interface' => 'wan', 'destination' => array('network' => 'opt3ip'), 'descr' => 'pf'))),
	'unbound outgoing' => array('unbound/outgoing_interface', 'wan,opt3'),
	'unbound listen' => array('unbound/active_interface', 'lan,opt3'),
	'forwarder' => array('dnsmasq/interface', 'opt3'),
	'vip' => array('virtualip/vip', array(array('interface' => 'opt3', 'subnet' => '10.99.0.1', 'descr' => 'vip'))),
	'openvpn server' => array('openvpn/openvpn-server', array(array('interface' => 'opt3', 'description' => 'srv'))),
	'ipsec' => array('ipsec/phase1', array(array('interface' => 'opt3', 'descr' => 'p1'))),
);
foreach ($cases as $name => $c) {
	$GLOBALS['config'] = $save;
	config_set_path($c[0], $c[1]);
	check(vcm_interface_usage('opt3', 't1') !== array(), "I3 interface used: $name");
}
$GLOBALS['config'] = $save;
check(vcm_interface_usage('opt3', 't1') === array(), 'I3 own objects only: unused');

// I4: deactivate keeps the assigned WireGuard tunnel enabled, switches the peer
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t1')), 'x');
ob_end_clean();
check(config_get_path('installedpackages/wireguard/tunnels/item/0/enabled') === 'yes' && config_get_path('installedpackages/wireguard/peers/item/0/enabled') === 'no', 'I4 peer off, tunnel on');
check(vcm_tunnel_status(vcm_tunnel('t1'), vcm_status_context())['tunnel'] === 'disabled', 'I4 shown as deactivated');
ob_start();
vcm_paths_execute(vcm_action_plan('enable', array('t1')), 'x');
ob_end_clean();
check(config_get_path('installedpackages/wireguard/peers/item/0/enabled') === 'yes', 'I4 peer on again');
// older tunnels created with enabled=no are switched on
config_set_path('installedpackages/wireguard/tunnels/item/0/enabled', 'no');
$p = vcm_action_plan('disable', array('t1'));
check(($p['paths']['installedpackages/wireguard/tunnels/item'][0]['enabled'] ?? '') === 'yes', 'I4 legacy disabled tunnel set to enabled');
$GLOBALS['config'] = $save;

// C1 + I1: NAT
config_set_path('nat/outbound/mode', 'hybrid');
function r($if, $src, $isakmp, $d, $extra = array()) {
	$r = array('interface' => $if, 'source' => array('network' => $src), 'destination' => array('any' => ''), 'target' => "{$if}ip", 'descr' => $d);
	if ($isakmp) {
		$r['dstport'] = '500';
		$r['staticnatport'] = '';
	}
	return array_merge($r, $extra);
}
config_set_path('nat/outbound/rule', array(r('wan', '10.0.10.0/24', false, 'auto')));
$p = vcm_natclean_plan(array());
$a = $p['paths']['nat/outbound/rule'][0];
check($a['source'] === array('network' => 'lan') && ($a['ipprotocol'] ?? '') === 'inet', 'C1 converted rule stays IPv4 only');
config_set_path('virtualip/vip', array(array('interface' => 'lan', 'mode' => 'ipalias', 'subnet' => '10.50.0.1', 'subnet_bits' => '24')));
$p = vcm_natclean_plan(array());
check($p['errors'] !== array() || $p['paths']['nat/outbound/rule'][0]['source'] === array('network' => '10.0.10.0/24'), 'C1 interface with VIP: not converted automatically');
check(isset($p['options'][0]) && in_array('lan', $p['options'][0]['covered'], true), 'C1 VIP interface offered as choice');
$p = vcm_natclean_plan(array(0 => 'if:lan'));
check(($p['paths']['nat/outbound/rule'][0]['ipprotocol'] ?? '') === 'inet', 'C1 chosen conversion also IPv4 only');
config_set_path('virtualip/vip', array());
config_del_path('interfaces/opt1/enable');
config_set_path('nat/outbound/rule', array(r('wan', '10.0.20.0/24', false, 'iot')));
$p = vcm_natclean_plan(array());
check($p['errors'] !== array() || $p['paths']['nat/outbound/rule'][0]['source'] === array('network' => '10.0.20.0/24'), 'C1 disabled interface: not converted');
config_set_path('interfaces/opt1/enable', '');

// I1: group targets and VIP subnets
$order = vcm_interface_order();
config_set_path('ifgroups/ifgroupentry', array(array('ifname' => 'VPNS', 'members' => 'opt3 opt4')));
$s = vcm_nat_sort_all(array(r('VPNS', 'any', false, 'grp', array('nonat' => '')), r('opt3', 'lan', true, 'specific')), $order);
check(array_column($s['rules'], 'descr') === array('grp', 'specific'), 'I1 interface group target counts as same target');
$s = vcm_nat_sort_all(array(r('openvpn', 'any', false, 'ovpn', array('nonat' => '')), r('opt4', 'lan', true, 'specific')), $order);
check(array_column($s['rules'], 'descr') === array('ovpn', 'specific'), 'I1 openvpn group covers ovpnc interfaces');
config_set_path('virtualip/vip', array(array('interface' => 'lan', 'mode' => 'ipalias', 'subnet' => '10.50.0.1', 'subnet_bits' => '24')));
check(vcm_nat_sources_overlap(array('network' => 'lan'), array('network' => '10.50.0.0/24')), 'I1 VIP subnet belongs to the interface source');

// I5: execute only the plan that was previewed
config_set_path('virtualip/vip', array());
config_set_path('ifgroups/ifgroupentry', array());
config_set_path('nat/outbound/rule', array(r('wan', '10.0.0.0/16', false, 'wide'), r('wan', 'lan', true, 'isa')));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_natclean.php', array(), array(), $cfg);
check(preg_match('/name="state" value="([0-9a-f]{40})"/', $o, $m) === 1, 'I5 preview carries a state hash');
$cfg2 = $cfg;
array_unshift($cfg2['nat']['outbound']['rule'], r('wan', '10.0.30.0/24', false, 'new'));
$o = render_page('vpn_vcm_natclean.php', array('execute' => '1', 'state' => $m[1] ?? '', 'choice' => array(0 => 'split')), array(), $cfg2);
check(strpos($o, 'WRITE_CONFIG') === false && strpos($o, 'INFO[warning]') !== false, 'I5 rules changed since preview: nothing written');
$o = render_page('vpn_vcm_natclean.php', array('execute' => '1', 'choice' => array(0 => 'split')), array(), $cfg);
check(strpos($o, 'WRITE_CONFIG') === false, 'I5 no state: nothing written');
$o = render_page('vpn_vcm_natclean.php', array('execute' => '1', 'state' => $m[1] ?? '', 'choice' => array(0 => 'split')), array(), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1, 'I5 unchanged rules: executed');
