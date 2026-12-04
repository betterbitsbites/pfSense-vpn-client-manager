<?php
require_once(__DIR__ . '/_boot.php');
/* steps that take long are written to the system log, to find what is slow on the box */
function vcm_test_step() { usleep(20000); }
$err = array();
ob_start();
$GLOBALS['vcm_slow_step'] = 0.01;
vcm_reload_step($err, 'vcm_test_step');
$GLOBALS['vcm_slow_step'] = 5;
vcm_reload_step($err, 'vcm_test_step');
$o = ob_get_clean();
check(substr_count($o, 'LOG: VPN Client Manager: vcm_test_step took') === 1, 'slow step logged once');
