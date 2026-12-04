<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels(array('de-fra.conf', 'ch.zrh.wg.conf', 'us_nyc.ovpn'));
/* second WireGuard tunnel gets an own key (as after a later import), target state follows */
config_set_path('installedpackages/wireguard/tunnels/item/1/privatekey', base64_encode(str_repeat("\x22", 32)));
$t2 = vcm_tunnels()[1];
vcm_soll_update(array(), array($t2['id'] => vcm_soll_actual($t2)));
$tun = config_get_path('installedpackages/wireguard/tunnels/item');
$k0 = $tun[0]['privatekey'];
check($k0 !== $tun[1]['privatekey'], 'fixture: two WireGuard tunnels with own keys');
ob_start();
vcm_entry_save(array('id' => 'e1', 'wg_privkey' => $k0));
ob_end_clean();
$e = vcm_entry('e1');

// changed kinds
check(vcm_creds_changed($e, array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => '')) === array(), 'nothing changed');
check(vcm_creds_changed($e, array('ovpn_user' => 'u1', 'ovpn_pass' => 'pw1', 'wg_privkey' => '')) === array(), 'same password = no change');
check(vcm_creds_changed($e, array('ovpn_user' => 'u2', 'ovpn_pass' => '', 'wg_privkey' => '')) === array('ovpn'), 'user changed');
check(vcm_creds_changed($e, array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => $k0)) === array(), 'same key = no change');

// OpenVPN password
$pw = 'p&<"x y';
$p = vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => $pw, 'wg_privkey' => ''));
check($p['errors'] === array() && $p['affected'] === 1, 'one client affected');
$cl = $p['paths']['openvpn/openvpn-client'] ?? array();
check(($cl[0]['auth_pass'] ?? '') === $pw && ($cl[0]['auth_user'] ?? '') === 'u1', 'new password in the client');
check(count($p['reload']['ovpn']) === 1 && ($p['reload']['ovpn'][0]['auth_pass'] ?? '') === $pw, 'client restarted');
check(!isset($p['paths']['installedpackages/wireguard/tunnels/item']) && $p['entry']['ovpn_pass'] === $pw, 'WireGuard untouched, entry gets the password');
check(strpos(json_encode($p['changes']), 'x y') === false, 'password not in the change list');
check(vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => ''))['affected'] === 0, 'no change, nothing affected');

// shared WireGuard key
$new = base64_encode(str_repeat("\x11", 32));
$p = vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => $new));
$wt = $p['paths']['installedpackages/wireguard/tunnels/item'] ?? array();
check($p['errors'] === array() && $p['affected'] === 1, 'one WireGuard tunnel affected');
check(($wt[0]['privatekey'] ?? '') === $new && ($wt[0]['publickey'] ?? '') === vcm_wg_pubkey($new), 'shared tunnel gets the new key');
check(($wt[1]['privatekey'] ?? '') === $tun[1]['privatekey'], 'tunnel with own key unchanged');
check($p['reload']['wg'] === array($tun[0]['name']) && $p['entry']['wg_privkey'] === $new, 'reload and entry');
check(count($p['tunnels']) === 1 && $p['tunnels'][0]['key_date'] === date('Y-m-d'), 'key date of the tunnel set');
check(strpos(json_encode($p['changes']), 'own key') !== false && strpos(json_encode($p['changes']), $new) === false, 'own-key tunnel named, key not shown');
check(vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => '', 'wg_privkey' => 'nokey'))['errors'] !== array(), 'invalid key refused');
check(vcm_creds_plan('e9', array())['errors'] !== array(), 'unknown entry refused');

// execute: written, restarted, no manual mark
$p = vcm_creds_plan('e1', array('ovpn_user' => 'u1', 'ovpn_pass' => $pw, 'wg_privkey' => $new));
ob_start();
vcm_paths_execute($p, 'test');
ob_end_clean();
check(config_get_path('openvpn/openvpn-client/0/auth_pass') === $pw && config_get_path('installedpackages/wireguard/tunnels/item/0/privatekey') === $new, 'written');
check(vcm_entry('e1')['ovpn_pass'] === $pw && vcm_entry('e1')['wg_privkey'] === $new, 'entry stored');
$log = implode(' ', $GLOBALS['vcm_call_log']);
check(strpos($log, 'openvpn_resync') !== false && strpos($log, 'wg_resync') !== false, 'restarted');
$marks = 0;
foreach (vcm_tunnels() as $t) {
	$marks += count(vcm_soll_diff($t));
}
check($marks === 0, 'no manual-change marks after the package wrote the credentials');

// stash
$tok = vcm_stash_save(array('a' => 'secret'));
check(preg_match('/^[0-9a-f]{16}$/', $tok) === 1 && (vcm_stash_load($tok)['a'] ?? '') === 'secret', 'stash round trip');
check((fileperms(VCM_IMPORT_DIR . "/creds_{$tok}.json") & 0777) === 0600, 'stash 0600');
check(vcm_stash_load('../../etc/passwd') === null && vcm_stash_load('0123456789abcdef') === null, 'bad token');
vcm_stash_delete($tok);
check(vcm_stash_load($tok) === null, 'deleted');
