<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
$ov = function ($o) {
	return vcm_soll_parts(array('type' => 'ovpn'), array('tunnel' => $o))['tunnel'];
};

// I1: OpenVPN GUI save without change
check($ov(array('remote_cert_tls' => 'yes')) === $ov(array('remote_cert_tls' => '')), 'I1: remote_cert_tls yes = GUI true');
check($ov(array('exit_notify' => 'none')) === $ov(array()), 'I1: exit_notify none = unset (TCP)');
check($ov(array('tls' => base64_encode("-----BEGIN K-----\nabc\n-----END K-----\n"))) ===
	$ov(array('tls' => base64_encode("-----BEGIN K-----\r\nabc\r\n-----END K-----"))), 'I1: tls key with CRLF from the GUI textarea');

// I2: inline key blocks in custom options never in clear text
$co = "remote a 1 udp;<tls-crypt-v2>;-----BEGIN OpenVPN tls-crypt-v2 client key-----;TOPSECRETKEYDATA;-----END OpenVPN tls-crypt-v2 client key-----;</tls-crypt-v2>";
$v = $ov(array('custom_options' => $co))['custom_options'];
check(strpos($v, 'TOPSECRET') === false && strpos($v, 'remote a 1 udp') !== false, 'I2: key block hashed, rest readable');
check($v !== $ov(array('custom_options' => str_replace('TOPSECRET', 'OTHER', $co)))['custom_options'], 'I2: changed key still detected');
check(strpos(vcm_soll_show('tunnel', 'custom_options', $v, true, 'x'), 'TOPSECRET') === false, 'I2: not shown');

// I3: missing part is created again, no keep choice
vcm_test_two_tunnels(array('de-fra.conf'), '9.9.9.1');
$t = vcm_tunnel('t1');
$snap = $GLOBALS['config'];
config_set_path('gateways/gateway_item', array_values(array_filter(config_get_path('gateways/gateway_item'), function ($g) use ($t) {
	return $g['name'] !== $t['gw_name'];
})));
$mk = function () use ($F) {
	$b = vcm_batch_create('e1', array(array('name' => 'de-fra.conf', 'content' => file_get_contents("$F/de-fra.conf"))));
	$b['options']['vlans'] = array('lan', 'opt1');
	return $b;
};
$b = $mk();
check(isset($b['rows'][0]['manual']['gateway']) && !isset($b['rows'][0]['keep']['gateway']), 'I3: missing gateway has no keep choice');
$p = vcm_batch_plan($b);
check((bool)array_filter($p['changes'], function ($c) {
	return $c['kind'] === 'gateway' && $c['action'] !== 'keep' && strpos($c['detail'], 'created again') !== false;
}) && !array_filter($p['changes'], function ($c) {
	return $c['action'] === 'keep';
}), 'I3: confirmation says "created again", nothing "kept"');
ob_start();
vcm_batch_save($b);
ob_end_clean();
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $b['id']), $GLOBALS['config']);
check(!preg_match($bad, $o) && strpos($o, 'name="keep[0][gateway]"') === false, 'I3: no radio for a missing part');

// M1: on/off fields changed by hand stay marked unless "scheme" is chosen
$GLOBALS['config'] = $snap;
config_set_path('installedpackages/wireguard/peers/item/0/enabled', 'no');
$b = $mk();
check(isset($b['rows'][0]['manual']['peer']), 'M1: peer off by hand is marked');
ob_start();
vcm_paths_execute(vcm_batch_plan($b), 'x');
ob_end_clean();
check(config_get_path('installedpackages/wireguard/peers/item/0/enabled') === 'no' && isset(vcm_soll_diff(vcm_tunnel('t1'))['peer']), 'M1: keep: still off and still marked');
$b = vcm_batch_apply_post($mk(), array('dup_action' => array('update'), 'include' => array('yes'), 'monitor' => array('9.9.9.1'),
	'vlans' => array('lan', 'opt1'), 'key_validity_days' => '300', 'keep' => array(array('peer' => 'schema'))));
ob_start();
vcm_paths_execute(vcm_batch_plan($b), 'x');
ob_end_clean();
check(config_get_path('installedpackages/wireguard/peers/item/0/enabled') === 'yes' && vcm_soll_diff(vcm_tunnel('t1')) === array(), 'M1: scheme: back on, no mark');

// M2: an update without any VLAN (where a NAT reset would remove all own rules) is refused before
$GLOBALS['config'] = $snap;
$b = vcm_batch_apply_post($mk(), array('dup_action' => array('update'), 'include' => array('yes'), 'monitor' => array('9.9.9.1'),
	'vlans' => array(), 'key_validity_days' => '300', 'keep' => array(array('nat' => 'schema'))));
check(vcm_batch_plan($b)['errors'] !== array(), 'M2: update without VLANs refused');
