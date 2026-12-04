<?php
require_once(__DIR__ . '/_boot.php');
/* the new monitor IP is chosen from a list of the free pool IPs; another IP can still be typed */
vcm_test_two_tunnels();
vcm_pool_set(array(array('ip' => '9.9.9.4', 'descr' => 'Quad9'), array('ip' => '9.9.9.5'), array('ip' => '1.1.1.1', 'descr' => 'Cloudflare')));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array('monitor' => 't1'), $cfg);
check(preg_match('/<select[^>]*name="mon\[t1\]"/', $o) === 1, 'select per tunnel');
check(strpos($o, '<option value="1.1.1.1">1.1.1.1 – Cloudflare</option>') !== false && strpos($o, '<option value="9.9.9.4" selected>9.9.9.4 – Quad9</option>') !== false, 'free pool IPs with description, first pre-selected');
check(strpos($o, '<option value="">') !== false && strpos($o, 'name="mon_other[t1]"') !== false, 'next free and other-IP field');
// choosing from the list
render_page('vpn_vcm_overview.php', array('execute_monitor' => '1', 'mon' => array('t1' => '1.1.1.1'), 'mon_other' => array('t1' => '')), array('monitor' => 't1'), $cfg);
$gw = array_values(array_filter($GLOBALS['page_cfg']['gateways']['gateway_item'], function ($g) { return $g['name'] === vcm_tunnel('t1')['gw_name']; }));
check(($gw[0]['monitor'] ?? '') === '1.1.1.1', 'chosen IP set');
// the typed IP wins
render_page('vpn_vcm_overview.php', array('execute_monitor' => '1', 'mon' => array('t1' => '1.1.1.1'), 'mon_other' => array('t1' => '8.8.4.4')), array('monitor' => 't1'), $cfg);
$gw = array_values(array_filter($GLOBALS['page_cfg']['gateways']['gateway_item'], function ($g) { return $g['name'] === vcm_tunnel('t1')['gw_name']; }));
check(($gw[0]['monitor'] ?? '') === '8.8.4.4', 'typed IP wins');
