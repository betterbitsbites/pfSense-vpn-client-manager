<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$wg = file_get_contents("$F/de-fra.conf");

// normalize
$t = vcm_normalize_text(file_get_contents("$F/crlf_bom.conf"));
check($t !== null && strpos($t, "\r") === false && strpos($t, '#') === 0, 'normalize: BOM and CRLF removed');
$t = vcm_normalize_text(file_get_contents("$F/utf16.conf"));
check($t !== null && vcm_detect_type($t) === 'wg', 'normalize: UTF-16LE converted');
check(vcm_normalize_text("PK\x03\x04\x00\x00\x08\x00") === null, 'normalize: binary rejected');
check(vcm_normalize_text("abc\xff\xfe\xfd") === null, 'normalize: invalid UTF-8 rejected');

// detect
check(vcm_detect_type($wg) === 'wg', 'detect wg');
check(vcm_detect_type("[Interface]\nPrivateKey = x\n") === null, 'detect: no peer -> null');
check(vcm_detect_type("hello\n") === null, 'detect: text -> null');

// parse wg
$p = vcm_parse_wg($wg);
check($p['ok'] && $p['errors'] === array(), 'parse wg ok');
check($p['address'] === '10.64.0.2/32', 'wg address');
check($p['peer']['endpoint_host'] === 'de-fra.example-vpn.test' && $p['peer']['endpoint_port'] === '51820', 'wg endpoint');
check($p['peer']['allowed_ips'] === '0.0.0.0/0, ::/0', 'wg allowed ips unchanged');
check($p['peer']['keepalive'] === '25' && $p['dns'] === array('10.64.0.1'), 'wg keepalive/dns');
check(strlen($p['private_key']) === 44, 'wg private key kept');

$p = vcm_parse_wg(file_get_contents("$F/ch.zrh.wg.conf"));
check($p['ok'] && count($p['warnings']) === 1 && $p['address_v6_dropped'] === array('fd00::2/128'), 'wg v6 address dropped with warning');
check($p['peer']['endpoint_port'] === '1443', 'wg custom port');

$p = vcm_parse_wg($wg . "\n[Peer]\nPublicKey = " . base64_encode(str_repeat('a', 32)) . "\nEndpoint = x.test:1\nAllowedIPs = 0.0.0.0/0\n");
check(!$p['ok'], 'wg two peers rejected');
$p = vcm_parse_wg(preg_replace('/^PrivateKey = .*$/m', 'PrivateKey = ' . base64_encode(str_repeat('a', 31)), $wg));
check(!$p['ok'], 'wg bad key rejected');
$p = vcm_parse_wg(str_replace(':51820', '', $wg));
check($p['ok'] && $p['peer']['endpoint_port'] === '51820', 'wg default port');
$p = vcm_parse_wg(str_replace('Address = 10.64.0.2/32', 'Address = fd00::2/128', $wg));
check(!$p['ok'], 'wg without IPv4 address rejected');
$p = vcm_parse_wg(str_replace('de-fra.example-vpn.test:51820', '[2001:db8::1]:51820', $wg));
check(!$p['ok'], 'wg IPv6 endpoint rejected (IPv4 only)');
$p = vcm_parse_wg(str_replace(array('PrivateKey =', 'Endpoint ='), array('privatekey =', 'ENDPOINT ='), $wg));
check($p['ok'], 'wg keys case-insensitive');

// ---------- OpenVPN ----------
$ov = file_get_contents("$F/us_nyc.ovpn");
check(vcm_detect_type($ov) === 'ovpn', 'detect ovpn');
$p = vcm_parse_ovpn($ov);
check($p['ok'] && $p['errors'] === array(), 'ovpn ok');
check(count($p['remotes']) === 2 && $p['remotes'][0] === array('host' => 'us-nyc-1.example-vpn.test', 'port' => '1194', 'proto' => 'udp'), 'ovpn remotes');
check($p['proto'] === 'udp' && $p['dev_type'] === 'tun', 'ovpn proto/dev');
check($p['tls']['mode'] === 'crypt' && strpos($p['tls']['key'], '-----BEGIN OpenVPN Static key V1-----') === 0, 'ovpn tls-crypt');
check($p['auth_user_pass'] === true, 'ovpn auth-user-pass');
check(strpos($p['ca'], '-----BEGIN CERTIFICATE-----') === 0, 'ovpn inline ca');
check($p['cipher'] === 'AES-256-GCM' && $p['data_ciphers'] === array('AES-256-GCM', 'CHACHA20-POLY1305') && $p['auth'] === 'SHA512', 'ovpn ciphers');
check(in_array('ping-timer-rem', $p['custom'], true), 'ovpn unknown directive to custom');
check(!in_array('verb 3', $p['custom'], true), 'ovpn verb not in custom');
check(count(array_filter($p['warnings'], function ($w) { return strpos($w, 'block-outside-dns') !== false; })) === 1, 'ovpn ignored directive warns');

$ext = file_get_contents("$F/ext-ca.ovpn");
$p = vcm_parse_ovpn($ext, array('ca.crt' => file_get_contents("$F/ca.crt")));
check($p['ok'] && strpos($p['ca'], '-----BEGIN CERTIFICATE-----') === 0, 'ovpn external ca from batch');
check($p['proto'] === 'tcp' && $p['remotes'][0]['proto'] === 'tcp', 'ovpn proto tcp-client normalized');
check($p['tls']['mode'] === 'auth' && $p['tls']['direction'] === '1', 'ovpn tls-auth with key-direction');
$p = vcm_parse_ovpn($ext);
check(!$p['ok'] && strpos(implode(' ', $p['errors']), 'ca.crt') !== false, 'ovpn missing external file named');

check(!vcm_parse_ovpn("client\ndev tun\n<ca>\nx\n</ca>\n")['ok'], 'ovpn without remote rejected');
check(!vcm_parse_ovpn(str_replace('dev tun', 'dev tap', $ov))['ok'], 'ovpn tap rejected');
$p = vcm_parse_ovpn(str_replace('remote us-nyc-1.example-vpn.test 1194', 'remote 2001:db8::1 1194', $ov));
check($p['ok'] && count($p['remotes']) === 1 && count($p['warnings']) >= 2, 'ovpn IPv6 remote skipped with warning');
$p = vcm_parse_ovpn(preg_replace('/^remote .*$/m', 'remote 2001:db8::1 1194', $ov));
check(!$p['ok'], 'ovpn only IPv6 remotes rejected');
$p = vcm_parse_ovpn(str_replace("remote us-nyc-2.example-vpn.test 1194\n", "remote us-nyc-2.example-vpn.test 443 tcp\n", $ov));
check($p['remotes'][1]['proto'] === 'tcp' && $p['remotes'][1]['port'] === '443', 'ovpn per-remote proto');
$p = vcm_parse_ovpn(str_replace("remote us-nyc-1.example-vpn.test 1194\n", "remote us-nyc-1.example-vpn.test\n", $ov));
check($p['remotes'][0]['port'] === '1194', 'ovpn default port');
