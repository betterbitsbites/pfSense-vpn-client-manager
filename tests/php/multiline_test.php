<?php
require_once(__DIR__ . '/_boot.php');
// Multi-line values must be stored without line breaks (pfSense's XML parser trims
// text chunks at line breaks when it re-reads config.xml).
ob_start(); vcm_settings_save(array_merge(vcm_settings_defaults(), array('location_codes' => "FRA=Frankfurt\nMUC=Munich"))); ob_end_clean();
$raw = config_get_path(VCM_CFG . '/settings/location_codes');
check(strpos($raw, "\n") === false, 'location codes stored without line breaks');
check(vcm_settings()['location_codes'] === "FRA=Frankfurt\nMUC=Munich", 'location codes read back with line breaks');
check(vcm_location_city('MUC') === 'Munich', 'second line still works');
config_set_path(VCM_CFG . '/settings/location_codes', 'FRA=Old');
check(vcm_settings()['location_codes'] === 'FRA=Old', 'plain legacy value still read');

ob_start(); vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV', 'pattern' => '', 'notes' => "line1\nline2")); ob_end_clean();
$raw = config_get_path(VCM_CFG . '/providers/item/0/notes');
check(strpos($raw, "\n") === false, 'provider notes stored without line breaks');
check(vcm_provider('p1')['notes'] === "line1\nline2", 'provider notes read back');
check(vcm_providers()[0]['notes'] === "line1\nline2", 'provider list decodes notes');
