<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';

// I7: the form shows the IPs that will be set; typed values survive a refusal
vcm_test_two_tunnels();
vcm_pool_set(array(array('ip' => '9.9.9.4'), array('ip' => '9.9.9.5')));
$cfg = $GLOBALS['config'];
$a = 't1';
$b = 't2';
$o = render_page('vpn_vcm_overview.php', array(), array('monitor' => "$a,$b"), $cfg);
check(!preg_match($bad, $o) && preg_match("/name=\"mon\\[$a\\]\"[^>]*>.*?<option value=\"9\\.9\\.9\\.4\" selected/s", $o) === 1 && preg_match("/name=\"mon\\[$b\\]\"[^>]*>.*?<option value=\"9\\.9\\.9\\.5\" selected/s", $o) === 1, 'I7: distinct free IPs pre-selected');
$o = render_page('vpn_vcm_overview.php', array('execute_monitor' => '1', 'mon' => array($a => 'x', $b => '9.9.9.5')), array('monitor' => "$a,$b"), $cfg);
check(strpos($o, 'WRITE_CONFIG') === false && strpos($o, "name=\"mon_other[$a]\" value=\"x\"") !== false, 'I7: typed values kept after refusal');
