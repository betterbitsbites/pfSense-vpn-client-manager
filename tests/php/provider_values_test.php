<?php
require_once(__DIR__ . '/_boot.php');

// builtin_valid
$doc = json_decode(file_get_contents($W . '/vpnclientmanager_providers.json'), true);
check(is_array($doc) && vcm_provider_values_validate($doc) === array(), 'builtin list valid');
check(count(vcm_provider_values()) >= 17, 'at least 17 providers');
foreach (array('mullvad', 'proton', 'nordvpn', 'surfshark', 'expressvpn', 'pia', 'cyberghost', 'ivpn', 'windscribe',
	'airvpn', 'hideme', 'purevpn', 'ipvanish', 'privado', 'torguard', 'perfectprivacy', 'azirevpn') as $id) {
	$found = false;
	foreach (vcm_provider_values() as $p) {
		$found = $found || $p['id'] === $id;
	}
	check($found, "provider $id present");
}

// find_by_name
check((vcm_provider_value_find('privadovpn')['short'] ?? '') === 'PRIV', 'find PrivadoVPN by name');
check((vcm_provider_value_find('Privado')['short'] ?? '') === 'PRIV', 'find Privado by name');
check(vcm_provider_value_find('NoSuchVPN') === null, 'unknown name');

// find_by_endpoint
$s = vcm_provider_value_find('', 'de-fra.prod.surfshark.com');
check(($s['id'] ?? '') === 'surfshark' && $s['key_validity_days'] === 7, 'find Surfshark by endpoint');
check(vcm_provider_value_find('', 'evilsurfshark.com') === null, 'no match on partial domain');
check((vcm_provider_value_find('', 'SURFSHARK.COM')['id'] ?? '') === 'surfshark', 'exact domain, case-insensitive');

// hideme_per_connection
check(vcm_provider_value_find('hide.me')['key_validity_days'] === 0, 'hide.me per connection');

// validate_rejects
$bad = $doc;
$bad['providers'][1]['short'] = $bad['providers'][0]['short'];
check(count(vcm_provider_values_validate($bad)) >= 1, 'duplicate short rejected');
$bad = $doc;
$bad['providers'][0]['key_validity_days'] = '7';
check(count(vcm_provider_values_validate($bad)) >= 1, 'string validity rejected');
$bad = $doc;
$bad['version'] = 2;
check(count(vcm_provider_values_validate($bad)) >= 1, 'wrong version rejected');
$bad = $doc;
unset($bad['providers'][0]['names']);
check(count(vcm_provider_values_validate($bad)) >= 1, 'missing field rejected');
$bad = $doc;
$bad['providers'][0]['confidence'] = 'maybe';
check(count(vcm_provider_values_validate($bad)) >= 1, 'bad confidence rejected');
