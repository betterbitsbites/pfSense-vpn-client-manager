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
		'A provider named "%s" already exists.' => 'Ein Anbieter „%s“ existiert bereits.',
		'An entry "%s" already exists.' => 'Ein Eintrag „%s“ existiert bereits.',
		'Daily' => 'Täglich',
		'Entry %s is still used by %d tunnels.' => 'Eintrag %s wird noch von %d Tunneln benutzt.',
		'Entry name: only letters, digits and underscore.' => 'Eintragsname: nur Buchstaben, Ziffern und Unterstrich.',
		'Expiry date must be a valid date (YYYY-MM-DD).' => 'Das Ablaufdatum muss ein gültiges Datum sein (JJJJ-MM-TT).',
		'File name' => 'Dateiname',
		'Gateway name template' => 'Vorlage Gateway-Name',
		'Interface name template' => 'Vorlage Interface-Name',
		'Invalid location code table.' => 'Ungültige Standort-Kürzeltabelle.',
		'Key validity must be empty or a whole number of days (0 or more).' => 'Die Schlüssel-Gültigkeit muss leer oder eine ganze Zahl von Tagen (0 oder mehr) sein.',
		'Location codes, line %d: expected "CODE=City" with a code of 2-8 letters or digits.' => 'Standort-Kürzel, Zeile %d: erwartet „KÜRZEL=Stadt“ mit einem Kürzel aus 2–8 Buchstaben oder Ziffern.',
		'Monthly' => 'Monatlich',
		'Name pattern is not a valid regular expression.' => 'Das Namensmuster ist kein gültiger regulärer Ausdruck.',
		'Name prefix: only letters, digits and underscore, starting with a letter.' => 'Namenspräfix: nur Buchstaben, Ziffern und Unterstrich, beginnend mit einem Buchstaben.',
		'Off' => 'Aus',
		'Overview' => 'Übersicht',
		'Prefix + number' => 'Präfix + Nummer',
		'Provider %s still has %d entries.' => 'Anbieter %s hat noch %d Einträge.',
		'Provider name: only letters, digits and underscore, starting with a letter.' => 'Anbietername: nur Buchstaben, Ziffern und Unterstrich, beginnend mit einem Buchstaben.',
		'Provider values %s: "%s" must be a list of texts.' => 'Anbieterwerte %s: „%s“ muss eine Liste von Texten sein.',
		'Provider values %s: "%s" must be a text.' => 'Anbieterwerte %s: „%s“ muss ein Text sein.',
		'Provider values %s: "%s" must be true or false.' => 'Anbieterwerte %s: „%s“ muss true oder false sein.',
		'Provider values %s: "%s" must not be empty.' => 'Anbieterwerte %s: „%s“ darf nicht leer sein.',
		'Provider values %s: confidence must be official, community or unknown.' => 'Anbieterwerte %s: confidence muss official, community oder unknown sein.',
		'Provider values %s: id "%s" is used twice.' => 'Anbieterwerte %s: id „%s“ ist doppelt.',
		'Provider values %s: invalid id.' => 'Anbieterwerte %s: ungültige id.',
		'Provider values %s: key validity must be a whole number of days or null.' => 'Anbieterwerte %s: Schlüssel-Gültigkeit muss eine ganze Zahl von Tagen oder null sein.',
		'Provider values %s: not an object.' => 'Anbieterwerte %s: kein Objekt.',
		'Provider values %s: short name "%s" is used twice.' => 'Anbieterwerte %s: Kürzel „%s“ ist doppelt.',
		'Provider values %s: short name must be 2-6 capital letters or digits.' => 'Anbieterwerte %s: Kürzel muss aus 2–6 Großbuchstaben oder Ziffern bestehen.',
		'Provider values URL must start with http:// or https://.' => 'Die URL für Anbieterwerte muss mit http:// oder https:// beginnen.',
		'Provider values: expected version 1 with a list "providers".' => 'Anbieterwerte: erwartet Version 1 mit einer Liste „providers“.',
		'Providers' => 'Anbieter',
		'Server / endpoint' => 'Server / Endpoint',
		'Settings' => 'Einstellungen',
		'Short name "%s" is already used by provider %s.' => 'Kürzel „%s“ wird schon von Anbieter %s benutzt.',
		'Short name: 2-6 letters or digits.' => 'Kürzel: 2–6 Buchstaben oder Ziffern.',
		'Unknown entry.' => 'Unbekannter Eintrag.',
		'Unknown naming method.' => 'Unbekannte Namensmethode.',
		'Unknown provider.' => 'Unbekannter Anbieter.',
		'Unknown update interval.' => 'Unbekanntes Update-Intervall.',
		'Unknown warning mode.' => 'Unbekannte Warnart.',
		'Warn after: enter a number of days (1 or more).' => 'Warnen nach: Anzahl Tage angeben (1 oder mehr).',
		'Warning by expiry date needs an expiry date.' => 'Die Warnung zum Ablaufdatum braucht ein Ablaufdatum.',
		'Weekly' => 'Wöchentlich',
	);
	return $d;
}
