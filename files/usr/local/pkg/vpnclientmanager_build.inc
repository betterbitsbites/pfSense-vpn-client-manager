<?php
/*
 * vpnclientmanager_build.inc
 *
 * VPN Client Manager: builds the pfSense configuration arrays of a tunnel
 * (target state): WireGuard tunnel and peer, OpenVPN client, CA and
 * certificate, interface, gateway. Pure functions, nothing is written here.
 * Licensed under the Apache License, Version 2.0
 */

/* ---------- free numbers ---------- */

/* First "<prefix><n>" (n >= $start) that is not in $taken */
function vcm_next_free($taken, $prefix, $start) {
	$set = array_flip(array_map('strtolower', $taken));
	for ($n = $start; ; $n++) {
		if (!isset($set[strtolower($prefix . $n)])) {
			return $prefix . $n;
		}
	}
}

/* Free names for $wg WireGuard tunnels, $ovpn OpenVPN vpnids and $ifs interface keys */
function vcm_alloc_names($wg, $ovpn, $ifs) {
	$out = array('wg' => array(), 'vpnid' => array(), 'if' => array());
	$taken = array();
	foreach ((array)config_get_path('installedpackages/wireguard/tunnels/item', array()) as $t) {
		if (is_array($t) && ($t['name'] ?? '') !== '') {
			$taken[] = $t['name'];
		}
	}
	for ($i = 0; $i < $wg; $i++) {
		$taken[] = $out['wg'][] = vcm_next_free($taken, 'tun_wg', 0);
	}
	$ids = array();
	foreach (array('openvpn/openvpn-client', 'openvpn/openvpn-server') as $p) {
		foreach ((array)config_get_path($p, array()) as $c) {
			if (is_array($c) && ($c['vpnid'] ?? '') !== '') {
				$ids[] = 'v' . $c['vpnid'];
			}
		}
	}
	for ($i = 0; $i < $ovpn; $i++) {
		$ids[] = $v = vcm_next_free($ids, 'v', 1);
		$out['vpnid'][] = substr($v, 1);
	}
	$keys = array_keys((array)config_get_path('interfaces', array()));
	for ($i = 0; $i < $ifs; $i++) {
		$keys[] = $out['if'][] = vcm_next_free($keys, 'opt', 1);
	}
	return $out;
}

/* ---------- WireGuard ---------- */

function vcm_wg_listenports() {
	$ports = array();
	foreach ((array)config_get_path('installedpackages/wireguard/tunnels/item', array()) as $t) {
		if (is_array($t) && ctype_digit((string)($t['listenport'] ?? ''))) {
			$ports[] = (int)$t['listenport'];
		}
	}
	return $ports;
}

function vcm_next_wg_port($used) {
	for ($p = 51820; in_array($p, $used, true); $p++) {
	}
	return $p;
}

/* Public key of a WireGuard private key ('' if it cannot be computed here) */
function vcm_wg_pubkey($priv) {
	$raw = base64_decode((string)$priv, true);
	if ($raw !== false && strlen($raw) === 32 && function_exists('sodium_crypto_scalarmult_base')) {
		return base64_encode(sodium_crypto_scalarmult_base($raw));
	}
	if (function_exists('wg_gen_publickey')) {
		$k = wg_gen_publickey($priv);
		return (string)($k['pubkey'] ?? '');
	}
	return '';
}

/* Tunnel as the WireGuard package stores it; the address goes on the assigned interface */
function vcm_build_wg_tunnel($parsed, $wg_name, $descr, $enabled, $listenport) {
	return array(
		'name' => $wg_name,
		'enabled' => $enabled ? 'yes' : 'no',
		'descr' => $descr,
		'listenport' => (string)$listenport,
		'privatekey' => $parsed['private_key'],
		'publickey' => vcm_wg_pubkey($parsed['private_key']),
		'mtu' => ($parsed['mtu'] ?? '') !== '' ? (string)$parsed['mtu'] : '1420',
		'addresses' => array('row' => array()),
	);
}

function vcm_build_wg_peer($parsed, $wg_name, $descr) {
	$p = $parsed['peer'];
	$rows = array();
	foreach (preg_split('/\s*,\s*/', trim((string)$p['allowed_ips']), -1, PREG_SPLIT_NO_EMPTY) as $net) {
		list($addr, $mask) = array_pad(explode('/', $net, 2), 2, '');
		if ($mask === '') {
			$mask = (strpos($addr, ':') !== false) ? '128' : '32';
		}
		$rows[] = array('address' => $addr, 'mask' => $mask, 'descr' => '');
	}
	return array(
		'enabled' => 'yes',
		'tun' => $wg_name,
		'descr' => $descr,
		'endpoint' => $p['endpoint_host'],
		'port' => (string)$p['endpoint_port'],
		'persistentkeepalive' => (string)($p['keepalive'] ?? ''),
		'publickey' => $p['public_key'],
		'presharedkey' => (string)($p['preshared_key'] ?? ''),
		'allowedips' => array('row' => $rows),
	);
}
