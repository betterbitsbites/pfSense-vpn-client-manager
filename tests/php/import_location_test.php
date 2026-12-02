<?php
require_once(__DIR__ . '/_boot.php');

function loc($f, $pat = '') {
	$r = vcm_location_detect($f, $pat);
	return $r['country'] . '/' . $r['city_code'] . '/' . $r['city'] . '/' . $r['status'];
}
$cases = array(
	'de-fra.conf' => 'DE/FRA/Frankfurt/full',
	'DE_FRA.ovpn' => 'DE/FRA/Frankfurt/full',
	'us.nyc.wg.conf' => 'US/NYC/New York/full',
	'uk-lon-01.conf' => 'GB/LON/London/full',
	'nl-amsterdam.ovpn' => 'NL/AMS/Amsterdam/full',
	'us-new-york-02.conf' => 'US/NYC/New York/full',
	'fra-001.conf' => '/FRA/Frankfurt/full',
	'fra01.conf' => '/FRA/Frankfurt/full',
	'de-xyz.conf' => 'DE///country',
	'random.ovpn' => '///none',
	'ch-zrh_udp.ovpn' => 'CH/ZRH/Zurich/full',
	'Germany-Frankfurt.ovpn' => 'DE/FRA/Frankfurt/full',
	'Frankfurt-DE.conf' => 'DE/FRA/Frankfurt/full',
	'united-kingdom_manchester.ovpn' => 'GB/MAN/Manchester/full',
	'us-washington.conf' => 'US/WAS/Washington/full',
	'de-udp-server.conf' => 'DE///country',
	'usa-nyc.conf' => 'US/NYC/New York/full',
	'de-leipzig.conf' => 'DE/LEI/Leipzig/guess',
);
foreach ($cases as $f => $want) {
	$got = loc($f);
	check($got === $want, "$f -> $want" . ($got !== $want ? " (got $got)" : ''));
}
// own pattern with named groups
check(loc('berlin-srv3-de.conf', '/^(?<city>\w+)-srv\d+-(?<country>\w\w)$/') === 'DE/BER/Berlin/full', 'named pattern');
check(loc('de-srv3-fra.conf', '/^(\w\w)-srv\d+-(\w+)$/') === 'DE/FRA/Frankfurt/full', 'numbered pattern');
check(loc('de-fra.conf', '/^nomatch$/') === 'DE/FRA/Frankfurt/full', 'pattern without match falls back');
// own codes from the settings
config_set_path(VCM_CFG . '/settings', array('location_codes' => 'XYZ=Testcity'));
check(loc('de-xyz.conf') === 'DE/XYZ/Testcity/full', 'own code');
// review I2: domain parts are not a city; unknown city words are only a guess
check(loc('de1012.nordvpn.com.udp.ovpn') === 'DE///country', 'nordvpn domain ignored');
check(loc('node-de-12.protonvpn.net.udp.ovpn') === 'DE///country', 'protonvpn domain ignored');
check(loc('us-free-01.protonvpn.net.udp.ovpn') === 'US///country', 'free server with domain');
check(vcm_location_detect('to-be-removed.conf')['status'] === 'guess', 'unknown city word is a guess');
