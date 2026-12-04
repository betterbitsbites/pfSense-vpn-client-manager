<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$day = function ($n) { return date('Y-m-d', strtotime(date('Y-m-d') . " {$n} days")); };
$t = vcm_tunnels()[0];
$t['key_date'] = $day(-40);
vcm_tunnel_save($t);
$set = function ($f) {
	ob_start();
	vcm_entry_save(array_merge(array('id' => 'e1'), $f));
	ob_end_clean();
};
$w = function () { return vcm_key_warning(vcm_tunnels()[0]); };

$set(array('warn_mode' => 'off', 'warn_days' => '', 'expiry_date' => ''));
check($w() === null, 'off: no warning');
$set(array('warn_mode' => 'days', 'warn_days' => '30'));
check(($w()['level'] ?? '') === 'warning' && strpos($w()['text'], '40') !== false, 'days: key older than 30 days');
$set(array('warn_mode' => 'days', 'warn_days' => '60'));
check($w() === null, 'days: key younger than 60 days');
$set(array('warn_mode' => 'date', 'expiry_date' => $day(30)));
check($w() === null, 'date: far away');
$set(array('warn_mode' => 'date', 'expiry_date' => $day(10)));
check(($w()['level'] ?? '') === 'warning' && strpos($w()['text'], $day(10)) !== false, 'date: within 14 days');
$set(array('warn_mode' => 'date', 'expiry_date' => $day(-1)));
check(($w()['level'] ?? '') === 'danger' && strpos($w()['text'], $day(-1)) !== false, 'date: expired');
$o = render_page('vpn_vcm_overview.php', array(), array(), $GLOBALS['config']);
check(strpos($o, 'label-danger">' . htmlspecialchars(vcm_t('expired on %s', $day(-1)))) !== false, 'overview shows the warning');
