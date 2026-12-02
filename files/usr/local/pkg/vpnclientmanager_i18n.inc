<?php
/*
 * vpnclientmanager_i18n.inc
 *
 * Translation for the VPN Client Manager. Texts are written in English; if
 * the pfSense GUI language is German (System > General Setup > Language
 * starts with "de"), the German dictionary below is used.
 * Licensed under the Apache License, Version 2.0
 */

function vcm_lang() {
	static $lang = null;
	if ($lang === null) {
		$l = function_exists('config_get_path') ? (string)config_get_path('system/language', '') : '';
		$lang = (stripos($l, 'de') === 0) ? 'de' : 'en';
	}
	return $lang;
}

/* Translate; further arguments are inserted with sprintf */
function vcm_t($en, ...$args) {
	$s = $en;
	if (vcm_lang() === 'de') {
		$d = vcm_dict_de();
		if (isset($d[$en])) {
			$s = $d[$en];
		}
	}
	return $args ? vsprintf($s, $args) : $s;
}

/* Tab bar of all package pages, in the order of the concept */
function vcm_tabs($active) {
	$all = array(
		'overview' => array(vcm_t('Overview'), 'vpn_vcm_overview.php'),
		'providers' => array(vcm_t('Providers'), 'vpn_vcm_providers.php'),
		'settings' => array(vcm_t('Settings'), 'vpn_vcm_settings.php'),
	);
	$tabs = array();
	foreach ($all as $k => $t) {
		$tabs[] = array($t[0], $k === $active, $t[1]);
	}
	display_top_tabs($tabs);
}

function vcm_dict_de() {
	static $d = null;
	if ($d !== null) {
		return $d;
	}
	$d = array(
		'%d tunnels' => '%d Tunnel',
		'%s must contain {LOC}.' => '%s muss {LOC} enthalten.',
		'%s: only letters, digits, underscore and the placeholders {T}, {LOC}, {SHORT} are allowed.' => '%s: Erlaubt sind nur Buchstaben, Ziffern, Unterstrich und die Platzhalter {T}, {LOC}, {SHORT}.',
		'Daily' => 'Täglich',
		'File name' => 'Dateiname',
		'Gateway name template' => 'Vorlage Gateway-Name',
		'Interface name template' => 'Vorlage Interface-Name',
		'Invalid location code table.' => 'Ungültige Standort-Kürzeltabelle.',
		'Monthly' => 'Monatlich',
		'Name prefix: only letters, digits and underscore, starting with a letter.' => 'Namenspräfix: nur Buchstaben, Ziffern und Unterstrich, beginnend mit einem Buchstaben.',
		'Off' => 'Aus',
		'Overview' => 'Übersicht',
		'Prefix + number' => 'Präfix + Nummer',
		'Provider values URL must start with http:// or https://.' => 'Die URL für Anbieterwerte muss mit http:// oder https:// beginnen.',
		'Providers' => 'Anbieter',
		'Server / endpoint' => 'Server / Endpoint',
		'Settings' => 'Einstellungen',
		'Unknown naming method.' => 'Unbekannte Namensmethode.',
		'Unknown update interval.' => 'Unbekanntes Update-Intervall.',
		'Weekly' => 'Wöchentlich',
	);
	return $d;
}
