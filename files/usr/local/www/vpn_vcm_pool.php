<?php
/*
 * vpn_vcm_pool.php
 *
 * VPN Client Manager: monitoring pool – monitor IPs, their use by all
 * gateways, online lists. Lists only add and mark, nothing is removed
 * automatically; IPs a gateway uses are never removed.
 * Licensed under the Apache License, Version 2.0
 */
##|+PRIV
##|*IDENT=page-vpn-vpnclientmanager
##|*NAME=VPN: VPN Client Manager
##|*DESCR=Allow access to the VPN Client Manager pages.
##|*MATCH=vpn_vcm_*
##|-PRIV

require_once('guiconfig.inc');
require_once('/usr/local/pkg/vpnclientmanager.inc');

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Monitoring pool'));
$pglinks = array('', 'vpn_vcm_overview.php', '@self');

$h = function ($s) {
	return htmlspecialchars((string)$s);
};
$messages = array();
$report = array();
$sel = array_values(array_filter((array)($_POST['sel'] ?? array()), 'is_string'));

if (isset($_POST['add'])) {
	$ips = array();
	$p = vcm_pool_parse_list((string)($_POST['add_ips'] ?? ''));
	foreach ($p['items'] as $it) {
		$ips[] = $it['ip'];
	}
	$r = vcm_pool_add($ips, trim((string)($_POST['descr'] ?? '')), !empty($_POST['force']));
	/* descriptions written behind the IP win over the common one */
	if ($r['added']) {
		$descr = array_column($p['items'], 'descr', 'ip');
		$pool = vcm_pool();
		foreach ($pool as $k => $row) {
			if (in_array($row['ip'], $r['added'], true) && ($descr[$row['ip']] ?? '') !== '') {
				$pool[$k]['descr'] = $descr[$row['ip']];
			}
		}
		vcm_pool_set($pool);
		write_config('VPN Client Manager: ' . vcm_t('%d IPs added to the monitoring pool', count($r['added'])));
		$messages[] = array('success', vcm_t('Added: %s', implode(', ', $r['added'])));
	}
	$silent = array_diff($r['failed'], $r['added']);
	if ($silent) {
		$messages[] = array('warning', vcm_t('No answer to ping, not added: %s. Tick "Add even without an answer" to add them anyway.', implode(', ', $silent)));
	}
	if ($p['examples']) {
		$messages[] = array('warning', vcm_t('Not an IPv4 address: %s', implode(', ', $p['examples'])));
	}
	if ($r['duplicate']) {
		$messages[] = array('info', vcm_t('Already in the pool: %s', implode(', ', $r['duplicate'])));
	}
	foreach ($r['warnings'] as $w) {
		$messages[] = array('warning', $w);
	}
} elseif (isset($_POST['remove']) && $sel) {
	$r = vcm_pool_remove($sel);
	if ($r['removed']) {
		write_config('VPN Client Manager: ' . vcm_t('%d IPs removed from the monitoring pool', count($r['removed'])));
		$messages[] = array('success', vcm_t('Removed: %s', implode(', ', $r['removed'])));
	}
	foreach ($r['kept_in_use'] as $ip => $gw) {
		$messages[] = array('warning', vcm_t('%1$s is kept: gateway %2$s uses it.', $ip, $gw));
	}
} elseif (isset($_POST['ping']) && $sel) {
	$r = vcm_pool_ping($sel);
	if ($r) {
		write_config('VPN Client Manager: ' . vcm_t('monitoring pool checked by ping'));
		$ok = array_keys(array_filter($r));
		$no = array_keys(array_filter($r, function ($v) {
			return !$v;
		}));
		$messages[] = array($no ? 'warning' : 'success', vcm_t('Answer: %1$s. No answer: %2$s.', $ok ? implode(', ', $ok) : '–', $no ? implode(', ', $no) : '–'));
	}
} elseif (isset($_POST['url_add'])) {
	$r = vcm_pool_url_save(array('url' => (string)($_POST['url'] ?? ''), 'descr' => (string)($_POST['url_descr'] ?? '')));
	$messages[] = $r['errors'] ? array('danger', implode(' ', $r['errors'])) : array('success', vcm_t('List added. Fetch it with "Fetch now".'));
} elseif (isset($_POST['url_delete']) && is_string($_POST['url_delete'])) {
	if (in_array($_POST['url_delete'], array_column(vcm_pool_urls(), 'id'), true)) {
		vcm_pool_url_delete($_POST['url_delete']);
		$messages[] = array('success', vcm_t('List removed. Its IPs stay in the pool, marked as no longer in the source.'));
	}
} elseif (isset($_POST['fetch']) && is_string($_POST['fetch'])) {
	$report = vcm_pool_fetch(($_POST['fetch'] === 'all') ? null : $_POST['fetch']);
}

include('head.inc');
vcm_tabs('pool');
foreach ($messages as $m) {
	print_info_box($h($m[1]), $m[0], false);
}
foreach ($report as $r) {
	$txt = $r['url'] . ': ' . ($r['ok'] ?
		vcm_t('%1$d new, %2$d no longer listed, %3$d back, %4$d lines skipped', $r['added'], $r['marked'], $r['unmarked'], $r['skipped']) :
		vcm_t('Error: %s', $r['error']));
	if ($r['examples']) {
		$txt .= ' – ' . vcm_t('skipped lines, e.g.: %s', implode(' | ', $r['examples']));
	}
	print_info_box($h($txt), $r['ok'] ? 'success' : 'warning', false);
}

$pool = vcm_pool();
$usage = vcm_pool_usage();
$urls = array_column(vcm_pool_urls(), null, 'id');
$lbl = function ($cls, $t) use ($h) {
	return '<span class="label label-' . $cls . '">' . $h($t) . '</span>';
};
?>
<form method="post" action="vpn_vcm_pool.php">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Monitor IPs')?></h2></div>
	<div class="panel-body">
		<p><?=vcm_t('pfSense needs a separate monitor IP for every gateway and routes it through that gateway. New gateways get free IPs from this pool.')?></p>
<?php if (!$pool): ?>
		<p><?=vcm_t('The pool is empty. Add IPs below or add a list.')?></p>
<?php else: ?>
		<div class="table-responsive">
		<table class="table table-condensed table-striped table-hover">
			<thead><tr><th><input type="checkbox" id="vcm-pool-all"></th><th><?=vcm_t('IP')?></th><th><?=vcm_t('Description')?></th><th><?=vcm_t('Source')?></th>
				<th><?=vcm_t('Used by')?></th><th><?=vcm_t('Ping')?></th><th><?=vcm_t('Status')?></th></tr></thead>
			<tbody>
<?php foreach ($pool as $r):
	$u = $usage[$r['ip']] ?? array();
	$st = array();
	$st[] = $u ? $lbl('info', vcm_t('in use')) : $lbl('success', vcm_t('free'));
	if ($r['missing_since'] !== '') {
		$st[] = $lbl('warning', vcm_t('no longer in the source'));
	}
	if ($r['ping'] === 'fail') {
		$st[] = $lbl('danger', vcm_t('no answer'));
	}
	$src = ($r['source'] === 'manual') ? vcm_t('by hand') : (($urls[$r['source']]['descr'] ?? '') !== '' ? $urls[$r['source']]['descr'] : ($urls[$r['source']]['url'] ?? $r['source'])); ?>
				<tr>
					<td><input type="checkbox" class="vcm-pool-sel" name="sel[]" value="<?=$h($r['ip'])?>"></td>
					<td><?=$h($r['ip'])?></td>
					<td><?=$h($r['descr'])?></td>
					<td><?=$h($src)?></td>
					<td><?=$h(implode(', ', array_map(function ($x) {
						return $x['gw'] . (($x['tid'] === null) ? '' : ' (' . vcm_t('this package') . ')');
					}, $u)))?></td>
					<td><?=$h(($r['ping'] === 'ok') ? vcm_t('answers') : (($r['ping'] === 'fail') ? vcm_t('no answer') : '–'))?><?=($r['ping_at'] !== '') ? '<br><small>' . $h($r['ping_at']) . '</small>' : ''?></td>
					<td><?=implode(' ', $st)?></td>
				</tr>
<?php endforeach; ?>
			</tbody>
		</table>
		</div>
		<nav class="action-buttons">
			<?=vcm_t('Selected IPs:')?>
			<button type="submit" name="ping" value="1" class="btn btn-sm btn-default"><i class="fa-solid fa-satellite-dish icon-embed-btn"></i><?=vcm_t('Check by ping')?></button>
			<button type="submit" name="remove" value="1" class="btn btn-sm btn-danger"><i class="fa-solid fa-trash-can icon-embed-btn"></i><?=vcm_t('Remove')?></button>
		</nav>
		<p class="help-block"><?=vcm_t('IPs a gateway uses are never removed.')?></p>
<?php endif; ?>
	</div>
</div>
</form>
<?php
$outside = array();
$inpool = array_flip(array_column($pool, 'ip'));
foreach ($usage as $ip => $list) {
	if (!isset($inpool[$ip])) {
		foreach ($list as $x) {
			$outside[] = array($ip, $x['gw']);
		}
	}
}
if ($outside): ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Monitor IPs of gateways outside the pool')?></h2></div>
	<div class="panel-body">
		<table class="table table-condensed"><thead><tr><th><?=vcm_t('IP')?></th><th><?=vcm_t('Gateway')?></th></tr></thead><tbody>
<?php foreach ($outside as $x): ?>
			<tr><td><?=$h($x[0])?></td><td><?=$h($x[1])?></td></tr>
<?php endforeach; ?>
		</tbody></table>
		<p class="help-block"><?=vcm_t('These addresses are taken and never handed out from the pool.')?></p>
	</div>
</div>
<?php endif; ?>
<form method="post" action="vpn_vcm_pool.php">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Add IPs')?></h2></div>
	<div class="panel-body">
		<textarea class="form-control" name="add_ips" rows="4" placeholder="9.9.9.9 # Quad9"></textarea>
		<p class="help-block"><?=vcm_t('One IPv4 address per line; text behind # becomes the description. Each IP is checked by ping first.')?></p>
		<input class="form-control" type="text" name="descr" placeholder="<?=$h(vcm_t('Description (optional)'))?>">
		<div class="checkbox"><label><input type="checkbox" name="force" value="yes"> <?=vcm_t('Add even without an answer')?></label></div>
		<button type="submit" name="add" value="1" class="btn btn-primary"><i class="fa-solid fa-plus icon-embed-btn"></i><?=vcm_t('Add')?></button>
	</div>
</div>
</form>
<form method="post" action="vpn_vcm_pool.php">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Lists')?></h2></div>
	<div class="panel-body">
		<p><?=vcm_t('Text lists with one IPv4 address per line (# starts a comment). They are fetched after the update interval in the settings; new IPs are added, IPs that are no longer listed are only marked.')?></p>
<?php if ($urls): ?>
		<table class="table table-condensed"><thead><tr><th><?=vcm_t('List')?></th><th><?=vcm_t('Last fetch')?></th><th><?=vcm_t('Result')?></th><th></th></tr></thead><tbody>
<?php foreach ($urls as $u): ?>
			<tr>
				<td><?=$h($u['descr'] !== '' ? $u['descr'] : $u['url'])?><br><small><?=$h($u['url'])?></small></td>
				<td><?=$h($u['last_fetch'] ?: '–')?></td>
				<td><?=$h($u['last_result'] ?: '–')?></td>
				<td>
					<button type="submit" name="fetch" value="<?=$h($u['id'])?>" class="btn btn-xs btn-default"><i class="fa-solid fa-download icon-embed-btn"></i><?=vcm_t('Fetch now')?></button>
					<button type="submit" name="url_delete" value="<?=$h($u['id'])?>" class="btn btn-xs btn-danger"><i class="fa-solid fa-trash-can icon-embed-btn"></i><?=vcm_t('Remove')?></button>
				</td>
			</tr>
<?php endforeach; ?>
		</tbody></table>
		<button type="submit" name="fetch" value="all" class="btn btn-sm btn-default"><i class="fa-solid fa-download icon-embed-btn"></i><?=vcm_t('Fetch all now')?></button>
<?php endif; ?>
		<div class="row" style="margin-top: 1em;">
			<div class="col-sm-6"><input class="form-control" type="text" name="url" placeholder="https://…/monitor-ips.txt"></div>
			<div class="col-sm-4"><input class="form-control" type="text" name="url_descr" placeholder="<?=$h(vcm_t('Description (optional)'))?>"></div>
			<div class="col-sm-2"><button type="submit" name="url_add" value="1" class="btn btn-primary"><i class="fa-solid fa-plus icon-embed-btn"></i><?=vcm_t('Add list')?></button></div>
		</div>
	</div>
</div>
</form>
<script>
//<![CDATA[
events.push(function() {
	$('#vcm-pool-all').on('change', function() {
		$('.vcm-pool-sel').prop('checked', this.checked);
	});
});
//]]>
</script>
<?php
include('foot.inc');
