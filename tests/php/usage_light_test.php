<?php
require_once(__DIR__ . '/_boot.php');
/* overview: traffic light per tunnel – green used and on, yellow on but unused, red off */
vcm_test_two_tunnels();
$t1 = vcm_tunnel('t1');
$t2 = vcm_tunnel('t2');
config_set_path('filter/rule', array(array('interface' => 'lan', 'gateway' => $t1['gw_name'], 'descr' => 'LAN via VPN')));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(preg_match('/vcm-light-green[^>]*title="[^"]*LAN via VPN/', $o) === 1, 't1 green with the usage as tooltip');
check(strpos($o, 'vcm-light-yellow') !== false, 't2 yellow (on, unused)');
unset($cfg['interfaces'][$t2['if_key']]['enable']);
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(strpos($o, 'vcm-light-red') !== false && strpos($o, 'vcm-light-yellow') === false, 't2 red when off');
check(strpos($o, vcm_t('green: used and on')) !== false, 'legend');
