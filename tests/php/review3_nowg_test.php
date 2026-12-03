<?php
// env: NO_WG=1
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u', 'ovpn_pass' => 'p'));
ob_end_clean();
$b = vcm_batch_create('e1', array(array('name' => 'de-fra.conf', 'content' => file_get_contents("$F/de-fra.conf")),
	array('name' => 'us_nyc.ovpn', 'content' => file_get_contents("$F/us_nyc.ovpn"))));
check(!vcm_wg_available(), 'I3 WireGuard package missing');
check(count(preg_grep('/WireGuard package/', vcm_batch_errors($b))) === 1, 'I3 WireGuard rows blocked');
$b['rows'][0]['include'] = false;
check(vcm_batch_errors($b) === array(), 'I3 OpenVPN alone still possible');
