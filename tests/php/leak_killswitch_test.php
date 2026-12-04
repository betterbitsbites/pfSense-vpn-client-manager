<?php
require_once(__DIR__ . '/_boot.php');
/* kill switch on the network: VPN pass rule, then a block rule for everything */
vcm_test_two_tunnels();
config_set_path('interfaces/wan/enable', '');
config_set_path('system/skip_rules_gw_down', '');
$t1 = vcm_tunnel('t1');
config_set_path('gateways/gateway_group', array(array('name' => 'GW_GRP_VPNONLY', 'item' => array("{$t1['gw_name']}|1|address"))));
$lvl = function ($vlan, $id) {
	foreach (vcm_leak_report()['vlans'][$vlan]['checks'] ?? array() as $c) {
		if ($c['id'] === $id) {
			return $c['level'];
		}
	}
	return null;
};
$pass = array('interface' => 'lan', 'type' => 'pass', 'ipprotocol' => 'inet', 'source' => array('network' => 'lan'), 'destination' => array('any' => ''),
	'gateway' => 'GW_GRP_VPNONLY', 'descr' => '1/1 (vpn only)');
$kill = array('interface' => 'lan', 'type' => 'block', 'ipprotocol' => 'inet', 'source' => array('network' => 'lan'), 'destination' => array('any' => ''),
	'gateway' => 'GW_GRP_VPNONLY', 'descr' => '2/2 (kill switch)');
config_set_path('filter/rule', array($pass, $kill));
$r = vcm_leak_report();
check(preg_match('/^1 /', array_values(array_filter($r['vlans']['lan']['checks'], function ($c) { return $c['id'] === 'policy'; }))[0]['text']) === 1, 'only the pass rule counts as VPN rule');
check($lvl('lan', 'tag_block') === 'ok', 'kill switch after the VPN rule protects');
check($lvl('lan', 'nat_wan') === 'ok' && $r['vlans']['lan']['level'] === 'ok', 'NAT on WAN does not matter when blocked: lan green');
// block rule before the pass rule does not count as kill switch (it would block everything anyway, but is no fallback)
config_set_path('filter/rule', array($kill, $pass));
check($lvl('lan', 'tag_block') === 'warn' && $lvl('lan', 'nat_wan') === 'bad', 'block rule before the VPN rule is no kill switch');
// limited block rule
config_set_path('filter/rule', array($pass, array_merge($kill, array('protocol' => 'tcp'))));
check($lvl('lan', 'tag_block') === 'warn', 'kill switch only for tcp does not count');
config_set_path('filter/rule', array($pass, array_merge($kill, array('destination' => array('network' => '1.1.1.1')))));
check($lvl('lan', 'tag_block') === 'warn', 'kill switch only for one destination does not count');
config_set_path('filter/rule', array($pass, array_merge($kill, array('disabled' => ''))));
check($lvl('lan', 'tag_block') === 'warn', 'disabled kill switch does not count');
// a block rule with a VPN gateway alone is no VPN rule
config_set_path('filter/rule', array($kill));
check($lvl('lan', 'policy') === 'warn', 'block rule with gateway is no VPN rule');
