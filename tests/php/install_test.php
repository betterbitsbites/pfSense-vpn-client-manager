<?php
require_once(__DIR__ . '/_boot.php');

// install_on_empty
ob_start(); vcm_install(); $o = ob_get_clean();
check(config_get_path(VCM_CFG . '/settings') === vcm_settings_defaults(), 'install creates default settings');
check(strpos($o, 'WRITE_CONFIG:') !== false, 'install writes config');

// install_keeps_settings
config_set_path(VCM_CFG . '/settings/name_prefix', 'NET');
ob_start(); vcm_install(); $o = ob_get_clean();
check(config_get_path(VCM_CFG . '/settings/name_prefix') === 'NET', 'install keeps existing settings');
check(strpos($o, 'WRITE_CONFIG:') === false, 'no write when nothing changed');
config_del_path(VCM_CFG . '/settings/gw_template');
ob_start(); vcm_install(); $o = ob_get_clean();
check(config_get_path(VCM_CFG . '/settings/gw_template') === 'GWV4_{T}VPN_{LOC}_{SHORT}' && strpos($o, 'WRITE_CONFIG:') !== false, 'install adds missing keys');

// deinstall_keeps_config
vcm_list_set('providers', array(array('id' => 'p1', 'name' => 'X', 'short' => 'XX')));
$before = config_get_path(VCM_CFG);
ob_start(); vcm_deinstall(); $o = ob_get_clean();
check(config_get_path(VCM_CFG) === $before, 'deinstall keeps config');
check(strpos($o, 'WRITE_CONFIG:') === false && strpos($o, 'LOG:') !== false, 'deinstall only logs');
