<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$p = vcm_parse_wg(file_get_contents("$F/de-fra.conf"));

// wg_tunnel_fields
$t = vcm_build_wg_tunnel($p, 'tun_wg1', '[VCM:t1] de_fra', true, 51821);
check($t['name'] === 'tun_wg1' && $t['enabled'] === 'yes' && $t['descr'] === '[VCM:t1] de_fra' && $t['listenport'] === '51821', 'tunnel base fields');
check($t['privatekey'] === $p['private_key'] && $t['mtu'] === '1420' && $t['addresses'] === array('row' => array()), 'key, default mtu, no address on tunnel');
check(array_key_exists('publickey', $t), 'publickey field');
$p2 = $p; $p2['mtu'] = '1380';
check(vcm_build_wg_tunnel($p2, 'tun_wg1', 'x', false, 51820)['mtu'] === '1380' && vcm_build_wg_tunnel($p2, 'tun_wg1', 'x', false, 51820)['enabled'] === 'no', 'mtu from file, disabled');

// wg_peer_allowedips_unchanged
$peer = vcm_build_wg_peer($p, 'tun_wg1', '[VCM:t1] de_fra');
check($peer['enabled'] === 'yes' && $peer['tun'] === 'tun_wg1' && $peer['endpoint'] === 'de-fra.example-vpn.test' && $peer['port'] === '51820', 'peer endpoint');
check($peer['publickey'] === $p['peer']['public_key'] && $peer['persistentkeepalive'] === '25' && $peer['presharedkey'] === '', 'peer keys, keepalive');
check($peer['allowedips']['row'] === array(
	array('address' => '0.0.0.0', 'mask' => '0', 'descr' => ''),
	array('address' => '::', 'mask' => '0', 'descr' => '')), 'allowed ips incl. IPv6 unchanged');

// alloc_skips_existing
config_set_path('installedpackages/wireguard/tunnels/item', array(array('name' => 'tun_wg0', 'listenport' => '51820')));
config_set_path('openvpn/openvpn-client', array(array('vpnid' => '1')));
config_set_path('openvpn/openvpn-server', array(array('vpnid' => '2')));
config_set_path('interfaces/opt3', array('if' => 'em3'));
$a = vcm_alloc_names(1, 1, 2);
check($a['wg'] === array('tun_wg1') && $a['vpnid'] === array('3') && $a['if'] === array('opt4', 'opt5'), 'alloc skips existing (got ' . json_encode($a) . ')');
// alloc_many
$a = vcm_alloc_names(3, 0, 0);
check($a['wg'] === array('tun_wg1', 'tun_wg2', 'tun_wg3') && $a['vpnid'] === array() && $a['if'] === array(), 'alloc many');
check(vcm_next_free(array('opt1', 'opt2', 'opt4'), 'opt', 1) === 'opt3', 'next free fills gap');
// listenport_unique
check(vcm_wg_listenports() === array(51820) && vcm_next_wg_port(array(51820, 51821)) === 51822 && vcm_next_wg_port(array()) === 51820, 'listen ports');
