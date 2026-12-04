<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels(array('de-fra.conf', 'ch.zrh.wg.conf'));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'enable', 'ids' => 't2'), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'confirm=enable&amp;ids=t2&amp;switch=1') !== false, 'switch offered as link');
$o = render_page('vpn_vcm_overview.php', array('execute' => '1'), array('confirm' => 'enable', 'ids' => 't2', 'switch' => '1'), $cfg);
$after = $GLOBALS['page_cfg'];
check(substr_count($o, 'WRITE_CONFIG:') === 1 && !isset($after['interfaces']['opt3']['enable']) && isset($after['interfaces']['opt4']['enable']), 'switched');
// bad input
$o = render_page('vpn_vcm_overview.php', array(), array('confirm' => 'format', 'ids' => '../x'), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'name="execute"') === false, 'bad action ignored');
// german
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg, array('VCM_LANG' => 'de_DE'));
check(!preg_match($bad, $o) && strpos($o, 'Deaktivieren') !== false, 'german');
