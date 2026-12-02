<?php
require_once(__DIR__ . '/_boot.php');
check(vcm_lang() === 'en', 'language en');
check(vcm_t('Settings') === 'Settings', 'en passthrough');
check(vcm_t('%d tunnels', 3) === '3 tunnels', 'sprintf');
check(vcm_t('100%% sure') === '100%% sure', 'no sprintf without args');
ob_start(); vcm_tabs('settings'); $o = ob_get_clean();
check(strpos($o, '[Settings]') !== false, 'active tab marked');
check(strpos($o, '>Overview<') !== false && strpos($o, '>Providers<') !== false, 'other tabs present');
check(strpos($o, 'Overview') < strpos($o, 'Providers') && strpos($o, 'Providers') < strpos($o, 'Settings'), 'tab order');
