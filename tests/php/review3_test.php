<?php
// env: DEFAULT_GW=GW_WANDVB
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';

// C1: only harmless directives go to custom options
$ov = "client\ndev tun\nproto udp\nremote vpn.example.test 1194\nauth-user-pass\nroute-up \"/bin/sh -c 'id'\"\nplugin /x.so\ntls-verify /bin/x\n"
	. "learn-address /bin/x\nstatus /tmp/s\nmssfix 1400\nreneg-sec 0\nauth-nocache\nverify-x509-name srv name\nmssfix 1300; route-up /bin/x\n"
	. "<ca>\n-----BEGIN CERTIFICATE-----\nAA\n-----END CERTIFICATE-----\n</ca>\n";
$p = vcm_parse_ovpn($ov);
check($p['custom'] === array('mssfix 1400', 'reneg-sec 0', 'auth-nocache', 'verify-x509-name srv name'), 'C1 only allowed directives kept (got ' . json_encode($p['custom']) . ')');
check(in_array('Not taken over (only known safe options are passed to OpenVPN): route-up, plugin, tls-verify, learn-address, status, mssfix.', $p['warnings'], true), 'C1 dropped directives in one note');
check(count(preg_grep('/;/', $p['custom'])) === 0, 'C1 no semicolons');

// I4 / I5 / I6: OpenVPN defaults like OpenVPN itself
$entry = array_merge(vcm_entry_defaults(), array('ovpn_user' => 'u', 'ovpn_pass' => 'p'));
$p['auth'] = '';
check(vcm_build_ovpn_client($p, $entry, 1, 'ca', '', 'x', true)['digest'] === 'SHA1', 'I4 no auth line -> SHA1');
$p['tls'] = array('mode' => 'auth', 'key' => 'K', 'direction' => '');
check(vcm_build_ovpn_client($p, $entry, 1, 'ca', '', 'x', true)['tlsauth_keydir'] === '2', 'I5 tls-auth without direction -> both');
$p['tls'] = array('mode' => 'crypt', 'key' => 'K', 'direction' => '');
check(vcm_build_ovpn_client($p, $entry, 1, 'ca', '', 'x', true)['tlsauth_keydir'] === 'default', 'I5 tls-crypt keeps default');
$p['compress'] = 'lzo no';
$c = vcm_build_ovpn_client($p, $entry, 1, 'ca', '', 'x', true);
check($c['allow_compression'] === 'asym' && $c['compression'] === 'no', 'I6 comp-lzo no keeps framing');
$p['compress'] = 'compress';
$c = vcm_build_ovpn_client($p, $entry, 1, 'ca', '', 'x', true);
check($c['allow_compression'] === 'asym' && $c['compression'] === 'none', 'I6 bare compress keeps framing');

// M1: NAT rules are IPv4
list($a, $b) = vcm_nat_rules_for('lan', 'opt5', '[VCM:t1]', 'LAN');
check(($a['ipprotocol'] ?? '') === 'inet' && ($b['ipprotocol'] ?? '') === 'inet', 'M1 ipprotocol inet');

// setup for plan/execute tests
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u1', 'ovpn_pass' => 'pw1'));
ob_end_clean();
config_set_path('gateways/gateway_item', array(array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic')));
function mk($name, $content = null) {
	global $F;
	$b = vcm_batch_create('e1', array(array('name' => $name, 'content' => $content ?? file_get_contents("$F/$name"))));
	$b['rows'][0]['include'] = true;
	vcm_batch_save($b);
	return $b;
}

// I1: names taken after the preview was saved
$b = mk('de-fra.conf');
$gws = config_get_path('gateways/gateway_item');
config_set_path('gateways/gateway_item', array_merge($gws, array(array('name' => 'GWV4_WVPN_FRA_PRIV', 'interface' => 'opt2', 'gateway' => '10.9.9.9'))));
$pl = vcm_batch_plan($b);
check(count(preg_grep('/GWV4_WVPN_FRA_PRIV/', $pl['errors'])) === 1, 'I1 gateway name taken meanwhile is an error');
config_set_path('gateways/gateway_item', $gws);
config_set_path('interfaces/opt2/descr', 'I_WVPN_FRA_PRIV');
$pl = vcm_batch_plan($b);
check(count(preg_grep('/I_WVPN_FRA_PRIV/', $pl['errors'])) === 1, 'I1 interface name taken meanwhile is an error');
config_set_path('interfaces/opt2/descr', 'GUEST');

// M3: one unbound restart, interfaces without reloadall
$GLOBALS['vcm_call_log'] = array();
ob_start();
$res = vcm_batch_execute(mk('de-fra.conf'));
ob_end_clean();
$log = implode("\n", $GLOBALS['vcm_call_log']);
check($res['ok'] && strpos($log, 'interface_configure(["opt3",false])') !== false && substr_count($log, 'services_unbound_configure(') === 1, 'M3 interface_configure without reloadall, unbound once');

// M4: update keeps user's gateway tuning
$gws = config_get_path('gateways/gateway_item');
foreach ($gws as $i => $g) {
	if ($g['name'] === 'GWV4_WVPN_FRA_PRIV') {
		$gws[$i]['latencyhigh'] = '900';
	}
}
config_set_path('gateways/gateway_item', $gws);
$pl = vcm_batch_plan(mk('de-fra.conf'));
$g = array_column($pl['paths']['gateways/gateway_item'], null, 'name')['GWV4_WVPN_FRA_PRIV'];
check(($g['latencyhigh'] ?? '') === '900', 'M4 update keeps gateway tuning');

// I2: update refuses objects that no longer belong to the tunnel
$if = config_get_path('interfaces/opt3');
config_set_path('interfaces/opt3', array('descr' => 'NEWVLAN', 'if' => 'em1.50', 'enable' => '', 'ipaddr' => '10.0.50.1', 'subnet' => '24'));
$pl = vcm_batch_plan(mk('de-fra.conf'));
check($pl['errors'] !== array() && !isset($pl['paths']['interfaces/opt3']), 'I2 foreign interface not overwritten');
config_set_path('interfaces/opt3', $if);
$gws = config_get_path('gateways/gateway_item');
foreach ($gws as $i => $g) {
	if ($g['name'] === 'GWV4_WVPN_FRA_PRIV') {
		$gws[$i]['descr'] = 'taken over by user';
	}
}
config_set_path('gateways/gateway_item', $gws);
check(vcm_batch_plan(mk('de-fra.conf'))['errors'] !== array(), 'I2 gateway without marker refused');
