<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$gw = 'GWV4_WVPN_FRA_PRIV';
check(vcm_gateway_usage($gw) === array(), 'unused gateway');
check(vcm_interface_usage('opt3', 't1') === array(), 'interface with own NAT rules only: unused');

config_set_path('filter/rule', array(
	array('interface' => 'lan', 'gateway' => $gw, 'descr' => 'LAN via FRA', 'type' => 'pass'),
	array('interface' => 'opt3', 'descr' => 'allow on vpn if', 'type' => 'pass'),
	array('interface' => 'wan,opt4', 'floating' => 'yes', 'descr' => '', 'type' => 'block'),
	array('interface' => 'opt1', 'gateway' => 'GRP_VPN', 'descr' => 'IOT via group', 'type' => 'pass'),
));
config_set_path('gateways/gateway_group', array(array('name' => 'GRP_VPN', 'item' => array("$gw|1|address", 'GW_WANDVB|2|address'))));
config_set_path('staticroutes/route', array(array('network' => '1.2.3.0/24', 'gateway' => $gw)));
config_set_path('system/dnsserver', array('9.9.9.9', '1.1.1.1'));
config_set_path('system/dns2gw', $gw);
config_set_path('gateways/defaultgw4', $gw);

$u = implode("\n", vcm_gateway_usage($gw));
check(strpos($u, 'LAN via FRA') !== false, 'policy rule named');
check(strpos($u, 'GRP_VPN') !== false && strpos($u, 'IOT via group') !== false, 'gateway group and the rule using it');
check(strpos($u, '1.2.3.0/24') !== false, 'static route');
check(strpos($u, '1.1.1.1') !== false, 'dns server gateway');
check(strpos($u, 'Default gateway') !== false, 'default gateway');
check(count(vcm_gateway_usage($gw)) === 6, 'six places (got ' . count(vcm_gateway_usage($gw)) . ')');
check(vcm_gateway_usage('GWV4_OVPN_NYC_PRIV') === array(), 'other gateway unused');

$u = vcm_interface_usage('opt3', 't1');
check(count($u) === 1 && strpos($u[0], 'allow on vpn if') !== false, 'firewall rule on interface');
check(count(vcm_interface_usage('opt4', 't2')) === 1, 'floating rule listing the interface');

config_set_path('filter/rule', array());
config_set_path('nat/rule', array(array('interface' => 'opt3', 'descr' => 'pf to nas')));
config_set_path('nat/onetoone', array(array('interface' => 'opt3', 'descr' => '1to1')));
$nat = config_get_path('nat/outbound/rule');
$nat[] = array('interface' => 'opt3', 'source' => array('network' => 'opt2'), 'descr' => 'my own rule');
config_set_path('nat/outbound/rule', $nat);
config_set_path('ifgroups/ifgroupentry', array(array('ifname' => 'VPNS', 'members' => 'opt3 opt4')));
config_set_path('shaper/queue', array(array('interface' => 'opt3', 'name' => 'qVPN')));
config_set_path('bridges/bridged', array(array('bridgeif' => 'bridge0', 'members' => 'opt1,opt3')));
$u = implode("\n", vcm_interface_usage('opt3', 't1'));
foreach (array('pf to nas', '1to1', 'my own rule', 'VPNS', 'qVPN', 'bridge0') as $x) {
	check(strpos($u, $x) !== false, "interface usage: $x");
}
check(strpos($u, '[VCM:t1]') === false, 'own NAT rules not listed');
