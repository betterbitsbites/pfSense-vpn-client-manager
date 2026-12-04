<?php
require_once(__DIR__ . '/_boot.php');

// settings_defaults_on_empty_config
$s = vcm_settings();
check($s === vcm_settings_defaults(), 'defaults on empty config');
check($s['naming_method'] === 'filename' && $s['update_interval'] === 'weekly' && $s['name_prefix'] === 'VPN', 'default values');
check($s['gw_template'] === 'GWV4_{T}VPN_{LOC}_{SHORT}' && $s['if_template'] === 'I_{T}VPN_{LOC}_{SHORT}', 'default templates');
check($s['type_suffix'] === '' && $s['location_codes'] === '' && $s['provider_values_url'] === '', 'default empties');

// settings_partial_merge
config_set_path(VCM_CFG . '/settings', array('name_prefix' => 'NET', 'junk' => 'x'));
$s = vcm_settings();
check($s['name_prefix'] === 'NET' && $s['naming_method'] === 'filename', 'partial merge');
check(!isset($s['junk']), 'unknown key dropped');

// settings_validate
$d = vcm_settings_defaults();
check(vcm_settings_validate($d) === array(), 'defaults valid');
check(count(vcm_settings_validate(array_merge($d, array('naming_method' => 'foo')))) === 1, 'bad naming_method');
check(count(vcm_settings_validate(array_merge($d, array('provider_values_url' => 'ftp://x')))) === 1, 'bad url');
check(count(vcm_settings_validate(array_merge($d, array('provider_values_url' => 'https://example.org/p.json')))) === 0, 'good url');
check(count(vcm_settings_validate(array_merge($d, array('name_prefix' => 'a b')))) === 1, 'bad prefix');
check(count(vcm_settings_validate(array_merge($d, array('update_interval' => 'hourly')))) === 1, 'bad interval');
check(count(vcm_settings_validate(array_merge($d, array('gw_template' => 'GW_{T}VPN')))) === 1, 'template without LOC');
check(count(vcm_settings_validate(array_merge($d, array('if_template' => 'I-{LOC}')))) === 1, 'template bad char');
check(count(vcm_settings_validate(array_merge($d, array('if_template' => 'I_{LOC}_{FOO}')))) === 1, 'template unknown placeholder');

// settings_save_writes_config
ob_start();
vcm_settings_save(array_merge($d, array('name_prefix' => 'NET', 'evil' => '1')));
$o = ob_get_clean();
check(strpos($o, 'WRITE_CONFIG: VPN Client Manager: settings saved') !== false, 'save writes config');
check(!array_key_exists('evil', config_get_path(VCM_CFG . '/settings')), 'unknown key not saved');
check(vcm_settings()['name_prefix'] === 'NET', 'saved value read back');
