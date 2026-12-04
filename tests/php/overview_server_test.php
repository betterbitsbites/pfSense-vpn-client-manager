<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$o = render_page('vpn_vcm_overview.php', array(), array(), $GLOBALS['config']);
$wg = config_get_path('installedpackages/wireguard/peers/item/0');
$ov = config_get_path('openvpn/openvpn-client/0');
check(strpos($o, $wg['endpoint'] . ':' . $wg['port']) !== false, 'WireGuard server address with port shown');
check(strpos($o, $ov['server_addr'] . ':' . $ov['server_port']) !== false, 'OpenVPN server address with port shown');
check(preg_match('/<th colspan="8"><small>/', $o) === 0 && preg_match('/<th colspan="8"[^>]*>WireGuard</', $o) === 1, 'type headings not small');
