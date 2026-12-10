<?php
require_once(__DIR__ . '/_boot.php');
/* findings of the security review 2026-12 */

// downloaded lists: only public unicast IPv4
$p = vcm_pool_parse_list("8.8.4.4\n10.1.2.3\n192.168.1.1\n127.0.0.1\n224.0.0.1\n255.255.255.255\n100.64.1.1\n169.254.1.1\n0.1.2.3\n9.9.9.9\n");
check(array_column($p['items'], 'ip') === array('8.8.4.4', '9.9.9.9') && $p['skipped'] === 8, 'list keeps only public IPs (got ' . json_encode(array_column($p['items'], 'ip')) . ')');

// pool size capped in total
$pool = array();
for ($i = 0; $i < VCM_POOL_MAX - 1; $i++) {
	$pool[] = array('ip' => '11.' . intdiv($i, 250) . '.' . ($i % 250) . '.1', 'source' => 'old');
}
$m = vcm_pool_merge($pool, array('items' => array(array('ip' => '12.0.0.1', 'descr' => ''), array('ip' => '12.0.0.2', 'descr' => ''))), 'new', '2026-12-10');
check(count($m['pool']) === VCM_POOL_MAX && $m['added'] === 1, 'pool capped at VCM_POOL_MAX');

// VPN server and gateway addresses are poor monitor IPs
vcm_test_two_tunnels();
config_set_path('installedpackages/wireguard/peers/item', array_merge((array)config_get_path('installedpackages/wireguard/peers/item', array()),
	array(array('endpoint' => '5.5.5.5'))));
config_set_path('gateways/gateway_item', array_merge((array)config_get_path('gateways/gateway_item', array()),
	array(array('name' => 'GW_X', 'gateway' => '6.6.6.6', 'interface' => 'wan'))));
check(vcm_pool_warning('5.5.5.5') !== '' && vcm_pool_warning('6.6.6.6') !== '' && vcm_pool_warning('7.7.7.7') === '', 'server and gateway addresses warned');

// execute refuses a plan that differs from the preview
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array('execute' => '1', 'plan_hash' => str_repeat('0', 40)), array('confirm' => 'disable', 'ids' => 't1'), $cfg);
check(strpos($o, 'WRITE_CONFIG:') === false && strpos($o, 'out of date') !== false, 'stale preview is not executed');
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'disable', 'ids' => 't1'), $cfg);
check(preg_match('/name="plan_hash" value="([0-9a-f]{40})"/', $o, $mm) === 1, 'confirmation carries the plan fingerprint');
$o = render_page('vpn_vcm_overview.php', array('execute' => '1', 'plan_hash' => $mm[1] ?? ''), array('confirm' => 'disable', 'ids' => 't1'), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1, 'matching fingerprint executes');

/* ---------- import parsers ---------- */
$ca = "<ca>\n-----BEGIN CERTIFICATE-----\nMIIB\n-----END CERTIFICATE-----\n</ca>\n";
// OpenVPN: port / remote host cannot smuggle directives
$p = vcm_parse_ovpn("client\nport /conf/config.xml;#\nremote good.example 1194\nremote evil.example;log\n" . $ca);
check(!$p['ok'], 'port / remote host with ; rejected');
$p = vcm_parse_ovpn("client\nremote good.example 1194\nremote evil.example;log 1194\n" . $ca);
check(!$p['ok'] && strpos(implode(' ', $p['errors']), 'evil.example;log') !== false, 'remote host with ; rejected');
$p = vcm_parse_ovpn("client\nport 1194;log\nremote good.example\n" . $ca);
check(!$p['ok'], 'port with ; rejected');
$p = vcm_parse_ovpn("client\nremote good.example 1194\n" . $ca);
check($p['ok'], 'normal file still fine (' . implode(' ', $p['errors']) . ')');
// tls-crypt-v2 cannot break out of its block
$p = vcm_parse_ovpn("client\nremote good.example 1194\n" . $ca . "<tls-crypt-v2>\n-----BEGIN OpenVPN tls-crypt-v2 client key-----\n</tls-crypt-v2>x\nup \"/bin/sh -c id\"\n<tls-crypt-v2>\n-----BEGIN OpenVPN tls-crypt-v2 client key-----\nQUJD\n-----END OpenVPN tls-crypt-v2 client key-----\n</tls-crypt-v2>\n");
check(!$p['ok'], 'tls-crypt-v2 breakout rejected');
$p = vcm_parse_ovpn("client\nremote good.example 1194\n" . $ca . "<tls-crypt-v2>\n-----BEGIN OpenVPN tls-crypt-v2 client key-----\nQUJD\n-----END OpenVPN tls-crypt-v2 client key-----\n</tls-crypt-v2>\n");
check($p['ok'], 'valid tls-crypt-v2 accepted');
$p = vcm_parse_ovpn("client\nremote good.example 1194\ncipher AES-256-GCM;up\ntun-mtu 1500x\n" . $ca);
check(!$p['ok'] && count($p['errors']) === 2, 'cipher and tun-mtu checked');
// build drops any custom line with ;
$c = vcm_build_ovpn_client(array('remotes' => array(array('host' => 'a.example', 'port' => '1194', 'proto' => 'udp'), array('host' => 'b;log x', 'port' => '1', 'proto' => 'udp')),
	'proto' => 'udp', 'custom' => array(), 'data_ciphers' => array(), 'tls' => array('mode' => '', 'key' => '', 'direction' => '')), array(), 1, '', '', 'd', true);
check(strpos($c['custom_options'], 'log') === false, 'build drops custom lines with ;');

// WireGuard
$wg = function ($addr, $extra = '') { return vcm_parse_wg("[Interface]\nPrivateKey = 26M8T3hL4MvDJrgrhcxq1posJAoohabXU+znsAAjSLw=\nAddress = $addr\n[Peer]\nPublicKey = 5di6o8b3SGZPTWNyla02ZCbuGwXLePIrornXe7IZGQU=\nEndpoint = vpn.example:51820\n$extra"); };
check($wg('10.2.0.2/32')['ok'] && $wg('10.14.0.2/16')['ok'], 'normal WireGuard addresses accepted');
check(!$wg('10.2.0.2/1')['ok'] && !$wg('10.2.0.2/99')['ok'] && !$wg('127.0.0.2/32')['ok'], 'bad prefix / loopback rejected');
check(!$wg('10.2.0.2/32', "AllowedIPs = foo bar\n")['ok'] && !$wg('10.2.0.2/32', "PersistentKeepalive = abc\n")['ok'], 'AllowedIPs and keepalive checked');
check($wg('10.2.0.2/32', "AllowedIPs = 0.0.0.0/0, ::/0\nPersistentKeepalive = 25\n")['ok'], 'normal AllowedIPs and keepalive accepted');
