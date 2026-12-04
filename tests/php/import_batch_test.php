<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u', 'ovpn_pass' => 'p'));
ob_end_clean();
function up($names) {
	global $F;
	$o = array();
	foreach ($names as $n) {
		$o[] = array('name' => $n, 'content' => file_get_contents("$F/$n"));
	}
	return $o;
}

// batch_create_mixed
$b = vcm_batch_create('e1', up(array('de-fra.conf', 'us_nyc.ovpn', 'random.ovpn', 'ext-ca.ovpn', 'ca.crt')));
check(preg_match('/^[0-9a-f]{16}$/', $b['id']) === 1 && $b['entry'] === 'e1', 'batch id and entry');
check(count($b['rows']) === 4, 'four importable rows');
$st = array_column($b['files'], 'status', 'name');
check($st['ca.crt'] === 'aux' && $st['ext-ca.ovpn'] === 'ok', 'aux file used for ext-ca');
$byname = array();
foreach ($b['rows'] as $r) {
	$byname[$b['files'][$r['file']]['name']] = $r;
}
check($byname['de-fra.conf']['gw_name'] === 'GWV4_WVPN_FRA_PRIV' && $byname['de-fra.conf']['include'] === true, 'wg row named');
check($byname['us_nyc.ovpn']['gw_name'] === 'GWV4_OVPN_NYC_PRIV', 'ovpn row named');
check($byname['random.ovpn']['loc_status'] === 'none' && $byname['random.ovpn']['include'] === false, 'unknown location not included');
check($b['options']['vlan_mode'] === 'same' && $b['options']['vlans'] === array('lan'), 'vlans preselected from entry');

// batch_rejects_*
$b2 = vcm_batch_create('e1', array_merge(up(array('de-fra.conf')), array(
	array('name' => 'x.zip', 'content' => "PK\x03\x04\x00\x00"),
	array('name' => 'empty.conf', 'content' => ''),
	array('name' => 'big.conf', 'content' => str_repeat('a', VCM_IMPORT_MAX_SIZE + 1)),
	array('name' => 'notes.txt', 'content' => "hello\n"),
	array('name' => 'de-fra.conf', 'content' => file_get_contents("$F/de-fra.conf")),
)));
$st = array();
foreach ($b2['files'] as $f) {
	$st[] = $f['name'] . ':' . $f['status'];
}
check($st === array('de-fra.conf:ok', 'x.zip:rejected', 'empty.conf:rejected', 'big.conf:rejected', 'notes.txt:aux', 'de-fra.conf:rejected'), 'rejections: zip, empty, big, twice; txt is aux');
check(count($b2['rows']) === 1, 'other files still processed');
check($b2['files'][1]['reason'] !== '' && strpos($b2['files'][5]['reason'], 'twice') !== false, 'reasons given');
$many = array();
for ($i = 0; $i < VCM_IMPORT_MAX_FILES + 1; $i++) {
	$many[] = array('name' => "f$i.conf", 'content' => 'x');
}
$b3 = vcm_batch_create('e1', $many);
check(count($b3['files']) === VCM_IMPORT_MAX_FILES + 1 && $b3['files'][VCM_IMPORT_MAX_FILES]['status'] === 'rejected', 'too many files rejected');

// batch_save_load
vcm_batch_save($b);
$path = VCM_IMPORT_DIR . '/' . $b['id'] . '.json';
check(is_file($path) && (fileperms($path) & 0777) === 0600, 'batch file 0600');
check((fileperms(VCM_IMPORT_DIR) & 0777) === 0700, 'batch dir 0700');
check(vcm_batch_load($b['id']) == $b, 'load returns same batch');
check(vcm_batch_load('../x') === null && vcm_batch_load('zzzz') === null, 'bad id rejected');

// batch_expired
$old = $b;
$old['id'] = str_repeat('a', 16);
$old['created'] = time() - 2 * 86400;
vcm_batch_save($old);
check(vcm_batch_load($old['id']) === null && !is_file(VCM_IMPORT_DIR . '/' . $old['id'] . '.json'), 'expired batch deleted');
$old['id'] = str_repeat('b', 16);
vcm_batch_save($old);
check(vcm_batch_cleanup() === 1 && is_file($path), 'cleanup removes only expired');

// apply_post
$i = array_search('de-fra.conf', array_column($b['files'], 'name'));
$ri = null;
foreach ($b['rows'] as $k => $r) {
	if ($r['file'] === $i) {
		$ri = $k;
	}
}
$post = array('include' => array(), 'country' => array(), 'city_code' => array(), 'descr' => array(), 'gw_name' => array(), 'if_name' => array(),
	'dup_action' => array(), 'vlan_mode' => 'same', 'vlans' => array('lan'), 'key_validity_days' => '');
foreach ($b['rows'] as $k => $r) {
	if ($r['include']) {
		$post['include'][$k] = 'yes';
	}
	foreach (array('country', 'city_code', 'descr', 'gw_name', 'if_name', 'dup_action') as $f) {
		$post[$f][$k] = $r[$f];
	}
}
$p = $post;
$p['city_code'][$ri] = 'ams';
$b4 = vcm_batch_apply_post($b, $p);
check($b4['rows'][$ri]['gw_name'] === 'GWV4_WVPN_AMS_PRIV' && $b4['rows'][$ri]['city'] === 'Amsterdam', 'location change renames');
$p = $post;
$p['gw_name'][$ri] = 'GW test';
$b5 = vcm_batch_apply_post($b, $p);
check($b5['rows'][$ri]['gw_name'] === 'GW_test' && $b5['rows'][$ri]['manual_names'] === true, 'manual name kept and cleaned');
$p2 = $p;
$p2['gw_name'][$ri] = 'GW_test';
$p2['city_code'][$ri] = 'AMS';
$b6 = vcm_batch_apply_post($b5, $p2);
check($b6['rows'][$ri]['gw_name'] === 'GW_test', 'manual name survives location change');
$p2['gw_name'][$ri] = '';
$p2['if_name'][$ri] = '';
$b7 = vcm_batch_apply_post($b6, $p2);
check($b7['rows'][$ri]['gw_name'] === 'GWV4_WVPN_AMS_PRIV' && $b7['rows'][$ri]['manual_names'] === false, 'empty name returns to schema');

// batch_errors
$p = $post;
$p['vlans'] = array();
check(count(vcm_batch_errors(vcm_batch_apply_post($b, $p))) >= 1, 'no VLAN is an error');
check(vcm_batch_errors(vcm_batch_apply_post($b, $post)) === array(), 'valid batch has no errors');
$p = $post;
$p['vlan_mode'] = 'per_tunnel';
$e = vcm_batch_errors(vcm_batch_apply_post($b, $p));
check(count($e) === 3, 'per tunnel without VLANs: one error per included row');
$p['row_vlans'] = array();
foreach ($b['rows'] as $k => $r) {
	$p['row_vlans'][$k] = array('opt1');
}
check(vcm_batch_errors(vcm_batch_apply_post($b, $p)) === array(), 'per tunnel with VLANs ok');
$p = $post;
$p['include'] = array();
check(count(vcm_batch_errors(vcm_batch_apply_post($b, $p))) === 1, 'nothing selected is an error');
$p = $post;
$p['key_validity_days'] = 'abc';
check(count(vcm_batch_errors(vcm_batch_apply_post($b, $p))) === 1, 'bad validity is an error');
$p = $post;
$p['vlans'] = array('lan', 'evil');
check(vcm_batch_apply_post($b, $p)['options']['vlans'] === array('lan'), 'unknown VLAN keys dropped');
vcm_batch_delete($b['id']);
check(!is_file($path), 'delete removes file');
// review I1: rows whose fields were not posted (max_input_vars) stay unchanged
$b8 = vcm_batch_apply_post($b, array('refresh' => '1', 'vlan_mode' => 'same', 'vlans' => array('lan'), 'key_validity_days' => '',
	'include' => array(0 => 'yes'), 'country' => array(0 => 'DE'), 'city_code' => array(0 => 'FRA'), 'descr' => array(0 => ''),
	'gw_name' => array(0 => ''), 'if_name' => array(0 => ''), 'dup_action' => array(0 => 'update')));
$last = count($b['rows']) - 1;
check($b8['rows'][$last]['include'] === $b['rows'][$last]['include'] && $b8['rows'][$last]['city_code'] === $b['rows'][$last]['city_code'], 'unposted row unchanged');
// review I2: guessed location gets a warning
$bg = vcm_batch_create('e1', array(array('name' => 'de-somewhere.conf', 'content' => file_get_contents("$F/de-fra.conf"))));
check($bg['rows'][0]['loc_status'] === 'guess' && count($bg['rows'][0]['warnings']) >= 1, 'guess warned');
// review M3: cleanup removes stale tmp files; deinstall removes the directory
touch(VCM_IMPORT_DIR . '/0123456789abcdef.json.tmp', time() - 2 * 86400);
vcm_batch_cleanup();
check(!is_file(VCM_IMPORT_DIR . '/0123456789abcdef.json.tmp'), 'stale tmp removed');
vcm_batch_save($b);
ob_start(); vcm_deinstall(); ob_end_clean();
check(!is_dir(VCM_IMPORT_DIR), 'deinstall removes import dir');
// feedback: country is no longer an input; kept from detection, cleared when the city is changed
$p = $post;
unset($p['country']);
$bc = vcm_batch_apply_post($b, $p);
check($bc['rows'][$ri]['country'] === 'DE', 'country kept without input');
$p['city_code'][$ri] = 'AMS';
$bc = vcm_batch_apply_post($b, $p);
check($bc['rows'][$ri]['country'] === '' && $bc['rows'][$ri]['city'] === 'Amsterdam', 'country cleared on city change');
