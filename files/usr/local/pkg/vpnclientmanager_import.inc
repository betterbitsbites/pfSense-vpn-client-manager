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
			$r['address'] = $m[1] . '/' . ($m[2] ?? '32');
		}
	}
	if ($r['address'] === '') {
		$r['errors'][] = vcm_t('No IPv4 tunnel address (Address) found.');
	}
	$r['dns'] = $list($if, 'dns');
	$r['mtu'] = $one($if, 'mtu');
	if ($r['mtu'] !== '' && !ctype_digit($r['mtu'])) {
		$r['errors'][] = vcm_t('MTU is not a number.');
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
	$r['peer']['keepalive'] = $one($peer, 'persistentkeepalive');
	$r['ok'] = !$r['errors'];
	return $r;
}

/* ---------- OpenVPN ---------- */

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
		'route-delay', 'setenv', 'redirect-gateway', 'dhcp-option', 'register-dns');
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
		default:
			if (in_array($d, $silent, true)) {
				break;
			}
			if (in_array($d, $ignored, true)) {
				$w = vcm_t('Directive %s is ignored on pfSense.', $d);
				if ($d === 'redirect-gateway') {
					$w .= ' ' . vcm_t('Routing through the tunnel is set by your policy rules.');
				}
				$r['warnings'][] = $w;
				break;
			}
			$r['custom'][] = $t;
		}
	}
	if ($r['dev_type'] === 'tap') {
		$r['errors'][] = vcm_t('TAP devices (dev tap) are not supported.');
	}
	foreach ($remotes as $a) {
		$host = $a[1] ?? '';
		$rp = (isset($a[2]) && ctype_digit($a[2])) ? $a[2] : $port;
		$proto = isset($a[3]) ? (vcm_ovpn_proto($a[3]) ?: $r['proto']) : $r['proto'];
		if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
			$r['warnings'][] = vcm_t('Remote %s is an IPv6 address and is skipped (IPv4 only in this version).', $host);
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
				break;
			}
		}
	}
	if ($res['city_code'] !== '') {
		$res['status'] = 'full';
	} elseif ($res['country'] !== '') {
		$res['status'] = 'country';
	}
	return $res;
}
