<?php
// env: DEFAULT_GW=GW_WANDVB
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
ob_start();
vcm_provider_save(array('name' => 'Privado', 'short' => 'PRIV'));
vcm_entry_save(array('provider' => 'p1', 'suffix' => 'Home', 'last_vlans' => 'lan,opt1', 'ovpn_user' => 'u1', 'ovpn_pass' => 'pw1'));
ob_end_clean();
config_set_path('gateways/gateway_item', array(array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic', 'monitor' => '1.1.1.1')));
config_set_path('nat/outbound/mode', 'automatic');
$wgtext = file_get_contents("$F/de-fra.conf");
function mkbatch($files) {
	global $F;
	$up = array();
	foreach ($files as $name => $content) {
		$up[] = array('name' => $name, 'content' => $content ?? file_get_contents("$F/$name"));
	}
	$b = vcm_batch_create('e1', $up);
	foreach ($b['rows'] as $i => $r) {
		$b['rows'][$i]['include'] = true;
	}
	return $b;
}
function kinds($plan, $action = null) {
	$o = array();
	foreach ($plan['changes'] as $c) {
		if ($action === null || $c['action'] === $action) {
			$o[] = $c['kind'];
		}
	}
	return $o;
}

// plan_new_wg
$b = mkbatch(array('de-fra.conf' => null));
check(vcm_batch_errors($b) === array(), 'wg batch valid');
$p = vcm_batch_plan($b);
check($p['errors'] === array(), 'plan without errors');
$k = kinds($p);
check($k[0] === 'nat_mode' && $k[1] === 'default_gw', 'mode and default gw first');
check(count(array_keys($k, 'nat_rule')) === 4 && in_array('wg_tunnel', $k, true) && in_array('wg_peer', $k, true) && in_array('interface', $k, true) && in_array('gateway', $k, true) && end($k) === 'entry', 'wg objects listed (got ' . implode(',', $k) . ')');
$tun = $p['paths']['installedpackages/wireguard/tunnels/item'];
check(count($tun) === 1 && $tun[0]['name'] === 'tun_wg0' && strpos($tun[0]['descr'], '[VCM:t1] ') === 0 && $tun[0]['enabled'] === 'yes', 'wg tunnel with marker');
check($p['paths']['interfaces/opt3']['if'] === 'tun_wg0' && $p['paths']['interfaces/opt3']['descr'] === 'I_WVPN_FRA_PRIV' && $p['paths']['interfaces/opt3']['ipaddr'] === '10.64.0.2', 'interface opt3');
$gws = array_column($p['paths']['gateways/gateway_item'], null, 'name');
check($gws['GWV4_WVPN_FRA_PRIV']['gateway'] === '10.64.0.2' && isset($gws['GW_WANDVB']), 'gateway added, existing kept');
$nat = $p['paths']['nat/outbound/rule'];
check(count($nat) === 4 && $nat[0]['source']['network'] === 'lan' && $nat[0]['interface'] === 'opt3' && isset($nat[0]['staticnatport']), 'nat rules lan first, isakmp first');
check($p['paths']['nat/outbound/mode'] === 'hybrid' && $p['paths']['gateways/defaultgw4'] === 'GW_WANDVB', 'mode hybrid, default gw');
check($p['tunnels'][0]['id'] === 't1' && $p['tunnels'][0]['wg_name'] === 'tun_wg0' && $p['tunnels'][0]['if_key'] === 'opt3' && $p['tunnels'][0]['vlans'] === 'lan,opt1' && $p['tunnels'][0]['wg_address'] === '10.64.0.2/32', 'tunnel record');
check($p['reload']['wg'] === array('tun_wg0') && $p['reload']['if'] === array('opt3'), 'reload list');
check(strpos(json_encode($p['changes']), 'PrivateKey') === false && strpos(json_encode($p['changes']), '1+eFaDLhwFgG') === false, 'no secrets in changes');
$b2 = $b; $b2['options']['set_default_gw'] = false;
check(!in_array('default_gw', kinds(vcm_batch_plan($b2)), true) && !isset(vcm_batch_plan($b2)['paths']['gateways/defaultgw4']), 'default gw not set when unchecked');

// plan_new_ovpn_reuses_ca
config_set_path('ca', array(array('refid' => 'caX', 'descr' => 'mine', 'crt' => base64_encode(vcm_parse_ovpn(file_get_contents("$F/us_nyc.ovpn"))['ca']))));
$b = mkbatch(array('us_nyc.ovpn' => null));
$p = vcm_batch_plan($b);
$cl = $p['paths']['openvpn/openvpn-client'];
check(count($cl) === 1 && $cl[0]['caref'] === 'caX' && $cl[0]['vpnid'] === '1' && $cl[0]['auth_user'] === 'u1', 'ovpn client reuses ca');
check(!in_array('ca', kinds($p), true) && !isset($p['paths']['ca']), 'no new ca');
check($p['paths']['interfaces/opt3']['if'] === 'ovpnc1' && !isset($p['paths']['interfaces/opt3']['ipaddr']), 'ovpn interface');
config_del_path('ca');
$p = vcm_batch_plan($b);
check(in_array('ca', kinds($p, 'new'), true) && count($p['paths']['ca']) === 1 && $p['paths']['openvpn/openvpn-client'][0]['caref'] === $p['paths']['ca'][0]['refid'], 'new ca when missing');

// plan_same_address_one_active
$b = mkbatch(array('de-fra.conf' => null, 'nl-ams.conf' => str_replace('de-fra', 'nl-ams', $wgtext)));
$p = vcm_batch_plan($b);
$tun = $p['paths']['installedpackages/wireguard/tunnels/item'];
$peers = $p['paths']['installedpackages/wireguard/peers/item'];
check($tun[0]['enabled'] === 'yes' && $tun[1]['enabled'] === 'yes' && $peers[0]['enabled'] === 'yes' && $peers[1]['enabled'] === 'no', 'same address: second peer disabled, tunnels enabled');
check(isset($p['paths']['interfaces/opt3']['enable']) && !isset($p['paths']['interfaces/opt4']['enable']), 'second interface disabled');
$dis = array_filter($p['changes'], function ($c) { return $c['action'] === 'disable'; });
check(count($dis) === 1, 'one disable change with reason');
$gws = array_column($p['paths']['gateways/gateway_item'], null, 'name');
check(isset($gws['GWV4_WVPN_AMS_PRIV']['disabled']) && !isset($gws['GWV4_WVPN_FRA_PRIV']['disabled']), 'second gateway disabled');
$n2 = array_filter($p['paths']['nat/outbound/rule'], function ($r) { return $r['interface'] === 'opt4'; });
check(count($n2) === 4 && count(array_filter($n2, function ($r) { return isset($r['disabled']); })) === 4, 'nat of disabled tunnel disabled');

// plan_same_address_existing_active
config_set_path('interfaces/opt3', array('descr' => 'MYWG', 'if' => 'tun_wg0', 'enable' => '', 'ipaddr' => '10.64.0.2', 'subnet' => '32'));
config_set_path('installedpackages/wireguard/tunnels/item', array(array('name' => 'tun_wg0', 'enabled' => 'yes', 'listenport' => '51820')));
$p = vcm_batch_plan(mkbatch(array('de-fra.conf' => null)));
check($p['paths']['installedpackages/wireguard/peers/item'][0]['enabled'] === 'no' && $p['paths']['installedpackages/wireguard/tunnels/item'][1]['enabled'] === 'yes' && $p['paths']['installedpackages/wireguard/tunnels/item'][1]['name'] === 'tun_wg1', 'existing active address: new peer disabled');
config_del_path('interfaces/opt3');
config_del_path('installedpackages/wireguard');

// errors
$e = array_merge(vcm_entry('e1'), array('ovpn_user' => ''));
ob_start(); vcm_entry_save(array('id' => 'e1', 'ovpn_user' => '')); ob_end_clean();
$b = mkbatch(array('us_nyc.ovpn' => null));
check(count(array_filter(vcm_batch_errors($b), function ($x) { return strpos($x, 'OpenVPN') !== false; })) === 1, 'missing ovpn credentials');
ob_start(); vcm_entry_save(array('id' => 'e1', 'ovpn_user' => 'u1')); ob_end_clean();
$b = mkbatch(array('de-fra.conf' => null, 'nl-ams.conf' => str_replace('de-fra', 'nl-ams', $wgtext)));
$b['rows'][0]['monitor'] = '9.9.9.9';
$b['rows'][1]['monitor'] = '9.9.9.9';
check(count(vcm_batch_errors($b)) === 1, 'monitor twice in batch');
$b['rows'][1]['monitor'] = '1.1.1.1';
check(count(vcm_batch_errors($b)) === 1, 'monitor used by other gateway');
$b['rows'][1]['monitor'] = '10.64.0.2';
check(count(vcm_batch_errors($b)) === 1, 'monitor = tunnel address');
$b['rows'][1]['monitor'] = '';
$b['rows'][1]['gw_name'] = 'any';
$b['rows'][1]['manual_names'] = true;
check(count(vcm_batch_errors($b)) >= 1, 'reserved gateway name');
config_set_path('nat/outbound/mode', 'disabled');
check(count(vcm_batch_errors(mkbatch(array('de-fra.conf' => null)))) === 1, 'nat disabled');
config_set_path('nat/outbound/mode', 'automatic');

// update: execute-like state, then plan the same file again
$b = mkbatch(array('de-fra.conf' => null));
$p = vcm_batch_plan($b);
foreach ($p['paths'] as $path => $v) {
	config_set_path($path, $v);
}
foreach ($p['tunnels'] as $t) {
	vcm_tunnel_save($t);
}
config_set_path(VCM_CFG . '/counters/t', '1');
// own NAT rule of a user next to ours
$rules = config_get_path('nat/outbound/rule');
$rules[] = array('interface' => 'opt3', 'source' => array('network' => 'opt2'), 'destination' => array('any' => ''), 'target' => 'opt3ip', 'descr' => 'user rule opt2');
config_set_path('nat/outbound/rule', $rules);
$b = mkbatch(array('de-fra.conf' => str_replace('de-fra.example-vpn.test', 'de-fra2.example-vpn.test', $wgtext)));
check($b['rows'][0]['dup_tunnel'] === 't1' && $b['rows'][0]['vlans'] === array('lan', 'opt1'), 'update row: vlans from tunnel');
check($b['options']['vlans'] === array('lan', 'opt1'), 'only updates: options vlans from tunnel');
$b['options']['vlans'] = array('lan');
$p = vcm_batch_plan($b);
check(count($p['paths']['installedpackages/wireguard/tunnels/item']) === 1 && $p['paths']['installedpackages/wireguard/peers/item'][0]['endpoint'] === 'de-fra2.example-vpn.test', 'update replaces peer, no new tunnel');
check($p['tunnels'][0]['id'] === 't1' && $p['tunnels'][0]['gw_name'] === 'GWV4_WVPN_FRA_PRIV' && $p['tunnels'][0]['if_key'] === 'opt3', 'update keeps names');
$descr = array_column($p['paths']['nat/outbound/rule'], 'descr');
check(count($descr) === 3 && in_array('user rule opt2', $descr, true) && count(preg_grep('/IOT$/', $descr)) === 0, 'update removes only own rules of dropped vlan');
check(in_array('nat_rule', kinds($p, 'remove'), true) && in_array('wg_peer', kinds($p, 'update'), true) && !in_array('nat_mode', kinds($p), true), 'update changes listed');
