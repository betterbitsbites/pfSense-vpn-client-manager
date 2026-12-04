<?php
require_once(__DIR__ . '/_boot.php');
vcm_test_two_tunnels();
$cfg = $GLOBALS['config'];

// execute answers with a redirect to the job, the work is done after it
$o = render_page('vpn_vcm_overview.php', array('execute' => '1'), array('confirm' => 'delete', 'ids' => 't1,t2'), $cfg);
check(preg_match('/HEADER: Location: vpn_vcm_overview\.php\?job=([0-9a-f]{16})/', $o, $m) === 1, 'redirect to the job');
check(($GLOBALS['page_cfg']['installedpackages']['vpnclientmanager']['tunnels'] ?? null) === null, 'tunnels deleted');
$tok = $m[1] ?? '';
$j = vcm_job_load($tok);
check(($j['done'] ?? false) === true && strpos(json_encode($j['messages']), 'Deleted') !== false, 'job finished with its messages');

// the page shows the result once
$o = render_page('vpn_vcm_overview.php', array(), array('job' => $tok), $GLOBALS['page_cfg']);
check(strpos($o, 'INFO[success]: Deleted') !== false, 'result shown');
check(vcm_job_load($tok) === null, 'job removed after showing');

// a running job: notice and reload
$tok2 = vcm_job_start();
$o = render_page('vpn_vcm_overview.php', array(), array('job' => $tok2), $cfg);
check(strpos($o, 'http-equiv="refresh"') !== false && strpos($o, vcm_t('The changes are being applied.')) !== false, 'running: notice and reload');
check(vcm_job_load('../x') === null, 'bad token');
vcm_job_delete($tok2);
