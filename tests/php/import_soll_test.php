<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels(array('de-fra.conf'), '9.9.9.1');
$t = vcm_tunnel('t1');
$gwi = function ($name) {
	foreach (config_get_path('gateways/gateway_item') as $i => $g) {
		if ($g['name'] === $name) {
			return $i;
		}
	}
};
$i = $gwi($t['gw_name']);
config_set_path("gateways/gateway_item/{$i}/monitor", '8.8.4.4');
config_set_path("gateways/gateway_item/{$i}/latencyhigh", '900');
$snap = $GLOBALS['config'];
$conf = preg_replace('/^Endpoint\s*=.*$/m', 'Endpoint = new.example.org:51820', file_get_contents("$F/de-fra.conf"));
$mk = function () use ($conf) {
	$b = vcm_batch_create('e1', array(array('name' => 'de-fra.conf', 'content' => $conf)));
	$b['options']['vlans'] = array('lan', 'opt1');
	return $b;
};

// preview: manual parts with fields, default keep
$b = $mk();
check($b['rows'][0]['dup_tunnel'] === 't1' && array_keys($b['rows'][0]['manual']) === array('gateway'), 'update row knows the manual part');
check($b['rows'][0]['keep'] === array('gateway' => true), 'default: keep');
ob_start();
vcm_batch_save($b);
ob_end_clean();
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $b['id']), $GLOBALS['config']);
check(!preg_match($bad, $o) && strpos($o, 'name="keep[0][gateway]"') !== false && strpos($o, 'latencyhigh') !== false && strpos($o, '8.8.4.4') !== false, 'preview shows part, field, value and choice');

// keep: monitor and threshold stay, endpoint new, gateway still marked, peer not
$p = vcm_batch_plan($b);
check($p['errors'] === array(), 'plan ok: ' . implode(' ', $p['errors']));
check((bool)array_filter($p['changes'], function ($c) {
	return $c['action'] === 'keep' && $c['kind'] === 'gateway';
}), 'confirmation names the kept manual version');
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
$g = config_get_path("gateways/gateway_item/{$gwi($t['gw_name'])}");
check($g['monitor'] === '8.8.4.4' && $g['latencyhigh'] === '900', 'keep: manual values stay');
check(config_get_path('installedpackages/wireguard/peers/item/0/endpoint') === 'new.example.org', 'keep: endpoint from the file arrives');
check(array_keys(vcm_soll_diff(vcm_tunnel('t1'))) === array('gateway'), 'keep: gateway still marked, nothing else');

// schema: gateway as built, no marks
$GLOBALS['config'] = $snap;
$b = vcm_batch_apply_post($mk(), array('dup_action' => array('update'), 'include' => array('yes'), 'monitor' => array('9.9.9.1'), 'vlans' => array('lan', 'opt1'), 'key_validity_days' => '300', 'keep' => array(array('gateway' => 'schema'))));
check($b['rows'][0]['keep'] === array('gateway' => false), 'choice "schema" stored');
$p = vcm_batch_plan($b);
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
$g = config_get_path("gateways/gateway_item/{$gwi($t['gw_name'])}");
check($g['monitor'] === '9.9.9.1' && ($g['latencyhigh'] ?? '') === '' && vcm_soll_diff(vcm_tunnel('t1')) === array(), 'schema: back to the target state, no marks');

// NAT rule deleted by hand + schema → rules back
$GLOBALS['config'] = $snap;
$nat = array_values(array_filter(config_get_path('nat/outbound/rule'), function ($r) {
	return !(vcm_marker_parse((string)($r['descr'] ?? '')) === 't1' && ($r['dstport'] ?? '') === '500' && ($r['source']['network'] ?? '') === 'lan');
}));
config_set_path('nat/outbound/rule', $nat);
$b = $mk();
check(isset($b['rows'][0]['manual']['nat']), 'deleted NAT rule is a manual change');
$b = vcm_batch_apply_post($b, array('dup_action' => array('update'), 'include' => array('yes'), 'monitor' => array('9.9.9.1'), 'vlans' => array('lan', 'opt1'), 'key_validity_days' => '300', 'keep' => array(array('gateway' => 'keep', 'nat' => 'schema'))));
ob_start();
vcm_paths_execute(vcm_batch_plan($b), 'x');
ob_end_clean();
$own = array_filter(config_get_path('nat/outbound/rule'), function ($r) {
	return vcm_marker_parse((string)($r['descr'] ?? '')) === 't1';
});
check(count($own) === 4 && array_keys(vcm_soll_diff(vcm_tunnel('t1'))) === array('gateway'), 'NAT rebuilt, only the kept gateway still marked');

// secrets: changed private key shown only as "changed"
$GLOBALS['config'] = $snap;
config_set_path('installedpackages/wireguard/tunnels/item/0/privatekey', 'SECRETSECRETSECRETSECRETSECRETSECRETSECRET=');
$b = $mk();
ob_start();
vcm_batch_save($b);
ob_end_clean();
$o = render_page('vpn_vcm_import.php', array(), array('batch' => $b['id']), $GLOBALS['config']);
check(strpos($o, 'SECRETSECRET') === false && strpos($o, 'hash:') === false && strpos($o, 'privatekey') !== false, 'secret named, value not shown');
