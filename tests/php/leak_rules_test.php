<?php
require_once(__DIR__ . '/_boot.php');
/* every pass rule with a VPN gateway is checked, floating ones too */
vcm_test_two_tunnels();
config_set_path('interfaces/wan/enable', '');
config_set_path('system/skip_rules_gw_down', '');
$t1 = vcm_tunnel('t1');
config_set_path('gateways/gateway_group', array(array('name' => 'GW_GRP_VPNONLY', 'item' => array("{$t1['gw_name']}|1|address"))));
config_set_path('ifgroups/ifgroupentry', array(array('ifname' => 'IGr_VLANs', 'members' => 'lan opt1')));
$fl = array('floating' => 'yes', 'quick' => 'yes', 'direction' => 'in', 'ipprotocol' => 'inet');
$p1 = $fl + array('type' => 'pass', 'interface' => 'any', 'source' => array('address' => 'a_hosts_PIA_wan'),
	'destination' => array('address' => 'a_Private_IPv4s_RFC1918', 'not' => ''), 'gateway' => 'GW_GRP_VPNONLY', 'descr' => '1/2 hosts via VPN');
$k1 = $fl + array('type' => 'block', 'interface' => 'any', 'source' => array('address' => 'a_hosts_PIA_wan'),
	'destination' => array('address' => 'a_Private_IPv4s_RFC1918', 'not' => ''), 'descr' => '2/2 killswitch');
$p2 = $fl + array('type' => 'pass', 'interface' => 'IGr_VLANs', 'source' => array('any' => ''), 'destination' => array('address' => 'a_destination_pia'),
	'gateway' => 'GW_GRP_VPNONLY', 'descr' => 'destinations via VPN');
$k2 = $fl + array('type' => 'block', 'interface' => 'IGr_VLANs', 'source' => array('any' => ''), 'destination' => array('address' => 'a_destination_pia'), 'descr' => '2/2 Killswitch');
$find = function ($descr) {
	foreach (vcm_leak_report()['rules'] as $r) {
		if (strpos($r['label'], $descr) !== false) {
			return $r;
		}
	}
	return null;
};
config_set_path('filter/rule', array($p1, $k1, $p2, $k2, array('type' => 'pass', 'interface' => 'lan', 'source' => array('any' => ''), 'destination' => array('any' => ''), 'descr' => 'no gateway')));
check(count(vcm_leak_report()['rules']) === 2, 'only the pass rules with a VPN gateway are listed');
check(($find('1/2 hosts via VPN')['level'] ?? '') === 'ok' && strpos($find('1/2 hosts via VPN')['text'], '2/2 killswitch') !== false, 'floating pair with aliases: protected by its kill switch');
check(($find('destinations via VPN')['level'] ?? '') === 'ok', 'floating pair on an interface group: protected');

$bad = function ($k2x, $what) use ($p1, $k1, $p2, $find) {
	config_set_path('filter/rule', array($p1, $k1, $p2, $k2x));
	check(($find('destinations via VPN')['level'] ?? '') === 'bad', "kill switch $what does not count");
};
$bad(array_merge($k2, array('destination' => array('address' => 'other'))), 'for another destination');
$bad(array_merge($k2, array('interface' => 'lan')), 'on fewer interfaces');
$x = $k2;
unset($x['quick']);
$bad($x, 'without quick');
$bad(array_merge($k2, array('floating' => '', 'interface' => 'lan')), 'not floating');
$bad(array_merge($k2, array('protocol' => 'tcp')), 'only for tcp');
$bad(array_merge($k2, array('direction' => 'out')), 'for the other direction');
$bad(array_merge($k2, array('disabled' => '')), 'disabled');
config_set_path('filter/rule', array($p1, $k1, $k2, $p2));
check(($find('destinations via VPN')['level'] ?? '') === 'bad', 'kill switch before the pass rule does not count');
// broader kill switch counts
config_set_path('filter/rule', array($p1, $k1, $p2, array_merge($k2, array('destination' => array('any' => ''), 'interface' => 'any', 'direction' => 'any', 'ipprotocol' => 'inet46'))));
check(($find('destinations via VPN')['level'] ?? '') === 'ok', 'broader kill switch counts');
// tag blocked on WAN counts
config_set_path('filter/rule', array($p1, $k1, array_merge($p2, array('tag' => 'VPN')), array('floating' => 'yes', 'type' => 'block', 'interface' => 'wan', 'direction' => 'out', 'tagged' => 'VPN')));
check(($find('destinations via VPN')['level'] ?? '') === 'ok', 'tag blocked on WAN counts');
// group falling back to WAN
config_set_path('gateways/gateway_group', array(array('name' => 'GW_GRP_VPNONLY', 'item' => array("{$t1['gw_name']}|1|address", 'GW_WANDVB|2|address'))));
config_set_path('filter/rule', array($p1, $k1));
check(($find('1/2 hosts via VPN')['level'] ?? '') === 'bad' && strpos($find('1/2 hosts via VPN')['text'], 'GW_WANDVB') !== false, 'group falling back to WAN: bad');
// gateway on an OpenVPN interface not made by the package counts as VPN
config_set_path('interfaces/opt7', array('descr' => 'PIA', 'if' => 'ovpnc9', 'enable' => ''));
config_set_path('gateways/gateway_item', array_merge(config_get_path('gateways/gateway_item'), array(array('name' => 'GW_PIA', 'interface' => 'opt7', 'gateway' => 'dynamic'))));
config_set_path('filter/rule', array(array('type' => 'pass', 'interface' => 'opt2', 'gateway' => 'GW_PIA', 'descr' => 'guest via PIA')));
check(($find('guest via PIA')['level'] ?? '') === 'bad', 'foreign VPN gateway rule checked');
// page shows the rules
$o = render_page('vpn_vcm_leak.php', array(), array(), $GLOBALS['config']);
check(strpos($o, 'guest via PIA') !== false && strpos($o, vcm_t('Rules with a VPN gateway')) !== false, 'page lists the rules');
