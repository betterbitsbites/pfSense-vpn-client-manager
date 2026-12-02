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

const VCM_VERSION = '0.1.0';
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
		'gw_template' => 'GW_{T}VPN{LOC}_{SHORT}',
		'if_template' => 'I_{T}VPN{LOC}_{SHORT}',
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
				$out[$k] = (string)$s[$k];
			}
		}
	}
	return $out;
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
	}
	return $e;
}

function vcm_settings_save($s) {
	$out = array();
	foreach (vcm_settings_defaults() as $k => $v) {
		$out[$k] = isset($s[$k]) ? trim((string)$s[$k]) : $v;
	}
	config_set_path(VCM_CFG . '/settings', $out);
	write_config('VPN Client Manager: settings saved');
}

/* ---------- tunnels (created from phase 3 on) ---------- */

function vcm_tunnels() {
	return vcm_list_get('tunnels');
}
