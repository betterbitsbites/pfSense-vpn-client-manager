<?php
/*
 * vpnclientmanager.inc
 *
 * Core of the VPN Client Manager: data model in config.xml
 * (installedpackages/vpnclientmanager), names, markers, settings,
 * providers and entries.
 * Licensed under the Apache License, Version 2.0
 */

require_once('/usr/local/pkg/vpnclientmanager_i18n.inc');
require_once('/usr/local/pkg/vpnclientmanager_locations.inc');
require_once('/usr/local/pkg/vpnclientmanager_import.inc');
require_once('/usr/local/pkg/vpnclientmanager_build.inc');
require_once('/usr/local/pkg/vpnclientmanager_nat.inc');
require_once('/usr/local/pkg/vpnclientmanager_apply.inc');
require_once('/usr/local/pkg/vpnclientmanager_status.inc');
require_once('/usr/local/pkg/vpnclientmanager_guard.inc');
require_once('/usr/local/pkg/vpnclientmanager_actions.inc');
require_once('/usr/local/pkg/vpnclientmanager_pool.inc');
require_once('/usr/local/pkg/vpnclientmanager_soll.inc');
require_once('/usr/local/pkg/vpnclientmanager_creds.inc');
require_once('/usr/local/pkg/vpnclientmanager_leak.inc');

const VCM_VERSION = '0.8.0';
const VCM_CFG = 'installedpackages/vpnclientmanager';
/* Longest name for gateways and interfaces (to be confirmed on pfSense 2.9) */
const VCM_NAME_MAX = 31;

/* ---------- lists in config.xml ---------- */

/* Rows of VCM_CFG/<key>/item; always a list of arrays */
function vcm_list_get($key) {
	$items = config_get_path(VCM_CFG . "/{$key}/item", array());
	if (!is_array($items)) {
		return array();
	}
	$out = array();
	foreach ($items as $row) {
		if (is_array($row)) {
			$out[] = $row;
		}
	}
	return $out;
}

function vcm_list_set($key, $rows) {
	$rows = array_values($rows);
	if (!$rows) {
		config_del_path(VCM_CFG . "/{$key}");
		return;
	}
	config_set_path(VCM_CFG . "/{$key}", array('item' => $rows));
}

/* Next ID of a kind (p = provider, e = entry, t = tunnel); never reused */
function vcm_next_id($kind) {
	$n = (int)config_get_path(VCM_CFG . "/counters/{$kind}", 0) + 1;
	config_set_path(VCM_CFG . "/counters/{$kind}", (string)$n);
	return $kind . $n;
}

/*
 * Multi-line texts are stored base64-encoded with the prefix "b64:", because
 * pfSense's XML parser drops line breaks when it re-reads config.xml.
 * Values without the prefix are read as they are.
 */
function vcm_text_encode($s) {
	$s = (string)$s;
	return (strpbrk($s, "\r\n\t") === false && strpos($s, 'b64:') !== 0) ? $s : 'b64:' . base64_encode($s);
}

function vcm_text_decode($s) {
	$s = (string)$s;
	if (strpos($s, 'b64:') === 0) {
		$d = base64_decode(substr($s, 4), true);
		return ($d === false) ? '' : $d;
	}
	return $s;
}

/* ---------- names and markers ---------- */

/* Name with only [A-Za-z0-9_], starting with a letter, at most $max characters */
function vcm_sanitize_name($s, $max = VCM_NAME_MAX) {
	$s = strtr((string)$s, array(
		'ä' => 'ae', 'ö' => 'oe', 'ü' => 'ue', 'Ä' => 'Ae', 'Ö' => 'Oe', 'Ü' => 'Ue', 'ß' => 'ss',
	));
	if (function_exists('iconv')) {
		$t = @iconv('UTF-8', 'ASCII//TRANSLIT//IGNORE', $s);
		if ($t !== false) {
			$s = $t;
		}
	}
	$s = preg_replace('/[^A-Za-z0-9_]+/', '_', $s);
	$s = trim(preg_replace('/_+/', '_', $s), '_');
	if ($s === '') {
		return 'VPN';
	}
	if (ctype_digit($s[0])) {
		$s = 'VPN_' . $s;
	}
	return rtrim(substr($s, 0, $max), '_');
}

/* Fills {T}, {LOC}, {SHORT} of a name template and cleans the result */
function vcm_name_render($tpl, $vars, $max = VCM_NAME_MAX) {
	$s = preg_replace_callback('/\{([A-Z]+)\}/', function ($m) use ($vars) {
		return (string)($vars[$m[1]] ?? '');
	}, (string)$tpl);
	return vcm_sanitize_name($s, $max);
}

/* $name, or $name with 2, 3, ... appended if it is taken (case-insensitive) */
function vcm_name_unique($name, $taken, $max = VCM_NAME_MAX) {
	$used = array();
	foreach ($taken as $t) {
		$used[strtolower((string)$t)] = true;
	}
	if (!isset($used[strtolower($name)])) {
		return $name;
	}
	for ($i = 2; ; $i++) {
		$cand = substr($name, 0, $max - strlen((string)$i)) . $i;
		if (!isset($used[strtolower($cand)])) {
			return $cand;
		}
	}
}

/* Every object created by the package has a description starting with this */
function vcm_marker($tid) {
	return "[VCM:{$tid}]";
}

function vcm_marker_parse($descr) {
	return preg_match('/^\[VCM:(t\d+)\]/', (string)$descr, $m) ? $m[1] : null;
}

/* ---------- settings ---------- */

function vcm_settings_defaults() {
	return array(
		'naming_method' => 'filename',
		'name_prefix' => 'VPN',
		'type_suffix' => '',
		'gw_template' => 'GWV4_{T}VPN_{LOC}_{SHORT}',
		'if_template' => 'I_{T}VPN_{LOC}_{SHORT}',
		'location_codes' => '',
		'provider_values_url' => '',
		'update_interval' => 'weekly',
	);
}

function vcm_settings() {
	$s = config_get_path(VCM_CFG . '/settings', array());
	$out = vcm_settings_defaults();
	if (is_array($s)) {
		foreach ($out as $k => $v) {
			if (isset($s[$k]) && !is_array($s[$k])) {
				$out[$k] = ($k === 'location_codes') ? vcm_text_decode($s[$k]) : (string)$s[$k];
			}
		}
	}
	return $out;
}

/* Interfaces deliberately kept out of the VPN NAT coverage notice (kept apart from the settings form) */
function vcm_excluded_ifs() {
	return array_values(array_filter(explode(',', (string)config_get_path(VCM_CFG . '/excluded_ifs', ''))));
}
function vcm_excluded_ifs_set($list) {
	config_set_path(VCM_CFG . '/excluded_ifs', implode(',', array_values(array_unique(array_filter($list, 'is_string')))));
}

function vcm_naming_methods() {
	return array(
		'filename' => vcm_t('File name'),
		'endpoint' => vcm_t('Server / endpoint'),
		'prefix' => vcm_t('Prefix + number'),
	);
}

function vcm_update_intervals() {
	return array(
		'off' => vcm_t('Off'),
		'daily' => vcm_t('Daily'),
		'weekly' => vcm_t('Weekly'),
		'monthly' => vcm_t('Monthly'),
	);
}

/* Errors of a name template (empty = valid) */
function vcm_template_errors($tpl, $label) {
	$e = array();
	$tpl = (string)$tpl;
	$rest = preg_replace('/\{(T|LOC|SHORT)\}/', '', $tpl);
	if ($tpl === '' || !preg_match('/^[A-Za-z0-9_]*$/', $rest)) {
		$e[] = vcm_t('%s: only letters, digits, underscore and the placeholders {T}, {LOC}, {SHORT} are allowed.', $label);
	} elseif (strpos($tpl, '{LOC}') === false) {
		$e[] = vcm_t('%s must contain {LOC}.', $label);
	}
	return $e;
}

function vcm_settings_validate($in) {
	$e = array();
	$d = vcm_settings_defaults();
	$in = array_merge($d, $in);
	if (!isset(vcm_naming_methods()[$in['naming_method']])) {
		$e[] = vcm_t('Unknown naming method.');
	}
	if (!isset(vcm_update_intervals()[$in['update_interval']])) {
		$e[] = vcm_t('Unknown update interval.');
	}
	if ($in['name_prefix'] === '' || vcm_sanitize_name($in['name_prefix']) !== $in['name_prefix']) {
		$e[] = vcm_t('Name prefix: only letters, digits and underscore, starting with a letter.');
	}
	$e = array_merge($e,
		vcm_template_errors($in['gw_template'], vcm_t('Gateway name template')),
		vcm_template_errors($in['if_template'], vcm_t('Interface name template')));
	$url = trim((string)$in['provider_values_url']);
	if ($url !== '' && (!preg_match('#^https?://#i', $url) || filter_var($url, FILTER_VALIDATE_URL) === false)) {
		$e[] = vcm_t('Provider values URL must start with http:// or https://.');
	}
	if (!is_string($in['location_codes'])) {
		$e[] = vcm_t('Invalid location code table.');
	} else {
		$e = array_merge($e, vcm_location_parse_user($in['location_codes'])['errors']);
	}
	return $e;
}

function vcm_settings_save($s) {
	$out = array();
	foreach (vcm_settings_defaults() as $k => $v) {
		$out[$k] = isset($s[$k]) ? trim((string)$s[$k]) : $v;
	}
	$out['location_codes'] = vcm_text_encode($out['location_codes']);
	config_set_path(VCM_CFG . '/settings', $out);
	vcm_pool_cron_sync(false);
	write_config('VPN Client Manager: settings saved');
}

/* ---------- known provider values (built-in JSON list) ---------- */

const VCM_PROVIDER_VALUES_FILE = '/usr/local/pkg/vpnclientmanager_providers.json';

/* Errors of a provider values document (empty = valid) */
function vcm_provider_values_validate($doc) {
	$e = array();
	if (!is_array($doc) || ($doc['version'] ?? null) !== 1 || !is_array($doc['providers'] ?? null)) {
		return array(vcm_t('Provider values: expected version 1 with a list "providers".'));
	}
	$ids = array();
	$shorts = array();
	foreach ($doc['providers'] as $i => $p) {
		$n = '#' . ($i + 1);
		if (!is_array($p)) {
			$e[] = vcm_t('Provider values %s: not an object.', $n);
			continue;
		}
		if (!is_string($p['id'] ?? null) || !preg_match('/^[a-z0-9_-]+$/', $p['id'])) {
			$e[] = vcm_t('Provider values %s: invalid id.', $n);
		} elseif (isset($ids[$p['id']])) {
			$e[] = vcm_t('Provider values %s: id "%s" is used twice.', $n, $p['id']);
		} else {
			$ids[$p['id']] = true;
			$n = $p['id'];
		}
		foreach (array('names', 'endpoint_domains', 'sources') as $k) {
			if (!is_array($p[$k] ?? null) || array_filter($p[$k], function ($x) { return !is_string($x); })) {
				$e[] = vcm_t('Provider values %s: "%s" must be a list of texts.', $n, $k);
			}
		}
		if (is_array($p['names'] ?? null) && !$p['names']) {
			$e[] = vcm_t('Provider values %s: "%s" must not be empty.', $n, 'names');
		}
		if (!is_string($p['short'] ?? null) || !preg_match('/^[A-Z0-9]{2,6}$/', $p['short'])) {
			$e[] = vcm_t('Provider values %s: short name must be 2-6 capital letters or digits.', $n);
		} elseif (isset($shorts[$p['short']])) {
			$e[] = vcm_t('Provider values %s: short name "%s" is used twice.', $n, $p['short']);
		} else {
			$shorts[$p['short']] = true;
		}
		if (!array_key_exists('key_validity_days', $p) || !($p['key_validity_days'] === null || (is_int($p['key_validity_days']) && $p['key_validity_days'] >= 0))) {
			$e[] = vcm_t('Provider values %s: key validity must be a whole number of days or null.', $n);
		}
		if (!is_bool($p['expiry_date_in_config'] ?? null)) {
			$e[] = vcm_t('Provider values %s: "%s" must be true or false.', $n, 'expiry_date_in_config');
		}
		if (!is_string($p['note'] ?? null)) {
			$e[] = vcm_t('Provider values %s: "%s" must be a text.', $n, 'note');
		}
		if (!in_array($p['confidence'] ?? null, array('official', 'community', 'unknown'), true)) {
			$e[] = vcm_t('Provider values %s: confidence must be official, community or unknown.', $n);
		}
	}
	return $e;
}

/* Known provider values: the built-in list, overlaid per id by the last downloaded list */
function vcm_provider_values() {
	static $builtin = null;
	if ($builtin === null) {
		$doc = @json_decode((string)@file_get_contents(VCM_PROVIDER_VALUES_FILE), true);
		$builtin = (is_array($doc) && !vcm_provider_values_validate($doc)) ? $doc['providers'] : array();
	}
	$dl = @json_decode((string)base64_decode((string)config_get_path(VCM_CFG . '/provider_values_dl', ''), true), true);
	if (!is_array($dl) || vcm_provider_values_validate($dl)) {
		return $builtin;
	}
	$list = $builtin;
	foreach ($dl['providers'] as $p) {
		$found = false;
		foreach ($list as $i => $b) {
			if ($b['id'] === $p['id']) {
				$list[$i] = $p;
				$found = true;
			}
		}
		if (!$found) {
			$list[] = $p;
		}
	}
	return $list;
}

/* Result of the last download of the provider values ('' = never) */
function vcm_provider_values_status() {
	return (string)config_get_path(VCM_CFG . '/provider_values_status', '');
}

/*
 * Downloads the provider values from the URL of the settings. A list that is
 * not valid changes nothing (the last good list stays). One write_config.
 * Returns array(ok, count, error).
 */
function vcm_provider_values_fetch() {
	$url = trim((string)vcm_settings()['provider_values_url']);
	if ($url === '') {
		return array('ok' => false, 'count' => 0, 'error' => vcm_t('No update URL set.'));
	}
	$r = array('ok' => false, 'count' => 0, 'error' => '');
	$g = vcm_http_get($url);
	if (!$g['ok']) {
		$r['error'] = (string)$g['error'];
	} else {
		$doc = json_decode((string)$g['body'], true);
		$err = is_array($doc) ? vcm_provider_values_validate($doc) : array(vcm_t('Not a JSON document.'));
		if ($err) {
			$r['error'] = implode(' ', array_slice($err, 0, 3));
		} else {
			config_set_path(VCM_CFG . '/provider_values_dl', base64_encode(json_encode($doc)));
			$r['ok'] = true;
			$r['count'] = count($doc['providers']);
		}
	}
	config_set_path(VCM_CFG . '/provider_values_status', date('Y-m-d H:i') . ': ' . ($r['ok'] ?
		vcm_t('%d providers', $r['count']) : vcm_t('Error: %s', $r['error'])));
	write_config('VPN Client Manager: provider values fetched');
	return $r;
}

/* Known values by provider name (case-insensitive) or by endpoint host name */
function vcm_provider_value_find($name, $endpoint_host = '') {
	$name = strtolower(trim((string)$name));
	$host = strtolower(rtrim(trim((string)$endpoint_host), '.'));
	foreach (vcm_provider_values() as $p) {
		if ($name !== '') {
			foreach ($p['names'] as $n) {
				if (strtolower($n) === $name) {
					return $p;
				}
			}
		}
		if ($host !== '') {
			foreach ($p['endpoint_domains'] as $d) {
				$d = strtolower($d);
				if ($host === $d || substr($host, -strlen($d) - 1) === '.' . $d) {
					return $p;
				}
			}
		}
	}
	return null;
}

/* ---------- providers ---------- */

function vcm_providers() {
	$out = array();
	foreach (vcm_list_get('providers') as $p) {
		$p['notes'] = vcm_text_decode($p['notes'] ?? '');
		$out[] = $p;
	}
	return $out;
}

/* Writes the provider list (notes encoded) */
function vcm_providers_store($rows) {
	foreach ($rows as $i => $p) {
		$rows[$i]['notes'] = vcm_text_encode($p['notes'] ?? '');
	}
	vcm_list_set('providers', $rows);
}

function vcm_provider($id) {
	foreach (vcm_providers() as $p) {
		if (($p['id'] ?? '') === $id) {
			return $p;
		}
	}
	return null;
}

function vcm_provider_validate($p) {
	$e = array();
	$id = (string)($p['id'] ?? '');
	$name = trim((string)($p['name'] ?? ''));
	$short = strtoupper(trim((string)($p['short'] ?? '')));
	if ($name === '' || vcm_sanitize_name($name) !== $name) {
		$e[] = vcm_t('Provider name: only letters, digits and underscore, starting with a letter.');
	}
	if (!preg_match('/^[A-Z0-9]{2,6}$/', $short)) {
		$e[] = vcm_t('Short name: 2-6 letters or digits.');
	}
	foreach (vcm_providers() as $o) {
		if (($o['id'] ?? '') === $id) {
			continue;
		}
		if ($name !== '' && strcasecmp($o['name'] ?? '', $name) === 0) {
			$e[] = vcm_t('A provider named "%s" already exists.', $name);
		}
		if ($short !== '' && strcasecmp($o['short'] ?? '', $short) === 0) {
			$e[] = vcm_t('Short name "%s" is already used by provider %s.', $short, $o['name'] ?? '');
		}
	}
	$pat = (string)($p['pattern'] ?? '');
	if ($pat !== '' && @preg_match($pat, '') === false) {
		$e[] = vcm_t('Name pattern is not a valid regular expression.');
	}
	return $e;
}

/* Creates (no id) or replaces a provider; returns its id. Validation is up to the caller. */
function vcm_provider_save($p) {
	$rows = vcm_providers();
	$id = (string)($p['id'] ?? '');
	$row = array(
		'id' => $id,
		'name' => trim((string)($p['name'] ?? '')),
		'short' => strtoupper(trim((string)($p['short'] ?? ''))),
		'pattern' => (string)($p['pattern'] ?? ''),
		'notes' => trim((string)($p['notes'] ?? '')),
	);
	$found = false;
	if ($id !== '') {
		foreach ($rows as $i => $o) {
			if (($o['id'] ?? '') === $id) {
				$rows[$i] = $row;
				$found = true;
			}
		}
	}
	if (!$found) {
		$row['id'] = $id = vcm_next_id('p');
		$rows[] = $row;
	}
	vcm_providers_store($rows);
	write_config("VPN Client Manager: provider {$row['name']} saved");
	return $id;
}

function vcm_provider_delete($id) {
	$p = vcm_provider($id);
	if ($p === null) {
		return array(vcm_t('Unknown provider.'));
	}
	$n = count(vcm_entries($id));
	if ($n > 0) {
		return array(vcm_t('Provider %s still has %d entries.', $p['name'], $n));
	}
	vcm_providers_store(array_filter(vcm_providers(), function ($o) use ($id) {
		return ($o['id'] ?? '') !== $id;
	}));
	write_config("VPN Client Manager: provider {$p['name']} deleted");
	return array();
}

/* ---------- entries (accounts of a provider) ---------- */

function vcm_entry_defaults() {
	return array(
		'id' => '', 'provider' => '', 'suffix' => '',
		'ovpn_user' => '', 'ovpn_pass' => '',
		'wg_privkey' => '', 'wg_address' => '',
		'key_validity_days' => '', 'expiry_date' => '',
		'warn_mode' => 'off', 'warn_days' => '',
		'last_vlans' => '', 'last_vlans_mode' => 'same',
	);
}

function vcm_entries($provider = null) {
	$out = array();
	foreach (vcm_list_get('entries') as $e) {
		if ($provider === null || ($e['provider'] ?? '') === $provider) {
			$out[] = array_merge(vcm_entry_defaults(), $e);
		}
	}
	return $out;
}

function vcm_entry($id) {
	foreach (vcm_entries() as $e) {
		if ($e['id'] === $id) {
			return $e;
		}
	}
	return null;
}

/* "<provider>_<suffix>", e.g. Privado_Home */
function vcm_entry_name($e) {
	$p = vcm_provider($e['provider'] ?? '');
	return ($p['name'] ?? '?') . '_' . ($e['suffix'] ?? '');
}

function vcm_valid_date($d) {
	return preg_match('/^(\d{4})-(\d{2})-(\d{2})$/', (string)$d, $m) && checkdate((int)$m[2], (int)$m[3], (int)$m[1]);
}

function vcm_entry_validate($e) {
	$e = array_merge(vcm_entry_defaults(), $e);
	$err = array();
	$p = vcm_provider($e['provider']);
	if ($p === null) {
		$err[] = vcm_t('Unknown provider.');
	}
	$suffix = trim((string)$e['suffix']);
	if ($suffix === '' || !preg_match('/^[A-Za-z0-9_]+$/', $suffix)) {
		$err[] = vcm_t('Entry name: only letters, digits and underscore.');
	} elseif ($p !== null) {
		foreach (vcm_entries($e['provider']) as $o) {
			if ($o['id'] !== $e['id'] && strcasecmp($o['suffix'], $suffix) === 0) {
				$err[] = vcm_t('An entry "%s" already exists.', vcm_entry_name($o));
			}
		}
	}
	if ($e['key_validity_days'] !== '' && !ctype_digit((string)$e['key_validity_days'])) {
		$err[] = vcm_t('Key validity must be empty or a whole number of days (0 or more).');
	}
	if ($e['expiry_date'] !== '' && !vcm_valid_date($e['expiry_date'])) {
		$err[] = vcm_t('Expiry date must be a valid date (YYYY-MM-DD).');
	}
	switch ($e['warn_mode']) {
	case 'off':
		break;
	case 'days':
		if (!ctype_digit((string)$e['warn_days']) || (int)$e['warn_days'] < 1) {
			$err[] = vcm_t('Warn after: enter a number of days (1 or more).');
		}
		break;
	case 'date':
		if ($e['expiry_date'] === '') {
			$err[] = vcm_t('Warning by expiry date needs an expiry date.');
		}
		break;
	default:
		$err[] = vcm_t('Unknown warning mode.');
	}
	return $err;
}

/*
 * Creates (no id) or updates an entry; returns its id. Fields that are not
 * given keep their stored value; an empty OpenVPN password keeps the stored one.
 */
function vcm_entry_save($e) {
	$rows = vcm_list_get('entries');
	$id = (string)($e['id'] ?? '');
	$idx = null;
	foreach ($rows as $i => $o) {
		if ($id !== '' && ($o['id'] ?? '') === $id) {
			$idx = $i;
		}
	}
	$old = ($idx !== null) ? array_merge(vcm_entry_defaults(), $rows[$idx]) : vcm_entry_defaults();
	$row = $old;
	foreach (vcm_entry_defaults() as $k => $v) {
		if ($k !== 'id' && array_key_exists($k, $e)) {
			/* a password may begin or end with a space */
			$row[$k] = ($k === 'ovpn_pass') ? (string)$e[$k] : trim((string)$e[$k]);
		}
	}
	if (($e['ovpn_pass'] ?? '') === '') {
		$row['ovpn_pass'] = $old['ovpn_pass'];
	}
	if ($idx === null) {
		$row['id'] = $id = vcm_next_id('e');
		$rows[] = $row;
	} else {
		$rows[$idx] = $row;
	}
	vcm_list_set('entries', $rows);
	write_config('VPN Client Manager: entry ' . vcm_entry_name($row) . ' saved');
	return $id;
}

function vcm_entry_delete($id) {
	$e = vcm_entry($id);
	if ($e === null) {
		return array(vcm_t('Unknown entry.'));
	}
	$n = 0;
	foreach (vcm_tunnels() as $t) {
		if (($t['entry'] ?? '') === $id) {
			$n++;
		}
	}
	if ($n > 0) {
		return array(vcm_t('Entry %s is still used by %d tunnels.', vcm_entry_name($e), $n));
	}
	vcm_list_set('entries', array_filter(vcm_list_get('entries'), function ($o) use ($id) {
		return ($o['id'] ?? '') !== $id;
	}));
	write_config('VPN Client Manager: entry ' . vcm_entry_name($e) . ' deleted');
	return array();
}

/* ---------- tunnels (created from phase 3 on) ---------- */

function vcm_tunnels() {
	return vcm_list_get('tunnels');
}

function vcm_tunnel($id) {
	foreach (vcm_tunnels() as $t) {
		if (($t['id'] ?? '') === $id) {
			return $t;
		}
	}
	return null;
}

/* Stores a tunnel record (new id t<N> when empty); no write_config. Returns the id. */
function vcm_tunnel_save($t) {
	$rows = vcm_tunnels();
	$id = (string)($t['id'] ?? '');
	foreach ($rows as $i => $o) {
		if ($id !== '' && ($o['id'] ?? '') === $id) {
			$rows[$i] = $t;
			vcm_list_set('tunnels', $rows);
			return $id;
		}
	}
	$t['id'] = $id = ($id !== '') ? $id : vcm_next_id('t');
	$rows[] = $t;
	vcm_list_set('tunnels', $rows);
	return $id;
}

/* Tunnel owning an object: kind gw (gateway name), if (interface key), wg (tun_wgN), vpnid */
function vcm_tunnel_by_object($kind, $value) {
	$field = array('gw' => 'gw_name', 'if' => 'if_key', 'wg' => 'wg_name', 'vpnid' => 'ovpn_vpnid')[$kind] ?? '';
	foreach (vcm_tunnels() as $t) {
		if ($field !== '' && strcasecmp((string)($t[$field] ?? ''), (string)$value) === 0 && (string)$value !== '') {
			return $t;
		}
	}
	return null;
}

/* ---------- package install / deinstall ---------- */

/* Adds missing settings with their defaults; existing values stay */
function vcm_install() {
	$cur = config_get_path(VCM_CFG . '/settings', array());
	if (!is_array($cur)) {
		$cur = array();
	}
	$new = array_merge(vcm_settings_defaults(), $cur);
	$cron = config_get_path('cron', array());
	if ($new !== $cur) {
		config_set_path(VCM_CFG . '/settings', $new);
	}
	/* an update removes the old package (and its cron job) first */
	vcm_pool_cron_sync(false);
	/* tunnels of older versions: the current state becomes their target state */
	$base = vcm_soll_baseline();
	/* pool IPs stored by 0.5.0 under a key pfSense reads as a list */
	$moved = (bool)vcm_pool_legacy();
	if ($moved) {
		vcm_pool_set(vcm_pool());
	}
	if ($new !== $cur || $base > 0 || $moved || config_get_path('cron', array()) !== $cron) {
		write_config('VPN Client Manager: installed');
	}
	return true;
}

/*
 * Deinstall keeps everything: settings, providers, entries and all tunnels,
 * interfaces, gateways and NAT rules the package created (they may be in use).
 */
function vcm_deinstall() {
	vcm_batch_remove_all();
	/* the cron job would call a script that is gone */
	vcm_call('install_cron_job', VCM_CRON_CMD, false);
	log_error('VPN Client Manager removed. Its settings and all tunnels, interfaces, gateways and NAT rules it created were kept.');
	return true;
}
