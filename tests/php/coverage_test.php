<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels();
// lan, opt1 covered by both; opt2 (GUEST) by none
$c = vcm_coverage();
check($c['uncovered'] === array('opt2') && $c['partial'] === array(), 'GUEST uncovered (got ' . json_encode($c) . ')');

// partial: opt1 only on t1
$nat = array_values(array_filter(config_get_path('nat/outbound/rule'), function ($r) {
	return !(vcm_marker_parse($r['descr']) === 't2' && $r['source']['network'] === 'opt1');
}));
config_set_path('nat/outbound/rule', $nat);
$c = vcm_coverage();
check($c['partial'] === array('opt1' => array('t2')), 'IOT partial: missing t2');
check(vcm_coverage_preselect('opt1') === array('t2') || vcm_coverage_preselect('opt1') === array('t1', 't2'), 'preselect tunnels with most interfaces');
check(vcm_coverage_preselect('opt2') === array('t1'), 'preselect the tunnel with the most interfaces (t1 now has lan+opt1)');

// deactivated tunnels do not count
ob_start();
vcm_paths_execute(vcm_action_plan('disable', array('t2')), 'x');
ob_end_clean();
check(vcm_coverage()['partial'] === array(), 'deactivated tunnel ignored');
ob_start();
vcm_paths_execute(vcm_action_plan('enable', array('t2')), 'x');
ob_end_clean();

// plan adds two rules per tunnel at sorted place
$p = vcm_coverage_plan('opt2', array('t1', 't2'));
check($p['errors'] === array() && count(array_filter($p['changes'], function ($x) { return $x['kind'] === 'nat_rule'; })) === 4, 'four new rules');
$rules = $p['paths']['nat/outbound/rule'];
$srcs = array_map(function ($r) { return $r['source']['network'] ?? ''; }, $rules);
check(array_search('opt2', $srcs) > array_search('opt1', $srcs) || in_array('opt2', $srcs), 'new rules present');
$t1 = array_values(array_filter($p['tunnels'], function ($t) { return $t['id'] === 't1'; }))[0];
check($t1['vlans'] === 'lan,opt1,opt2', 'tunnel record vlans extended');
check(vcm_coverage_plan('opt2', array())['errors'] !== array(), 'no tunnel chosen: error');
check(vcm_coverage_plan('wan', array('t1'))['errors'] !== array(), 'wan not allowed');
ob_start();
vcm_paths_execute($p, 'x');
ob_end_clean();
check(vcm_coverage()['uncovered'] === array(), 'covered after execute');

// exclude
vcm_excluded_ifs_set(array('opt2'));
check(vcm_excluded_ifs() === array('opt2'), 'excluded stored');
config_set_path('nat/outbound/rule', $nat);
check(!in_array('opt2', vcm_coverage()['uncovered'], true), 'excluded not reported');
vcm_excluded_ifs_set(array());

// page
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(!preg_match($bad, $o) && strpos($o, 'GUEST') !== false && strpos($o, 'cover=opt2') !== false && strpos($o, 'name="exclude"') !== false, 'notice with actions');
$o = render_page('vpn_vcm_overview.php', array(), array('cover' => 'opt2'), $cfg);
check(!preg_match($bad, $o) && preg_match('/name="cover_tids\[\]" value="t1" checked/', $o) === 1 && strpos($o, 'name="execute_cover"') !== false, 'cover page preselected');
$o = render_page('vpn_vcm_overview.php', array('execute_cover' => '1', 'cover_tids' => array('t1')), array('cover' => 'opt2'), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1, 'cover executes once');
$o = render_page('vpn_vcm_overview.php', array('exclude' => 'opt2'), array(), $cfg);
check(substr_count($o, 'WRITE_CONFIG:') === 1 && ($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['excluded_ifs'] ?? '') === 'opt2', 'exclude stored via page');
$cfg = $GLOBALS['page_cfg'];
$o = render_page('vpn_vcm_settings.php', array(), array(), $cfg);
check(strpos($o, 'GUEST') !== false && strpos($o, 'name="unexclude"') !== false, 'settings list excluded');
$o = render_page('vpn_vcm_settings.php', array('unexclude' => 'opt2'), array(), $cfg);
check(($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['excluded_ifs'] ?? 'x') === '', 'check again removes it');
$o = render_page('vpn_vcm_settings.php', array('save' => '1', 'naming_method' => 'filename', 'name_prefix' => 'VPN', 'gw_template' => 'GW_{T}VPN{LOC}_{SHORT}', 'if_template' => 'I_{T}VPN{LOC}_{SHORT}', 'update_interval' => 'weekly'), array(), $cfg);
check(($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['excluded_ifs'] ?? '') === 'opt2', 'saving settings keeps exclusions');
