<?php
require_once(__DIR__ . '/_boot.php');
/* Leak check v1: report per VPN VLAN, read only */
vcm_test_two_tunnels();
config_set_path('interfaces/wan/enable', '');
$t1 = vcm_tunnel('t1');
$base = $GLOBALS['config'];
$lvl = function ($r, $vlan, $id) {
	foreach ($r['vlans'][$vlan]['checks'] ?? array() as $c) {
		if ($c['id'] === $id) {
			return $c['level'];
		}
	}
	return null;
};
$reset = function () use ($base) {
	$GLOBALS['config'] = $base;
};

$r = vcm_leak_report();
check($r['wans'] === array('wan'), 'WAN found (dhcp, gateway item)');
check(isset($r['vlans']['lan']) && isset($r['vlans']['opt1']) && !isset($r['vlans']['wan']), 'VPN VLANs from own NAT rules');
check((string)config_get_path('nat/outbound/mode') === 'hybrid', 'test setup: hybrid');
check($lvl($r, 'lan', 'skip_rules') === 'bad' && $lvl($r, 'lan', 'nat_wan') === 'bad' && $r['vlans']['lan']['level'] === 'bad', 'hybrid, no skip: bad');
check($lvl($r, 'lan', 'policy') === 'warn', 'no rule sends lan through a tunnel');

config_set_path('system/skip_rules_gw_down', '');
check($lvl(vcm_leak_report(), 'lan', 'skip_rules') === 'ok', 'skip rules set: ok');

// hybrid with a no-NAT rule for lan on wan
$nat = config_get_path('nat/outbound/rule');
config_set_path('nat/outbound/rule', array_merge(array(array('interface' => 'wan', 'source' => array('network' => 'lan'), 'destination' => array('any' => ''), 'nonat' => '', 'descr' => 'no NAT lan')), $nat));
check($lvl(vcm_leak_report(), 'lan', 'nat_wan') === 'ok' && $lvl(vcm_leak_report(), 'opt1', 'nat_wan') === 'bad', 'hybrid: nonat rule protects lan only');

// manual mode
config_set_path('nat/outbound/rule', $nat);
config_set_path('nat/outbound/mode', 'advanced');
check($lvl(vcm_leak_report(), 'lan', 'nat_wan') === 'ok', 'manual without WAN rule: ok');
config_set_path('nat/outbound/rule', array_merge($nat, array(array('interface' => 'wan', 'source' => array('any' => ''), 'destination' => array('any' => ''), 'target' => 'wanip', 'descr' => 'all out'))));
check($lvl(vcm_leak_report(), 'lan', 'nat_wan') === 'bad', 'manual with WAN rule for any: bad');
config_set_path('nat/outbound/rule', array_merge($nat, array(array('interface' => 'wan', 'source' => array('any' => ''), 'destination' => array('any' => ''), 'target' => 'wanip', 'disabled' => ''))));
check($lvl(vcm_leak_report(), 'lan', 'nat_wan') === 'ok', 'disabled NAT rule does not count');
config_set_path('nat/outbound/mode', 'automatic');
check($lvl(vcm_leak_report(), 'lan', 'nat_wan') === 'bad', 'automatic: bad');
config_set_path('nat/outbound/mode', 'advanced');
config_set_path('nat/outbound/rule', $nat);

// policy rule and tag block
config_set_path('filter/rule', array(array('interface' => 'lan', 'type' => 'pass', 'gateway' => $t1['gw_name'], 'descr' => 'lan via VPN')));
$r = vcm_leak_report();
check($lvl($r, 'lan', 'policy') === 'ok' && $lvl($r, 'lan', 'tag_block') === 'warn', 'VPN rule without tag: warn');
$rules = array(
	array('interface' => 'lan', 'type' => 'pass', 'gateway' => $t1['gw_name'], 'tag' => 'VPN', 'descr' => 'lan via VPN'),
	array('interface' => 'wan', 'floating' => 'yes', 'type' => 'block', 'direction' => 'out', 'tagged' => 'VPN', 'descr' => 'no VPN on WAN'),
);
config_set_path('filter/rule', $rules);
$r = vcm_leak_report();
check($lvl($r, 'lan', 'tag_block') === 'ok' && $r['vlans']['lan']['level'] === 'ok', 'tag and floating block: lan ok');
$rules[1]['disabled'] = '';
config_set_path('filter/rule', $rules);
check($lvl(vcm_leak_report(), 'lan', 'tag_block') === 'warn', 'disabled block rule does not count');
$rules[1]['direction'] = 'in';
unset($rules[1]['disabled']);
config_set_path('filter/rule', $rules);
check($lvl(vcm_leak_report(), 'lan', 'tag_block') === 'warn', 'block rule only inbound does not count');
// gateway group of VPN gateways
config_set_path('gateways/gateway_group', array(array('name' => 'GRP_VPN', 'item' => array("{$t1['gw_name']}|1|address"))));
config_set_path('filter/rule', array(array('interface' => 'opt1', 'type' => 'pass', 'gateway' => 'GRP_VPN')));
check($lvl(vcm_leak_report(), 'opt1', 'policy') === 'ok', 'group of VPN gateways counts');
config_set_path('filter/rule', array(array('interface' => 'opt1', 'type' => 'pass', 'gateway' => 'GRP_VPN', 'disabled' => '')));
check($lvl(vcm_leak_report(), 'opt1', 'policy') === 'warn', 'disabled rule does not count');

// IPv6
config_set_path('interfaces/lan/ipaddrv6', 'track6');
check($lvl(vcm_leak_report(), 'lan', 'ipv6') === 'warn', 'IPv6 on VLAN: warn');

// no WAN
$reset();
config_set_path('gateways/gateway_item', array_values(array_filter(config_get_path('gateways/gateway_item'), function ($g) {
	return $g['interface'] !== 'wan';
})));
config_set_path('interfaces/wan/ipaddr', '192.0.2.2');
$r = vcm_leak_report();
check($r['wans'] === array() && $r['global'] && $r['global'][0]['id'] === 'no_wan' && $r['global'][0]['level'] === 'warn', 'no WAN found: said so');
check(strpos(implode(' ', $GLOBALS['vcm_call_log']), 'write_config') === false, 'nothing written');
