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
