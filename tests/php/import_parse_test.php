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
