<?php
require_once(__DIR__ . '/_boot.php');
/* on the box a take-down step hung before write_config: the tunnels stayed
   configured. Save first, take down afterwards with the old interface config. */
vcm_test_two_tunnels();
$if3 = config_get_path('interfaces/opt3');
ob_start();
vcm_paths_execute(vcm_action_plan('delete', array('t1', 't2')), 'test');
ob_end_clean();
$log = $GLOBALS['vcm_call_log'];
$w = array_search('write_config', $log, true);
$d = null;
$o = null;
foreach ($log as $i => $l) {
	$d = ($d === null && strpos($l, 'interface_bring_down(') === 0) ? $i : $d;
	$o = ($o === null && strpos($l, 'openvpn_delete(') === 0) ? $i : $o;
}
check($w !== false && $d !== null && $o !== null && $w < $d && $w < $o, 'saved before taking down');
/* destroying the tunnel device while OpenVPN still holds it hung in the kernel:
   the client goes first (openvpn_delete removes its device), interfaces are only
   taken down, not destroyed (the WireGuard sync removes its interfaces) */
check($o < $d, 'OpenVPN client removed before the interfaces are taken down');
check(strpos(implode(' ', $log), 'interface_bring_down(' . json_encode(array('opt3', false, $if3))) !== false, 'taken down without destroy, with the old interface config');

// the running step is shown while a job runs
vcm_test_two_tunnels();
$tok = vcm_job_start();
$GLOBALS['vcm_job'] = $tok;
$seen = '';
function vcm_test_peek() { $GLOBALS['peek'] = vcm_job_load($GLOBALS['vcm_job'])['step'] ?? ''; }
$err = array();
vcm_reload_step($err, 'vcm_test_peek');
check(strpos($GLOBALS['peek'], 'vcm_test_peek') === 0, 'step written to the job');
$GLOBALS['vcm_job'] = null;
$o = render_page('vpn_vcm_overview.php', array(), array('job' => $tok), $GLOBALS['config']);
check(strpos($o, 'vcm_test_peek') !== false, 'page shows the running step');
check(strpos($o, 'Managed tunnels') === false, 'no tunnel status while the job runs');
