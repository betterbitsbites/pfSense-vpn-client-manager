<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$cfg = $GLOBALS['config'];
$pw = 'p&<"x y';
$post = array('save_entry' => '1', 'id' => 'e1', 'provider' => 'p1', 'suffix' => 'Home', 'ovpn_user' => 'u1', 'ovpn_pass' => $pw,
	'key_validity_days' => '300', 'expiry_date' => '', 'warn_mode' => 'days', 'warn_days' => '30', 'wg_privkey_new' => '');

// save with a new password → confirmation, nothing written yet
$o = render_page('vpn_vcm_providers.php', $post, array(), $cfg);
check(preg_match('/HEADER: Location: vpn_vcm_providers\.php\?act=creds&token=([0-9a-f]{16})/', $o, $m) === 1, 'redirect to the confirmation');
check($GLOBALS['page_cfg'] === null, 'nothing written before the confirmation');
$tok = $m[1] ?? '';
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'creds', 'token' => $tok), $cfg);
check(strpos($o, 'OpenVPN client') !== false && strpos($o, 'name="execute_creds"') !== false && strpos($o, $tok) !== false, 'confirmation lists the client');
check(strpos($o, 'x y') === false && strpos($o, htmlspecialchars($pw)) === false, 'password not in the page');

// execute
$o = render_page('vpn_vcm_providers.php', array('execute_creds' => '1', 'token' => $tok), array(), $cfg);
$c = $GLOBALS['page_cfg'];
$e = null;
foreach ($c['installedpackages']['vpnclientmanager']['entries']['item'] ?? array() as $r) {
	$e = ($r['id'] === 'e1') ? $r : $e;
}
check(($c['openvpn']['openvpn-client'][0]['auth_pass'] ?? '') === $pw, 'password written into the client');
check(($e['ovpn_pass'] ?? '') === $pw && ($e['warn_mode'] ?? '') === 'days' && ($e['warn_days'] ?? '') === '30', 'entry saved with the other fields');
check(strpos($o, 'INFO[success]') !== false && strpos($o, 'x y') === false, 'success message, no password');

// second execute: stash gone, nothing written
$o = render_page('vpn_vcm_providers.php', array('execute_creds' => '1', 'token' => $tok), array(), $cfg);
check($GLOBALS['page_cfg'] === null && strpos($o, 'ERRORS:') !== false, 'second execute refused');

// no credential change → saved directly
$p2 = array_merge($post, array('ovpn_pass' => '', 'warn_days' => '40'));
$o = render_page('vpn_vcm_providers.php', $p2, array(), $cfg);
check(strpos($o, 'act=creds') === false && $GLOBALS['page_cfg'] !== null, 'saved directly without a credential change');

// invalid new WireGuard key → error, nothing written
$o = render_page('vpn_vcm_providers.php', array_merge($post, array('ovpn_pass' => '', 'wg_privkey_new' => 'nokey')), array(), $cfg);
check($GLOBALS['page_cfg'] === null && strpos($o, 'ERRORS:') !== false, 'invalid key refused');

// form: shared-key field only for entries with a shared key
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'entry', 'id' => 'e1'), $cfg);
check(strpos($o, 'wg_privkey_new') === false, 'no key field without a shared key');
$cfg2 = $cfg;
foreach ($cfg2['installedpackages']['vpnclientmanager']['entries']['item'] as $i => $r) {
	$cfg2['installedpackages']['vpnclientmanager']['entries']['item'][$i]['wg_privkey'] = $cfg['installedpackages']['wireguard']['tunnels']['item'][0]['privatekey'];
}
$o = render_page('vpn_vcm_providers.php', array(), array('act' => 'entry', 'id' => 'e1'), $cfg2);
check(strpos($o, 'wg_privkey_new') !== false && strpos($o, $cfg['installedpackages']['wireguard']['tunnels']['item'][0]['privatekey']) === false, 'key field shown, stored key not in the page');
