<?php
/*
 * vpn_vcm_providers.php
 *
 * VPN Client Manager: providers and their entries (accounts).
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

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Providers'));
$pglinks = array('', 'vpn_vcm_overview.php', '@self');

function vcm_post($k) {
	return is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
}

$input_errors = array();
$message = '';
$act = is_string($_GET['act'] ?? null) ? $_GET['act'] : '';
$id = is_string($_GET['id'] ?? null) ? $_GET['id'] : '';
$form_data = null;

if (isset($_POST['save_provider'])) {
	$p = array(
		'id' => vcm_post('id'), 'name' => vcm_post('name'), 'short' => strtoupper(vcm_post('short')),
		'pattern' => vcm_post('pattern'), 'notes' => vcm_post('notes'),
	);
	if ($p['short'] === '' && ($known = vcm_provider_value_find($p['name'])) !== null) {
		$p['short'] = $known['short'];
	}
	$input_errors = vcm_provider_validate($p);
	if (!$input_errors) {
		vcm_provider_save($p);
		$message = vcm_t('Provider %s saved.', $p['name']);
		$act = '';
	} else {
		$act = 'provider';
		$form_data = $p;
	}
} elseif (isset($_POST['save_entry'])) {
	$e = array('id' => vcm_post('id'), 'provider' => vcm_post('provider'));
	foreach (array('suffix', 'ovpn_user', 'ovpn_pass', 'key_validity_days', 'expiry_date', 'warn_mode', 'warn_days') as $k) {
		$e[$k] = vcm_post($k);
	}
	$check = $e;
	if ($e['id'] !== '' && ($old = vcm_entry($e['id'])) !== null) {
		$check = array_merge($old, $e);
	}
	$input_errors = vcm_entry_validate($check);
	if (!$input_errors) {
		vcm_entry_save($e);
		$message = vcm_t('Entry %s saved.', vcm_entry_name($e));
		$act = '';
	} else {
		$act = 'entry';
		$form_data = $e;
		$form_data['ovpn_pass'] = '';
	}
} elseif (isset($_POST['delete_provider'])) {
	$p = vcm_provider(vcm_post('id'));
	$input_errors = vcm_provider_delete(vcm_post('id'));
	if (!$input_errors) {
		$message = vcm_t('Provider %s deleted.', $p['name'] ?? '');
	}
} elseif (isset($_POST['delete_entry'])) {
	$e = vcm_entry(vcm_post('id'));
	$input_errors = vcm_entry_delete(vcm_post('id'));
	if (!$input_errors) {
		$message = vcm_t('Entry %s deleted.', $e ? vcm_entry_name($e) : '');
	}
}

include('head.inc');
if ($input_errors) {
	print_input_errors($input_errors);
}
if ($message !== '') {
	print_info_box(htmlspecialchars($message), 'success');
}
vcm_tabs('providers');

/* ---------- edit forms ---------- */

if ($act === 'provider') {
	$p = $form_data ?? (vcm_provider($id) ?? array('id' => '', 'name' => '', 'short' => '', 'pattern' => '', 'notes' => ''));
	$form = new Form((new Form_Button('save_provider', vcm_t('Save'), null, 'fa-solid fa-save'))->addClass('btn-primary'));
	$section = new Form_Section($p['id'] === '' ? vcm_t('New provider') : vcm_t('Edit provider'));
	$section->addInput(new Form_Input('name', vcm_t('Name'), 'text', $p['name']))
		->setHelp(vcm_t('E.g. Privado. Letters, digits and underscore. Becomes the first part of the entry names (Privado_Home).'));
	$section->addInput(new Form_Input('short', vcm_t('Short name'), 'text', $p['short']))
		->setHelp(vcm_t('2-6 letters or digits, used in gateway and interface names (e.g. PRIV in GWV4_WVPNFRA_PRIV). Leave empty for known providers to use the built-in short name.'));
	$section->addInput(new Form_Input('pattern', vcm_t('Name pattern'), 'text', $p['pattern']))
		->setHelp(vcm_t('Optional regular expression for the location in the file names of this provider, e.g. /^([a-z]{2})-([a-z]{3})/i (1st group = country, 2nd group = city code). Empty = built-in detection.'));
	$section->addInput(new Form_Textarea('notes', vcm_t('Notes'), $p['notes']));
	$form->addGlobal(new Form_Input('id', null, 'hidden', $p['id']));
	$form->add($section);
	print $form;
	$known = '';
	foreach (vcm_provider_values() as $kv) {
		$known .= htmlspecialchars($kv['names'][0]) . ' (' . htmlspecialchars($kv['short']) . '), ';
	}
	print_info_box(vcm_t('Known providers:') . ' ' . rtrim($known, ', '), 'info', false);
	include('foot.inc');
	exit;
}

if ($act === 'entry') {
	$e = $form_data ?? vcm_entry($id);
	if ($e === null) {
		$e = array_merge(vcm_entry_defaults(), array('provider' => is_string($_GET['provider'] ?? null) ? $_GET['provider'] : ''));
	}
	$e = array_merge(vcm_entry_defaults(), $e);
	$p = vcm_provider($e['provider']);
	$known = $p ? vcm_provider_value_find($p['name']) : null;
	$form = new Form((new Form_Button('save_entry', vcm_t('Save'), null, 'fa-solid fa-save'))->addClass('btn-primary'));
	$section = new Form_Section(($e['id'] === '' ? vcm_t('New entry for %s', $p['name'] ?? '?') : vcm_t('Edit entry %s', vcm_entry_name($e))));
	$section->addInput(new Form_Input('suffix', vcm_t('Entry name'), 'text', $e['suffix']))
		->setHelp(vcm_t('Freely chosen part after the provider name, e.g. Home for Privado_Home. Typically one entry per account.'));
	$section->addInput(new Form_Input('ovpn_user', vcm_t('OpenVPN user name'), 'text', $e['ovpn_user']));
	$section->addInput(new Form_Input('ovpn_pass', vcm_t('OpenVPN password'), 'password', ''))
		->setHelp(vcm_t('Leave empty to keep the stored password.'));
	$section->addInput(new Form_Input('key_validity_days', vcm_t('Key validity (days)'), 'number', $e['key_validity_days']))
		->setHelp($known && $known['key_validity_days'] !== null
			? vcm_t('Known value for this provider: %d days (0 = per connection).', $known['key_validity_days'])
			: vcm_t('Empty = unknown or unlimited.'));
	$section->addInput(new Form_Input('expiry_date', vcm_t('Expiry date'), 'date', $e['expiry_date']))
		->setHelp(vcm_t('Optional, for providers that state an expiry date (YYYY-MM-DD).'));
	$section->addInput(new Form_Select('warn_mode', vcm_t('Warning'), $e['warn_mode'], array(
		'off' => vcm_t('Off'), 'days' => vcm_t('Warn after a number of days'), 'date' => vcm_t('Warn before the expiry date'))));
	$section->addInput(new Form_Input('warn_days', vcm_t('Warn after (days)'), 'number', $e['warn_days']));
	$form->addGlobal(new Form_Input('id', null, 'hidden', $e['id']));
	$form->addGlobal(new Form_Input('provider', null, 'hidden', $e['provider']));
	$form->add($section);
	print $form;
	include('foot.inc');
	exit;
}

/* ---------- list ---------- */
?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Providers and entries')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-striped table-hover table-condensed">
			<thead><tr>
				<th><?=vcm_t('Provider / entry')?></th><th><?=vcm_t('Short name')?></th>
				<th><?=vcm_t('Key validity')?></th><th><?=vcm_t('Notes')?></th><th><?=vcm_t('Actions')?></th>
			</tr></thead>
			<tbody>
<?php foreach (vcm_providers() as $p):
	$kv = vcm_provider_value_find($p['name']);
	$validity = '';
	if ($kv && $kv['key_validity_days'] !== null) {
		$validity = ($kv['key_validity_days'] === 0) ? vcm_t('per connection') : vcm_t('%d days', $kv['key_validity_days']);
		$validity .= ($kv['confidence'] === 'official') ? '' : ' (' . vcm_t('unconfirmed') . ')';
	}
	$hint = trim(($p['notes'] ?? '') . ($kv && $kv['note'] !== '' ? ' – ' . $kv['note'] : ''), ' –');
?>
				<tr>
					<td><strong><?=htmlspecialchars($p['name'])?></strong></td>
					<td><?=htmlspecialchars($p['short'] ?? '')?></td>
					<td><?=htmlspecialchars($validity)?></td>
					<td><?=htmlspecialchars($hint)?></td>
					<td>
						<a class="fa-solid fa-pencil" title="<?=vcm_t('Edit provider')?>" href="?act=provider&amp;id=<?=urlencode($p['id'])?>"></a>
						<a class="fa-solid fa-plus" title="<?=vcm_t('Add entry')?>" href="?act=entry&amp;provider=<?=urlencode($p['id'])?>"></a>
						<a class="fa-solid fa-trash-can" title="<?=vcm_t('Delete provider')?>" href="?delete_provider=1&amp;id=<?=urlencode($p['id'])?>" usepost></a>
					</td>
				</tr>
<?php foreach (vcm_entries($p['id']) as $e):
	$warn = '';
	if ($e['warn_mode'] === 'days') {
		$warn = vcm_t('warn after %d days', (int)$e['warn_days']);
	} elseif ($e['warn_mode'] === 'date') {
		$warn = vcm_t('expires %s', $e['expiry_date']);
	}
?>
				<tr>
					<td>&nbsp;&nbsp;&nbsp;<?=htmlspecialchars(vcm_entry_name($e))?></td>
					<td></td>
					<td><?=htmlspecialchars($e['key_validity_days'] !== '' ? vcm_t('%d days', (int)$e['key_validity_days']) : '')?></td>
					<td><?=htmlspecialchars($warn)?></td>
					<td>
						<a class="fa-solid fa-upload" title="<?=vcm_t('Import files for this entry')?>" href="vpn_vcm_import.php?entry=<?=urlencode($e['id'])?>"></a>
						<a class="fa-solid fa-pencil" title="<?=vcm_t('Edit entry')?>" href="?act=entry&amp;id=<?=urlencode($e['id'])?>"></a>
						<a class="fa-solid fa-trash-can" title="<?=vcm_t('Delete entry')?>" href="?delete_entry=1&amp;id=<?=urlencode($e['id'])?>" usepost></a>
					</td>
				</tr>
<?php endforeach; ?>
<?php endforeach; ?>
<?php if (!vcm_providers()): ?>
				<tr><td colspan="5"><?=vcm_t('No providers yet.')?></td></tr>
<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
<nav class="action-buttons">
	<a href="?act=provider" class="btn btn-sm btn-success"><i class="fa-solid fa-plus icon-embed-btn"></i><?=vcm_t('Add provider')?></a>
</nav>
<?php
include('foot.inc');
