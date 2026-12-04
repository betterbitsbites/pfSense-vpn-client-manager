<?php
require_once(__DIR__ . '/_boot.php');
/* deleting many tunnels takes long on the box: the web server gave up and PHP
   stopped before write_config. The write must finish without a time limit and
   even when the browser connection is gone. */
vcm_test_two_tunnels();
set_time_limit(30);
ignore_user_abort(false);
ob_start();
vcm_paths_execute(vcm_action_plan('delete', array('t1', 't2')), 'test');
ob_end_clean();
check(ini_get('max_execution_time') === '0', 'no time limit while writing');
check(ignore_user_abort() === 1, 'continues when the browser gives up');
check(vcm_tunnels() === array(), 'deleted');
