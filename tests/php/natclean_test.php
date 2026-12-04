<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
config_set_path('interfaces/opt5', array('descr' => 'VPN_A', 'if' => 'tun_wg0', 'enable' => '', 'ipaddr' => '10.64.0.2', 'subnet' => '32'));
config_set_path('interfaces/opt6', array('descr' => 'VPN_B', 'if' => 'ovpnc1', 'enable' => ''));
config_set_path('nat/outbound/mode', 'hybrid');
function r($if, $src, $isakmp, $d) {
	$r = array('interface' => $if, 'source' => array('network' => $src), 'destination' => array('any' => ''), 'target' => "{$if}ip", 'descr' => $d);
	if ($isakmp) {
		$r['dstport'] = '500';
		$r['staticnatport'] = '';
	}
	return $r;
}
$order = vcm_interface_order();

// sort without conflicts
$rules = array(r('opt6', 'opt1', false, 'a'), r('opt5', 'lan', true, 'b'), r('wan', 'opt1', true, 'c'), r('wan', 'lan', true, 'd'),
	r('opt5', 'lan', false, 'e'), r('wan', 'lan', false, 'f'), r('wan', 'opt1', false, 'g'));
$s = vcm_nat_sort_all($rules, $order);
check(implode('', array_column($s['rules'], 'descr')) === 'dbfecga', 'sorted like the concept (got ' . implode('', array_column($s['rules'], 'descr')) . ')');
check($s['held'] === array(), 'nothing held');

// any before specific on the same target keeps its place
$s = vcm_nat_sort_all(array(r('wan', 'any', false, 'any'), r('wan', 'lan', true, 'lan')), $order);
check(implode(',', array_column($s['rules'], 'descr')) === 'any,lan' && $s['held'] !== array(), 'overlap keeps order, reported');
// general before ISAKMP of the same source on the same target is kept (port 500 behaviour)
$s = vcm_nat_sort_all(array(r('wan', 'lan', false, 'gen'), r('wan', 'lan', true, 'isa')), $order);
check(implode(',', array_column($s['rules'], 'descr')) === 'gen,isa', 'general before ISAKMP kept');
// different targets are independent
$s = vcm_nat_sort_all(array(r('opt5', 'any', false, 'x'), r('wan', 'lan', true, 'y')), $order);
check(implode(',', array_column($s['rules'], 'descr')) === 'y,x' && $s['held'] === array(), 'other target free');
// inverted source and alias overlap
check(vcm_nat_sources_overlap(array('network' => '10.0.10.0/24', 'not' => ''), array('network' => '10.0.20.0/24')), 'inverted source overlaps');
check(vcm_nat_sources_overlap(array('network' => 'MY_ALIAS'), array('network' => 'lan')), 'alias overlaps');

// source options
check(vcm_nat_source_options(r('wan', '10.0.10.0/24', false, ''))['exact'] === 'lan', 'exact subnet → lan');
check(vcm_nat_source_options(r('wan', '10.0.20.1/24', false, ''))['exact'] === 'opt1', 'host bits ignored → opt1');
$o = vcm_nat_source_options(r('wan', '10.0.0.0/16', false, ''));
check($o['exact'] === null && $o['covered'] === array('lan', 'opt1', 'opt2'), 'wider net: covered interfaces');
check(vcm_nat_source_options(r('wan', 'lan', false, ''))['exact'] === null, 'interface key: nothing to do');
$nr = r('wan', '10.0.10.0/24', false, 'inv');
$nr['source']['not'] = '';
check(vcm_nat_source_options($nr)['exact'] === null, 'inverted not converted');

// plan
config_set_path('nat/outbound/rule', array(r('wan', '10.0.0.0/16', false, 'wide'), r('opt5', '10.0.10.0/24', false, 'exact'), r('wan', 'lan', true, 'isa')));
$p = vcm_natclean_plan(array());
$after = $p['paths']['nat/outbound/rule'];
check($p['errors'] === array() && count($after) === 3, 'keep: same number of rules');
check(array_column($after, null, 'descr')['exact']['source'] === array('network' => 'lan'), 'exact converted');
check(array_column($after, null, 'descr')['wide']['source'] === array('network' => '10.0.0.0/16'), 'wide kept by default');
check(isset($p['options'][0]) && $p['options'][0]['covered'] === array('lan', 'opt1', 'opt2'), 'choice offered for the wide rule');
$p = vcm_natclean_plan(array(0 => 'split'));
$after = $p['paths']['nat/outbound/rule'];
check(count($after) === 5 && count(array_filter($after, function ($r) { return $r['descr'] === 'wide'; })) === 3, 'split into three rules');
$p = vcm_natclean_plan(array(0 => 'if:opt2'));
check(array_column($p['paths']['nat/outbound/rule'], null, 'descr')['wide']['source'] === array('network' => 'opt2'), 'set to one interface');
check(vcm_natclean_plan(array(0 => 'if:wan'))['errors'] !== array(), 'invalid choice');
config_set_path('nat/outbound/rule', array(r('wan', 'lan', true, 'x')));
check(vcm_natclean_plan(array())['errors'] !== array(), 'already tidy: nothing to do');

// page
config_set_path('nat/outbound/rule', array(r('wan', '10.0.0.0/16', false, 'wide'), r('opt5', 'lan', false, 'gen5'), r('wan', 'lan', true, 'isa')));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_natclean.php', array(), array(), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'name="choice[0]"') !== false && strpos($o, 'name="execute"') !== false && strpos($o, 'WRITE_CONFIG') === false, 'preview with choice');
$o = render_page('vpn_vcm_natclean.php', array('execute' => '1', 'state' => (preg_match('/name="state" value="([0-9a-f]{40})"/', $o, $sm) ? $sm[1] : ''), 'choice' => array(0 => 'split')), array(), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && count($GLOBALS['page_cfg']['nat']['outbound']['rule']) === 5, 'executed with split');
check(strpos($o, 'INFO[success]') !== false && strpos($o, 'vpn_vcm_overview.php') !== false, 'result shown');
$o = render_page('vpn_vcm_natclean.php', array(), array(), $cfg, array('VCM_LANG' => 'de_DE'));
check(!preg_match($bad, $o), 'german page');
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(strpos($o, 'vpn_vcm_natclean.php') !== false, 'button in overview');

// 0.4.2: only rules that really wait behind a rule count as kept back (no cascade)
$s = vcm_nat_sort_all(array(r('opt5', 'any', false, 'x'), r('opt5', 'lan', true, 'y'), r('wan', 'lan', true, 'a'), r('wan', 'opt1', true, 'b')), $order);
check(implode('', array_column($s['rules'], 'descr')) === 'abxy', 'order with one dependency (got ' . implode('', array_column($s['rules'], 'descr')) . ')');
check($s['held'] === array(1), 'only the rule behind a dependency is kept back (got ' . json_encode($s['held']) . ')');

// 0.4.2: one readable table: new order, previous position, old → new source, labels instead of row colours
config_set_path('nat/outbound/rule', array(r('wan', 'any', false, 'anyrule'), r('wan', '10.0.10.0/24', true, 'exactrule'), r('opt5', 'lan', true, 'vpnrule')));
$o = render_page('vpn_vcm_natclean.php', array(), array(), $GLOBALS['config']);
check(!preg_match($bad, $o) && substr_count($o, '<table') === 1, 'one table only');
check(strpos($o, 'class="warning"') === false && strpos($o, 'class="info"') === false, 'no coloured rows (unreadable in the dark theme)');
check(preg_match('/<td>1<\/td><td>3<\/td>/', $o) === 1, 'new position 1 shows previous position 3');
check(strpos($o, '10.0.10.0/24 → LAN subnets') !== false, 'changed source shown old → new');
check(strpos($o, 'label-warning') !== false && strpos($o, 'label-info') !== false, 'kept back and source changed as labels');
$p = vcm_natclean_plan(array());
check(!preg_match('/"vcm_/', json_encode($p['paths'])), 'no helper fields written to the config');
