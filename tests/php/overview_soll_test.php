<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels();
$o = render_page('vpn_vcm_overview.php', array(), array(), $GLOBALS['config']);
check(!preg_match($bad, $o) && strpos($o, 'manually changed') === false, 'no mark without changes');
foreach (config_get_path('gateways/gateway_item') as $i => $g) {
	if ($g['name'] === vcm_tunnel('t1')['gw_name']) {
		config_set_path("gateways/gateway_item/{$i}/latencyhigh", '900');
	}
}
config_set_path('installedpackages/wireguard/tunnels/item/0/privatekey', 'SECRETSECRETSECRETSECRETSECRETSECRETSECRET=');
$o = render_page('vpn_vcm_overview.php', array(), array(), $GLOBALS['config']);
check(substr_count($o, 'manually changed') === 1 && preg_match('/manually changed.*Gateway: latencyhigh/s', $o) && strpos($o, 'Tunnel: privatekey') !== false, 'mark with parts and fields');
check(strpos($o, 'SECRETSECRET') === false, 'no secret in the page');
$o = render_page('vpn_vcm_overview.php', array(), array(), $GLOBALS['config'], array('VCM_LANG' => 'de_DE'));
check(strpos($o, 'manuell geändert') !== false, 'german');
