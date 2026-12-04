<?php
require_once(__DIR__ . '/_boot.php');
$F = __DIR__ . '/fixtures';

check(vcm_settings_defaults()['gw_template'] === 'GWV4_{T}VPN_{LOC}_{SHORT}' && vcm_settings_defaults()['if_template'] === 'I_{T}VPN_{LOC}_{SHORT}', 'default gateway template names the address family');

// tunnels created with the old template keep their names on re-import
config_set_path(VCM_CFG . '/settings', array('gw_template' => 'GW_{T}VPN{LOC}_{SHORT}'));
vcm_test_two_tunnels();
check(vcm_tunnel('t1')['gw_name'] === 'GW_WVPNFRA_PRIV', 'old tunnel created with old template');
config_del_path(VCM_CFG . '/settings');

ob_start();
$b = vcm_batch_create('e1', array(
	array('name' => 'de-fra.conf', 'content' => file_get_contents("$F/de-fra.conf")),
	array('name' => 'ch.zrh.wg.conf', 'content' => file_get_contents("$F/ch.zrh.wg.conf")),
));
ob_end_clean();
$rows = array_column($b['rows'], null, 'file');
$names = array_column($b['rows'], 'gw_name');
check(in_array('GW_WVPNFRA_PRIV', $names, true), 'update row shows the existing gateway name');
check(in_array('GWV4_WVPN_ZRH_PRIV', $names, true), 'new tunnel named by the new default (got ' . implode(',', $names) . ')');
foreach ($b['rows'] as $i => $r) {
	$b['rows'][$i]['include'] = true;
}
$p = vcm_batch_plan($b);
$gws = array_column($p['paths']['gateways/gateway_item'] ?? array(), 'name');
check(in_array('GW_WVPNFRA_PRIV', $gws, true) && !in_array('GWV4_WVPN_FRA_PRIV', $gws, true), 'update keeps the gateway name');
