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

/*
 * Rows stored by 0.5.0 under "pool": pfSense reads <pool> always as a list
 * (DHCP pools, xmlparse.inc listtags), so after a save they sat one level
 * deeper (pool/0/item) and the package did not find them.
 */
function vcm_pool_legacy() {
	$p = config_get_path(VCM_CFG . '/pool', null);
	if (!is_array($p)) {
		return array();
	}
	$rows = array();
	foreach (isset($p['item']) ? array($p) : $p as $blk) {
		foreach ((array)(is_array($blk) ? ($blk['item'] ?? array()) : array()) as $r) {
			if (is_array($r)) {
				$rows[] = $r;
			}
		}
	}
	return $rows;
}

function vcm_pool() {
	$out = array();
	$seen = array();
	foreach (array_merge(vcm_list_get('monitorpool'), vcm_pool_legacy()) as $r) {
		$r = vcm_pool_row($r);
		if ($r['ip'] !== '' && !isset($seen[$r['ip']])) {
			$seen[$r['ip']] = true;
			$out[] = $r;
		}
	}
	return $out;
}

function vcm_pool_set($items) {
	config_del_path(VCM_CFG . '/pool');
	vcm_list_set('monitorpool', array_map('vcm_pool_row', array_values($items)));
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
		if (!isset($used[$r['ip']]) && $r['missing_since'] === '' && $r['ping'] !== 'fail' && !in_array($r['ip'], $taken, true) &&
		    vcm_pool_warning($r['ip']) === '') {
			$out[] = $r['ip'];
		}
	}
	return $out;
}

/* ---------- lists ---------- */

/* IPs taken from one list at most, and pool rows at most; the pool lives in config.xml */
const VCM_POOL_LIST_MAX = 500;
const VCM_POOL_MAX = 2000;

/*
 * A downloaded list may only bring public unicast IPv4 addresses: pfSense
 * routes a monitor IP through its tunnel, so a private, loopback, multicast
 * or reserved address would cut off local hosts or break routing.
 */
function vcm_pool_public_ip($ip) {
	if (!filter_var($ip, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
		return false;
	}
	$n = ip2long($ip);
	foreach (array('0.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '192.0.0.0/24', '192.0.2.0/24', '198.18.0.0/15',
		'198.51.100.0/24', '203.0.113.0/24', '224.0.0.0/3') as $c) {
		list($net, $bits) = explode('/', $c);
		$mask = -1 << (32 - (int)$bits);
		if (($n & $mask) === (ip2long($net) & $mask)) {
			return false;
		}
	}
	return true;
}

/* Text that may go into config.xml: valid UTF-8, no control characters, at most $max characters */
function vcm_pool_clean_text($s, $max = 80) {
	$sub = mb_substitute_character();
	mb_substitute_character('none');
	$s = mb_convert_encoding((string)$s, 'UTF-8', 'UTF-8');
	mb_substitute_character($sub);
	$s = preg_replace('/[\x00-\x1F\x7F]/u', '', $s);
	return mb_substr(trim((string)$s), 0, $max);
}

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
		if (!vcm_pool_public_ip($ip)) {
			$res['skipped']++;
			if (count($res['examples']) < 5) {
				$res['examples'][] = mb_substr(trim($line), 0, 80);
			}
			continue;
		}
		if (isset($seen[$ip])) {
			continue;
		}
		if (count($res['items']) >= VCM_POOL_LIST_MAX) {
			$res['skipped']++;
			continue;
		}
		$seen[$ip] = true;
		$res['items'][] = array('ip' => $ip, 'descr' => vcm_pool_clean_text($descr));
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
		/* an IP no longer in its own list (or whose list was removed) belongs to a list that has it */
		if ($r['source'] !== $source && $r['source'] !== 'manual' && $r['missing_since'] !== '' && isset($listed[$r['ip']])) {
			$r['source'] = $source;
		}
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
		if (!isset($have[$ip]) && count($res['pool']) < VCM_POOL_MAX) {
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
	/* a VPN server or gateway address routed into a tunnel would cut that tunnel or line off */
	$servers = array();
	foreach ((array)config_get_path('installedpackages/wireguard/peers/item', array()) as $p) {
		$servers[] = (string)($p['endpoint'] ?? '');
	}
	foreach ((array)config_get_path('openvpn/openvpn-client', array()) as $c) {
		$servers[] = (string)($c['server_addr'] ?? '');
	}
	if (in_array($ip, $servers, true)) {
		return vcm_t('%s is the address of a VPN server: as a monitor IP it would be routed through a tunnel.', $ip);
	}
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		if (is_array($g) && (string)($g['gateway'] ?? '') === $ip) {
			return vcm_t('%1$s is the address of gateway %2$s.', $ip, (string)($g['name'] ?? ''));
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
		$pool[] = vcm_pool_row(array('ip' => $ip, 'descr' => vcm_pool_clean_text($descr), 'source' => 'manual', 'added' => date('Y-m-d'),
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

/* ---------- online lists ---------- */

function vcm_pool_url_row($r) {
	return array(
		'id' => (string)($r['id'] ?? ''),
		'url' => (string)($r['url'] ?? ''),
		'descr' => (string)($r['descr'] ?? ''),
		'last_fetch' => (string)($r['last_fetch'] ?? ''),
		'last_result' => (string)($r['last_result'] ?? ''),
	);
}

function vcm_pool_urls() {
	return array_map('vcm_pool_url_row', vcm_list_get('pool_urls'));
}

/* Adds a list URL (http/https). Returns array(errors, id). Writes the config. */
function vcm_pool_url_save($in) {
	$url = trim((string)($in['url'] ?? ''));
	$res = array('errors' => array(), 'id' => '');
	if (!filter_var($url, FILTER_VALIDATE_URL) || !preg_match('#^https?://#i', $url)) {
		$res['errors'][] = vcm_t('The list URL must start with http:// or https://.');
		return $res;
	}
	$urls = vcm_pool_urls();
	if (in_array($url, array_column($urls, 'url'), true)) {
		$res['errors'][] = vcm_t('This list URL is already there.');
		return $res;
	}
	$res['id'] = vcm_next_id('u');
	$urls[] = vcm_pool_url_row(array('id' => $res['id'], 'url' => $url, 'descr' => vcm_pool_clean_text($in['descr'] ?? '')));
	vcm_list_set('pool_urls', $urls);
	vcm_pool_cron_sync(false);
	write_config('VPN Client Manager: monitoring pool list added');
	return $res;
}

/* Removes a list URL; its IPs stay in the pool, marked as no longer in the source */
function vcm_pool_url_delete($id) {
	$urls = array_values(array_filter(vcm_pool_urls(), function ($u) use ($id) {
		return $u['id'] !== $id;
	}));
	$m = vcm_pool_merge(vcm_pool(), array('items' => array()), (string)$id, date('Y-m-d'));
	vcm_pool_set($m['pool']);
	vcm_list_set('pool_urls', $urls);
	vcm_pool_cron_sync(false);
	write_config('VPN Client Manager: monitoring pool list removed');
}

if (!function_exists('vcm_http_get')) {
	/* GET over http/https: 20 s timeout, at most 1 MiB. Returns array(ok, body, error). */
	function vcm_http_get($url) {
		if (!preg_match('#^https?://#i', (string)$url) || !function_exists('curl_init')) {
			return array('ok' => false, 'body' => '', 'error' => 'unsupported URL');
		}
		$body = '';
		$ch = curl_init($url);
		curl_setopt_array($ch, array(
			CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3, CURLOPT_TIMEOUT => 20, CURLOPT_CONNECTTIMEOUT => 10,
			CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS, CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
			CURLOPT_USERAGENT => 'pfSense-pkg-VPNClientManager/' . VCM_VERSION,
			CURLOPT_WRITEFUNCTION => function ($c, $d) use (&$body) {
				$body .= $d;
				return (strlen($body) > 1048576) ? 0 : strlen($d);
			},
		));
		$ok = curl_exec($ch);
		$code = (int)curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
		$err = curl_error($ch);
		curl_close($ch);
		if (strlen($body) > 1048576) {
			return array('ok' => false, 'body' => '', 'error' => 'larger than 1 MiB');
		}
		if ($ok === false) {
			return array('ok' => false, 'body' => '', 'error' => $err ?: 'failed');
		}
		if ($code < 200 || $code >= 300) {
			return array('ok' => false, 'body' => '', 'error' => "HTTP {$code}");
		}
		return array('ok' => true, 'body' => $body, 'error' => '');
	}
}

/*
 * Fetches all lists (or the one with $id) and merges them into the pool.
 * A list without any valid IPv4 address counts as failed (e.g. an error page)
 * and changes nothing. One write_config at the end.
 * Returns a report per list: id, url, ok, added, marked, unmarked, skipped, examples, error.
 */
function vcm_pool_fetch($id = null) {
	$urls = vcm_pool_urls();
	$pool = vcm_pool();
	$today = date('Y-m-d');
	$report = array();
	foreach ($urls as $k => $u) {
		if ($id !== null && $u['id'] !== $id) {
			continue;
		}
		$r = array('id' => $u['id'], 'url' => $u['url'], 'ok' => false, 'added' => 0, 'marked' => 0, 'unmarked' => 0,
			'skipped' => 0, 'examples' => array(), 'error' => '');
		$g = vcm_http_get($u['url']);
		if (!$g['ok']) {
			$r['error'] = (string)$g['error'];
		} else {
			$p = vcm_pool_parse_list($g['body']);
			$r['skipped'] = $p['skipped'];
			$r['examples'] = $p['examples'];
			if (!$p['items']) {
				$r['error'] = vcm_t('The list contains no valid IPv4 address.');
			} else {
				$m = vcm_pool_merge($pool, $p, $u['id'], $today);
				$pool = $m['pool'];
				$r['ok'] = true;
				$r['added'] = $m['added'];
				$r['marked'] = $m['marked'];
				$r['unmarked'] = $m['unmarked'];
			}
		}
		$urls[$k]['last_fetch'] = date('Y-m-d H:i');
		$urls[$k]['last_result'] = $r['ok'] ?
			vcm_t('%1$d new, %2$d no longer listed, %3$d back, %4$d lines skipped', $r['added'], $r['marked'], $r['unmarked'], $r['skipped']) :
			vcm_t('Error: %s', $r['error']);
		$report[] = $r;
	}
	if ($report) {
		vcm_pool_set($pool);
		vcm_list_set('pool_urls', $urls);
		write_config('VPN Client Manager: monitoring pool lists fetched');
	}
	return $report;
}

/* ---------- cron ---------- */

const VCM_CRON_CMD = '/usr/local/bin/php -f /usr/local/pkg/vpnclientmanager_cron.php';

/* Cron job for the list updates after the update interval; removed when off or without lists and provider URL */
function vcm_pool_cron_sync($write = true) {
	$iv = (string)(vcm_settings()['update_interval'] ?? 'off');
	$on = ($iv !== 'off') && (vcm_pool_urls() || trim((string)(vcm_settings()['provider_values_url'] ?? '')) !== '');
	$day = ($iv === 'monthly') ? '1' : '*';
	$wday = ($iv === 'weekly') ? '0' : '*';
	vcm_call('install_cron_job', VCM_CRON_CMD, $on, '17', '3', $day, '*', $wday, 'root', $write);
}
