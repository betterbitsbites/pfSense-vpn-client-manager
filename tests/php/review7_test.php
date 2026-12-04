<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$k0 = config_get_path('installedpackages/wireguard/tunnels/item/0/privatekey');
ob_start();
vcm_entry_save(array('id' => 'e1', 'wg_privkey' => $k0, 'wg_address' => '10.64.0.2/32'));
ob_end_clean();
$t = vcm_tunnels()[0];
$new = base64_encode(str_repeat("\x11", 32));

// I1: new tunnel address with the new key
check(vcm_creds_changed(vcm_entry('e1'), array('ovpn_user' => 'u1', 'wg_address' => '10.70.1.5/32')) === array('wg'), 'address alone counts as a change');
$p = vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => $new, 'wg_address' => '10.70.1.5'));
check($p['errors'] === array(), 'plan ok');
check(($p['paths']["interfaces/{$t['if_key']}"]['ipaddr'] ?? '') === '10.70.1.5' && ($p['paths']["interfaces/{$t['if_key']}"]['subnet'] ?? '') === '32', 'interface gets the new address');
$gw = null;
foreach ($p['paths']['gateways/gateway_item'] ?? array() as $g) {
	$gw = ($g['name'] === $t['gw_name']) ? $g : $gw;
}
check(($gw['gateway'] ?? '') === '10.70.1.5', 'gateway gets the new address');
check(($p['tunnels'][0]['wg_address'] ?? '') === '10.70.1.5/32' && $p['entry']['wg_address'] === '10.70.1.5/32', 'tunnel record and entry');
check(in_array($t['if_key'], $p['reload']['if'] ?? array(), true), 'interface reconfigured');
check(vcm_creds_plan('e1', array('wg_privkey' => $new, 'wg_address' => '10.70.1.5/40'))['errors'] !== array(), 'bad address refused');
$p = vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => $new, 'wg_address' => ''));
check(!isset($p['paths']["interfaces/{$t['if_key']}"]) && $p['entry']['wg_address'] === '10.64.0.2/32', 'empty address keeps it');
ob_start();
vcm_paths_execute(vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'wg_privkey' => $new, 'wg_address' => '10.70.1.5/32')), 'x');
ob_end_clean();
$marks = 0;
foreach (vcm_tunnels() as $x) {
	$marks += count(vcm_soll_diff($x));
}
check($marks === 0 && config_get_path("interfaces/{$t['if_key']}/ipaddr") === '10.70.1.5', 'written without manual-change marks');

// I2: passwords are not trimmed
$cfg = $GLOBALS['config'];
$post = array('save_entry' => '1', 'id' => 'e1', 'provider' => 'p1', 'suffix' => 'Home', 'ovpn_user' => 'u1', 'ovpn_pass' => '  lead ',
	'key_validity_days' => '300', 'expiry_date' => '', 'warn_mode' => 'off', 'warn_days' => '', 'wg_privkey_new' => '', 'wg_address_new' => '');
$o = render_page('vpn_vcm_providers.php', $post, array(), $cfg);
preg_match('/token=([0-9a-f]{16})/', $o, $m);
render_page('vpn_vcm_providers.php', array('execute_creds' => '1', 'token' => $m[1] ?? ''), array(), $cfg);
check(($GLOBALS['page_cfg']['openvpn']['openvpn-client'][0]['auth_pass'] ?? '') === '  lead ', 'password with spaces kept');
ob_start();
vcm_entry_save(array('id' => 'e1', 'ovpn_pass' => ' x '));
ob_end_clean();
check(vcm_entry('e1')['ovpn_pass'] === ' x ', 'entry save keeps spaces in the password');

// M1: key field shown again after an error
$o = render_page('vpn_vcm_providers.php', array_merge($post, array('ovpn_pass' => '', 'wg_privkey_new' => 'nokey')), array(), $cfg);
check(strpos($o, 'ERRORS:') !== false && strpos($o, 'name="wg_privkey_new"') !== false && strpos($o, 'name="wg_address_new"') !== false, 'key fields after an error');

// M3: nothing to do → no write
$tok = vcm_stash_save(array('eid' => 'e1', 'in' => array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => ''), 'extra' => array()));
$o = render_page('vpn_vcm_providers.php', array('execute_creds' => '1', 'token' => $tok), array(), $GLOBALS['config']);
check($GLOBALS['page_cfg'] === null && strpos($o, 'ERRORS:') !== false, 'empty plan not executed');
