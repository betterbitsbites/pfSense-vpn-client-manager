<?php
/* Shared bootstrap for the tests: stubs and test copies from tests/.work */
$W = getenv('VCM_W') ?: __DIR__ . '/../.work';
require_once("$W/guiconfig.inc");
foreach (array('vpnclientmanager_i18n.inc', 'vpnclientmanager.inc', 'vpnclientmanager_locations.inc', 'vpnclientmanager_import.inc', 'vpnclientmanager_build.inc', 'vpnclientmanager_nat.inc', 'vpnclientmanager_apply.inc') as $__f) {
	if (is_readable("$W/$__f")) {
		require_once("$W/$__f");
	}
}
function check($cond, $msg) { echo ($cond ? "ok   " : "FAIL ") . $msg . "\n"; }

/*
 * Renders a page in a separate PHP process. $config (array) replaces the stub
 * config; the config after the run (if written) is returned in $GLOBALS['page_cfg'].
 */
function render_page($page, $post = array(), $get = array(), $config = null, $env = array(), $files = array()) {
	global $W;
	$tmp = sys_get_temp_dir() . '/vcm_' . getmypid() . '_' . mt_rand();
	$cfgin = '';
	if ($config !== null) {
		file_put_contents("$tmp.in", json_encode($config));
		$cfgin = "$tmp.in";
	}
	@unlink("$tmp.out");
	/* $files: field => list of array('name', 'content') → $_FILES in PHP's multi-upload form */
	$fl = array();
	$tmpfiles = array();
	foreach ($files as $field => $list) {
		$fl[$field] = array('name' => array(), 'type' => array(), 'tmp_name' => array(), 'error' => array(), 'size' => array());
		foreach ($list as $k => $f) {
			$tf = "$tmp.up$field$k";
			file_put_contents($tf, $f['content']);
			$tmpfiles[] = $tf;
			$fl[$field]['name'][] = $f['name'];
			$fl[$field]['type'][] = 'application/octet-stream';
			$fl[$field]['tmp_name'][] = $tf;
			$fl[$field]['error'][] = 0;
			$fl[$field]['size'][] = strlen($f['content']);
		}
	}
	$vars = array_merge(array(
		'VCM_W' => $W, 'CFG' => $cfgin, 'CFG_OUT' => "$tmp.out", 'PAGE' => "$W/$page",
		'POST' => json_encode($post), 'GET' => json_encode($get), 'FILES' => json_encode($fl),
	), $env);
	$cmd = '';
	foreach ($vars as $k => $v) {
		$cmd .= $k . '=' . escapeshellarg($v) . ' ';
	}
	$out = shell_exec('cd ' . escapeshellarg($W) . ' && env ' . $cmd . escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg(__DIR__ . '/_page.php') . ' 2>&1');
	$GLOBALS['page_cfg'] = is_readable("$tmp.out") ? json_decode(file_get_contents("$tmp.out"), true) : null;
	@unlink("$tmp.in");
	@unlink("$tmp.out");
	foreach ($tmpfiles as $tf) {
		@unlink($tf);
	}
	return (string)$out;
}
