<?php
require_once(__DIR__ . '/_boot.php');
/*
 * pfSense parses these element names always as lists (xmlparse.inc,
 * listtags()); write_config() reads config.xml back at once. A package key
 * with such a name moves its content one level down after every save.
 */
$listtags = array('acls', 'alias', 'aliasurl', 'allowedip', 'allowedhostname', 'authserver', 'bridged', 'build_port_path', 'ca',
	'cacert', 'cert', 'crl', 'clone', 'config', 'container', 'columnitem', 'checkipservice', 'depends_on_package', 'disk',
	'dnsserver', 'dnsupdate', 'domainoverrides', 'dyndns', 'earlyshellcmd', 'element', 'encryption-algorithm-option', 'field',
	'fieldname', 'gateway_item', 'gateway_group', 'gif', 'gre', 'group', 'hash-algorithm-option', 'hosts', 'ifgroupentry',
	'igmpentry', 'interface_array', 'item', 'key', 'lagg', 'laggroup', 'lbaction', 'lbpool', 'l7rules', 'lbprotocol', 'member',
	'menu', 'tab', 'mobilekey', 'mobilegroup', 'monitor_type', 'mount', 'npt', 'ntpserver', 'onetoone', 'openvpn-server',
	'openvpn-client', 'openvpn-csc', 'option', 'package', 'passthrumac', 'phase1', 'phase2', 'ppp', 'pppoe', 'priv',
	'proxyarpnet', 'pool', 'qinqentry', 'queue', 'pages', 'pipe', 'radnsserver', 'roll', 'route', 'row', 'rrddatafile', 'rule',
	'schedule', 'service', 'servernat', 'servers', 'sshkeyfile', 'serversdisabled', 'shellcmd', 'staticmap', 'subqueue',
	'switch', 'swport', 'timerange', 'tunnel', 'user', 'vip', 'virtual_server', 'vlan', 'vlangroup', 'voucherdbfile', 'vxlan',
	'wgpeer', 'winsserver', 'wolentry', 'widget', 'xmldatafile');

vcm_test_two_tunnels();
vcm_pool_set(array(array('ip' => '9.9.9.9', 'descr' => 'x')));
ob_start();
vcm_pool_url_save(array('url' => 'https://example.org/l1', 'descr' => 'L'));
vcm_settings_save(vcm_settings());
ob_end_clean();
vcm_excluded_ifs_set(array('opt9'));

$bad = array();
$walk = function ($a, $path) use (&$walk, &$bad, $listtags) {
	foreach ($a as $k => $v) {
		$isList = is_array($v) && $v !== array() && array_keys($v) === range(0, count($v) - 1);
		/* 'item' holding a list is how lists are meant to be stored */
		if (is_string($k) && in_array($k, $listtags, true) && !($k === 'item' && $isList)) {
			$bad[] = "{$path}/{$k}";
		}
		if (is_array($v)) {
			$walk($v, "{$path}/{$k}");
		}
	}
};
$walk(config_get_path(VCM_CFG, array()), VCM_CFG);
check($bad === array(), 'no package key is a pfSense list tag: ' . implode(', ', $bad));

// IPs stored under the old key (as pfSense reads it back) are taken over
config_set_path(VCM_CFG . '/pool', array(array('item' => array(array('ip' => '1.1.1.1', 'descr' => 'Cloudflare'), array('ip' => '8.8.8.8')))));
check(array_column(vcm_pool(), 'ip') === array('9.9.9.9', '1.1.1.1', '8.8.8.8'), 'old pool IPs (list form) are read');
vcm_pool_set(vcm_pool());
check(config_get_path(VCM_CFG . '/pool') === null && count(vcm_pool()) === 3, 'next save moves them to the new key');
config_set_path(VCM_CFG . '/pool', array('item' => array(array('ip' => '4.4.4.4'))));
check(in_array('4.4.4.4', array_column(vcm_pool(), 'ip'), true), 'old pool IPs (plain form) are read');
ob_start();
vcm_install();
ob_end_clean();
check(config_get_path(VCM_CFG . '/pool') === null && in_array('4.4.4.4', array_column(vcm_pool(), 'ip'), true), 'install moves them');
