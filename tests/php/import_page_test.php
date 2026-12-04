<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';

// import_tab without entries
$o = render_page('vpn_vcm_import.php');
check(!preg_match($bad, $o), 'import page renders');
check(preg_match('/>Overview<.*>\[Import\]<.*>Providers</s', $o) === 1, 'import tab between overview and providers');
check(strpos($o, 'vpn_vcm_providers.php') !== false && strpos($o, 'type="file"') === false, 'without entries: hint, no upload');

ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan'));
ob_end_clean();
$cfg = $GLOBALS['config'];

$o = render_page('vpn_vcm_import.php', array(), array(), $cfg);
check(strpos($o, 'type="file"') !== false && strpos($o, 'enctype="multipart/form-data"') !== false && strpos($o, 'Privado_Home') !== false, 'upload form with entry');

// upload_redirects
$up = array('files' => array(
	array('name' => 'de-fra.conf', 'content' => file_get_contents("$F/de-fra.conf")),
	array('name' => 'us_nyc.ovpn', 'content' => file_get_contents("$F/us_nyc.ovpn")),
	array('name' => 'x.zip', 'content' => "PK\x03\x04\x00"),
));
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $up);
check(preg_match('/HEADER: Location: vpn_vcm_import\.php\?batch=([0-9a-f]{16})/', $o, $m) === 1 && !preg_match($bad, $o), 'upload redirects to preview');
$id = $m[1] ?? '';

// preview_shows_rows
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $id), $cfg);
check(!preg_match($bad, $o), 'preview renders');
check(strpos($o, 'GWV4_WVPN_FRA_PRIV') !== false && strpos($o, 'GWV4_OVPN_NYC_PRIV') !== false && strpos($o, 'I_WVPN_FRA_PRIV') !== false, 'preview shows names');
check(strpos($o, 'de-fra.conf') !== false && strpos($o, 'x.zip') !== false && strpos($o, 'ZIP') !== false, 'rejected file with reason');
preg_match('/^PrivateKey = (.*)$/m', file_get_contents("$F/de-fra.conf"), $k);
check(strpos($o, trim($k[1])) === false, 'private key not in page');
check(strpos($o, 'BEGIN CERTIFICATE') === false && strpos($o, 'Static key') === false, 'no certificates or tls keys in page');
check(preg_match('/<button[^>]*name="create"[^>]*disabled/', $o) === 0 && strpos($o, 'name="ovpn_user"') !== false, 'create clickable, credentials asked in preview');
check(strpos($o, '0.3.0') === false, 'no version hint any more');

// refresh_changes_location
$b = vcm_batch_load($id);
$post = array('refresh' => '1', 'vlan_mode' => 'same', 'vlans' => array('lan'), 'key_validity_days' => '');
foreach ($b['rows'] as $i => $r) {
	if ($r['include']) {
		$post['include'][$i] = 'yes';
	}
	foreach (array('country', 'city_code', 'descr', 'gw_name', 'if_name', 'dup_action') as $f) {
		$post[$f][$i] = $r[$f];
	}
}
$post['city_code'][0] = 'AMS';
$o = render_page('vpn_vcm_import.php', $post, array('batch' => $id), $cfg);
check(strpos($o, "HEADER: Location: vpn_vcm_import.php?batch=$id") !== false, 'refresh redirects back');
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $id), $cfg);
check(strpos($o, 'GWV4_WVPN_AMS_PRIV') !== false, 'refresh changed location');

// cancel_deletes
$o = render_page('vpn_vcm_import.php', array('cancel' => '1'), array('batch' => $id), $cfg);
check(strpos($o, 'HEADER: Location: vpn_vcm_import.php') !== false && vcm_batch_load($id) === null, 'cancel deletes batch');

// bad_batch_id
$o = render_page('vpn_vcm_import.php', array(), array('batch' => '../../etc'), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'ERRORS:') !== false, 'bad batch id: error, no warning');

// entry preselect
ob_start();
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Two'));
ob_end_clean();
$o = render_page('vpn_vcm_import.php', array(), array('entry' => 'e2'), $GLOBALS['config']);
check(preg_match('/<option value="e2" selected>/', $o) === 1, 'entry preselected from ?entry=');

// german
$o = render_page('vpn_vcm_import.php', array(), array(), $cfg, array('VCM_LANG' => 'de_DE'));
check(strpos($o, '[Import]') !== false && strpos($o, 'Übersicht') !== false && !preg_match($bad, $o), 'german import page');
// review I1: limit of PHP uploads shown and warned
$many = array('files' => array());
for ($i = 0; $i < (int)ini_get('max_file_uploads'); $i++) {
	$many['files'][] = array('name' => "f$i.conf", 'content' => 'x');
}
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $many);
preg_match('/batch=([0-9a-f]{16})/', $o, $m);
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $m[1] ?? ''), $cfg);
check(strpos($o, 'at most ' . ini_get('max_file_uploads')) !== false, 'warning at upload limit');
$o = render_page('vpn_vcm_import.php', array(), array(), $cfg);
check(strpos($o, (string)ini_get('max_file_uploads')) !== false, 'help shows upload limit');
// feedback: select all / none for VLANs and servers; no country input
$o = render_page('vpn_vcm_import.php', array('upload' => 'Upload', 'entry' => 'e1'), array(), $cfg, array(), $up);
preg_match('/batch=([0-9a-f]{16})/', $o, $m);
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $m[1] ?? ''), $cfg);
check(strpos($o, 'id="vcm-vlans-all"') !== false && strpos($o, 'id="vcm-vlans-none"') !== false, 'vlan select all/none');
check(strpos($o, 'id="vcm-include-all"') !== false, 'server select all');
check(strpos($o, 'name="country[') === false && strpos($o, 'Frankfurt (DE)') !== false, 'country shown with city, no input');
// 0.3.2: notes column and city code get a minimum width
check(preg_match('/<td[^>]*min-width: ?16em[^>]*>\s*(<div|<\/td)/', $o) === 1 || strpos($o, 'class="vcm-notes"') !== false, 'notes column has a minimum width');
check(preg_match('/style="min-width: ?5em"[^>]*name="city_code\[/', $o) === 1, 'city code wide enough');
// 0.3.3: upload button coloured like pfSense's own buttons
$o = render_page('vpn_vcm_import.php', array(), array(), $cfg);
check(preg_match('/<button class="btn [^"]*btn-primary[^"]*" name="upload"/', $o) === 1, 'upload button is btn-primary');
