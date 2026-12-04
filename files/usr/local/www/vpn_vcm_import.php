<?php
/*
 * vpn_vcm_import.php
 *
 * VPN Client Manager: upload WireGuard/OpenVPN files of a provider entry and
 * review them in a preview, confirm the list of changes and create the tunnels.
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

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Import'));
$pglinks = array('', 'vpn_vcm_overview.php', '@self');

function vcm_redirect($url) {
	pfSenseHeader($url);
	exit;
}

vcm_batch_cleanup();

$input_errors = array();
$batch_id = is_string($_GET['batch'] ?? null) ? $_GET['batch'] : '';
$batch = null;
if ($batch_id !== '') {
	$batch = vcm_batch_load($batch_id);
	if ($batch === null) {
		$input_errors[] = vcm_t('This import no longer exists or has expired. Please upload the files again.');
	}
}

if (isset($_POST['upload'])) {
	$entry_id = is_string($_POST['entry'] ?? null) ? $_POST['entry'] : '';
	$uploads = array();
	$f = $_FILES['files'] ?? null;
	if (is_array($f) && is_array($f['name'] ?? null)) {
		foreach ($f['name'] as $i => $name) {
			if (($f['error'][$i] ?? 1) === UPLOAD_ERR_OK && is_string($f['tmp_name'][$i] ?? null)) {
				$uploads[] = array('name' => (string)$name, 'content' => (string)file_get_contents($f['tmp_name'][$i]));
			} elseif (($f['error'][$i] ?? 0) !== UPLOAD_ERR_NO_FILE) {
				$uploads[] = array('name' => (string)$name, 'content' => '');
			}
		}
	}
	if (vcm_entry($entry_id) === null) {
		$input_errors[] = vcm_t('Unknown entry.');
	} elseif (!$uploads) {
		$input_errors[] = vcm_t('No files uploaded.');
	} else {
		$b = vcm_batch_create($entry_id, $uploads);
		$b['options']['upload_limit_hit'] = (count($f['name']) >= (int)ini_get('max_file_uploads'));
		vcm_batch_save($b);
		vcm_redirect('vpn_vcm_import.php?batch=' . $b['id']);
	}
} elseif ($batch !== null && isset($_POST['refresh'])) {
	vcm_batch_save(vcm_batch_apply_post($batch, $_POST));
	vcm_redirect('vpn_vcm_import.php?batch=' . $batch['id']);
} elseif ($batch !== null && isset($_POST['create'])) {
	$batch = vcm_batch_apply_post($batch, $_POST);
	vcm_batch_save($batch);
	vcm_redirect('vpn_vcm_import.php?batch=' . $batch['id'] . (vcm_batch_errors($batch) ? '' : '&confirm=1'));
} elseif ($batch !== null && isset($_POST['execute'])) {
	/* answer the browser first: creating and starting many tunnels takes longer than the web server waits */
	$job = vcm_job_start();
	vcm_job_detach('vpn_vcm_import.php?job=' . $job);
	$result = vcm_batch_execute($batch);
	$msgs = array();
	$names = array();
	if ($result['ok']) {
		$msgs[] = array('success', vcm_t('%d tunnels were created or updated.', count($result['tunnels'])));
		if ($result['reload_errors']) {
			$msgs[] = array('warning', vcm_t('The configuration was saved, but these parts could not be reloaded. Check them or reboot:') . ' ' . implode('; ', $result['reload_errors']));
		}
		foreach ($result['tunnels'] as $tid) {
			$t = vcm_tunnel($tid);
			$names[] = $t['gw_name'] . ' – ' . $t['descr'];
		}
	} else {
		$msgs[] = array('danger', implode(' ', $result['errors']));
	}
	vcm_job_finish($job, $msgs, array('ok' => $result['ok'], 'tunnels' => $names, 'batch' => $batch['id']));
	exit;
} elseif (isset($_POST['cancel'])) {
	vcm_batch_delete($batch_id);
	vcm_redirect('vpn_vcm_import.php');
}

include('head.inc');
if ($input_errors) {
	print_input_errors($input_errors);
}
vcm_tabs('import');

$h = function ($s) {
	return htmlspecialchars((string)$s);
};

/* ---------- result (of the run after the answer, see vcm_job_detach) ---------- */

$job = is_string($_GET['job'] ?? null) ? vcm_job_load($_GET['job']) : null;
if ($job !== null) {
	if (empty($job['done'])) {
		print('<meta http-equiv="refresh" content="3">');
		print_info_box($h(vcm_t('The changes are being applied.') . ' ' . vcm_t('This page reloads until they are done.') .
			(isset($job['step']) ? ' ' . vcm_t('Running: %1$s (for %2$d s)', $job['step'], time() - (int)$job['step_since']) : '')), 'info', false);
	} else {
		foreach ($job['messages'] as $m) {
			print_info_box($h($m[1]), $m[0], false);
		}
		if ($job['tunnels']) {
			print('<ul><li>' . implode('</li><li>', array_map($h, $job['tunnels'])) . '</li></ul>');
		}
		print('<nav class="action-buttons"><a href="vpn_vcm_overview.php" class="btn btn-primary">' . vcm_t('Overview') . '</a> ' .
			(!$job['ok'] && vcm_batch_load($job['batch']) !== null ?
				'<a href="vpn_vcm_import.php?batch=' . $h($job['batch']) . '" class="btn btn-default">' . vcm_t('Back to the preview') . '</a>' :
				'<a href="vpn_vcm_import.php" class="btn btn-default">' . vcm_t('Import more files') . '</a>') . '</nav>');
		vcm_job_delete($_GET['job']);
	}
	include('foot.inc');
	exit;
}

/* ---------- confirmation ---------- */

if ($batch !== null && isset($_GET['confirm'])) {
	$plan = vcm_batch_plan($batch);
	if ($plan['errors']) {
		print_info_box(vcm_t('Before the tunnels can be created:') . '<ul><li>' . implode('</li><li>', array_map($h, $plan['errors'])) . '</li></ul>', 'warning', false);
		print('<a href="vpn_vcm_import.php?batch=' . $h($batch['id']) . '" class="btn btn-default">' . vcm_t('Back to the preview') . '</a>');
		include('foot.inc');
		exit;
	}
?>
<form method="post" action="vpn_vcm_import.php?batch=<?=$h($batch['id'])?>&amp;confirm=1">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Confirm: these changes will be made')?></h2></div>
	<div class="panel-body table-responsive">
		<?=vcm_changes_table($plan['changes'], true)?>
		<p class="help-block"><?=vcm_t('Everything is saved in one step and then reloaded. Make a backup first (Diagnostics > Backup & Restore) if you are unsure.')?></p>
	</div>
</div>
<nav class="action-buttons">
	<button type="submit" name="execute" value="1" class="btn btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Create now')?></button>
	<a href="vpn_vcm_import.php?batch=<?=$h($batch['id'])?>" class="btn btn-default"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back to the preview')?></a>
</nav>
</form>
<?php
	include('foot.inc');
	exit;
}

/* ---------- step 1: entry and files ---------- */

if ($batch === null) {
	$entries = array();
	foreach (vcm_entries() as $e) {
		$entries[$e['id']] = vcm_entry_name($e);
	}
	if (!$entries) {
		print_info_box(vcm_t('Create a provider and an entry first.') . ' <a href="vpn_vcm_providers.php">' . vcm_t('Providers') . '</a>', 'info', false);
		include('foot.inc');
		exit;
	}
	$sel = is_string($_GET['entry'] ?? null) && isset($entries[$_GET['entry']]) ? $_GET['entry'] : array_key_first($entries);
	$form = new Form((new Form_Button('upload', vcm_t('Upload and preview'), null, 'fa-solid fa-upload'))->addClass('btn-primary'));
	$form->setMultipartEncoding();
	$section = new Form_Section(vcm_t('Import VPN files'));
	$section->addInput(new Form_Select('entry', vcm_t('Entry'), $sel, $entries))
		->setHelp(vcm_t('The provider account the servers belong to. Applies to all files of this upload.'));
	$section->addInput(new Form_Input('files[]', vcm_t('Files'), 'file', null))
		->setAttribute('multiple', 'multiple')
		->setAttribute('accept', '.conf,.ovpn,.crt,.pem,.key,.txt')
		->setHelp(vcm_t('Several WireGuard (.conf) and OpenVPN (.ovpn) files, mixed. Add certificate or key files that the .ovpn files refer to. Nothing is created yet: a preview follows.')
			. ' ' . vcm_t('PHP accepts at most %d files per upload; upload more files in several imports.', (int)ini_get('max_file_uploads')));
	$form->add($section);
	print $form;
	include('foot.inc');
	exit;
}

/* ---------- preview ---------- */

$entry = vcm_entry($batch['entry']);
$prov = $entry ? vcm_provider($entry['provider']) : null;
$lan = vcm_lan_interfaces();
$opt = $batch['options'];
$per_tunnel = ($opt['vlan_mode'] === 'per_tunnel');

$rejected = array_filter($batch['files'], function ($f) {
	return $f['status'] === 'rejected';
});
if ($rejected) {
	$li = '';
	foreach ($rejected as $f) {
		$li .= '<li><strong>' . $h($f['name']) . '</strong>: ' . $h($f['reason']) . '</li>';
	}
	print_info_box(vcm_t('These files were not imported:') . '<ul>' . $li . '</ul>', 'warning', false);
}
$notes = array();
if (!empty($opt['upload_limit_hit'])) {
	print_info_box(htmlspecialchars(vcm_t('PHP accepts at most %d files per upload. Further files may have been dropped – check the list and import the rest separately.', (int)ini_get('max_file_uploads'))), 'warning', false);
}
if ($opt['shared_wg']) {
	$notes[] = vcm_t('All WireGuard files share one key and the address %s – the key will be stored with the entry.', $opt['shared_wg']['address']);
}
if ($opt['key_warning'] !== '') {
	$notes[] = $opt['key_warning'];
}
if ($opt['key_hint'] !== '') {
	$notes[] = $opt['key_hint'];
}
if ($opt['vlans_dropped']) {
	$notes[] = vcm_t('These interfaces of the last choice no longer exist and were removed: %s', implode(', ', $opt['vlans_dropped']));
}
if ($notes) {
	print_info_box('<ul><li>' . implode('</li><li>', array_map($h, $notes)) . '</li></ul>', 'info', false);
}
?>
<form method="post" action="vpn_vcm_import.php?batch=<?=$h($batch['id'])?>">
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=$h(vcm_t('Preview for %s (%d servers)', $entry ? vcm_entry_name($entry) : '?', count($batch['rows'])))?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-striped table-hover table-condensed">
			<thead><tr>
				<th><input type="checkbox" id="vcm-include-all" title="<?=vcm_t('Select all / none')?>"> <?=vcm_t('Import')?></th><th><?=vcm_t('Type')?></th><th><?=vcm_t('File')?></th>
				<th><?=vcm_t('City code')?></th><th><?=vcm_t('City')?></th>
				<th><?=vcm_t('Description')?></th><th><?=vcm_t('Gateway name')?></th><th><?=vcm_t('Interface name')?></th>
				<th><?=vcm_t('Monitor IP')?></th><th><?=vcm_t('Already imported')?></th>
<?php if ($per_tunnel): ?>
				<th><?=vcm_t('VLANs')?></th>
<?php endif; ?>
				<th><?=vcm_t('Notes')?></th>
			</tr></thead>
			<tbody>
<?php foreach ($batch['rows'] as $i => $r):
	$f = $batch['files'][$r['file']];
	$p = $f['parsed'];
	$server = ($f['type'] === 'wg') ? $p['peer']['endpoint_host'] . ':' . $p['peer']['endpoint_port'] : $p['remotes'][0]['host'] . ':' . $p['remotes'][0]['port'];
?>
				<tr>
					<td><input type="checkbox" class="vcm-include" name="include[<?=$i?>]" value="yes"<?=$r['include'] ? ' checked' : ''?>></td>
					<td><?=($f['type'] === 'wg') ? 'WG' : 'OVPN'?></td>
					<td><?=$h($f['name'])?><br><small><?=$h($server)?></small></td>
					<td><input class="form-control input-sm" style="min-width: 5em" name="city_code[<?=$i?>]" value="<?=$h($r['city_code'])?>"></td>
					<td><?=$h(trim($r['city'] . ($r['country'] !== '' ? ' (' . $r['country'] . ')' : '')))?><?=($r['loc_status'] === 'none') ? '<span class="label label-warning">' . vcm_t('not detected') . '</span>' : ''?></td>
					<td><input class="form-control input-sm" style="min-width: 11em" name="descr[<?=$i?>]" value="<?=$h($r['descr'])?>"></td>
					<td><input class="form-control input-sm" style="min-width: 13em" name="gw_name[<?=$i?>]" value="<?=$h($r['gw_name'])?>"></td>
					<td><input class="form-control input-sm" style="min-width: 13em" name="if_name[<?=$i?>]" value="<?=$h($r['if_name'])?>"></td>
					<td><input class="form-control input-sm" style="min-width: 9em" name="monitor[<?=$i?>]" value="<?=$h($r['monitor'] ?? '')?>" placeholder="<?=vcm_t('not monitored')?>"></td>
					<td>
<?php if ($r['dup_tunnel'] !== ''): ?>
						<select class="form-control input-sm" name="dup_action[<?=$i?>]">
<?php foreach (array('update' => vcm_t('Update existing'), 'new' => vcm_t('Create additionally'), 'skip' => vcm_t('Skip')) as $k => $v): ?>
							<option value="<?=$k?>"<?=($r['dup_action'] === $k) ? ' selected' : ''?>><?=$h($v)?></option>
<?php endforeach; ?>
						</select>
<?php else: ?>
						<input type="hidden" name="dup_action[<?=$i?>]" value="update"><?=vcm_t('no')?>
<?php endif; ?>
					</td>
<?php if ($per_tunnel): ?>
					<td>
<?php foreach ($lan as $k => $l): ?>
						<label class="checkbox-inline"><input type="checkbox" name="row_vlans[<?=$i?>][]" value="<?=$h($k)?>"<?=in_array($k, $r['vlans'], true) ? ' checked' : ''?>><?=$h($l['descr'])?></label>
<?php endforeach; ?>
					</td>
<?php endif; ?>
					<td class="vcm-notes" style="min-width: 16em">
<?php foreach ($r['errors'] as $x): ?>
						<div class="text-danger"><?=$h($x)?></div>
<?php endforeach; ?>
<?php foreach ($r['warnings'] as $x): ?>
						<div><small><?=$h($x)?></small></div>
<?php endforeach; ?>
					</td>
				</tr>
<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>

<?php
$mrows = array_filter($batch['rows'], function ($r) {
	return !empty($r['manual']) && !empty($r['include']);
});
if ($mrows):
	$parts = vcm_soll_part_names(); ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Manual changes of tunnels to update')?></h2></div>
	<div class="panel-body table-responsive">
		<p><?=vcm_t('These parts were changed outside the package. Choose per part: keep the manual version (only the changed fields stay, everything else is updated from the file) or create the part again by the scheme.')?></p>
<?php foreach ($mrows as $i => $r): ?>
		<h4><?=$h($r['gw_name'])?></h4>
		<table class="table table-condensed">
			<thead><tr><th><?=vcm_t('Part')?></th><th><?=vcm_t('Field')?></th><th><?=vcm_t('By the package')?></th><th><?=vcm_t('Now in pfSense')?></th><th><?=vcm_t('Choice')?></th></tr></thead>
			<tbody>
<?php foreach ($r['manual'] as $part => $d): foreach ($d as $n => $x): ?>
				<tr>
					<td><?=($n === 0) ? $h($parts[$part] ?? $part) : ''?></td>
					<td><?=$h(vcm_soll_field_label($part, $x[0]))?></td>
					<td><?=$h(vcm_soll_show($part, $x[0], $x[1]))?></td>
					<td><?=$h(vcm_soll_show($part, $x[0], $x[2], true, $x[1]))?></td>
					<td>
<?php if ($n === 0 && $x[0] === '*'): ?>
						<?=vcm_t('is created again')?>
<?php elseif ($n === 0): ?>
						<label class="radio-inline"><input type="radio" name="keep[<?=$i?>][<?=$h($part)?>]" value="keep"<?=!empty($r['keep'][$part]) ? ' checked' : ''?>> <?=vcm_t('keep manual version')?></label>
						<label class="radio-inline"><input type="radio" name="keep[<?=$i?>][<?=$h($part)?>]" value="schema"<?=empty($r['keep'][$part]) ? ' checked' : ''?>> <?=vcm_t('create by the scheme')?></label>
<?php endif; ?>
					</td>
				</tr>
<?php endforeach; endforeach; ?>
			</tbody>
		</table>
<?php endforeach; ?>
	</div>
</div>
<?php endif; ?>

<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('VLANs for the outbound NAT rules')?></h2></div>
	<div class="panel-body">
		<label class="radio-inline"><input type="radio" name="vlan_mode" value="same"<?=$per_tunnel ? '' : ' checked'?>><?=vcm_t('Same for all tunnels')?></label>
		<label class="radio-inline"><input type="radio" name="vlan_mode" value="per_tunnel"<?=$per_tunnel ? ' checked' : ''?>><?=vcm_t('Per tunnel')?></label>
		<p class="help-block"><?=vcm_t('After switching the mode, click "Update preview".')?></p>
<?php if (!$per_tunnel): ?>
		<div>
			<button type="button" class="btn btn-xs btn-default" id="vcm-vlans-all"><?=vcm_t('Select all')?></button>
			<button type="button" class="btn btn-xs btn-default" id="vcm-vlans-none"><?=vcm_t('Select none')?></button>
		</div>
		<div>
<?php foreach ($lan as $k => $l): ?>
			<label class="checkbox-inline"><input type="checkbox" class="vcm-vlan" name="vlans[]" value="<?=$h($k)?>"<?=in_array($k, $opt['vlans'], true) ? ' checked' : ''?>><?=$h($l['descr'])?> <small>(<?=$h($l['subnet'])?>)</small></label>
<?php endforeach; ?>
		</div>
<?php endif; ?>
	</div>
</div>

<?php if (vcm_batch_needs_auth($batch)): $be = vcm_batch_entry($batch) ?? array(); ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=$h(vcm_t('OpenVPN credentials for %s', $entry ? vcm_entry_name($entry) : '?'))?></h2></div>
	<div class="panel-body">
		<input class="form-control" style="max-width: 20em; display: inline-block" name="ovpn_user" autocomplete="off" placeholder="<?=vcm_t('User name')?>" value="<?=$h($be['ovpn_user'] ?? '')?>">
		<input class="form-control" style="max-width: 20em; display: inline-block" type="password" name="ovpn_pass" autocomplete="new-password" placeholder="<?=(($be['ovpn_pass'] ?? '') !== '') ? vcm_t('(unchanged)') : vcm_t('Password')?>">
		<p class="help-block"><?=vcm_t('The OpenVPN files need a user name and password of your provider account. They are stored with the entry when the tunnels are created.')?></p>
	</div>
</div>
<?php endif; ?>

<?php $short = vcm_batch_pool_short($batch); if ($short > 0): ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Monitoring pool')?></h2></div>
	<div class="panel-body">
		<input type="hidden" name="no_monitor_shown" value="1">
		<p><span class="label label-warning"><?=vcm_t('not monitored')?></span> <?=$h(vcm_t('The monitoring pool has no free monitor IP for %d servers.', $short))?></p>
		<label class="radio-inline"><input type="radio" name="no_monitor" value="stop"<?=empty($opt['no_monitor_ok']) ? ' checked' : ''?>> <?=vcm_t('Stop the import (add IPs to the pool first)')?></label>
		<label class="radio-inline"><input type="radio" name="no_monitor" value="create"<?=!empty($opt['no_monitor_ok']) ? ' checked' : ''?>> <?=vcm_t('Create the remaining gateways without monitoring')?></label>
		<p class="help-block"><?=vcm_t('A monitor IP can be assigned later in the overview.')?></p>
	</div>
</div>
<?php endif; ?>

<?php $dgw = vcm_default_gw_proposal(); if ($dgw !== null): ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Default gateway')?></h2></div>
	<div class="panel-body">
		<input type="hidden" name="default_gw_shown" value="1">
		<label class="checkbox-inline"><input type="checkbox" name="set_default_gw" value="yes"<?=!empty($opt['set_default_gw']) ? ' checked' : ''?>>
			<?=$h(vcm_t('Set "Default gateway IPv4" from automatic to %s', $dgw['current']))?></label>
		<p class="help-block"><?=vcm_t('With "automatic", pfSense may pick a VPN gateway as default, and the traffic of the firewall itself would go through the VPN.')?></p>
	</div>
</div>
<?php endif; ?>

<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Key validity')?></h2></div>
	<div class="panel-body">
		<input class="form-control" style="max-width: 10em" type="number" min="0" name="key_validity_days" value="<?=$h($opt['key_validity_days'])?>">
		<p class="help-block"><?=vcm_t('Days the keys of this provider stay valid (0 = per connection, empty = unknown or unlimited).')?></p>
	</div>
</div>

<?php
$errors = vcm_batch_errors($batch);
if ($errors) {
	print_info_box(vcm_t('Before the tunnels can be created:') . '<ul><li>' . implode('</li><li>', array_map($h, $errors)) . '</li></ul>', 'warning', false);
} else {
	$announce = array();
	foreach (vcm_batch_plan($batch)['changes'] as $c) {
		if ($c['kind'] === 'nat_mode' || $c['action'] === 'disable') {
			$announce[] = $c['label'] . ': ' . $c['detail'];
		}
	}
	if ($announce) {
		print_info_box('<ul><li>' . implode('</li><li>', array_map($h, $announce)) . '</li></ul>', 'info', false);
	}
}
?>
<nav class="action-buttons">
	<button type="submit" name="refresh" value="1" class="btn btn-primary"><i class="fa-solid fa-arrows-rotate icon-embed-btn"></i><?=vcm_t('Update preview')?></button>
	<button type="submit" name="create" value="1" class="btn btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Create')?></button>
	<button type="submit" name="cancel" value="1" class="btn btn-danger"><i class="fa-solid fa-xmark icon-embed-btn"></i><?=vcm_t('Cancel import')?></button>
</nav>
<p class="help-block"><?=vcm_t('"Create" saves your inputs and shows the list of changes; nothing is changed before you confirm it.')?></p>
</form>
<script>
//<![CDATA[
(function () {
	function setAll(sel, on) {
		document.querySelectorAll(sel).forEach(function (c) { c.checked = on; });
	}
	var inc = document.getElementById('vcm-include-all');
	if (inc) {
		var boxes = document.querySelectorAll('.vcm-include');
		inc.checked = boxes.length > 0 && Array.prototype.every.call(boxes, function (c) { return c.checked; });
		inc.addEventListener('change', function () { setAll('.vcm-include', inc.checked); });
	}
	var a = document.getElementById('vcm-vlans-all'), n = document.getElementById('vcm-vlans-none');
	if (a) { a.addEventListener('click', function () { setAll('.vcm-vlan', true); }); }
	if (n) { n.addEventListener('click', function () { setAll('.vcm-vlan', false); }); }
})();
//]]>
</script>
<?php
include('foot.inc');
