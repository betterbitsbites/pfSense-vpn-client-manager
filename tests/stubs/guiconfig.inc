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
		'lan' => array('descr' => 'LAN', 'if' => 'em1', 'ipaddr' => '10.0.10.1', 'subnet' => '24', 'enable' => ''),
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
	$GLOBALS['vcm_call_log'][] = 'write_config';
	if (getenv('CFG_OUT')) {
		file_put_contents(getenv('CFG_OUT'), json_encode($config));
	}
}
function log_error($m) { echo "LOG: $m\n"; }
function pfSenseHeader($url) { echo "HEADER: Location: $url\n"; }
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

/* Minimal pfSense form classes: print name, label and value as HTML */
class Form_Element {
	public $name; public $label; public $value; public $help = ''; public $classes = array();
	function setHelp($h, ...$a) { $this->help = $h; return $this; }
	function addClass(...$c) { $this->classes = array_merge($this->classes, $c); return $this; }
	function setAttribute($a, $v = null) { return $this; }
	function setWidth($w) { return $this; }
	function setPlaceholder($p) { return $this; }
	function setIsFormControl($b) { return $this; }
	function setReadonly() { return $this; }
	function setCols($c) { return $this; }
	function setRows($r) { return $this; }
	function toggles($t = null, $s = null) { return $this; }
	protected function h($s) { return htmlspecialchars((string)$s); }
}
class Form_Input extends Form_Element {
	public $type;
	function __construct($name, $label, $type = 'text', $value = null, $attr = array()) {
		$this->name = $name; $this->label = $label; $this->type = $type; $this->value = $value;
	}
	function __toString() {
		return '<label>' . $this->h($this->label) . '</label><input type="' . $this->type . '" name="' . $this->h($this->name) . '" value="' . $this->h($this->value) . '"><small>' . $this->h($this->help) . "</small>\n";
	}
}
class Form_Select extends Form_Element {
	public $options;
	function __construct($name, $label, $value, $options, $multi = false) {
		$this->name = $name; $this->label = $label; $this->value = $value; $this->options = $options;
	}
	function __toString() {
		$o = '<label>' . $this->h($this->label) . '</label><select name="' . $this->h($this->name) . '">';
		foreach ($this->options as $k => $v) {
			$o .= '<option value="' . $this->h($k) . '"' . ((string)$k === (string)$this->value ? ' selected' : '') . '>' . $this->h($v) . '</option>';
		}
		return $o . "</select>\n";
	}
}
class Form_Checkbox extends Form_Element {
	function __construct($name, $label, $description, $checked, $value = 'yes') {
		$this->name = $name; $this->label = $label; $this->value = $checked;
	}
	function __toString() {
		return '<label>' . $this->h($this->label) . '</label><input type="checkbox" name="' . $this->h($this->name) . '"' . ($this->value ? ' checked' : '') . ">\n";
	}
}
class Form_Textarea extends Form_Element {
	function __construct($name, $label, $value) {
		$this->name = $name; $this->label = $label; $this->value = $value;
	}
	function __toString() {
		return '<label>' . $this->h($this->label) . '</label><textarea name="' . $this->h($this->name) . '">' . $this->h($this->value) . "</textarea>\n";
	}
}
class Form_StaticText extends Form_Element {
	function __construct($label, $text) { $this->label = $label; $this->value = $text; }
	function __toString() { return '<label>' . $this->h($this->label) . '</label><div>' . $this->value . "</div>\n"; }
}
class Form_Button extends Form_Element {
	function __construct($name, $title, $link = null, $icon = null) { $this->name = $name; $this->value = $title; }
	function __toString() { return '<button class="btn ' . $this->h(implode(' ', $this->classes)) . '" name="' . $this->h($this->name) . '" value="' . $this->h($this->value) . '">' . $this->h($this->value) . "</button>\n"; }
}
class Form_Section {
	public $title; public $items = array();
	function __construct($title, $id = '', $collapsible = 0) { $this->title = $title; }
	function addInput($i) { $this->items[] = $i; return $i; }
	function add($i) { $this->items[] = $i; return $i; }
	function __toString() { return '<fieldset><legend>' . htmlspecialchars($this->title) . "</legend>\n" . implode('', array_map('strval', $this->items)) . "</fieldset>\n"; }
}
class Form {
	public $sections = array(); public $globals = array(); public $submit;
	function __construct($submit = null) {
		$this->submit = ($submit === null) ? new Form_Button('save', 'Save') : $submit;
	}
	function add($s) { $this->sections[] = $s; return $s; }
	function addGlobal($i) { $this->globals[] = $i; return $i; }
	public $multipart = false;
	function setMultipartEncoding() { $this->multipart = true; return $this; }
	function __toString() {
		return "<form method=\"post\"" . ($this->multipart ? ' enctype="multipart/form-data"' : '') . ">\n" . implode('', array_map('strval', $this->globals)) . implode('', array_map('strval', $this->sections)) . ($this->submit ? (string)$this->submit : '') . "</form>\n";
	}
}

/* pfSense reload functions: only logged (tests) */
foreach (array('wg_resync', 'wg_tunnel_sync', 'wg_service_fpm_restart', 'openvpn_resync', 'interface_configure',
	'setup_gateways_monitor', 'system_routing_configure', 'filter_configure', 'mark_subsystem_dirty', 'send_event',
	'services_unbound_configure', 'clear_subsystem_dirty', 'openvpn_restart_by_vpnid', 'openvpn_delete',
	'interface_bring_down', 'wg_ifconfig_if_updown', 'route_del') as $__fn) {
	if (getenv('NO_WG') && strpos($__fn, 'wg_') === 0) {
		continue;
	}
	if (!function_exists($__fn)) {
		eval("function {$__fn}(...\$a) { \$GLOBALS['vcm_call_log'][] = '{$__fn}(' . json_encode(\$a) . ')'; if (getenv('FAIL_{$__fn}')) { throw new Exception('{$__fn} failed'); } return true; }");
	}
}
function wg_is_service_running() { $GLOBALS['vcm_call_log'][] = 'wg_is_service_running([])'; return (bool)getenv('WG_RUNNING'); }
/* Gateways as pfSense reports them; env DEFAULT_GW marks the current default */
function return_gateways_array($disabled = false, $localhost = false, $inactive = false) {
	$out = array();
	foreach ((array)config_get_path('gateways/gateway_item', array()) as $g) {
		$g['ipprotocol'] = $g['ipprotocol'] ?? 'inet';
		if (getenv('DEFAULT_GW') === $g['name']) {
			$g['isdefaultgw'] = true;
		}
		$out[$g['name']] = $g;
	}
	return $out;
}

/* Status sources (tests): env GW_STATUS = "name:status:delay:loss;…",
   OVPN_UP = "1" (every enabled client connected), WG_HANDSHAKE = "tun_wgN:unixtime;…" */
function return_gateways_status($byname = false) {
	$out = array();
	foreach (array_filter(explode(';', (string)getenv('GW_STATUS'))) as $x) {
		list($n, $st, $d, $l) = array_pad(explode(':', $x), 4, '');
		$out[$n] = array('name' => $n, 'status' => $st, 'delay' => $d . 'ms', 'loss' => $l . '%', 'monitorip' => '');
	}
	return $out;
}
function openvpn_get_active_clients() {
	$out = array();
	foreach ((array)config_get_path('openvpn/openvpn-client', array()) as $c) {
		if (isset($c['disable'])) {
			continue;
		}
		$up = (getenv('OVPN_UP') === '1');
		$out[] = array('vpnid' => $c['vpnid'], 'state' => $up ? 'CONNECTED' : '', 'status' => $up ? 'Connected' : 'down');
	}
	return $out;
}
if (!getenv('NO_WG')) {
	function wg_get_status($json = false) {
		$out = array();
		foreach (array_filter(explode(';', (string)getenv('WG_HANDSHAKE'))) as $x) {
			list($tun, $ts) = explode(':', $x);
			$out[$tun] = array('status' => 'up', 'peers' => array('pk' => array('latest_handshake' => $ts)));
		}
		return $out;
	}
}

/* Ping and HTTP for the pool (tests): env PING_OK = comma list of answering IPs,
   HTTP_FILE_<n> / HTTP_FAIL_<n> per URL ending in /<n> (see pool tests) */
function vcm_ping($ip) {
	$GLOBALS['vcm_call_log'][] = 'vcm_ping(' . json_encode(array($ip)) . ')';
	return in_array($ip, explode(',', (string)getenv('PING_OK')), true);
}
function vcm_http_get($url) {
	$GLOBALS['vcm_call_log'][] = 'vcm_http_get(' . json_encode(array($url)) . ')';
	$n = preg_replace('/[^A-Za-z0-9]/', '', (string)substr(strrchr($url, '/'), 1));
	if (getenv("HTTP_FAIL_$n")) {
		return array('ok' => false, 'body' => '', 'error' => getenv("HTTP_FAIL_$n"));
	}
	$f = getenv("HTTP_FILE_$n");
	return ($f && is_readable($f)) ? array('ok' => true, 'body' => file_get_contents($f), 'error' => '') : array('ok' => false, 'body' => '', 'error' => 'HTTP 404');
}
function install_cron_job(...$a) { $GLOBALS['vcm_call_log'][] = 'install_cron_job(' . json_encode($a) . ')'; }
