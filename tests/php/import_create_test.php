<?php
// env: DEFAULT_GW=GW_WANDVB
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u1', 'ovpn_pass' => 'pw-secret'));
ob_end_clean();
config_set_path('gateways/gateway_item', array(array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic')));
$cfg = $GLOBALS['config'];
$up = array('files' => array(
	array('name' => 'de-fra.conf', 'content' => file_get_contents("$F/de-fra.conf")),
	array('name' => 'us_nyc.ovpn', 'content' => file_get_contents("$F/us_nyc.ovpn")),
));
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $up);
preg_match('/batch=([0-9a-f]{16})/', $o, $m);
$id = $m[1];

// monitor_column / default_gw_box / create enabled
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $id), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'name="monitor[0]"') !== false, 'monitor column');
check(strpos($o, 'name="set_default_gw"') !== false && strpos($o, 'name="default_gw_shown"') !== false && strpos($o, 'GW_WANDVB') !== false, 'default gateway box');
check(preg_match('/<button[^>]*name="create"[^>]*>/', $o, $bm) === 1 && strpos($bm[0], 'disabled') === false, 'create enabled');
check(strpos($o, 'hybrid') !== false, 'nat mode change announced');

// create_redirects_to_confirm (with monitor input)
$b = vcm_batch_load($id);
$post = array('create' => '1', 'vlan_mode' => 'same', 'vlans' => array('lan', 'opt1'), 'key_validity_days' => '', 'default_gw_shown' => '1', 'set_default_gw' => 'yes');
foreach ($b['rows'] as $i => $r) {
	$post['include'][$i] = 'yes';
	foreach (array('city_code', 'descr', 'gw_name', 'if_name', 'dup_action') as $f) {
		$post[$f][$i] = $r[$f];
	}
	$post['monitor'][$i] = '';
}
$post['monitor'][0] = '9.9.9.9';
$o = render_page('vpn_vcm_import.php', $post, array('batch' => $id), $cfg);
check(strpos($o, "HEADER: Location: vpn_vcm_import.php?batch=$id&confirm=1") !== false, 'create redirects to confirmation');
check(vcm_batch_load($id)['rows'][0]['monitor'] === '9.9.9.9', 'monitor stored');

// confirm_lists_changes_without_secrets
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $id, 'confirm' => '1'), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'GWV4_WVPN_FRA_PRIV') !== false && strpos($o, 'I_OVPN_NYC_PRIV') !== false && strpos($o, 'name="execute"') !== false, 'confirmation lists objects');
check(strpos($o, 'monitor 9.9.9.9') !== false && strpos($o, 'GW_WANDVB') !== false, 'confirmation shows monitor and default gateway');
preg_match('/^PrivateKey = (.*)$/m', file_get_contents("$F/de-fra.conf"), $k);
check(strpos($o, trim($k[1])) === false && strpos($o, 'pw-secret') === false && strpos($o, 'BEGIN') === false, 'no secrets on confirmation');
check(strpos($o, 'WRITE_CONFIG') === false, 'confirmation writes nothing');

// execute_shows_result
$o = render_page('vpn_vcm_import.php', array('execute' => '1'), array('batch' => $id, 'confirm' => '1'), $cfg);
check(!preg_match($bad, $o) && substr_count($o, 'WRITE_CONFIG:') === 1, 'execute writes once');
check(preg_match('/HEADER: Location: vpn_vcm_import\.php\?job=([0-9a-f]{16})/', $o, $jm) === 1, 'answers with a redirect to the job');
$after = $GLOBALS['page_cfg'];
$o = render_page('vpn_vcm_import.php', array(), array('job' => $jm[1] ?? ''), $after);
check(strpos($o, 'INFO[success]') !== false && strpos($o, 'vpn_vcm_overview.php') !== false && strpos($o, 'GWV4_') !== false, 'result page with the tunnels');
check(($after['installedpackages']['wireguard']['tunnels']['item'][0]['name'] ?? '') === 'tun_wg0' && count($after['nat']['outbound']['rule']) === 8, 'config written');
check(vcm_batch_load($id) === null, 'batch gone after execute');

// create_blocked_with_errors
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $up);
preg_match('/batch=([0-9a-f]{16})/', $o, $m);
$post2 = $post;
$post2['vlans'] = array();
$o = render_page('vpn_vcm_import.php', $post2, array('batch' => $m[1]), $cfg);
check(strpos($o, "batch={$m[1]}&confirm=1") === false && strpos($o, "HEADER: Location: vpn_vcm_import.php?batch={$m[1]}") !== false, 'errors: back to preview');
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $m[1], 'confirm' => '1'), $cfg);
check(strpos($o, 'name="execute"') === false, 'confirmation refused with errors');

// german_confirm
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $m[1]), $cfg, array('VCM_LANG' => 'de_DE'));
check(strpos($o, 'Monitor-IP') !== false && !preg_match($bad, $o), 'german preview');
