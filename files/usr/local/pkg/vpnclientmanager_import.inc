<?php
/*
 * vpnclientmanager_import.inc
 *
 * Import of VPN provider files: normalising, type detection, parsers for
 * WireGuard and OpenVPN, location detection, derived names and the import
 * batch (stored outside config.xml because it holds private keys).
 * Licensed under the Apache License, Version 2.0
 */

/* ---------- text and type ---------- */

/* UTF-8 text with LF line ends, or null for binary data */
function vcm_normalize_text($raw) {
	$raw = (string)$raw;
	if (strncmp($raw, "\xFF\xFE", 2) === 0) {
		$raw = vcm_utf16_to_utf8(substr($raw, 2), false);
	} elseif (strncmp($raw, "\xFE\xFF", 2) === 0) {
		$raw = vcm_utf16_to_utf8(substr($raw, 2), true);
	} elseif (strncmp($raw, "\xEF\xBB\xBF", 3) === 0) {
		$raw = substr($raw, 3);
	}
	if ($raw === false || strpos($raw, "\0") !== false || !preg_match('//u', $raw)) {
		return null;
	}
	return str_replace(array("\r\n", "\r"), "\n", $raw);
}

/* UTF-16 to UTF-8 without extensions; false on broken surrogates or odd length */
function vcm_utf16_to_utf8($s, $big_endian) {
	if (strlen($s) % 2) {
		return false;
	}
	$units = array_values(unpack($big_endian ? 'n*' : 'v*', $s) ?: array());
	$out = '';
	for ($i = 0, $n = count($units); $i < $n; $i++) {
		$c = $units[$i];
		if ($c >= 0xD800 && $c <= 0xDBFF) {
			$lo = $units[++$i] ?? 0;
			if ($lo < 0xDC00 || $lo > 0xDFFF) {
				return false;
			}
			$c = 0x10000 + (($c - 0xD800) << 10) + ($lo - 0xDC00);
		} elseif ($c >= 0xDC00 && $c <= 0xDFFF) {
			return false;
		}
		$out .= vcm_utf8_chr($c);
	}
	return $out;
}

function vcm_utf8_chr($c) {
	if ($c < 0x80) {
		return chr($c);
	}
	if ($c < 0x800) {
		return chr(0xC0 | ($c >> 6)) . chr(0x80 | ($c & 0x3F));
	}
	if ($c < 0x10000) {
		return chr(0xE0 | ($c >> 12)) . chr(0x80 | (($c >> 6) & 0x3F)) . chr(0x80 | ($c & 0x3F));
	}
	return chr(0xF0 | ($c >> 18)) . chr(0x80 | (($c >> 12) & 0x3F)) . chr(0x80 | (($c >> 6) & 0x3F)) . chr(0x80 | ($c & 0x3F));
}

/* 'wg', 'ovpn' or null */
function vcm_detect_type($text) {
	if (preg_match('/^\s*\[Interface\]/mi', $text) && preg_match('/^\s*PrivateKey\s*=/mi', $text)
	    && preg_match('/^\s*\[Peer\]/mi', $text) && preg_match('/^\s*Endpoint\s*=/mi', $text)) {
		return 'wg';
	}
	$client = preg_match('/^\s*client\s*$/mi', $text)
		|| (preg_match('/^\s*tls-client\b/mi', $text) && preg_match('/^\s*pull\s*$/mi', $text));
	if ($client && preg_match('/^\s*remote\s+\S+/mi', $text)) {
		return 'ovpn';
	}
	return null;
}

/* ---------- WireGuard ---------- */

function vcm_wg_key_valid($k) {
	$d = base64_decode((string)$k, true);
	return $d !== false && strlen($d) === 32;
}

/* First 8 characters of the public key that belongs to a private key ('' if not computable) */
function vcm_wg_fingerprint($privkey) {
	$d = base64_decode((string)$privkey, true);
	if ($d === false || strlen($d) !== 32 || !function_exists('sodium_crypto_scalarmult_base')) {
		return '';
	}
	return substr(base64_encode(sodium_crypto_scalarmult_base($d)), 0, 8);
}

/* Splits "host:port" or "[v6]:port"; port '' if missing */
/* IPv4 address or DNS host name (nothing that could carry further OpenVPN/config tokens) */
function vcm_host_valid($h) {
	$h = (string)$h;
	return filter_var($h, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false ||
		preg_match('/^(?=.{1,253}$)[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?(?:\.[A-Za-z0-9](?:[A-Za-z0-9-]{0,61}[A-Za-z0-9])?)*$/', $h) === 1;
}

/* Port number 1..65535 */
function vcm_port_valid($p) {
	return ctype_digit((string)$p) && (int)$p >= 1 && (int)$p <= 65535;
}

function vcm_split_endpoint($ep) {
	$ep = trim((string)$ep);
	if (preg_match('/^\[([^\]]+)\](?::(\d+))?$/', $ep, $m)) {
		return array($m[1], $m[2] ?? '');
	}
	if (substr_count($ep, ':') > 1) {
		return array($ep, '');
	}
	$p = strrpos($ep, ':');
	return ($p === false) ? array($ep, '') : array(substr($ep, 0, $p), substr($ep, $p + 1));
}

function vcm_parse_wg($text) {
	$r = array('ok' => false, 'errors' => array(), 'warnings' => array(),
		'private_key' => '', 'public_key_fp' => '', 'address' => '', 'address_v6_dropped' => array(),
		'dns' => array(), 'mtu' => '',
		'peer' => array('public_key' => '', 'preshared_key' => '', 'endpoint_host' => '',
			'endpoint_port' => '', 'allowed_ips' => '', 'keepalive' => ''));
	$sections = array();
	$cur = null;
	foreach (explode("\n", (string)$text) as $line) {
		$line = trim(preg_replace('/\s[#;].*$/', '', $line));
		if ($line === '' || $line[0] === '#' || $line[0] === ';') {
			continue;
		}
		if (preg_match('/^\[(\w+)\]$/', $line, $m)) {
			$sections[] = array('name' => strtolower($m[1]), 'v' => array());
			$cur = count($sections) - 1;
			continue;
		}
		if ($cur === null || !preg_match('/^([A-Za-z]+)\s*=\s*(.*)$/', $line, $m)) {
			continue;
		}
		$k = strtolower($m[1]);
		$sections[$cur]['v'][$k][] = trim($m[2]);
	}
	$if = null;
	$peers = array();
	foreach ($sections as $s) {
		if ($s['name'] === 'interface' && $if === null) {
			$if = $s['v'];
		} elseif ($s['name'] === 'peer') {
			$peers[] = $s['v'];
		}
	}
	if ($if === null || !$peers) {
		$r['errors'][] = vcm_t('Not a WireGuard configuration with [Interface] and [Peer].');
		return $r;
	}
	if (count($peers) > 1) {
		$r['errors'][] = vcm_t('Only one peer per file is supported.');
	}
	$peer = $peers[0];
	$one = function ($a, $k) {
		return isset($a[$k]) ? (string)end($a[$k]) : '';
	};
	$list = function ($a, $k) {
		$out = array();
		foreach ($a[$k] ?? array() as $v) {
			foreach (explode(',', $v) as $x) {
				if (trim($x) !== '') {
					$out[] = trim($x);
				}
			}
		}
		return $out;
	};

	$r['private_key'] = $one($if, 'privatekey');
	if (!vcm_wg_key_valid($r['private_key'])) {
		$r['errors'][] = vcm_t('PrivateKey is missing or not a valid WireGuard key.');
	} else {
		$r['public_key_fp'] = vcm_wg_fingerprint($r['private_key']);
	}
	foreach ($list($if, 'address') as $a) {
		if (strpos($a, ':') !== false) {
			$r['address_v6_dropped'][] = $a;
			$r['warnings'][] = vcm_t('IPv6 address %s is ignored (IPv4 only in this version).', $a);
		} elseif ($r['address'] === '' && preg_match('#^(\d{1,3}(?:\.\d{1,3}){3})(?:/(\d{1,2}))?$#', $a, $m)
		    && filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			$bits = (int)($m[2] ?? 32);
			if ($bits < 16 || $bits > 32) {
				$r['errors'][] = vcm_t('Tunnel address %s: the prefix length must be between /16 and /32.', $a);
			} elseif (!filter_var($m[1], FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_RES_RANGE) || (int)explode('.', $m[1])[0] >= 224) {
				$r['errors'][] = vcm_t('Tunnel address %s is not a usable unicast address.', $a);
			} else {
				$r['address'] = $m[1] . '/' . $bits;
			}
		}
	}
	if ($r['address'] === '') {
		$r['errors'][] = vcm_t('No IPv4 tunnel address (Address) found.');
	}
	$r['dns'] = $list($if, 'dns');
	$r['mtu'] = $one($if, 'mtu');
	if ($r['mtu'] !== '' && (!ctype_digit($r['mtu']) || (int)$r['mtu'] < 576 || (int)$r['mtu'] > 9000)) {
		$r['errors'][] = vcm_t('MTU must be a number between 576 and 9000.');
	}

	$r['peer']['public_key'] = $one($peer, 'publickey');
	if (!vcm_wg_key_valid($r['peer']['public_key'])) {
		$r['errors'][] = vcm_t('Peer PublicKey is missing or not a valid WireGuard key.');
	}
	$r['peer']['preshared_key'] = $one($peer, 'presharedkey');
	if ($r['peer']['preshared_key'] !== '' && !vcm_wg_key_valid($r['peer']['preshared_key'])) {
		$r['errors'][] = vcm_t('PresharedKey is not a valid WireGuard key.');
	}
	list($host, $port) = vcm_split_endpoint($one($peer, 'endpoint'));
	if ($host === '') {
		$r['errors'][] = vcm_t('Peer Endpoint is missing.');
	} elseif (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
		$r['errors'][] = vcm_t('Endpoint %s is an IPv6 address (IPv4 only in this version).', $host);
	} elseif (!vcm_host_valid($host)) {
		$r['errors'][] = vcm_t('Endpoint %s is not an IPv4 address or host name.', $host);
	}
	if ($port !== '' && (!ctype_digit($port) || (int)$port < 1 || (int)$port > 65535)) {
		$r['errors'][] = vcm_t('Endpoint port is invalid.');
	}
	$r['peer']['endpoint_host'] = $host;
	$r['peer']['endpoint_port'] = ($port === '') ? '51820' : $port;
	$r['peer']['allowed_ips'] = implode(', ', $list($peer, 'allowedips'));
	if ($r['peer']['allowed_ips'] === '') {
		$r['peer']['allowed_ips'] = '0.0.0.0/0';
	}
	foreach (preg_split('/\s*,\s*/', $r['peer']['allowed_ips']) as $n) {
		$np = explode('/', $n);
		$max = (strpos($np[0], ':') !== false) ? 128 : 32;
		if (count($np) > 2 || !filter_var($np[0], FILTER_VALIDATE_IP) || (isset($np[1]) && (!ctype_digit($np[1]) || (int)$np[1] > $max))) {
			$r['errors'][] = vcm_t('AllowedIPs entry %s is not a network.', $n);
		}
	}
	$r['peer']['keepalive'] = $one($peer, 'persistentkeepalive');
	if ($r['peer']['keepalive'] !== '' && (!ctype_digit($r['peer']['keepalive']) || (int)$r['peer']['keepalive'] > 65535)) {
		$r['errors'][] = vcm_t('PersistentKeepalive must be a number of seconds.');
	}
	$r['ok'] = !$r['errors'];
	return $r;
}

/* ---------- OpenVPN ---------- */

/* $text holds exactly one "-----BEGIN $label-----" … "-----END $label-----" block of base64 lines and nothing else */
function vcm_ovpn_key_block_valid($text, $label) {
	$lines = array_values(array_filter(array_map('trim', explode("\n", str_replace("\r", '', (string)$text))), 'strlen'));
	if (count($lines) < 3 || $lines[0] !== "-----BEGIN {$label}-----" || end($lines) !== "-----END {$label}-----") {
		return false;
	}
	foreach (array_slice($lines, 1, -1) as $l) {
		if (!preg_match('#^[A-Za-z0-9+/=]+$#', $l)) {
			return false;
		}
	}
	return true;
}

/* Normalises proto values (udp4, tcp-client, ...) to udp/tcp; '' if unknown */
function vcm_ovpn_proto($p) {
	$p = strtolower((string)$p);
	if (preg_match('/^udp[46]?$/', $p)) {
		return 'udp';
	}
	if (preg_match('/^tcp[46]?(-client)?$/', $p)) {
		return 'tcp';
	}
	return '';
}

/*
 * Parses an OpenVPN client configuration. $aux = array(file name => content)
 * of helper files uploaded in the same batch (for "ca ca.crt" etc.).
 */
function vcm_parse_ovpn($text, $aux = array()) {
	$r = array('ok' => false, 'errors' => array(), 'warnings' => array(),
		'remotes' => array(), 'proto' => 'udp', 'dev_type' => 'tun',
		'ca' => '', 'cert' => '', 'key' => '',
		'tls' => array('mode' => '', 'key' => '', 'direction' => ''),
		'auth_user_pass' => false, 'cipher' => '', 'data_ciphers' => array(), 'auth' => '',
		'compress' => '', 'tun_mtu' => '', 'remote_cert_tls' => '', 'custom' => array());
	/* fields of the GUI (taken over) / implicit in a pfSense client (dropped) /
	   useless or harmful on pfSense (dropped with a warning) */
	$silent = array('client', 'pull', 'tls-client', 'nobind', 'persist-key', 'persist-tun', 'resolv-retry');
	$ignored = array('verb', 'mute', 'script-security', 'up', 'down', 'block-outside-dns', 'route-method',
		'route-delay', 'setenv', 'redirect-gateway', 'dhcp-option', 'register-dns', 'route', 'route-ipv6');
	/* only these further directives go to the custom options: they cannot run
	   programs or touch files (pfSense runs OpenVPN with script-security 3) */
	$safe = array('mssfix', 'fragment', 'reneg-sec', 'reneg-bytes', 'reneg-pkts', 'ping', 'ping-restart', 'ping-exit',
		'ping-timer-rem', 'keepalive', 'remote-random', 'remote-random-hostname', 'verify-x509-name', 'tls-cipher',
		'tls-ciphersuites', 'tls-version-min', 'tls-version-max', 'tls-groups', 'ecdh-curve', 'auth-nocache',
		'auth-retry', 'connect-retry', 'connect-retry-max', 'connect-timeout', 'server-poll-timeout', 'hand-window',
		'tran-window', 'explicit-exit-notify', 'sndbuf', 'rcvbuf', 'txqueuelen', 'mute-replay-warnings',
		'replay-window', 'remote-cert-ku', 'remote-cert-eku', 'ns-cert-type', 'float', 'persist-remote-ip');
	$ign = $drop = array();
	$scramble = false;
	$blocks = array();
	$lines = array();
	$in = null;
	$buf = '';
	foreach (explode("\n", (string)$text) as $line) {
		$t = trim($line);
		if ($in !== null) {
			if (strtolower($t) === "</{$in}>") {
				$blocks[$in] = trim($buf) . "\n";
				$in = null;
			} elseif ($t !== '' && $t[0] === '<') {
				/* OpenVPN ends a block at any line starting with its close tag: never pass such lines on */
				$r['errors'][] = vcm_t('Inline block <%s> is malformed.', $in);
				$in = null;
			} else {
				$buf .= $t . "\n";
			}
			continue;
		}
		if ($t === '' || $t[0] === '#' || $t[0] === ';') {
			continue;
		}
		if (preg_match('/^<([a-z0-9-]+)>$/i', $t, $m)) {
			$in = strtolower($m[1]);
			$buf = '';
			continue;
		}
		$lines[] = $t;
	}
	$port = '1194';
	$remotes = array();
	foreach ($lines as $t) {
		$a = preg_split('/\s+/', $t);
		$d = strtolower($a[0]);
		$arg = $a[1] ?? '';
		switch ($d) {
		case 'dev':
			$r['dev_type'] = (stripos($arg, 'tap') === 0) ? 'tap' : 'tun';
			break;
		case 'proto':
			$r['proto'] = vcm_ovpn_proto($arg) ?: 'udp';
			break;
		case 'port':
			$port = $arg;
			break;
		case 'remote':
			$remotes[] = $a;
			break;
		case 'ca':
		case 'cert':
		case 'key':
		case 'tls-auth':
		case 'tls-crypt':
		case 'tls-crypt-v2':
			if ($arg !== '' && strtolower($arg) !== '[inline]') {
				if (!array_key_exists(basename($arg), $aux)) {
					$r['errors'][] = vcm_t('File %s referenced by %s was not uploaded.', basename($arg), $d);
				} else {
					$blocks[$d] = trim((string)$aux[basename($arg)]) . "\n";
				}
			}
			if ($d === 'tls-auth' && isset($a[2])) {
				$r['tls']['direction'] = $a[2];
			}
			break;
		case 'key-direction':
			$r['tls']['direction'] = $arg;
			break;
		case 'auth-user-pass':
			$r['auth_user_pass'] = true;
			if ($arg !== '') {
				$r['warnings'][] = vcm_t('The credentials file of auth-user-pass is not used; the user name and password of the entry are used instead.');
			}
			break;
		case 'cipher':
			$r['cipher'] = $arg;
			break;
		case 'data-ciphers':
		case 'ncp-ciphers':
			$r['data_ciphers'] = array_values(array_filter(explode(':', $arg)));
			break;
		case 'auth':
			$r['auth'] = $arg;
			break;
		case 'comp-lzo':
			$r['compress'] = 'lzo' . ($arg !== '' ? " $arg" : '');
			break;
		case 'compress':
			$r['compress'] = ($arg === '') ? 'compress' : $arg;
			break;
		case 'tun-mtu':
			$r['tun_mtu'] = $arg;
			break;
		case 'remote-cert-tls':
			$r['remote_cert_tls'] = $arg;
			break;
		case 'data-ciphers-fallback':
			if ($r['cipher'] === '') {
				$r['cipher'] = $arg;
			}
			break;
		case 'scramble':
			/* XOR obfuscation (e.g. Privado "Scramble"): needs a patched OpenVPN */
			$scramble = true;
			break;
		default:
			if (in_array($d, $silent, true)) {
				break;
			}
			if (in_array($d, $ignored, true)) {
				$ign[$d] = true;
				break;
			}
			if (!in_array($d, $safe, true) || strpbrk($t, ';`$|<>') !== false) {
				$drop[$d] = true;
				break;
			}
			$r['custom'][] = $t;
		}
	}
	if ($scramble) {
		$r['errors'][] = vcm_t('This file uses Scramble (XOR obfuscation of OpenVPN). The OpenVPN of pfSense does not support it, the tunnel would never connect. Download the configuration without Scramble (usually also another port, e.g. 1194).');
	}
	/* one note per kind, each directive named once */
	if ($ign) {
		$w = vcm_t('Ignored on pfSense: %s.', implode(', ', array_keys($ign)));
		if (array_intersect(array_keys($ign), array('redirect-gateway', 'route', 'route-ipv6'))) {
			$w .= ' ' . vcm_t('Routing through the tunnel is set by your policy rules.');
		}
		$r['warnings'][] = $w;
	}
	if ($drop) {
		$r['warnings'][] = vcm_t('Not taken over (only known safe options are passed to OpenVPN): %s.', implode(', ', array_keys($drop)));
	}
	if ($r['dev_type'] === 'tap') {
		$r['errors'][] = vcm_t('TAP devices (dev tap) are not supported.');
	}
	foreach ($remotes as $a) {
		$host = $a[1] ?? '';
		$rp = (isset($a[2]) && ctype_digit($a[2])) ? $a[2] : $port;
		if (!vcm_port_valid($rp)) {
			$r['errors'][] = vcm_t('Port %s is not a valid port number.', $rp);
			continue;
		}
		$proto = isset($a[3]) ? (vcm_ovpn_proto($a[3]) ?: $r['proto']) : $r['proto'];
		if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
			$r['warnings'][] = vcm_t('Remote %s is an IPv6 address and is skipped (IPv4 only in this version).', $host);
			continue;
		}
		if (!vcm_host_valid($host)) {
			$r['errors'][] = vcm_t('Remote %s is not an IPv4 address or host name.', $host);
			continue;
		}
		$r['remotes'][] = array('host' => $host, 'port' => $rp, 'proto' => $proto);
	}
	if (!$r['remotes']) {
		$r['errors'][] = $remotes ? vcm_t('No usable IPv4 remote left.') : vcm_t('No remote server (remote) found.');
	}
	foreach (array('ca' => 'ca', 'cert' => 'cert', 'key' => 'key') as $b => $f) {
		if (isset($blocks[$b])) {
			$r[$f] = $blocks[$b];
		}
	}
	foreach (array('tls-auth' => 'auth', 'tls-crypt' => 'crypt', 'tls-crypt-v2' => 'crypt-v2') as $b => $mode) {
		if (isset($blocks[$b])) {
			$r['tls']['mode'] = $mode;
			$r['tls']['key'] = $blocks[$b];
		}
	}
	/* values that end up in OpenVPN's configuration: plain tokens only */
	foreach (array_merge(array($r['cipher'], $r['auth']), $r['data_ciphers']) as $v) {
		if ($v !== '' && !preg_match('/^[A-Za-z0-9_.-]{1,64}$/', $v)) {
			$r['errors'][] = vcm_t('Cipher or digest %s is not valid.', $v);
		}
	}
	if ($r['tun_mtu'] !== '' && (!ctype_digit($r['tun_mtu']) || (int)$r['tun_mtu'] < 576 || (int)$r['tun_mtu'] > 65535)) {
		$r['errors'][] = vcm_t('tun-mtu must be a number between 576 and 65535.');
	}
	if (!in_array($r['tls']['direction'], array('', '0', '1'), true)) {
		$r['errors'][] = vcm_t('Key direction must be 0 or 1.');
	}
	if ($r['tls']['mode'] === 'crypt-v2' && !vcm_ovpn_key_block_valid($r['tls']['key'], 'OpenVPN tls-crypt-v2 client key')) {
		$r['errors'][] = vcm_t('The tls-crypt-v2 key is not a single valid key block.');
	}
	if (strpos($r['ca'], '-----BEGIN CERTIFICATE-----') === false) {
		$r['errors'][] = vcm_t('No CA certificate found (inline <ca> or uploaded file).');
	}
	if (($r['cert'] === '') !== ($r['key'] === '')) {
		$r['errors'][] = vcm_t('Client certificate and key must be given together.');
	}
	$r['ok'] = !$r['errors'];
	return $r;
}

/* ---------- location from the file name ---------- */

/* Words in file names that are never a city */
function vcm_location_stopwords() {
	return array('udp', 'tcp', 'wireguard', 'openvpn', 'ovpn', 'conf', 'config', 'server', 'servers', 'free',
		'secure', 'core', 'vpn', 'p2p', 'stream', 'streaming', 'standard', 'double', 'multihop', 'onion',
		'obfs', 'obfuscated', 'dedicated', 'static', 'premium', 'basic', 'plus', 'tor', 'node', 'gateway',
		'client', 'router', 'linux', 'windows', 'android', 'mobile', 'ipv4', 'ipv6', 'port');
}

/* Metropolitan codes are preferred when a city name maps to several codes */
function vcm_location_metro_codes() {
	return array('LON', 'NYC', 'PAR', 'STO', 'TYO', 'MIL', 'WAS', 'CHI', 'ROM', 'MOW', 'YTO', 'YMQ', 'BUE',
		'RIO', 'SEL', 'BJS', 'OSA', 'JKT', 'BUH', 'DTT', 'SAO');
}

/* Lower-case city name => code */
function vcm_location_name_index() {
	$idx = array();
	$metro = array_flip(vcm_location_metro_codes());
	foreach (vcm_location_table() as $code => $city) {
		$k = strtolower($city);
		if (!isset($idx[$k]) || (isset($metro[$code]) && !isset($metro[$idx[$k]]))) {
			$idx[$k] = $code;
		}
	}
	return $idx;
}

/* Lower-case country name or code => ISO2 */
function vcm_country_index() {
	$idx = array('usa' => 'US', 'uk' => 'GB');
	foreach (vcm_country_names() as $iso => $name) {
		$iso = ($iso === 'UK') ? 'GB' : $iso;
		$idx[strtolower($iso)] = $iso;
		$idx[strtolower($name)] = $iso;
	}
	return $idx;
}

/* Matches 1-3 tokens from $i as a name in $index; returns array(value, tokens used) or null */
function vcm_tokens_match($tokens, $i, $index) {
	for ($n = 3; $n >= 1; $n--) {
		if ($i + $n > count($tokens)) {
			continue;
		}
		$k = implode(' ', array_slice($tokens, $i, $n));
		if (isset($index[$k])) {
			return array($index[$k], $n);
		}
	}
	return null;
}

/*
 * Location from a file name: array('country' => ISO2|'', 'city_code' => CODE|'',
 * 'city' => name|'', 'status' => 'full'|'country'|'none').
 * $pattern: optional regex of the provider; group 1 (or "country") = country,
 * group 2 (or "city") = city code or city name.
 */
function vcm_location_detect($filename, $pattern = '') {
	$base = strtolower(basename((string)$filename));
	$base = preg_replace('/(\.(conf|ovpn|wg|txt))+$/', '', $base);
	/* host names like de1012.nordvpn.com.udp: drop the domain and everything after it */
	$parts = explode('.', $base);
	foreach ($parts as $k => $part) {
		if ($k >= 2 && in_array($part, array('com', 'net', 'org', 'io', 'me', 'co', 'cc', 'to', 'vpn', 'app', 'network'), true)) {
			$base = implode('.', array_slice($parts, 0, $k - 1));
			break;
		}
	}
	$countries = vcm_country_index();
	$names = vcm_location_name_index();
	$table = vcm_location_table();
	$res = array('country' => '', 'city_code' => '', 'city' => '', 'status' => 'none');

	$city_of = function ($word) use ($table, $names) {
		$word = strtolower(trim(str_replace(array('-', '_', '.'), ' ', $word)));
		if ($word === '') {
			return null;
		}
		if (isset($table[strtoupper($word)])) {
			return array(strtoupper($word), $table[strtoupper($word)]);
		}
		if (isset($names[$word])) {
			return array($names[$word], $table[$names[$word]]);
		}
		return null;
	};

	if ($pattern !== '' && @preg_match($pattern, $base, $m)) {
		$c = strtolower($m['country'] ?? ($m[1] ?? ''));
		$t = $m['city'] ?? ($m[2] ?? '');
		$res['country'] = $countries[$c] ?? '';
		if (($hit = $city_of($t)) !== null) {
			list($res['city_code'], $res['city']) = $hit;
		} elseif (preg_match('/^[a-z]{4,}$/i', $t)) {
			$res['city_code'] = strtoupper(substr($t, 0, 3));
			$res['city'] = ucfirst(strtolower($t));
		}
		if ($res['country'] !== '' || $res['city_code'] !== '') {
			$res['status'] = ($res['city_code'] !== '') ? 'full' : 'country';
			return $res;
		}
	}

	$tokens = array();
	foreach (preg_split('/[-_.\s]+/', $base, -1, PREG_SPLIT_NO_EMPTY) as $t) {
		foreach (preg_split('/(?<=[a-z])(?=\d)|(?<=\d)(?=[a-z])/', $t, -1, PREG_SPLIT_NO_EMPTY) as $x) {
			$tokens[] = $x;
		}
	}
	/* country: first token (sequence) that is a country code or name */
	$cstart = -1;
	$cend = 0;
	for ($i = 0; $i < count($tokens); $i++) {
		if (ctype_digit($tokens[$i])) {
			continue;
		}
		$hit = vcm_tokens_match($tokens, $i, $countries);
		if ($hit !== null && (strlen($tokens[$i]) !== 3 || $tokens[$i] === 'usa' || $hit[1] > 1)) {
			$res['country'] = $hit[0];
			$cstart = $i;
			$cend = $i + $hit[1];
			break;
		}
	}
	/* city: after the country, else before it; code or known name */
	$ranges = ($cstart >= 0) ? array(array($cend, count($tokens)), array(0, $cstart)) : array(array(0, count($tokens)));
	foreach ($ranges as $rg) {
		for ($i = $rg[0]; $i < $rg[1] && $res['city_code'] === ''; $i++) {
			if (ctype_digit($tokens[$i])) {
				continue;
			}
			for ($n = min(3, $rg[1] - $i); $n >= 1; $n--) {
				$hit = $city_of(implode(' ', array_slice($tokens, $i, $n)));
				if ($hit !== null && !in_array($tokens[$i], vcm_location_stopwords(), true)) {
					list($res['city_code'], $res['city']) = $hit;
					break;
				}
			}
		}
		if ($res['city_code'] !== '') {
			break;
		}
	}
	/* unknown city name after the country: first word with 4+ letters */
	if ($res['city_code'] === '' && $cstart >= 0) {
		for ($i = $cend; $i < count($tokens); $i++) {
			if (preg_match('/^[a-z]{4,}$/', $tokens[$i]) && !in_array($tokens[$i], vcm_location_stopwords(), true)) {
				$res['city_code'] = strtoupper(substr($tokens[$i], 0, 3));
				$res['city'] = ucfirst($tokens[$i]);
				$res['status'] = 'guess';
				break;
			}
		}
	}
	if ($res['status'] === 'guess') {
		return $res;
	}
	if ($res['city_code'] !== '') {
		$res['status'] = 'full';
	} elseif ($res['country'] !== '') {
		$res['status'] = 'country';
	}
	return $res;
}

/* ---------- derived values: names, duplicates, VLANs, key validity ---------- */

/* Names already used on this pfSense: gateways and interface descriptions */
function vcm_taken_names() {
	$gw = array();
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (is_array($g) && ($g['name'] ?? '') !== '') {
			$gw[] = $g['name'];
		}
	}
	$if = array();
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		if (is_array($i)) {
			$if[] = ($i['descr'] ?? '') !== '' ? $i['descr'] : strtoupper($k);
		}
	}
	return array('gw' => $gw, 'if' => $if);
}

/*
 * Description, gateway and interface name of an import row (not yet unique).
 * $row: n (number in the batch, from 1), country, city_code; $file: type, name, parsed.
 */
function vcm_row_names($row, $file, $entry, $provider, $settings) {
	$wg = ($file['type'] === 'wg');
	$loc = ($row['city_code'] ?? '') !== '' ? $row['city_code'] : (($row['country'] ?? '') !== '' ? $row['country'] : 'XX');
	$vars = array('T' => $wg ? 'W' : 'O', 'LOC' => $loc, 'SHORT' => $provider['short'] ?? '');
	switch ($settings['naming_method']) {
	case 'endpoint':
		$host = $wg ? ($file['parsed']['peer']['endpoint_host'] ?? '') : ($file['parsed']['remotes'][0]['host'] ?? '');
		$descr = $host;
		break;
	case 'prefix':
		$descr = $settings['name_prefix'] . '_' . sprintf('%02d', (int)($row['n'] ?? 1));
		break;
	default:
		$descr = preg_replace('/(\.(conf|ovpn|wg|txt))+$/i', '', basename($file['name']));
	}
	if ($settings['type_suffix'] === 'on') {
		$descr .= $wg ? '_WG' : '_OVPN';
	}
	return array(
		'descr' => vcm_sanitize_name($descr, 60),
		'gw_name' => vcm_name_render($settings['gw_template'], $vars),
		'if_name' => vcm_name_render($settings['if_template'], $vars),
	);
}

/* Gateway name and interface description of an existing tunnel */
function vcm_tunnel_names($tid) {
	foreach (vcm_tunnels() as $t) {
		if (($t['id'] ?? '') === $tid) {
			$if = (string)($t['if_key'] ?? '');
			return array('gw' => (string)($t['gw_name'] ?? ''),
				'if' => ($if !== '') ? (string)config_get_path("interfaces/{$if}/descr", '') : '');
		}
	}
	return array('gw' => '', 'if' => '');
}

/*
 * Makes gw_name/if_name of the included rows unique against $taken
 * (array('gw' => [...], 'if' => [...])) and the rows before. Rows with
 * manual_names keep their names and get an error on a conflict instead.
 */
function vcm_rows_make_unique($rows, $taken) {
	$used = array('gw' => array(), 'if' => array());
	foreach (array('gw', 'if') as $k) {
		foreach ($taken[$k] ?? array() as $n) {
			$used[$k][strtolower($n)] = ($used[$k][strtolower($n)] ?? 0) + 1;
		}
	}
	/* a tunnel being updated gives its own names free */
	foreach ($rows as $r) {
		if (!empty($r['include']) && ($r['dup_action'] ?? '') === 'update' && ($r['dup_tunnel'] ?? '') !== '') {
			$own = vcm_tunnel_names($r['dup_tunnel']);
			foreach (array('gw', 'if') as $k) {
				$l = strtolower($own[$k]);
				if ($l !== '' && !empty($used[$k][$l])) {
					$used[$k][$l]--;
				}
			}
		}
	}
	foreach ($rows as $i => $r) {
		$rows[$i]['errors'] = array();
		if (empty($r['include']) || ($r['dup_action'] ?? '') === 'skip') {
			continue;
		}
		foreach (array('gw' => 'gw_name', 'if' => 'if_name') as $k => $f) {
			$name = (string)$r[$f];
			$taken_now = array_keys(array_filter($used[$k]));
			if (!empty($r['manual_names'])) {
				if (!empty($used[$k][strtolower($name)])) {
					$rows[$i]['errors'][] = ($k === 'gw')
						? vcm_t('Gateway name %s is already taken.', $name)
						: vcm_t('Interface name %s is already taken.', $name);
				}
			} else {
				$name = vcm_name_unique($name, $taken_now);
				$rows[$i][$f] = $name;
			}
			$used[$k][strtolower($name)] = ($used[$k][strtolower($name)] ?? 0) + 1;
		}
	}
	return $rows;
}

/* ID of a tunnel of the same entry imported from a file with this name, else '' */
function vcm_find_duplicate($filename, $entry_id) {
	foreach (vcm_tunnels() as $t) {
		if (($t['entry'] ?? '') === $entry_id && strcasecmp((string)($t['filename'] ?? ''), (string)$filename) === 0) {
			return (string)$t['id'];
		}
	}
	return '';
}

/* Enabled internal interfaces with a static IPv4 subnet: key => array(descr, subnet) */
function vcm_lan_interfaces() {
	$out = array();
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		if (!is_array($i) || !isset($i['enable']) || ($i['gateway'] ?? '') !== '') {
			continue;
		}
		if (preg_match('/^(ovpn|tun_wg|wg)/', (string)($i['if'] ?? ''))) {
			continue;
		}
		$ip = (string)($i['ipaddr'] ?? '');
		$bits = (int)($i['subnet'] ?? 0);
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) || $bits < 1 || $bits > 32) {
			continue;
		}
		$mask = $bits === 32 ? 0xFFFFFFFF : ((0xFFFFFFFF << (32 - $bits)) & 0xFFFFFFFF);
		$out[$k] = array(
			'descr' => ($i['descr'] ?? '') !== '' ? $i['descr'] : strtoupper($k),
			'subnet' => long2ip(ip2long($ip) & $mask) . '/' . $bits,
		);
	}
	return $out;
}

/*
 * Preselected key validity: value of the entry, else the known value, else empty.
 * Returns array(value, source entry|known|'', hint, warning).
 */
function vcm_key_validity_default($entry, $known) {
	$r = array('value' => '', 'source' => '', 'hint' => '', 'warning' => '');
	$name = $known['names'][0] ?? '';
	$kd = ($known !== null && array_key_exists('key_validity_days', $known)) ? $known['key_validity_days'] : null;
	if (($entry['key_validity_days'] ?? '') !== '') {
		$r['value'] = (string)$entry['key_validity_days'];
		$r['source'] = 'entry';
		if ($kd !== null && (int)$r['value'] !== $kd) {
			$r['hint'] = vcm_t('Known value for %s: %d days.', $name, $kd);
		}
	} elseif ($kd !== null) {
		$r['value'] = (string)$kd;
		$r['source'] = 'known';
	}
	if ($kd !== null && $kd <= 7) {
		$r['warning'] = vcm_t('%s: keys are valid only briefly (%s). The provider is hardly suitable for permanent use on pfSense.',
			$name, $kd === 0 ? vcm_t('per connection') : vcm_t('%d days', $kd));
	}
	return $r;
}

/* Preselected VLANs: last choice of the entry, without interfaces that no longer exist */
function vcm_vlan_default($entry, $lan) {
	$mode = (($entry['last_vlans_mode'] ?? '') === 'per_tunnel') ? 'per_tunnel' : 'same';
	$r = array('mode' => $mode, 'vlans' => array(), 'dropped' => array());
	if ($mode === 'per_tunnel') {
		return $r;
	}
	foreach (array_filter(explode(',', (string)($entry['last_vlans'] ?? ''))) as $v) {
		if (isset($lan[$v])) {
			$r['vlans'][] = $v;
		} else {
			$r['dropped'][] = $v;
		}
	}
	return $r;
}

/* All (>= 2) WireGuard files share one private key and address → array(address) */
function vcm_shared_wg_key($parsed) {
	if (count($parsed) < 2) {
		return null;
	}
	$k = $parsed[0]['private_key'] ?? '';
	$a = $parsed[0]['address'] ?? '';
	foreach ($parsed as $p) {
		if (($p['private_key'] ?? '') !== $k || ($p['address'] ?? '') !== $a || $k === '') {
			return null;
		}
	}
	return array('address' => $a);
}

/* ---------- import batch (stored outside config.xml, holds private keys) ---------- */

const VCM_IMPORT_DIR = '/var/db/vcm_import';
const VCM_IMPORT_MAX_FILES = 200;
const VCM_IMPORT_MAX_SIZE = 1048576;
const VCM_IMPORT_TTL = 86400;

/* Recomputes names of rows without manual names and makes all names unique */
function vcm_batch_derive($b) {
	$entry = vcm_entry($b['entry']);
	$prov = $entry ? vcm_provider($entry['provider']) : null;
	$set = vcm_settings();
	foreach ($b['rows'] as $i => $r) {
		$n = vcm_row_names($r, $b['files'][$r['file']], $entry ?? array(), $prov ?? array(), $set);
		if (($r['descr'] ?? '') === '' || empty($r['descr_manual'])) {
			$b['rows'][$i]['descr'] = $n['descr'];
		}
		if (empty($r['manual_names'])) {
			$b['rows'][$i]['gw_name'] = $n['gw_name'];
			$b['rows'][$i]['if_name'] = $n['if_name'];
			/* an update keeps the names of the existing tunnel: show those */
			if (($r['dup_action'] ?? '') === 'update' && ($r['dup_tunnel'] ?? '') !== '') {
				$own = vcm_tunnel_names($r['dup_tunnel']);
				if ($own['gw'] !== '') {
					$b['rows'][$i]['gw_name'] = $own['gw'];
					$b['rows'][$i]['if_name'] = ($own['if'] !== '') ? $own['if'] : $n['if_name'];
				}
			}
		}
	}
	/* manual changes of tunnels to update: shown with a choice per part, default keep */
	foreach ($b['rows'] as $i => $r) {
		$t = (($r['dup_action'] ?? '') === 'update' && ($r['dup_tunnel'] ?? '') !== '') ? vcm_tunnel($r['dup_tunnel']) : null;
		$manual = $t ? vcm_soll_diff($t) : array();
		$keep = array();
		foreach ($manual as $part => $d) {
			if (($d[0][0] ?? '') !== '*') {
				$keep[$part] = (bool)($r['keep'][$part] ?? true);
			}
		}
		$b['rows'][$i]['manual'] = $manual;
		$b['rows'][$i]['keep'] = $keep;
	}
	$b['rows'] = vcm_rows_make_unique($b['rows'], vcm_taken_names());
	return $b;
}

/*
 * Parses uploaded files into a new batch (not saved yet).
 * $uploads: list of array('name' => original file name, 'content' => raw content).
 */
function vcm_batch_create($entry_id, $uploads) {
	$entry = vcm_entry($entry_id);
	$prov = $entry ? vcm_provider($entry['provider']) : null;
	$b = array('id' => bin2hex(random_bytes(8)), 'created' => time(), 'entry' => $entry_id,
		'files' => array(), 'rows' => array(), 'options' => array());
	$texts = array();
	$aux = array();
	$seen = array();
	foreach (array_values($uploads) as $i => $u) {
		$name = basename(str_replace('\\', '/', (string)($u['name'] ?? '')));
		$raw = (string)($u['content'] ?? '');
		$f = array('name' => $name, 'size' => strlen($raw), 'status' => 'rejected', 'reason' => '', 'type' => '', 'parsed' => null);
		$text = null;
		if ($i >= VCM_IMPORT_MAX_FILES) {
			$f['reason'] = vcm_t('More than %d files in one upload.', VCM_IMPORT_MAX_FILES);
		} elseif (isset($seen[strtolower($name)])) {
			$f['reason'] = vcm_t('Uploaded twice.');
		} elseif ($raw === '') {
			$f['reason'] = vcm_t('The file is empty.');
		} elseif (strlen($raw) > VCM_IMPORT_MAX_SIZE) {
			$f['reason'] = vcm_t('The file is larger than 1 MiB.');
		} elseif (($text = vcm_normalize_text($raw)) === null) {
			$f['reason'] = vcm_t('Not a text file (e.g. a ZIP archive). Unpack archives before uploading.');
		} else {
			$seen[strtolower($name)] = true;
			$f['type'] = (string)vcm_detect_type($text);
			if ($f['type'] === '') {
				if (preg_match('/\.(crt|pem|key|txt)$/i', $name)) {
					$f['status'] = 'aux';
					$aux[$name] = $text;
				} else {
					$f['reason'] = vcm_t('Not a WireGuard or OpenVPN client configuration.');
				}
			} else {
				$texts[$i] = $text;
			}
		}
		$b['files'][$i] = $f;
	}
	$n = 0;
	$wg_parsed = array();
	foreach ($texts as $i => $text) {
		$f = &$b['files'][$i];
		$p = ($f['type'] === 'wg') ? vcm_parse_wg($text) : vcm_parse_ovpn($text, $aux);
		if (!$p['ok']) {
			$f['reason'] = implode(' ', $p['errors']);
			unset($f);
			continue;
		}
		$f['status'] = 'ok';
		$f['parsed'] = $p;
		if ($f['type'] === 'wg') {
			$wg_parsed[] = $p;
		}
		$loc = vcm_location_detect($f['name'], (string)($prov['pattern'] ?? ''));
		$dup = vcm_find_duplicate($f['name'], $entry_id);
		$warn = $p['warnings'];
		if ($loc['status'] === 'none') {
			$warn[] = vcm_t('Location not detected – import only after confirmation.');
		} elseif ($loc['status'] === 'guess') {
			$warn[] = vcm_t('City %s is only guessed from the file name – please check.', $loc['city_code']);
		}
		$dupt = ($dup !== '') ? vcm_tunnel($dup) : null;
		$b['rows'][] = array('file' => $i, 'n' => ++$n, 'include' => ($loc['status'] !== 'none'),
			'country' => $loc['country'], 'city_code' => $loc['city_code'], 'city' => $loc['city'],
			'loc_status' => $loc['status'], 'descr' => '', 'gw_name' => '', 'if_name' => '',
			'manual_names' => false, 'dup_tunnel' => $dup, 'dup_action' => 'update',
			'vlans' => $dupt ? array_values(array_filter(explode(',', (string)($dupt['vlans'] ?? '')))) : array(),
			'monitor' => $dupt ? (string)($dupt['monitor'] ?? '') : '',
			'warnings' => $warn, 'errors' => array());
		unset($f);
	}
	$lan = vcm_lan_interfaces();
	$vd = vcm_vlan_default($entry ?? array(), $lan);
	/* only updates of tunnels with the same VLANs: preselect those (concept, step 7) */
	$upd = array();
	foreach ($b['rows'] as $k => $r) {
		$b['rows'][$k]['vlans'] = array_values(array_filter($r['vlans'], function ($v) use ($lan) {
			return isset($lan[$v]);
		}));
		$upd[] = ($r['dup_tunnel'] !== '') ? implode(',', $b['rows'][$k]['vlans']) : null;
	}
	if ($upd && !in_array(null, $upd, true) && count(array_unique($upd)) === 1 && $upd[0] !== '') {
		$vd = array('mode' => 'same', 'vlans' => explode(',', $upd[0]), 'dropped' => array());
	}
	$kv = vcm_key_validity_default($entry ?? array(), $prov ? vcm_provider_value_find($prov['name']) : null);
	$b['options'] = array('vlan_mode' => $vd['mode'], 'vlans' => $vd['vlans'], 'vlans_dropped' => $vd['dropped'],
		'key_validity_days' => $kv['value'], 'key_hint' => $kv['hint'], 'key_warning' => $kv['warning'],
		'shared_wg' => vcm_shared_wg_key($wg_parsed), 'set_default_gw' => true, 'no_monitor_ok' => false);
	/* new servers get free monitor IPs from the pool (concept, step 9); updates keep theirs */
	$taken = array_values(array_filter(array_column($b['rows'], 'monitor')));
	foreach ($b['rows'] as $k => $r) {
		if ($r['monitor'] === '' && $r['dup_tunnel'] === '') {
			$free = vcm_pool_free($taken);
			if ($free) {
				$b['rows'][$k]['monitor'] = $free[0];
				$taken[] = $free[0];
			}
		}
	}
	return vcm_batch_derive($b);
}

/* Included new servers without a monitor IP while the pool is in use (pool too small) */
function vcm_batch_pool_short($b) {
	if (!vcm_pool()) {
		return 0;
	}
	$n = 0;
	foreach ($b['rows'] as $r) {
		if (!empty($r['include']) && ($r['dup_action'] ?? '') !== 'skip' && (($r['dup_tunnel'] ?? '') === '' || ($r['dup_action'] ?? '') === 'new') &&
		    trim((string)($r['monitor'] ?? '')) === '') {
			$n++;
		}
	}
	return $n;
}

function vcm_batch_path($id) {
	return VCM_IMPORT_DIR . "/{$id}.json";
}

function vcm_batch_save($b) {
	if (!is_dir(VCM_IMPORT_DIR)) {
		@mkdir(VCM_IMPORT_DIR, 0700, true);
	}
	@chmod(VCM_IMPORT_DIR, 0700);
	$path = vcm_batch_path($b['id']);
	$tmp = $path . '.tmp';
	$old = umask(0077);
	file_put_contents($tmp, json_encode($b));
	umask($old);
	chmod($tmp, 0600);
	rename($tmp, $path);
}

function vcm_batch_load($id) {
	if (!is_string($id) || !preg_match('/^[0-9a-f]{16}$/', $id)) {
		return null;
	}
	$path = vcm_batch_path($id);
	if (!is_file($path)) {
		return null;
	}
	$b = json_decode((string)file_get_contents($path), true);
	if (!is_array($b) || ($b['created'] ?? 0) < time() - VCM_IMPORT_TTL) {
		@unlink($path);
		return null;
	}
	return $b;
}

function vcm_batch_delete($id) {
	if (is_string($id) && preg_match('/^[0-9a-f]{16}$/', $id)) {
		@unlink(vcm_batch_path($id));
	}
}

/* Deletes expired batches; returns how many */
function vcm_batch_cleanup() {
	$n = 0;
	foreach (glob(VCM_IMPORT_DIR . '/*.json.tmp') ?: array() as $f) {
		if (@filemtime($f) < time() - VCM_IMPORT_TTL) {
			@unlink($f);
			$n++;
		}
	}
	foreach (glob(VCM_IMPORT_DIR . '/*.json') ?: array() as $f) {
		$b = json_decode((string)@file_get_contents($f), true);
		if (!is_array($b) || ($b['created'] ?? 0) < time() - VCM_IMPORT_TTL) {
			@unlink($f);
			$n++;
		}
	}
	return $n;
}

/* Removes all batches and the directory (they hold private keys) */
function vcm_batch_remove_all() {
	foreach (glob(VCM_IMPORT_DIR . '/*') ?: array() as $f) {
		@unlink($f);
	}
	@rmdir(VCM_IMPORT_DIR);
}

/* Takes over the inputs of the preview form */
function vcm_batch_apply_post($b, $post) {
	$lan = vcm_lan_interfaces();
	$s = function ($k, $i) use ($post) {
		$v = $post[$k][$i] ?? '';
		return is_string($v) ? trim($v) : '';
	};
	$vl = function ($list) use ($lan) {
		$out = array();
		foreach ((array)$list as $v) {
			if (is_string($v) && isset($lan[$v]) && !in_array($v, $out, true)) {
				$out[] = $v;
			}
		}
		return $out;
	};
	foreach ($b['rows'] as $i => $r) {
		if (!isset($post['dup_action'][$i])) {
			continue; /* row not posted (e.g. cut off by max_input_vars): keep it */
		}
		$r['include'] = !empty($post['include'][$i]);
		if (isset($post['country'][$i])) {
			$c = strtoupper($s('country', $i));
			$r['country'] = preg_match('/^[A-Z]{2}$/', $c) ? $c : '';
		}
		$cc = strtoupper($s('city_code', $i));
		$cc = preg_match('/^[A-Z0-9]{2,8}$/', $cc) ? $cc : '';
		if ($cc !== $r['city_code']) {
			$r['city'] = ($cc !== '') ? (string)vcm_location_city($cc) : '';
			if (!isset($post['country'][$i]) && $cc !== '') {
				$r['country'] = ''; /* the detected country may not fit the new city */
			}
		}
		$was_guess = ($r['loc_status'] === 'guess' && $cc === $r['city_code']);
		$r['city_code'] = $cc;
		$r['loc_status'] = $was_guess ? 'guess' : (($cc !== '') ? 'full' : (($r['country'] !== '') ? 'country' : 'none'));
		$d = $s('descr', $i);
		if ($d !== '' && $d !== $r['descr']) {
			$r['descr'] = vcm_sanitize_name($d, 60);
			$r['descr_manual'] = true;
		} elseif ($d === '') {
			$r['descr_manual'] = false;
		}
		$gw = $s('gw_name', $i);
		$if = $s('if_name', $i);
		if ($gw === '' && $if === '') {
			$r['manual_names'] = false;
		} elseif ($gw !== $r['gw_name'] || $if !== $r['if_name'] || !empty($r['manual_names'])) {
			$r['gw_name'] = vcm_sanitize_name($gw !== '' ? $gw : $r['gw_name']);
			$r['if_name'] = vcm_sanitize_name($if !== '' ? $if : $r['if_name']);
			$r['manual_names'] = true;
		}
		$da = $s('dup_action', $i);
		$r['dup_action'] = in_array($da, array('update', 'new', 'skip'), true) ? $da : 'update';
		$r['vlans'] = $vl($post['row_vlans'][$i] ?? array());
		$r['monitor'] = $s('monitor', $i);
		foreach ((array)($post['keep'][$i] ?? array()) as $part => $v) {
			if (is_string($part) && is_string($v)) {
				$r['keep'][$part] = ($v !== 'schema');
			}
		}
		$b['rows'][$i] = $r;
	}
	$b['options']['vlan_mode'] = (($post['vlan_mode'] ?? '') === 'per_tunnel') ? 'per_tunnel' : 'same';
	$b['options']['vlans'] = $vl($post['vlans'] ?? array());
	$kv = $post['key_validity_days'] ?? '';
	$b['options']['key_validity_days'] = is_string($kv) ? trim($kv) : '';
	if (isset($post['no_monitor_shown'])) {
		$b['options']['no_monitor_ok'] = (($post['no_monitor'] ?? '') === 'create');
	}
	if (isset($post['default_gw_shown'])) {
		$b['options']['set_default_gw'] = !empty($post['set_default_gw']);
	}
	/* OpenVPN credentials typed in the preview; an empty password keeps the one given before */
	foreach (array('ovpn_user', 'ovpn_pass') as $k) {
		if (is_string($post[$k] ?? null) && trim($post[$k]) !== '') {
			$b['options'][$k] = trim($post[$k]);
		}
	}
	return vcm_batch_derive($b);
}

/* The entry of a batch with the OpenVPN credentials typed in its preview */
function vcm_batch_entry($b) {
	$e = vcm_entry($b['entry']);
	if ($e === null) {
		return null;
	}
	foreach (array('ovpn_user', 'ovpn_pass') as $k) {
		if (($b['options'][$k] ?? '') !== '') {
			$e[$k] = $b['options'][$k];
		}
	}
	return $e;
}

/* OpenVPN files of the batch that need a user name and password */
function vcm_batch_needs_auth($b) {
	foreach ($b['rows'] as $r) {
		$f = $b['files'][$r['file']];
		if (!empty($r['include']) && ($r['dup_action'] ?? '') !== 'skip' && $f['type'] === 'ovpn' && !empty($f['parsed']['auth_user_pass'])) {
			return true;
		}
	}
	return false;
}

/* Errors that prevent creating the tunnels of a batch */
function vcm_batch_errors($b) {
	$e = array();
	if (vcm_entry($b['entry']) === null) {
		$e[] = vcm_t('The entry of this import no longer exists.');
	}
	$any = false;
	$entry = vcm_batch_entry($b) ?? array();
	$monitors = array();
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		foreach (array('monitor', 'gateway') as $f) {
			if (filter_var($g[$f] ?? '', FILTER_VALIDATE_IP)) {
				$monitors[$g[$f]] = $g['name'] ?? '';
			}
		}
	}
	if (($nm = vcm_nat_mode_error()) !== '') {
		$e[] = $nm;
	}
	if (($short = vcm_batch_pool_short($b)) > 0 && empty($b['options']['no_monitor_ok'])) {
		$e[] = vcm_t('The monitoring pool has no free monitor IP for %d servers. Add IPs to the pool, or choose to create them without monitoring.', $short);
	}
	foreach ($b['rows'] as $r) {
		if (empty($r['include']) || ($r['dup_action'] ?? '') === 'skip') {
			continue;
		}
		$any = true;
		foreach ($r['errors'] as $x) {
			$e[] = $x;
		}
		if (($b['files'][$r['file']]['type'] ?? '') === 'wg' && !vcm_wg_available()) {
			$e[] = vcm_t('%s: the WireGuard package is not installed (System > Package Manager). Install it or leave out the WireGuard files.', $b['files'][$r['file']]['name']);
		}
		$f = $b['files'][$r['file']];
		$upd = ($r['dup_action'] === 'update' && $r['dup_tunnel'] !== '') ? vcm_tunnel($r['dup_tunnel']) : null;
		if ($f['type'] === 'ovpn' && !empty($f['parsed']['auth_user_pass']) && (($entry['ovpn_user'] ?? '') === '' || ($entry['ovpn_pass'] ?? '') === '')) {
			$e[] = vcm_t('%s needs an OpenVPN user name and password: enter them below.', $f['name']);
		}
		if ($upd === null) {
			foreach (array_merge(vcm_name_errors($r['gw_name'], 'gw'), vcm_name_errors($r['if_name'], $f['type'] === 'ovpn' ? 'if_ovpn' : 'if')) as $x) {
				$e[] = $x;
			}
		}
		$mon = (string)($r['monitor'] ?? '');
		$own_ip = ($f['type'] === 'wg') ? explode('/', (string)$f['parsed']['address'])[0] : '';
		foreach (vcm_gateway_errors($own_ip, $mon) as $x) {
			$e[] = $x;
		}
		if ($mon !== '' && isset($monitors[$mon]) && ($upd === null || $monitors[$mon] !== ($upd['gw_name'] ?? ''))) {
			$e[] = vcm_t('Monitor IP %1$s is already used by gateway %2$s.', $mon, $monitors[$mon]);
		}
		if ($mon !== '') {
			$monitors[$mon] = $r['gw_name'];
		}
		if ($b['options']['vlan_mode'] === 'per_tunnel' && !$r['vlans']) {
			$e[] = vcm_t('No VLAN selected for %s.', $r['gw_name']);
		}
	}
	if (!$any) {
		$e[] = vcm_t('No server selected.');
	}
	if ($b['options']['vlan_mode'] === 'same' && !$b['options']['vlans']) {
		$e[] = vcm_t('No VLAN selected.');
	}
	$kv = (string)$b['options']['key_validity_days'];
	if ($kv !== '' && !ctype_digit($kv)) {
		$e[] = vcm_t('Key validity must be empty or a whole number of days (0 or more).');
	}
	return $e;
}
