<?php
/* Shared bootstrap for the tests: stubs and test copies from tests/.work */
$W = getenv('VCM_W') ?: __DIR__ . '/../.work';
require_once("$W/guiconfig.inc");
foreach (array('vpnclientmanager_i18n.inc', 'vpnclientmanager.inc', 'vpnclientmanager_locations.inc', 'vpnclientmanager_import.inc', 'vpnclientmanager_build.inc', 'vpnclientmanager_nat.inc', 'vpnclientmanager_apply.inc', 'vpnclientmanager_status.inc', 'vpnclientmanager_guard.inc', 'vpnclientmanager_actions.inc', 'vpnclientmanager_pool.inc', 'vpnclientmanager_soll.inc', 'vpnclientmanager_creds.inc') as $__f) {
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

/*
 * Test setup: provider p1, entry e1 (OpenVPN credentials, validity 300 days),
 * WAN gateway and two created tunnels: t1 = WireGuard de-fra (tun_wg0, opt3,
 * GWV4_WVPN_FRA_PRIV), t2 = OpenVPN us_nyc (vpnid 1, opt4, GWV4_OVPN_NYC_PRIV),
 * both with NAT rules for lan and opt1. Returns the execute result.
 */
function vcm_test_two_tunnels($files = array('de-fra.conf', 'us_nyc.ovpn'), $monitor = '') {
	$F = __DIR__ . '/fixtures';
	ob_start();
	vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
	vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan', 'ovpn_user' => 'u1', 'ovpn_pass' => 'pw1', 'key_validity_days' => '300'));
	config_set_path('gateways/gateway_item', array(array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic')));
	$up = array();
	foreach ($files as $n) {
		$up[] = array('name' => $n, 'content' => file_get_contents("$F/$n"));
	}
	$b = vcm_batch_create('e1', $up);
	foreach ($b['rows'] as $i => $r) {
		$b['rows'][$i]['include'] = true;
		$b['rows'][$i]['monitor'] = $monitor;
	}
	$b['options']['vlans'] = array('lan', 'opt1');
	$b['options']['key_validity_days'] = '300';
	vcm_batch_save($b);
	$res = vcm_batch_execute($b);
	ob_end_clean();
	$GLOBALS['vcm_call_log'] = array();
	return $res;
}

/* last install_cron_job entry of the call log */
function vcm_test_last_cron() {
	$c = array_values(preg_grep('/^install_cron_job/', $GLOBALS['vcm_call_log'] ?? array()));
	return $c ? $c[count($c) - 1] : '';
}
