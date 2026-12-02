<?php
// env: VCM_LANG=de_DE
require_once(__DIR__ . '/_boot.php');
check(vcm_lang() === 'de', 'language de');
check(vcm_t('Settings') === 'Einstellungen', 'de dict');
check(vcm_t('%d tunnels', 3) === '3 Tunnel', 'de sprintf');
ob_start(); vcm_tabs('settings'); $o = ob_get_clean();
check(strpos($o, '[Einstellungen]') !== false, 'active tab german');
check(strpos($o, '>Anbieter<') !== false, 'providers tab german');
