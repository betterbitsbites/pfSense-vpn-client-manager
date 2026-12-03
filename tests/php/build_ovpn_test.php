<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$p = vcm_parse_ovpn(file_get_contents("$F/us_nyc.ovpn"));
$entry = array_merge(vcm_entry_defaults(), array('id' => 'e1', 'ovpn_user' => 'user1', 'ovpn_pass' => 'secret1'));

// ovpn_client_fields
$c = vcm_build_ovpn_client($p, $entry, 3, 'ca1', '', '[VCM:t1] us_nyc', true);
check($c['vpnid'] === '3' && $c['mode'] === 'p2p_tls' && $c['dev_mode'] === 'tun' && $c['interface'] === 'wan', 'client base');
check($c['protocol'] === 'UDP4' && $c['server_addr'] === 'us-nyc-1.example-vpn.test' && $c['server_port'] === '1194', 'first remote');
check($c['caref'] === 'ca1' && $c['certref'] === '' && $c['description'] === '[VCM:t1] us_nyc' && !isset($c['disable']), 'refs, description, enabled');
check($c['tls'] === base64_encode($p['tls']['key']) && $c['tls_type'] === 'crypt' && $c['tlsauth_keydir'] === 'default', 'tls crypt');
check($c['digest'] === 'SHA512' && $c['data_ciphers'] === 'AES-256-GCM,CHACHA20-POLY1305' && $c['data_ciphers_fallback'] === 'AES-256-GCM', 'ciphers and digest');
check($c['remote_cert_tls'] === 'yes' && $c['create_gw'] === 'v4only' && $c['route_no_pull'] === 'yes' && $c['route_no_exec'] === 'yes', 'routing options');
check($c['allow_compression'] === 'no' && $c['compression'] === '', 'no compression');
check(isset(vcm_build_ovpn_client($p, $entry, 3, 'ca1', '', 'x', false)['disable']), 'disabled');
// ovpn_extra_remotes_in_custom
$lines = explode(";", $c["custom_options"]);
check(in_array('remote us-nyc-2.example-vpn.test 1194 udp', $lines, true) && in_array('remote-random', $lines, true) && in_array('ping-timer-rem', $lines, true), 'extra remote and custom lines');
check(strpos($c['custom_options'], 'us-nyc-1') === false, 'first remote not repeated');
// ovpn_credentials_from_entry
check($c['auth_user'] === 'user1' && $c['auth_pass'] === 'secret1', 'credentials from entry');
$p2 = $p; $p2['auth_user_pass'] = false;
check(!isset(vcm_build_ovpn_client($p2, $entry, 3, 'ca1', '', 'x', true)['auth_user']), 'no credentials when not needed');
// tcp, tls-auth direction, compression, mtu
$p3 = vcm_parse_ovpn(file_get_contents("$F/ext-ca.ovpn"), array('ca.crt' => file_get_contents("$F/ca.crt")));
$c3 = vcm_build_ovpn_client($p3, $entry, 4, 'ca1', '', 'x', true);
check($c3['protocol'] === 'TCP4' && $c3['server_port'] === '443' && $c3['tls_type'] === 'auth' && $c3['tlsauth_keydir'] === '1', 'tcp and tls-auth with key-direction 1');
$p4 = $p; $p4['compress'] = 'lz4-v2'; $p4['tun_mtu'] = '1400'; $p4['tls'] = array('mode' => 'auth', 'key' => 'K', 'direction' => '1');
$c4 = vcm_build_ovpn_client($p4, $entry, 3, 'ca1', '', 'x', true);
check($c4['compression'] === 'lz4-v2' && $c4['allow_compression'] === 'asym' && $c4['tlsauth_keydir'] === '1', 'compression and key direction');
check(in_array('tun-mtu 1400', explode(";", $c4["custom_options"]), true), 'tun-mtu as custom option');
$p5 = $p; $p5['compress'] = 'lzo no';
check(vcm_build_ovpn_client($p5, $entry, 3, 'ca1', '', 'x', true)['compression'] === 'no', 'comp-lzo no');
$p6 = $p; $p6['tls'] = array('mode' => 'crypt-v2', 'key' => "-----BEGIN OpenVPN tls-crypt-v2 client key-----\nAAA\n-----END OpenVPN tls-crypt-v2 client key-----", 'direction' => '');
$c6 = vcm_build_ovpn_client($p6, $entry, 3, 'ca1', '', 'x', true);
check(!isset($c6['tls']) && strpos($c6['custom_options'], "<tls-crypt-v2>;-----BEGIN OpenVPN tls-crypt-v2") !== false, 'tls-crypt-v2 inline in custom options');

// ca_reused_when_same_pem / ca_new_when_different
$pem = $p['ca'];
$r = vcm_ca_find_or_build($pem, '[VCM:t1] CA Example');
check($r['new'] !== null && $r['new']['refid'] === $r['refid'] && $r['new']['crt'] === base64_encode(vcm_pem_normalize($pem)) && $r['new']['prv'] === '', 'new ca built');
config_set_path('ca', array(array('refid' => 'caX', 'descr' => 'user CA', 'crt' => base64_encode(str_replace("\n", "\r\n", $pem) . "\n\n"))));
$r = vcm_ca_find_or_build($pem, 'x');
check($r['refid'] === 'caX' && $r['new'] === null, 'existing ca reused despite line ends');
$r = vcm_ca_find_or_build("-----BEGIN CERTIFICATE-----\nOTHER\n-----END CERTIFICATE-----", "x");
check($r['refid'] !== 'caX' && $r['new'] !== null, 'different ca is new');
check(vcm_pem_normalize("junk\n-----BEGIN CERTIFICATE-----\r\nAB\r\n\r\nCD\n-----END CERTIFICATE-----\ntrail") === "-----BEGIN CERTIFICATE-----\nAB\nCD\n-----END CERTIFICATE-----", 'pem normalize');
// cert
$cr = vcm_cert_find_or_build("-----BEGIN CERTIFICATE-----\nCC\n-----END CERTIFICATE-----", "-----BEGIN PRIVATE KEY-----\nKK\n-----END PRIVATE KEY-----", 'caX', 'c');
check($cr['new']['caref'] === 'caX' && $cr['new']['type'] === 'user' && base64_decode($cr['new']['prv']) === "-----BEGIN PRIVATE KEY-----\nKK\n-----END PRIVATE KEY-----", 'new cert');
config_set_path('cert', array($cr['new']));
check(vcm_cert_find_or_build("-----BEGIN CERTIFICATE-----\nCC\n-----END CERTIFICATE-----", 'k', 'caX', 'c')['new'] === null, 'cert reused');
