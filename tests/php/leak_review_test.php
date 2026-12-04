<?php
require_once(__DIR__ . '/_boot.php');
/* review of the leak check: no false green, no false warnings */
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');
config_set_path('interfaces/wan/enable', '');
config_set_path('system/skip_rules_gw_down', '');
$base = $GLOBALS['config'];
$lvl = function ($vlan, $id) {
	foreach (vcm_leak_report()['vlans'][$vlan]['checks'] ?? array() as $c) {
		if ($c['id'] === $id) {
			return $c['level'];
		}
	}
	return null;
};
$nat = config_get_path('nat/outbound/rule');
$nonat = function ($extra) use ($nat) {
	config_set_path('nat/outbound/rule', array_merge(array(array_merge(array('interface' => 'wan', 'source' => array('network' => 'lan'),
		'destination' => array('any' => ''), 'nonat' => ''), $extra)), $nat));
};
// 1: nonat must cover the whole network
$nonat(array());
check($lvl('lan', 'nat_wan') === 'ok', 'full nonat: ok');
$nonat(array('source' => array('network' => 'PrinterHosts')));
check($lvl('lan', 'nat_wan') === 'bad', 'nonat for an alias does not cover the network');
$nonat(array('source' => array('network' => '10.0.10.0/25')));
check($lvl('lan', 'nat_wan') === 'bad', 'nonat for half the network does not cover it');
$nonat(array('source' => array('network' => '10.0.0.0/16')));
check($lvl('lan', 'nat_wan') === 'ok', 'nonat for a larger network covers it');
$nonat(array('source' => array('network' => 'lan', 'not' => '')));
check($lvl('lan', 'nat_wan') === 'bad', 'inverted nonat does not cover');
// 2: restricted nonat
$nonat(array('destination' => array('network' => '10.0.0.0/8')));
check($lvl('lan', 'nat_wan') === 'bad', 'nonat only for a destination does not cover');
$nonat(array('protocol' => 'tcp'));
check($lvl('lan', 'nat_wan') === 'bad', 'nonat only for tcp does not cover');
$nonat(array('ipprotocol' => 'inet6'));
check($lvl('lan', 'nat_wan') === 'bad', 'nonat only for IPv6 does not cover');
$nonat(array('dstport' => '53'));
check($lvl('lan', 'nat_wan') === 'bad', 'nonat only for a port does not cover');
config_set_path('nat/outbound/rule', $nat);

// 3: gateway group falling back to WAN
config_set_path('gateways/gateway_group', array(array('name' => 'VPN_FAILOVER', 'item' => array("{$t1['gw_name']}|1|address", 'GW_WANDVB|2|address'))));
config_set_path('filter/rule', array(array('interface' => 'lan', 'type' => 'pass', 'gateway' => 'VPN_FAILOVER', 'tag' => 'VPN'),
	array('interface' => 'wan', 'floating' => 'yes', 'type' => 'block', 'direction' => 'out', 'tagged' => 'VPN')));
check($lvl('lan', 'policy') === 'ok' && $lvl('lan', 'policy_fallback') === 'bad', 'group with WAN member: fallback is bad');

// 4: floating block must really block
$block = array('interface' => 'wan', 'floating' => 'yes', 'type' => 'block', 'direction' => 'out', 'tagged' => 'VPN');
$try = function ($extra) use ($t1, $block) {
	config_set_path('filter/rule', array(array('interface' => 'lan', 'type' => 'pass', 'gateway' => $t1['gw_name'], 'tag' => 'VPN'), array_merge($block, $extra)));
};
$try(array());
check($lvl('lan', 'tag_block') === 'ok', 'plain block: ok');
foreach (array('inverted tagged' => array('nottagged' => ''), 'IPv6 only' => array('ipprotocol' => 'inet6'), 'tcp only' => array('protocol' => 'tcp'),
	'source limited' => array('source' => array('network' => '10.0.10.0/24')), 'destination limited' => array('destination' => array('network' => '1.1.1.1')),
	'schedule' => array('sched' => 'night')) as $what => $extra) {
	$try($extra);
	check($lvl('lan', 'tag_block') === 'warn', "block rule $what does not count");
}
$try(array('source' => array('any' => ''), 'destination' => array('any' => ''), 'protocol' => 'any', 'ipprotocol' => 'inet46'));
check($lvl('lan', 'tag_block') === 'ok', 'explicit any: ok');
// interface group as floating interface
config_set_path('ifgroups/ifgroupentry', array(array('ifname' => 'WANS', 'members' => 'wan')));
$try(array('interface' => 'WANS'));
check($lvl('lan', 'tag_block') === 'ok', 'block on an interface group with the WAN: ok');

// 5: disabled interface is no WAN
$GLOBALS['config'] = $base;
config_set_path('interfaces/opt9', array('descr' => 'WAN2', 'if' => 'em3', 'ipaddr' => 'dhcp'));
check(vcm_leak_report()['wans'] === array('wan'), 'disabled WAN2 is not a WAN');
// 6: gateway item for a static route on LAN is no WAN; IPsec/gif are no WAN
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'), array(array('name' => 'ROUTER_GW', 'interface' => 'opt2', 'gateway' => '10.0.30.2'))));
config_set_path('interfaces/opt8', array('descr' => 'HE', 'if' => 'gif0', 'gateway' => 'HE_GW', 'enable' => ''));
check(vcm_leak_report()['wans'] === array('wan'), 'static-route gateway and gif are not WANs');
config_set_path('interfaces/opt7', array('descr' => 'WANSTATIC', 'if' => 'em4', 'ipaddr' => '198.51.100.2', 'subnet' => '29', 'enable' => ''));
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'), array(array('name' => 'GW_STATIC', 'interface' => 'opt7', 'gateway' => '198.51.100.1'))));
config_set_path('gateways/defaultgw4', 'GW_STATIC');
check(vcm_leak_report()['wans'] === array('wan', 'opt7'), 'static WAN as default gateway is a WAN');
