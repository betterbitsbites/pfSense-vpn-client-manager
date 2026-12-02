<?php
require_once(__DIR__ . '/_boot.php');

// builtin
check(vcm_location_city('fra') === 'Frankfurt', 'FRA');
check(vcm_location_city('AMS') === 'Amsterdam', 'AMS');
check(vcm_location_city('LON') === 'London', 'LON metro');
check(vcm_location_city('NYC') === 'New York', 'NYC metro');
check(vcm_location_city('ZRH') === 'Zurich', 'ZRH');
check(vcm_location_city('QQQ') === null, 'unknown code');
check(count(vcm_location_builtin()) >= 150, 'at least 150 codes');
$bad = array_filter(array_keys(vcm_location_builtin()), function ($k) { return !preg_match('/^[A-Z0-9]{2,8}$/', $k); });
check(!$bad, 'builtin codes well-formed');

// countries
check(vcm_country_name('de') === 'Germany', 'DE');
check(vcm_country_name('UK') === 'United Kingdom' && vcm_country_name('GB') === 'United Kingdom', 'UK/GB');
check(vcm_country_name('CH') === 'Switzerland', 'CH');
check(vcm_country_name('XX') === null, 'unknown country');
check(count(vcm_country_names()) >= 249, 'full ISO list');

// parse_user_errors
$r = vcm_location_parse_user("# own\nFRA=Frankfurt am Main\nFRA Frankfurt\n=Berlin\nTOOLONGCODE1=X\nmuc=Munich  # comment\n\n");
check($r['table'] === array('FRA' => 'Frankfurt am Main', 'MUC' => 'Munich'), 'valid lines taken');
check(count($r['errors']) === 3, 'three errors');
check(strpos($r['errors'][0], '3') !== false, 'error names line number');
check(vcm_location_parse_user('')['errors'] === array(), 'empty text ok');

// user_overrides_builtin
config_set_path(VCM_CFG . '/settings', array('location_codes' => "FRA=Frankfurt am Main\nXYZ1=Testcity"));
check(vcm_location_city('FRA') === 'Frankfurt am Main', 'user overrides builtin');
check(vcm_location_city('xyz1') === 'Testcity', 'user adds code');

// settings_validate_codes
$d = vcm_settings_defaults();
check(count(vcm_settings_validate(array_merge($d, array('location_codes' => "FRA Frankfurt\n=X")))) === 2, 'settings validation uses parser');
