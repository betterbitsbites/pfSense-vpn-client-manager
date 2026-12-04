<?php
/*
 * vpnclientmanager_pool.inc
 *
 * VPN Client Manager: monitoring pool. Monitor IPs entered by hand (checked by
 * ping) or taken from online lists, their use by all gateways of the system,
 * free IPs for new gateways. Automatic updates only add and mark, never remove.
 * Licensed under the Apache License, Version 2.0
 */

/* ---------- pool list ---------- */

function vcm_pool_row($r) {
	return array(
		'ip' => (string)($r['ip'] ?? ''),
		'descr' => (string)($r['descr'] ?? ''),
		'source' => (string)($r['source'] ?? 'manual'),
		'added' => (string)($r['added'] ?? ''),
		'missing_since' => (string)($r['missing_since'] ?? ''),
		'ping' => (string)($r['ping'] ?? ''),
		'ping_at' => (string)($r['ping_at'] ?? ''),
	);
}

function vcm_pool() {
	return array_values(array_filter(array_map('vcm_pool_row', vcm_list_get('pool')), function ($r) {
		return $r['ip'] !== '';
	}));
}

function vcm_pool_set($items) {
	vcm_list_set('pool', array_map('vcm_pool_row', array_values($items)));
}

/*
 * Monitor IPs in use: ip => list of array(gw, tid|null) over all gateways.
 * The effective monitor IP is 'monitor', else the gateway address itself,
 * unless monitoring is disabled (as in gwlb.inc).
 */
function vcm_pool_usage() {
	$out = array();
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (!is_array($g) || isset($g['monitor_disable'])) {
			continue;
		}
		$ip = (string)($g['monitor'] ?? '');
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			$ip = (string)($g['gateway'] ?? '');
		}
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			continue;
		}
		$tid = vcm_marker_parse((string)($g['descr'] ?? ''));
		$out[$ip][] = array('gw' => (string)($g['name'] ?? ''), 'tid' => ($tid === '' || $tid === null) ? null : $tid);
	}
	return $out;
}

/* Free pool IPs in pool order: not used, still in their source, not failed at the last ping, not in $taken */
function vcm_pool_free($taken = array()) {
	$used = vcm_pool_usage();
	$out = array();
	foreach (vcm_pool() as $r) {
		if (!isset($used[$r['ip']]) && $r['missing_since'] === '' && $r['ping'] !== 'fail' && !in_array($r['ip'], $taken, true)) {
			$out[] = $r['ip'];
		}
	}
	return $out;
}

/* ---------- lists ---------- */

/*
 * Text list: one IPv4 address per line, '#' starts a comment; a comment
 * behind the IP is its description. Returns array(items => [ip, descr],
 * skipped => count, examples => up to 5 skipped lines).
 */
function vcm_pool_parse_list($text) {
	$text = (string)$text;
	if (strncmp($text, "\xEF\xBB\xBF", 3) === 0) {
		$text = substr($text, 3);
	}
	$res = array('items' => array(), 'skipped' => 0, 'examples' => array());
	$seen = array();
	foreach (preg_split('/\r\n|\r|\n/', $text) as $line) {
		$parts = explode('#', $line, 2);
		$ip = trim($parts[0]);
		$descr = trim($parts[1] ?? '');
		if ($ip === '') {
			continue;
		}
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			$res['skipped']++;
			if (count($res['examples']) < 5) {
				$res['examples'][] = mb_substr(trim($line), 0, 80);
			}
			continue;
		}
		if (isset($seen[$ip])) {
			continue;
		}
		$seen[$ip] = true;
		$res['items'][] = array('ip' => $ip, 'descr' => mb_substr($descr, 0, 80));
	}
	return $res;
}

/*
 * Brings $pool in line with a list from $source: new IPs are added, IPs of
 * this source that are no longer listed are marked missing, returning ones
 * unmarked. Nothing is removed; IPs of other sources are not touched.
 */
function vcm_pool_merge($pool, $parsed, $source, $today) {
	$pool = array_map('vcm_pool_row', array_values($pool));
	$listed = array();
	foreach ($parsed['items'] as $it) {
		$listed[$it['ip']] = $it['descr'];
	}
	$res = array('pool' => array(), 'added' => 0, 'marked' => 0, 'unmarked' => 0);
	$have = array();
	foreach ($pool as $r) {
		$have[$r['ip']] = true;
		if ($r['source'] === $source) {
			if (isset($listed[$r['ip']]) && $r['missing_since'] !== '') {
				$r['missing_since'] = '';
				$res['unmarked']++;
			} elseif (!isset($listed[$r['ip']]) && $r['missing_since'] === '') {
				$r['missing_since'] = $today;
				$res['marked']++;
			}
		}
		$res['pool'][] = $r;
	}
	foreach ($listed as $ip => $descr) {
		if (!isset($have[$ip])) {
			$res['pool'][] = vcm_pool_row(array('ip' => $ip, 'descr' => $descr, 'source' => $source, 'added' => $today));
			$res['added']++;
		}
	}
	return $res;
}

/* ---------- ping ---------- */

if (!function_exists('vcm_ping')) {
	/* true if $ip answers one ping within 2 seconds */
	function vcm_ping($ip) {
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			return false;
		}
		$out = array();
		$rc = 1;
		exec('/sbin/ping -c 1 -t 2 ' . escapeshellarg($ip) . ' >/dev/null 2>&1', $out, $rc);
		return $rc === 0;
	}
}

/* Why $ip is a poor monitor IP (DNS server, interface address), or '' */
function vcm_pool_warning($ip) {
	if (in_array($ip, array_map('strval', (array)config_get_path('system/dnsserver', array())), true)) {
		return vcm_t('%s is a DNS server of this system: as a monitor IP it would be routed through the tunnel.', $ip);
	}
	foreach ((array)config_get_path('interfaces', array()) as $k => $i) {
		if (is_array($i) && (string)($i['ipaddr'] ?? '') === $ip) {
			return vcm_t('%1$s is the address of interface %2$s.', $ip, vcm_if_label($k));
		}
	}
	return '';
}

/*
 * Adds IPs by hand. Each is pinged; IPs that do not answer are only added
 * with $force. Returns added, failed, invalid, duplicate, warnings (ip => text).
 */
function vcm_pool_add($ips, $descr, $force) {
	$res = array('added' => array(), 'failed' => array(), 'invalid' => array(), 'duplicate' => array(), 'warnings' => array());
	$pool = vcm_pool();
	$have = array_flip(array_column($pool, 'ip'));
	$now = date('Y-m-d H:i');
	foreach ($ips as $ip) {
		$ip = trim((string)$ip);
		if ($ip === '') {
			continue;
		}
		if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
			$res['invalid'][] = $ip;
			continue;
		}
		if (isset($have[$ip])) {
			$res['duplicate'][] = $ip;
			continue;
		}
		$w = vcm_pool_warning($ip);
		if ($w !== '') {
			$res['warnings'][$ip] = $w;
		}
		$ok = vcm_ping($ip);
		if (!$ok) {
			$res['failed'][] = $ip;
			if (!$force) {
				continue;
			}
		}
		$pool[] = vcm_pool_row(array('ip' => $ip, 'descr' => (string)$descr, 'source' => 'manual', 'added' => date('Y-m-d'),
			'ping' => $ok ? 'ok' : 'fail', 'ping_at' => $now));
		$have[$ip] = true;
		$res['added'][] = $ip;
	}
	if ($res['added']) {
		vcm_pool_set($pool);
	}
	return $res;
}

/* Removes IPs from the pool, except those a gateway uses: array(removed, kept_in_use => ip => gateway) */
function vcm_pool_remove($ips) {
	$used = vcm_pool_usage();
	$res = array('removed' => array(), 'kept_in_use' => array());
	$want = array_flip(array_map('strval', $ips));
	$keep = array();
	foreach (vcm_pool() as $r) {
		if (isset($want[$r['ip']])) {
			if (isset($used[$r['ip']])) {
				$res['kept_in_use'][$r['ip']] = $used[$r['ip']][0]['gw'];
			} else {
				$res['removed'][] = $r['ip'];
				continue;
			}
		}
		$keep[] = $r;
	}
	if ($res['removed']) {
		vcm_pool_set($keep);
	}
	return $res;
}

/* Pings pool IPs and stores the result: ip => true|false */
function vcm_pool_ping($ips) {
	$want = array_flip(array_map('strval', $ips));
	$res = array();
	$pool = vcm_pool();
	$now = date('Y-m-d H:i');
	foreach ($pool as $k => $r) {
		if (isset($want[$r['ip']])) {
			$ok = vcm_ping($r['ip']);
			$pool[$k]['ping'] = $ok ? 'ok' : 'fail';
			$pool[$k]['ping_at'] = $now;
			$res[$r['ip']] = $ok;
		}
	}
	if ($res) {
		vcm_pool_set($pool);
	}
	return $res;
}
