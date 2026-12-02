<?php
/*
 * Minimal stand-in for pfSense's guiconfig.inc (tests only).
 * Config: built-in example, or JSON from the file in env CFG.
 * write_config() prints "WRITE_CONFIG: <msg>" and, if env CFG_OUT is set,
 * stores the config there as JSON.
 */
$config = array(
	'system' => array('language' => getenv('VCM_LANG') ?: 'en_US'),
	'interfaces' => array(
		'wan' => array('descr' => 'WAN', 'if' => 'em0', 'ipaddr' => 'dhcp'),
		'lan' => array('descr' => 'LAN', 'if' => 'em1', 'ipaddr' => '10.0.10.1', 'subnet' => '24'),
		'opt1' => array('descr' => 'IOT', 'if' => 'em1.20', 'ipaddr' => '10.0.20.1', 'subnet' => '24', 'enable' => ''),
		'opt2' => array('descr' => 'GUEST', 'if' => 'em1.30', 'ipaddr' => '10.0.30.1', 'subnet' => '24', 'enable' => ''),
	),
);
if (getenv('CFG') && is_readable(getenv('CFG'))) {
	$config = json_decode(file_get_contents(getenv('CFG')), true);
	if (getenv('VCM_LANG')) {
		$config['system']['language'] = getenv('VCM_LANG');
	}
}

function config_get_path($p, $d = null) {
	global $config;
	$x = $config;
	foreach (explode('/', trim($p, '/')) as $k) {
		if (!is_array($x) || !array_key_exists($k, $x)) {
			return $d;
		}
		$x = $x[$k];
	}
	return $x;
}
function config_set_path($p, $v) {
	global $config;
	$x = &$config;
	foreach (explode('/', trim($p, '/')) as $k) {
		if (!isset($x[$k]) || !is_array($x[$k])) {
			$x[$k] = array();
		}
		$x = &$x[$k];
	}
	$x = $v;
	return $v;
}
function config_del_path($p) {
	global $config;
	$keys = explode('/', trim($p, '/'));
	$last = array_pop($keys);
	$x = &$config;
	foreach ($keys as $k) {
		if (!isset($x[$k]) || !is_array($x[$k])) {
			return null;
		}
		$x = &$x[$k];
	}
	$old = $x[$last] ?? null;
	unset($x[$last]);
	return $old;
}
function write_config($m = '') {
	global $config;
	echo "WRITE_CONFIG: $m\n";
	if (getenv('CFG_OUT')) {
		file_put_contents(getenv('CFG_OUT'), json_encode($config));
	}
}
function log_error($m) { echo "LOG: $m\n"; }
function gettext($s) { return $s; }
function print_input_errors($e) { echo "ERRORS: " . implode(' | ', $e) . "\n"; }
function print_info_box($m, $t = 'info', $x = true) { echo "INFO[$t]: $m\n"; }
function display_top_tabs($tabs) {
	echo "<nav id=tabs>";
	foreach ($tabs as $t) {
		echo '<a href="' . $t[2] . '">' . ($t[1] ? '[' : '') . $t[0] . ($t[1] ? ']' : '') . '</a> ';
	}
	echo "</nav>\n";
}
function get_configured_interface_with_descr($only_opt = false) {
	$out = array();
	foreach (config_get_path('interfaces', array()) as $k => $i) {
		$out[$k] = $i['descr'] ?? strtoupper($k);
	}
	return $out;
}
function is_ipaddr($a) { return filter_var($a, FILTER_VALIDATE_IP) !== false; }
function is_ipaddrv4($a) { return filter_var($a, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4) !== false; }
function is_URL($u) { return filter_var($u, FILTER_VALIDATE_URL) !== false; }
