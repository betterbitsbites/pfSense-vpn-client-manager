<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';

// warnings: route/route-ipv6 ignored (routing), persist-remote-ip kept
$p = vcm_parse_ovpn("client\ndev tun\nremote vpn.example.test 1194\npersist-remote-ip\nroute 10.0.0.0 255.0.0.0\nroute 172.16.0.0 255.240.0.0\nroute-ipv6 ::/0\n");
check(in_array('persist-remote-ip', $p['custom'], true), 'persist-remote-ip kept');
check(in_array('Ignored on pfSense: route, route-ipv6. Routing through the tunnel is set by your policy rules.', $p['warnings'], true), 'route lines: one note with routing hint');
check(count(preg_grep('/safe options/', $p['warnings'])) === 0 && count($p['warnings']) === 1, 'no safety warning for route lines, one note');
$q = vcm_parse_ovpn("client\ndev tun\nremote vpn.example.test 1194\nverb 3\nroute-delay 5\n");
check($q['warnings'] === array('Ignored on pfSense: verb, route-delay.'), 'ignored directives without routing hint');

ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan'));
ob_end_clean();
$cfg = $GLOBALS['config'];
$up = array('files' => array(array('name' => 'us_nyc.ovpn', 'content' => file_get_contents("$F/us_nyc.ovpn"))));
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $up);
preg_match('/batch=([0-9a-f]{16})/', $o, $m);
$id = $m[1];

// credentials in the preview; Create always clickable
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $id), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'name="ovpn_user"') !== false && strpos($o, 'name="ovpn_pass"') !== false, 'credential fields in preview');
check(preg_match('/<button[^>]*name="create"[^>]*>/', $o, $bm) === 1 && strpos($bm[0], 'disabled') === false, 'create clickable despite errors');

$b = vcm_batch_load($id);
$post = array('create' => '1', 'vlan_mode' => 'same', 'vlans' => array('lan'), 'key_validity_days' => '', 'ovpn_user' => 'alice', 'ovpn_pass' => 'pw-secret');
foreach ($b['rows'] as $i => $r) {
	$post['include'][$i] = 'yes';
	foreach (array('city_code', 'descr', 'gw_name', 'if_name', 'dup_action', 'monitor') as $f) {
		$post[$f][$i] = $r[$f] ?? '';
	}
}
$o = render_page('vpn_vcm_import.php', $post, array('batch' => $id), $cfg);
check(strpos($o, "batch=$id&confirm=1") !== false, 'credentials from preview: confirmation');
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $id), $cfg);
check(strpos($o, 'pw-secret') === false && strpos($o, 'value="alice"') !== false, 'password never echoed');
$o = render_page('vpn_vcm_import.php', array('execute' => '1'), array('batch' => $id, 'confirm' => '1'), $cfg);
$after = $GLOBALS['page_cfg'];
$c = $after['openvpn']['openvpn-client'][0] ?? array();
check(($c['auth_user'] ?? '') === 'alice' && ($c['auth_pass'] ?? '') === 'pw-secret', 'client gets credentials');
$e = $after['installedpackages']['vpnclientmanager']['entries']['item'][0];
check(($e['ovpn_user'] ?? '') === 'alice' && ($e['ovpn_pass'] ?? '') === 'pw-secret' && substr_count($o, 'WRITE_CONFIG:') === 1, 'entry stores credentials, one write');

// create with errors goes back to the preview with the inputs saved
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $up);
preg_match('/batch=([0-9a-f]{16})/', $o, $m);
$post['vlans'] = array();
unset($post['ovpn_user'], $post['ovpn_pass']);
$o = render_page('vpn_vcm_import.php', $post, array('batch' => $m[1]), $cfg);
check(strpos($o, 'confirm=1') === false && strpos($o, "HEADER: Location: vpn_vcm_import.php?batch={$m[1]}") !== false, 'errors: back to preview');
