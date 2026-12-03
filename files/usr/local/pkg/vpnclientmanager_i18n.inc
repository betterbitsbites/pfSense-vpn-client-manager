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
		'import' => array(vcm_t('Import'), 'vpn_vcm_import.php'),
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
		'%d built-in codes (IATA airport and city codes)' => '%d eingebaute Kürzel (IATA-Flughafen- und Städtecodes)',
		'%d days' => '%d Tage',
		'%d tunnels' => '%d Tunnel',
		'%s must contain {LOC}.' => '%s muss {LOC} enthalten.',
		'%s: keys are valid only briefly (%s). The provider is hardly suitable for permanent use on pfSense.' => '%s: Schlüssel gelten nur kurz (%s). Der Anbieter ist für den Dauerbetrieb auf der pfSense kaum geeignet.',
		'%s: only letters, digits, underscore and the placeholders {T}, {LOC}, {SHORT} are allowed.' => '%s: Erlaubt sind nur Buchstaben, Ziffern, Unterstrich und die Platzhalter {T}, {LOC}, {SHORT}.',
		'2-6 letters or digits, used in gateway and interface names (e.g. PRIV in GW_WVPNFRA_PRIV). Leave empty for known providers to use the built-in short name.' => '2–6 Buchstaben oder Ziffern, wird in Gateway- und Interface-Namen verwendet (z. B. PRIV in GW_WVPNFRA_PRIV). Bei bekannten Anbietern leer lassen, um das eingebaute Kürzel zu verwenden.',
		'A provider named "%s" already exists.' => 'Ein Anbieter „%s“ existiert bereits.',
		'Actions' => 'Aktionen',
		'Add a provider and an entry' => 'Anbieter und Eintrag anlegen',
		'Add entry' => 'Eintrag hinzufügen',
		'Add provider' => 'Anbieter hinzufügen',
		'After switching the mode, click "Update preview".' => 'Nach dem Umschalten auf „Vorschau aktualisieren“ klicken.',
		'All WireGuard files share one key and the address %s – the key will be stored with the entry.' => 'Alle WireGuard-Dateien haben denselben Schlüssel und die Adresse %s – der Schlüssel wird beim Eintrag gespeichert.',
		'Already imported' => 'Schon importiert',
		'An entry "%s" already exists.' => 'Ein Eintrag „%s“ existiert bereits.',
		'Append _WG or _OVPN to the tunnel description' => '_WG bzw. _OVPN an die Tunnel-Beschreibung anhängen',
		'Before the tunnels can be created:' => 'Bevor die Tunnel angelegt werden können:',
		'Built-in codes' => 'Eingebaute Kürzel',
		'Cancel import' => 'Import abbrechen',
		'City' => 'Stadt',
		'City %s is only guessed from the file name – please check.' => 'Stadt %s ist aus dem Dateinamen nur geraten – bitte prüfen.',
		'City code' => 'Stadtkürzel',
		'Client certificate and key must be given together.' => 'Client-Zertifikat und Schlüssel müssen zusammen angegeben sein.',
		'Country' => 'Land',
		'Create' => 'Anlegen',
		'Create a provider and an entry first.' => 'Lege zuerst einen Anbieter und einen Eintrag an.',
		'Create additionally' => 'Zusätzlich neu anlegen',
		'Creating tunnels follows in version 0.3.0.' => 'Das Anlegen der Tunnel folgt in Version 0.3.0.',
		'Daily' => 'Täglich',
		'Days the keys of this provider stay valid (0 = per connection, empty = unknown or unlimited).' => 'Tage, die die Schlüssel dieses Anbieters gültig bleiben (0 = pro Verbindung, leer = unbekannt oder unbegrenzt).',
		'Delete entry' => 'Eintrag löschen',
		'Delete provider' => 'Anbieter löschen',
		'Description' => 'Beschreibung',
		'Directive %s is ignored on pfSense.' => 'Direktive %s wird auf der pfSense ignoriert.',
		'E.g. Privado. Letters, digits and underscore. Becomes the first part of the entry names (Privado_Home).' => 'Z. B. Privado. Buchstaben, Ziffern und Unterstrich. Wird der erste Teil der Eintragsnamen (Privado_Home).',
		'Edit entry' => 'Eintrag bearbeiten',
		'Edit entry %s' => 'Eintrag %s bearbeiten',
		'Edit provider' => 'Anbieter bearbeiten',
		'Empty = unknown or unlimited.' => 'Leer = unbekannt oder unbegrenzt.',
		'Endpoint %s is an IPv6 address (IPv4 only in this version).' => 'Endpoint %s ist eine IPv6-Adresse (diese Version unterstützt nur IPv4).',
		'Endpoint port is invalid.' => 'Der Endpoint-Port ist ungültig.',
		'Entries' => 'Einträge',
		'Entry' => 'Eintrag',
		'Entry %s deleted.' => 'Eintrag %s gelöscht.',
		'Entry %s is still used by %d tunnels.' => 'Eintrag %s wird noch von %d Tunneln benutzt.',
		'Entry %s saved.' => 'Eintrag %s gespeichert.',
		'Entry name' => 'Eintragsname',
		'Entry name: only letters, digits and underscore.' => 'Eintragsname: nur Buchstaben, Ziffern und Unterstrich.',
		'expires %s' => 'läuft ab am %s',
		'Expiry date' => 'Ablaufdatum',
		'Expiry date must be a valid date (YYYY-MM-DD).' => 'Das Ablaufdatum muss ein gültiges Datum sein (JJJJ-MM-TT).',
		'File' => 'Datei',
		'File %s referenced by %s was not uploaded.' => 'Die von %2$s referenzierte Datei %1$s wurde nicht hochgeladen.',
		'File name' => 'Dateiname',
		'Files' => 'Dateien',
		'Freely chosen part after the provider name, e.g. Home for Privado_Home. Typically one entry per account.' => 'Frei wählbarer Teil hinter dem Anbieternamen, z. B. Home für Privado_Home. Typisch ist ein Eintrag pro Account.',
		'Gateway name' => 'Gateway-Name',
		'Gateway name %s is already taken.' => 'Gateway-Name %s ist schon vergeben.',
		'Gateway name template' => 'Vorlage Gateway-Name',
		'How often lists (provider values, monitoring pool) are fetched. Updates only add and mark, they never remove anything.' => 'Wie oft Listen (Anbieterwerte, Monitoring-Pool) abgerufen werden. Updates fügen nur hinzu und markieren, sie entfernen nie etwas.',
		'How the description of a new tunnel is formed. All names can be edited in the import preview.' => 'Wie die Beschreibung eines neuen Tunnels gebildet wird. Alle Namen sind in der Import-Vorschau editierbar.',
		'Import' => 'Import',
		'Import files for this entry' => 'Dateien für diesen Eintrag importieren',
		'Import VPN files' => 'VPN-Dateien importieren',
		'Interface name' => 'Interface-Name',
		'Interface name %s is already taken.' => 'Interface-Name %s ist schon vergeben.',
		'Interface name template' => 'Vorlage Interface-Name',
		'Invalid location code table.' => 'Ungültige Standort-Kürzeltabelle.',
		'IPv6 address %s is ignored (IPv4 only in this version).' => 'IPv6-Adresse %s wird ignoriert (diese Version unterstützt nur IPv4).',
		'Key validity' => 'Schlüssel-Gültigkeit',
		'Key validity (days)' => 'Schlüssel-Gültigkeit (Tage)',
		'Key validity must be empty or a whole number of days (0 or more).' => 'Die Schlüssel-Gültigkeit muss leer oder eine ganze Zahl von Tagen (0 oder mehr) sein.',
		'Known provider values' => 'Bekannte Anbieterwerte',
		'Known providers:' => 'Bekannte Anbieter:',
		'Known value for %s: %d days.' => 'Bekannter Wert für %s: %d Tage.',
		'Known value for this provider: %d days (0 = per connection).' => 'Bekannter Wert für diesen Anbieter: %d Tage (0 = pro Verbindung).',
		'Leave empty to keep the stored password.' => 'Leer lassen, um das gespeicherte Passwort zu behalten.',
		'Location codes' => 'Standort-Kürzel',
		'Location codes, line %d: expected "CODE=City" with a code of 2-8 letters or digits.' => 'Standort-Kürzel, Zeile %d: erwartet „KÜRZEL=Stadt“ mit einem Kürzel aus 2–8 Buchstaben oder Ziffern.',
		'Location not detected – import only after confirmation.' => 'Standort nicht erkannt – Import nur nach Bestätigung.',
		'Monthly' => 'Monatlich',
		'More than %d files in one upload.' => 'Mehr als %d Dateien in einem Upload.',
		'MTU is not a number.' => 'MTU ist keine Zahl.',
		'Name' => 'Name',
		'Name pattern' => 'Namensmuster',
		'Name pattern is not a valid regular expression.' => 'Das Namensmuster ist kein gültiger regulärer Ausdruck.',
		'Name prefix: only letters, digits and underscore, starting with a letter.' => 'Namenspräfix: nur Buchstaben, Ziffern und Unterstrich, beginnend mit einem Buchstaben.',
		'Names' => 'Namen',
		'New entry for %s' => 'Neuer Eintrag für %s',
		'New provider' => 'Neuer Anbieter',
		'no' => 'nein',
		'No CA certificate found (inline <ca> or uploaded file).' => 'Kein CA-Zertifikat gefunden (eingebettet <ca> oder hochgeladene Datei).',
		'No entries yet.' => 'Noch keine Einträge.',
		'No files uploaded.' => 'Keine Dateien hochgeladen.',
		'No IPv4 tunnel address (Address) found.' => 'Keine IPv4-Tunneladresse (Address) gefunden.',
		'No managed tunnels yet. Import VPN files to get started.' => 'Noch keine verwalteten Tunnel. Importiere VPN-Dateien, um zu beginnen.',
		'No providers yet.' => 'Noch keine Anbieter.',
		'No remote server (remote) found.' => 'Kein Server (remote) gefunden.',
		'No server selected.' => 'Kein Server ausgewählt.',
		'No usable IPv4 remote left.' => 'Kein nutzbarer IPv4-Server (remote) übrig.',
		'No VLAN selected for %s.' => 'Kein VLAN für %s gewählt.',
		'No VLAN selected.' => 'Kein VLAN gewählt.',
		'Not a text file (e.g. a ZIP archive). Unpack archives before uploading.' => 'Keine Textdatei (z. B. ein ZIP-Archiv). Archive vor dem Hochladen entpacken.',
		'Not a WireGuard configuration with [Interface] and [Peer].' => 'Keine WireGuard-Konfiguration mit [Interface] und [Peer].',
		'Not a WireGuard or OpenVPN client configuration.' => 'Keine WireGuard- oder OpenVPN-Client-Konfiguration.',
		'Notes' => 'Hinweise',
		'Off' => 'Aus',
		'One line per code: CODE=City, e.g. FRA=Frankfurt am Main. Lines starting with # are comments. Own codes extend the built-in table and take precedence over it.' => 'Eine Zeile pro Kürzel: KÜRZEL=Stadt, z. B. FRA=Frankfurt am Main. Zeilen mit # sind Kommentare. Eigene Kürzel ergänzen die eingebaute Tabelle und haben Vorrang.',
		'Only one peer per file is supported.' => 'Pro Datei wird nur ein Peer unterstützt.',
		'OpenVPN password' => 'OpenVPN-Passwort',
		'OpenVPN user name' => 'OpenVPN-Benutzername',
		'Optional regular expression for the location in the file names of this provider, e.g. /^([a-z]{2})-([a-z]{3})/i (1st group = country, 2nd group = city code). Empty = built-in detection.' => 'Optionaler regulärer Ausdruck für den Standort in den Dateinamen dieses Anbieters, z. B. /^([a-z]{2})-([a-z]{3})/i (1. Gruppe = Land, 2. Gruppe = Städtekürzel). Leer = eingebaute Erkennung.',
		'Optional URL of a provider values list (JSON, same format as the built-in list). Leave empty to use only the built-in list.' => 'Optionale URL einer Anbieterwerte-Liste (JSON, gleiches Format wie die eingebaute Liste). Leer lassen, um nur die eingebaute Liste zu verwenden.',
		'Optional, for providers that state an expiry date (YYYY-MM-DD).' => 'Optional, für Anbieter, die ein Ablaufdatum nennen (JJJJ-MM-TT).',
		'Overview' => 'Übersicht',
		'Own codes' => 'Eigene Kürzel',
		'Peer Endpoint is missing.' => 'Endpoint des Peers fehlt.',
		'Peer PublicKey is missing or not a valid WireGuard key.' => 'PublicKey des Peers fehlt oder ist kein gültiger WireGuard-Schlüssel.',
		'per connection' => 'pro Verbindung',
		'Per tunnel' => 'Pro Tunnel',
		'PHP accepts at most %d files per upload. Further files may have been dropped – check the list and import the rest separately.' => 'PHP nimmt höchstens %d Dateien pro Upload an. Weitere Dateien wurden eventuell verworfen – Liste prüfen und den Rest getrennt importieren.',
		'PHP accepts at most %d files per upload; upload more files in several imports.' => 'PHP nimmt höchstens %d Dateien pro Upload an; mehr Dateien auf mehrere Importe verteilen.',
		'Prefix' => 'Präfix',
		'Prefix + number' => 'Präfix + Nummer',
		'PresharedKey is not a valid WireGuard key.' => 'PresharedKey ist kein gültiger WireGuard-Schlüssel.',
		'Preview for %s (%d servers)' => 'Vorschau für %s (%d Server)',
		'PrivateKey is missing or not a valid WireGuard key.' => 'PrivateKey fehlt oder ist kein gültiger WireGuard-Schlüssel.',
		'Provider' => 'Anbieter',
		'Provider %s deleted.' => 'Anbieter %s gelöscht.',
		'Provider %s saved.' => 'Anbieter %s gespeichert.',
		'Provider %s still has %d entries.' => 'Anbieter %s hat noch %d Einträge.',
		'Provider / entry' => 'Anbieter / Eintrag',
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
		'Providers and entries' => 'Anbieter und Einträge',
		'Remote %s is an IPv6 address and is skipped (IPv4 only in this version).' => 'Server %s ist eine IPv6-Adresse und wird übersprungen (diese Version unterstützt nur IPv4).',
		'Routing through the tunnel is set by your policy rules.' => 'Das Routing über den Tunnel bestimmen deine Policy-Regeln.',
		'Same for all tunnels' => 'Für alle Tunnel gleich',
		'Save' => 'Speichern',
		'Select all' => 'Alle auswählen',
		'Select all / none' => 'Alle / keine auswählen',
		'Select none' => 'Keine auswählen',
		'Server / endpoint' => 'Server / Endpoint',
		'Settings' => 'Einstellungen',
		'Settings saved.' => 'Einstellungen gespeichert.',
		'Several WireGuard (.conf) and OpenVPN (.ovpn) files, mixed. Add certificate or key files that the .ovpn files refer to. Nothing is created yet: a preview follows.' => 'Mehrere WireGuard- (.conf) und OpenVPN-Dateien (.ovpn), gemischt. Zertifikats- oder Schlüsseldateien, auf die die .ovpn-Dateien verweisen, mit hochladen. Noch wird nichts angelegt: Es folgt eine Vorschau.',
		'Short name' => 'Kürzel',
		'Short name "%s" is already used by provider %s.' => 'Kürzel „%s“ wird schon von Anbieter %s benutzt.',
		'Short name: 2-6 letters or digits.' => 'Kürzel: 2–6 Buchstaben oder Ziffern.',
		'Skip' => 'Überspringen',
		'TAP devices (dev tap) are not supported.' => 'TAP-Geräte (dev tap) werden nicht unterstützt.',
		'Template for gateway names. {T} = W (WireGuard) or O (OpenVPN), {LOC} = location code (e.g. FRA, or the country code if the city is unknown), {SHORT} = short name of the provider. Example: GW_WVPNFRA_PRIV.' => 'Vorlage für Gateway-Namen. {T} = W (WireGuard) oder O (OpenVPN), {LOC} = Standort-Kürzel (z. B. FRA, oder der Ländercode, wenn die Stadt unbekannt ist), {SHORT} = Kürzel des Anbieters. Beispiel: GW_WVPNFRA_PRIV.',
		'Template for interface names, same placeholders. Example: I_WVPNFRA_PRIV. Names that are already taken get a number appended.' => 'Vorlage für Interface-Namen, gleiche Platzhalter. Beispiel: I_WVPNFRA_PRIV. Bereits vergebene Namen bekommen eine Nummer angehängt.',
		'The credentials file of auth-user-pass is not used; the user name and password of the entry are used instead.' => 'Die Zugangsdaten-Datei von auth-user-pass wird nicht benutzt; stattdessen gelten Benutzername und Passwort des Eintrags.',
		'The entry of this import no longer exists.' => 'Der Eintrag dieses Imports existiert nicht mehr.',
		'The file is empty.' => 'Die Datei ist leer.',
		'The file is larger than 1 MiB.' => 'Die Datei ist größer als 1 MiB.',
		'The provider account the servers belong to. Applies to all files of this upload.' => 'Der Anbieter-Account, zu dem die Server gehören. Gilt für alle Dateien dieses Uploads.',
		'These files were not imported:' => 'Diese Dateien wurden nicht importiert:',
		'These interfaces of the last choice no longer exist and were removed: %s' => 'Diese Interfaces der letzten Wahl gibt es nicht mehr, sie wurden entfernt: %s',
		'This import no longer exists or has expired. Please upload the files again.' => 'Dieser Import existiert nicht mehr oder ist abgelaufen. Bitte die Dateien erneut hochladen.',
		'Tunnel description' => 'Tunnel-Beschreibung',
		'Tunnels' => 'Tunnel',
		'Type' => 'Typ',
		'Type suffix' => 'Typkürzel',
		'unconfirmed' => 'unbestätigt',
		'Unknown entry.' => 'Unbekannter Eintrag.',
		'Unknown naming method.' => 'Unbekannte Namensmethode.',
		'Unknown provider.' => 'Unbekannter Anbieter.',
		'Unknown update interval.' => 'Unbekanntes Update-Intervall.',
		'Unknown warning mode.' => 'Unbekannte Warnart.',
		'Update existing' => 'Bestehenden aktualisieren',
		'Update interval' => 'Update-Intervall',
		'Update preview' => 'Vorschau aktualisieren',
		'Update URL' => 'Update-URL',
		'Upload and preview' => 'Hochladen und Vorschau',
		'Uploaded twice.' => 'Doppelt hochgeladen.',
		'Used by the method "Prefix + number".' => 'Wird von der Methode „Präfix + Nummer“ verwendet.',
		'VLANs' => 'VLANs',
		'VLANs for the outbound NAT rules' => 'VLANs für die Outbound-NAT-Regeln',
		'VPN Client Manager' => 'VPN Client Manager',
		'warn after %d days' => 'Warnung nach %d Tagen',
		'Warn after (days)' => 'Warnen nach (Tagen)',
		'Warn after a number of days' => 'Nach einer Anzahl Tage warnen',
		'Warn after: enter a number of days (1 or more).' => 'Warnen nach: Anzahl Tage angeben (1 oder mehr).',
		'Warn before the expiry date' => 'Vor dem Ablaufdatum warnen',
		'Warning' => 'Warnung',
		'Warning by expiry date needs an expiry date.' => 'Die Warnung zum Ablaufdatum braucht ein Ablaufdatum.',
		'Weekly' => 'Wöchentlich',
	);
	return $d;
}
