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
	/* gateways of interfaces deleted earlier still name their key: a new
	   interface with that key would inherit them */
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (is_array($g) && ($g['interface'] ?? '') !== '') {
			$keys[] = (string)$g['interface'];
		}
	}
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

/* ---------- OpenVPN, CA, certificate ---------- */

/* PEM block only, "\n" line ends, no empty lines */
function vcm_pem_normalize($pem) {
	$pem = str_replace("\r", '', (string)$pem);
	if (preg_match('/-----BEGIN [^-]+-----.*?-----END [^-]+-----/s', $pem, $m)) {
		$pem = $m[0];
	}
	return implode("\n", array_values(array_filter(array_map('trim', explode("\n", $pem)), 'strlen')));
}

function vcm_refid() {
	return bin2hex(random_bytes(7));
}

/* Existing item in config list $path with the same certificate, else null */
function vcm_find_by_crt($path, $pem, $list = null) {
	$want = vcm_pem_normalize($pem);
	foreach ((array)($list ?? config_get_path($path, array())) as $o) {
		if (is_array($o) && ($o['crt'] ?? '') !== '' && vcm_pem_normalize(base64_decode($o['crt'])) === $want) {
			return $o;
		}
	}
	return null;
}

/* CA to use: an existing one with the same certificate, or a new one (in 'new') */
/* $list: CA list to search instead of the config (e.g. with CAs planned in this batch) */
function vcm_ca_find_or_build($pem, $descr, $list = null) {
	if (($o = vcm_find_by_crt('ca', $pem, $list)) !== null) {
		return array('refid' => $o['refid'], 'new' => null);
	}
	$id = vcm_refid();
	return array('refid' => $id, 'new' => array('refid' => $id, 'descr' => $descr,
		'crt' => base64_encode(vcm_pem_normalize($pem)), 'prv' => ''));
}

function vcm_cert_find_or_build($crt, $key, $caref, $descr, $list = null) {
	if (($o = vcm_find_by_crt('cert', $crt, $list)) !== null) {
		return array('refid' => $o['refid'], 'new' => null);
	}
	$id = vcm_refid();
	return array('refid' => $id, 'new' => array('refid' => $id, 'descr' => $descr, 'type' => 'user', 'caref' => $caref,
		'crt' => base64_encode(vcm_pem_normalize($crt)), 'prv' => base64_encode(vcm_pem_normalize($key))));
}

/* pfSense compression setting for a "compress"/"comp-lzo" value of the parser */
function vcm_ovpn_compression($c) {
	$c = trim((string)$c);
	if ($c === '') {
		return array('no', '');
	}
	/* keep the framing byte the server expects, compress nothing */
	if ($c === 'lzo no') {
		return array('asym', 'no');
	}
	if ($c === 'compress') {
		return array('asym', 'none');
	}
	if (strpos($c, 'lzo') === 0) {
		return array('asym', 'lzo');
	}
	return array('asym', in_array($c, array('stub', 'stub-v2', 'lz4', 'lz4-v2'), true) ? $c : 'none');
}

/*
 * OpenVPN client as pfSense stores it. Further remotes, tun-mtu, tls-crypt-v2
 * and unknown directives go to custom_options (separated by ";" like pfSense).
 */
function vcm_build_ovpn_client($parsed, $entry, $vpnid, $caref, $certref, $descr, $enabled) {
	$r0 = $parsed['remotes'][0];
	$proto = strtolower($r0['proto'] ?: $parsed['proto'] ?: 'udp');
	$custom = array();
	foreach (array_slice($parsed['remotes'], 1) as $r) {
		$custom[] = "remote {$r['host']} {$r['port']} " . strtolower($r['proto'] ?: $proto);
	}
	foreach ($parsed['custom'] as $line) {
		$custom[] = $line;
	}
	if (($parsed['tun_mtu'] ?? '') !== '') {
		$custom[] = 'tun-mtu ' . $parsed['tun_mtu'];
	}
	list($allow, $comp) = vcm_ovpn_compression($parsed['compress'] ?? '');
	$ciphers = $parsed['data_ciphers'] ?: (($parsed['cipher'] ?? '') !== '' ? array($parsed['cipher']) : array('AES-256-GCM', 'AES-128-GCM', 'CHACHA20-POLY1305'));
	$c = array(
		'vpnid' => (string)$vpnid,
		'protocol' => (strpos($proto, 'tcp') === 0) ? 'TCP4' : 'UDP4',
		'dev_mode' => 'tun',
		'interface' => 'wan',
		'ipaddr' => '',
		'local_port' => '',
		'server_addr' => $r0['host'],
		'server_port' => (string)$r0['port'],
		'description' => $descr,
		'mode' => 'p2p_tls',
		'topology' => 'subnet',
		'caref' => $caref,
		'certref' => $certref,
		'crlref' => '',
		'digest' => ($parsed['auth'] ?? '') !== '' ? strtoupper($parsed['auth']) : 'SHA1',
		'data_ciphers' => implode(',', $ciphers),
		'data_ciphers_fallback' => ($parsed['cipher'] ?? '') !== '' ? $parsed['cipher'] : 'AES-256-CBC',
		'allow_compression' => $allow,
		'compression' => $comp,
		'create_gw' => 'v4only',
		'route_no_pull' => 'yes',
		'route_no_exec' => 'yes',
		'exit_notify' => ($proto === 'udp') ? '1' : 'none',
		'verbosity_level' => '1',
	);
	$tls = $parsed['tls'];
	if ($tls['mode'] === 'auth' || $tls['mode'] === 'crypt') {
		$c['tls'] = base64_encode($tls['key']);
		$c['tls_type'] = $tls['mode'];
		/* tls-auth without direction uses the key in both directions (pfSense: 2) */
		$c['tlsauth_keydir'] = ($tls['direction'] !== '') ? (string)$tls['direction'] : (($tls['mode'] === 'auth') ? '2' : 'default');
	} elseif ($tls['mode'] === 'crypt-v2') {
		$custom[] = '<tls-crypt-v2>';
		foreach (explode("\n", vcm_pem_normalize($tls['key'])) as $l) {
			$custom[] = $l;
		}
		$custom[] = '</tls-crypt-v2>';
	}
	if (($parsed['remote_cert_tls'] ?? '') !== '') {
		$c['remote_cert_tls'] = 'yes';
	}
	if (!empty($parsed['auth_user_pass'])) {
		$c['auth_user'] = (string)($entry['ovpn_user'] ?? '');
		$c['auth_pass'] = (string)($entry['ovpn_pass'] ?? '');
	}
	/* pfSense splits custom_options at ";": no line may carry one (or a line break) */
	$custom = array_values(array_filter($custom, function ($l) {
		return strpbrk((string)$l, ";\r\n") === false;
	}));
	$c['custom_options'] = implode(';', $custom);
	if (!$enabled) {
		$c['disable'] = true;
	}
	return $c;
}

/* ---------- interface and gateway ---------- */

/* Assigned interface: WireGuard with static /32 and upstream gateway, OpenVPN without address */
function vcm_build_interface($type, $realif, $descr, $address, $gw_name, $enabled) {
	$i = array('descr' => $descr, 'if' => $realif);
	if ($enabled) {
		$i['enable'] = '';
	}
	if ($type === 'wg') {
		list($ip, $bits) = array_pad(explode('/', (string)$address, 2), 2, '32');
		$i['ipaddr'] = $ip;
		$i['subnet'] = $bits;
		$i['gateway'] = $gw_name;
	}
	return $i;
}

/* Gateway: WireGuard uses the own tunnel address (Netgate recipe), OpenVPN is dynamic */
function vcm_build_gateway($type, $if_key, $name, $wg_ip, $monitor, $descr, $enabled) {
	$g = array(
		'interface' => $if_key,
		'gateway' => ($type === 'wg') ? $wg_ip : 'dynamic',
		'name' => $name,
		'weight' => '1',
		'ipprotocol' => 'inet',
		'descr' => $descr,
	);
	if ($monitor !== '') {
		$g['monitor'] = $monitor;
	} else {
		$g['monitor_disable'] = '';
	}
	if (!$enabled) {
		$g['disabled'] = '';
	}
	return $g;
}

/* Errors of a monitor IP for a gateway with address $gw_ip */
function vcm_gateway_errors($gw_ip, $monitor) {
	if ($monitor === '') {
		return array();
	}
	if (!filter_var($monitor, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
		return array(vcm_t('Monitor IP %s is not a valid IPv4 address.', $monitor));
	}
	if ($monitor === $gw_ip) {
		return array(vcm_t('The monitor IP must differ from the tunnel address %s.', $gw_ip));
	}
	return array();
}

/* Words pf and pfSense reserve; interface keys are reserved too */
function vcm_pf_reserved() {
	return array('all', 'any', 'block', 'pass', 'match', 'from', 'to', 'in', 'out', 'on', 'proto', 'port', 'self',
		'inet', 'inet6', 'scrub', 'table', 'nat', 'rdr', 'binat', 'antispoof', 'anchor', 'set', 'queue', 'altq',
		'label', 'tag', 'tagged', 'keep', 'state', 'flags', 'quick', 'log', 'route', 'reply', 'dup', 'user', 'group',
		'icmp', 'tcp', 'udp', 'ipsec', 'enc0', 'l2tp', 'pppoe', 'openvpn', 'wireguard', 'lo0', 'pflog0');
}

/* Errors of a gateway (gw) or interface (if, if_ovpn) name */
function vcm_name_errors($name, $kind) {
	$e = array();
	$max = ($kind === 'if_ovpn') ? 25 : VCM_NAME_MAX;
	if ($name === '') {
		return array(vcm_t('The name must not be empty.'));
	}
	if (!preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $name)) {
		$e[] = vcm_t('%s: only letters, digits and underscore, not starting with a digit.', $name);
	}
	if (strlen($name) > $max) {
		$e[] = vcm_t('%1$s is longer than %2$d characters.', $name, $max);
	}
	$reserved = array_merge(vcm_pf_reserved(), array_keys((array)config_get_path('interfaces', array())));
	if (in_array(strtolower($name), array_map('strtolower', $reserved), true)) {
		$e[] = vcm_t('%s is a reserved name.', $name);
	}
	return $e;
}

/*
 * If "Default gateway IPv4" is automatic (empty), the gateway pfSense uses
 * now: array('current' => name); else null.
 */
function vcm_default_gw_proposal() {
	if ((string)config_get_path('gateways/defaultgw4', '') !== '') {
		return null;
	}
	$gws = vcm_call('return_gateways_array');
	foreach ((array)$gws as $name => $g) {
		if (!empty($g['isdefaultgw']) && ($g['ipprotocol'] ?? 'inet') === 'inet') {
			return array('current' => (string)($g['name'] ?? $name));
		}
	}
	return null;
}
