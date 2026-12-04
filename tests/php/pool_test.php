<?php
// env: PING_OK=9.9.9.1,9.9.9.2,9.9.9.5
require_once(__DIR__ . '/_boot.php');
$today = '2026-12-04';

// --- usage: all gateways, effective monitor IP
config_set_path('gateways/gateway_item', array(
	array('name' => 'GW_WANDVB', 'interface' => 'wan', 'gateway' => 'dynamic'),
	array('name' => 'GW_FOREIGN', 'interface' => 'opt1', 'gateway' => '10.9.0.1', 'monitor' => '9.9.9.1'),
	array('name' => 'GW_NOMON', 'interface' => 'opt2', 'gateway' => '10.8.0.1'),
	array('name' => 'GW_OFF', 'interface' => 'opt2', 'gateway' => '10.7.0.1', 'monitor' => '9.9.9.3', 'monitor_disable' => ''),
	array('name' => 'GWV4_WVPN_FRA_PRIV', 'interface' => 'opt3', 'gateway' => '10.64.0.2', 'monitor' => '9.9.9.2', 'descr' => '[VCM:t1] x'),
));
$u = vcm_pool_usage();
check(($u['9.9.9.1'][0]['gw'] ?? '') === 'GW_FOREIGN' && $u['9.9.9.1'][0]['tid'] === null, 'foreign gateway uses its monitor IP');
check(($u['10.8.0.1'][0]['gw'] ?? '') === 'GW_NOMON', 'gateway without monitor monitors its own address');
check(!isset($u['9.9.9.3']), 'monitor_disable: not in use');
check(($u['9.9.9.2'][0]['tid'] ?? '') === 't1', 'own gateway with tunnel id');

// --- parser
$p = vcm_pool_parse_list("\xEF\xBB\xBF# list\r\n9.9.9.10\r\n9.9.9.11 # Quad9 b\n\n9.9.9.12\t#\ttab comment\n2001:db8::1\n10.0.0.0/8\n<html>\n9.9.9.10\n999.1.1.1\n");
check(array_column($p['items'], 'ip') === array('9.9.9.10', '9.9.9.11', '9.9.9.12'), 'parser: valid IPv4 once');
check($p['items'][1]['descr'] === 'Quad9 b' && $p['items'][2]['descr'] === 'tab comment', 'parser: comment behind the IP is the description');
check($p['skipped'] === 4 && count($p['examples']) === 4 && in_array('<html>', $p['examples'], true), 'parser: skipped lines counted with examples');

// --- merge
$pool = array(
	array('ip' => '9.9.9.1', 'descr' => '', 'source' => 'u1', 'added' => '2026-01-01', 'missing_since' => '', 'ping' => '', 'ping_at' => ''),
	array('ip' => '9.9.9.4', 'descr' => '', 'source' => 'u1', 'added' => '2026-01-01', 'missing_since' => '2026-11-01', 'ping' => '', 'ping_at' => ''),
	array('ip' => '9.9.9.5', 'descr' => 'mine', 'source' => 'manual', 'added' => '2026-01-01', 'missing_since' => '', 'ping' => '', 'ping_at' => ''),
	array('ip' => '9.9.9.6', 'descr' => '', 'source' => 'u2', 'added' => '2026-01-01', 'missing_since' => '', 'ping' => '', 'ping_at' => ''),
);
$m = vcm_pool_merge($pool, vcm_pool_parse_list("9.9.9.4\n9.9.9.7 # new\n9.9.9.5\n"), 'u1', $today);
$by = array_column($m['pool'], null, 'ip');
check($m['added'] === 1 && isset($by['9.9.9.7']) && $by['9.9.9.7']['source'] === 'u1' && $by['9.9.9.7']['added'] === $today && $by['9.9.9.7']['descr'] === 'new', 'merge: new IP added');
check($m['marked'] === 1 && $by['9.9.9.1']['missing_since'] === $today, 'merge: vanished IP marked, not removed (even though a gateway uses it)');
check($m['unmarked'] === 1 && $by['9.9.9.4']['missing_since'] === '', 'merge: returning IP unmarked');
check($by['9.9.9.5']['source'] === 'manual' && $by['9.9.9.5']['missing_since'] === '' && $by['9.9.9.6']['missing_since'] === '', 'merge: manual and other lists untouched');
check(count($m['pool']) === 5, 'merge never removes');

// --- free
vcm_pool_set(array(
	array('ip' => '9.9.9.1', 'source' => 'manual'), array('ip' => '9.9.9.20', 'source' => 'manual', 'ping' => 'fail'),
	array('ip' => '9.9.9.21', 'source' => 'u1', 'missing_since' => '2026-11-01'), array('ip' => '9.9.9.22', 'source' => 'manual'),
	array('ip' => '9.9.9.23', 'source' => 'manual'),
));
check(vcm_pool_free() === array('9.9.9.22', '9.9.9.23'), 'free: skips used, failed ping and vanished');
check(vcm_pool_free(array('9.9.9.22')) === array('9.9.9.23'), 'free: skips taken');
check(vcm_pool()[0]['descr'] === '' && vcm_pool()[0]['added'] === '', 'pool rows get all fields');

// --- add with ping
config_set_path('system/dnsserver', array('9.9.9.9'));
$r = vcm_pool_add(array('9.9.9.5', '9.9.9.30', 'x.y', '9.9.9.22', '9.9.9.9', '10.0.10.1'), 'manual list', false);
check($r['added'] === array('9.9.9.5'), 'add: answering IP added (got ' . json_encode($r['added']) . ')');
check(in_array('9.9.9.30', $r['failed'], true) && !in_array('9.9.9.30', array_column(vcm_pool(), 'ip'), true), 'add: not answering → not added');
check($r['invalid'] === array('x.y') && $r['duplicate'] === array('9.9.9.22'), 'add: invalid and duplicate reported');
check(isset($r['warnings']['9.9.9.9']) && isset($r['warnings']['10.0.10.1']), 'add: DNS server and interface address warned');
$r = vcm_pool_add(array('9.9.9.30'), '', true);
$row = array_column(vcm_pool(), null, 'ip')['9.9.9.30'] ?? array();
check($r['added'] === array('9.9.9.30') && $row['ping'] === 'fail' && $row['source'] === 'manual', 'add with force: added, ping result kept');

// --- remove
$r = vcm_pool_remove(array('9.9.9.1', '9.9.9.23', '9.9.9.99'));
check($r['removed'] === array('9.9.9.23') && ($r['kept_in_use']['9.9.9.1'] ?? '') === 'GW_FOREIGN', 'remove: used IP kept and named');
check(in_array('9.9.9.1', array_column(vcm_pool(), 'ip'), true) && !in_array('9.9.9.23', array_column(vcm_pool(), 'ip'), true), 'remove: pool updated');

// --- ping check
$r = vcm_pool_ping(array('9.9.9.22', '9.9.9.5'));
$by = array_column(vcm_pool(), null, 'ip');
check($by['9.9.9.5']['ping'] === 'ok' && $by['9.9.9.22']['ping'] === 'fail' && $by['9.9.9.22']['ping_at'] !== '', 'ping check stores result and time');
