<?php
require_once(__DIR__ . '/_boot.php');

// list_get_normalizes
config_set_path(VCM_CFG . '/providers', '');
check(vcm_list_get('providers') === array(), 'list_get: empty string -> []');
config_del_path(VCM_CFG . '/providers');
check(vcm_list_get('providers') === array(), 'list_get: missing -> []');
config_set_path(VCM_CFG . '/providers', array('item' => array(array('id' => 'p1'))));
check(count(vcm_list_get('providers')) === 1, 'list_get: one element');
config_set_path(VCM_CFG . '/providers', array('item' => array(array('id' => 'p1'), '', 'x')));
check(vcm_list_get('providers') === array(array('id' => 'p1')), 'list_get: non-arrays dropped');

// list_set_empty_removes
vcm_list_set('providers', array());
check(config_get_path(VCM_CFG . '/providers') === null, 'list_set: empty removes node');
vcm_list_set('providers', array(array('id' => 'p9')));
check(config_get_path(VCM_CFG . '/providers/item/0/id') === 'p9', 'list_set: writes item list');

// next_id
check(vcm_next_id('e') === 'e1', 'next_id e1');
check(vcm_next_id('e') === 'e2', 'next_id e2');
check(vcm_next_id('p') === 'p1', 'next_id p1');

// sanitize_name
check(vcm_sanitize_name('Privado Zürich #2') === 'Privado_Zuerich_2', 'sanitize umlaut/space/#');
check(vcm_sanitize_name('123') === 'VPN_123', 'sanitize leading digit');
check(vcm_sanitize_name('___') === 'VPN', 'sanitize empty');
check(vcm_sanitize_name('de-fra.wg') === 'de_fra_wg', 'sanitize separators');
check(strlen(vcm_sanitize_name(str_repeat('a', 40))) === 31, 'sanitize max 31');
check(vcm_sanitize_name('abc_' . str_repeat('d', 26) . '_x') === 'abc_' . str_repeat('d', 26), 'sanitize no trailing _ after cut');

// name_render
check(vcm_name_render('GWV4_{T}VPN{LOC}_{SHORT}', array('T' => 'W', 'LOC' => 'FRA', 'SHORT' => 'PRIV')) === 'GWV4_WVPNFRA_PRIV', 'render gateway');
check(vcm_name_render('I_{T}VPN{LOC}_{SHORT}', array('T' => 'O', 'LOC' => 'DE', 'SHORT' => 'PRIV')) === 'I_OVPNDE_PRIV', 'render interface');
check(vcm_name_render('GWV4_{T}VPN{LOC}_{SHORT}', array('T' => 'W', 'LOC' => 'FRA')) === 'GWV4_WVPNFRA', 'render without short');

// name_unique
check(vcm_name_unique('GWV4_WVPN_FRA_PRIV', array('gwv4_wvpn_fra_priv')) === 'GWV4_WVPN_FRA_PRIV2', 'unique 2');
check(vcm_name_unique('GWV4_WVPN_FRA_PRIV', array('GWV4_WVPN_FRA_PRIV', 'GWV4_WVPN_FRA_PRIV2')) === 'GWV4_WVPN_FRA_PRIV3', 'unique 3');
check(vcm_name_unique('GWV4_WVPN_FRA_PRIV', array('GW_X')) === 'GWV4_WVPN_FRA_PRIV', 'unique free');
$long = str_repeat('A', 31);
$u = vcm_name_unique($long, array($long));
check(strlen($u) === 31 && substr($u, -1) === '2', 'unique respects max');

// marker
check(vcm_marker('t12') === '[VCM:t12]', 'marker');
check(vcm_marker_parse('[VCM:t12] Privado') === 't12', 'marker parse');
check(vcm_marker_parse('x [VCM:t12]') === null, 'marker only at start');
check(vcm_marker_parse('[VCM:12]') === null, 'marker needs t');
check(vcm_tunnels() === array(), 'no tunnels');
