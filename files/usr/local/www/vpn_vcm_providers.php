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

/* stashed credentials of abandoned confirmations go after 24 h */
vcm_batch_cleanup();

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
	foreach (array('suffix', 'ovpn_user', 'key_validity_days', 'expiry_date', 'warn_mode', 'warn_days') as $k) {
		$e[$k] = vcm_post($k);
	}
	/* not trimmed: a password may begin or end with a space */
	$e['ovpn_pass'] = is_string($_POST['ovpn_pass'] ?? null) ? $_POST['ovpn_pass'] : '';
	$check = $e;
	if ($e['id'] !== '' && ($old = vcm_entry($e['id'])) !== null) {
		$check = array_merge($old, $e);
	}
	$input_errors = vcm_entry_validate($check);
	/* new credentials for existing tunnels are written only after a confirmation;
	   the secrets wait in a stash file, never in the page */
	$in = array('ovpn_user' => $e['ovpn_user'], 'ovpn_pass' => $e['ovpn_pass'], 'wg_privkey' => vcm_post('wg_privkey_new'),
		'wg_address' => vcm_post('wg_address_new'));
	$cp = null;
	if (!$input_errors && $e['id'] !== '' && ($old = vcm_entry($e['id'])) !== null && vcm_creds_changed($old, $in)) {
		$cp = vcm_creds_plan($e['id'], $in, $e);
		$input_errors = $cp['errors'];
	}
	if (!$input_errors && $cp !== null && $cp['affected'] > 0) {
		$tok = vcm_stash_save(array('eid' => $e['id'], 'in' => $in, 'extra' => $e));
		pfSenseHeader('vpn_vcm_providers.php?act=creds&token=' . $tok);
		exit;
	}
	if (!$input_errors) {
		if ($cp !== null) {
			$e['wg_privkey'] = $cp['entry']['wg_privkey'];
			$e['wg_address'] = $cp['entry']['wg_address'];
		}
		vcm_entry_save($e);
		$message = vcm_t('Entry %s saved.', vcm_entry_name($e));
		$act = '';
	} else {
		$act = 'entry';
		$form_data = $e;
		$form_data['ovpn_pass'] = '';
	}
} elseif (isset($_POST['execute_creds'])) {
	$st = vcm_stash_load(vcm_post('token'));
	if ($st === null || vcm_entry((string)($st['eid'] ?? '')) === null) {
		$input_errors[] = vcm_t('This confirmation has expired or was already executed. Save the entry again.');
	} else {
		$input_errors = vcm_entry_validate(array_merge(vcm_entry($st['eid']), $st['extra'], array('id' => $st['eid'])));
		$cp = $input_errors ? null : vcm_creds_plan($st['eid'], $st['in'], $st['extra']);
		if ($cp !== null && $cp['errors']) {
			$input_errors = $cp['errors'];
		} elseif ($cp !== null && $cp['affected'] === 0) {
			/* e.g. a second click on Execute: everything is written already */
			$input_errors[] = vcm_t('Nothing to change: the credentials are already in all tunnels.');
		}
		if (!$input_errors) {
			$res = vcm_paths_execute($cp, 'VPN Client Manager: credentials of entry ' . vcm_entry_name($cp['entry']) . ' changed');
			vcm_stash_delete(vcm_post('token'));
			$message = vcm_t('New credentials of %1$s written, %2$d tunnels restarted.', vcm_entry_name($cp['entry']), $cp['affected']);
			$input_errors = $res['reload_errors'];
		}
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

/* ---------- confirmation of new credentials ---------- */

if ($act === 'creds') {
	$tok = is_string($_GET['token'] ?? null) ? $_GET['token'] : '';
	$st = vcm_stash_load($tok);
	$cp = ($st !== null) ? vcm_creds_plan((string)($st['eid'] ?? ''), $st['in'] ?? array(), $st['extra'] ?? array()) : null;
	if ($cp === null || $cp['errors']) {
		print_input_errors($cp ? $cp['errors'] : array(vcm_t('This confirmation has expired or was already executed. Save the entry again.')));
	} else {
?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=htmlspecialchars(vcm_t('Confirm: new credentials for %s', vcm_entry_name($cp['entry'])))?></h2></div>
	<div class="panel-body table-responsive">
		<?=vcm_changes_table($cp['changes'])?>
		<p><?=vcm_t('The changed tunnels are restarted. Everything is saved in one step.')?></p>
	</div>
</div>
<form method="post" action="vpn_vcm_providers.php">
	<input type="hidden" name="token" value="<?=htmlspecialchars($tok)?>">
	<button type="submit" name="execute_creds" value="1" class="btn btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Execute')?></button>
	<a class="btn btn-default" href="vpn_vcm_providers.php"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back')?></a>
</form>
<?php
	}
	include('foot.inc');
	exit;
}

/* ---------- edit forms ---------- */

if ($act === 'provider') {
	$p = $form_data ?? (vcm_provider($id) ?? array('id' => '', 'name' => '', 'short' => '', 'pattern' => '', 'notes' => ''));
	$form = new Form((new Form_Button('save_provider', vcm_t('Save'), null, 'fa-solid fa-save'))->addClass('btn-primary'));
	$section = new Form_Section($p['id'] === '' ? vcm_t('New provider') : vcm_t('Edit provider'));
	$section->addInput(new Form_Input('name', vcm_t('Name'), 'text', $p['name']))
		->setHelp(vcm_t('E.g. Privado. Letters, digits and underscore. Becomes the first part of the entry names (Privado_Home).'));
	$section->addInput(new Form_Input('short', vcm_t('Short name'), 'text', $p['short']))
		->setHelp(vcm_t('2-6 letters or digits, used in gateway and interface names (e.g. PRIV in GWV4_WVPN_FRA_PRIV). Leave empty for known providers to use the built-in short name.'));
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
	/* after an error the stored shared key decides whether the key fields are shown */
	$e = ($form_data !== null) ? array_merge(vcm_entry((string)($form_data['id'] ?? '')) ?? array(), $form_data) : vcm_entry($id);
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
	if ($e['id'] !== '' && $e['wg_privkey'] !== '') {
		$section->addInput(new Form_Input('wg_privkey_new', vcm_t('New shared WireGuard key'), 'password', ''))
			->setHelp(vcm_t('The WireGuard tunnels of this entry share one private key (public key %s…). A new private key is written into all of them after a confirmation. Empty = keep.', vcm_wg_fingerprint($e['wg_privkey'])));
		$section->addInput(new Form_Input('wg_address_new', vcm_t('New tunnel address'), 'text', ''))
			->setHelp(vcm_t('Only if the provider gave the new key another address (e.g. Mullvad), as in the Address line of the new file. Now: %s. Empty = keep.', $e['wg_address']));
	}
	$section->addInput(new Form_Input('key_validity_days', vcm_t('Key validity (days)'), 'number', $e['key_validity_days']))
		->setHelp($known && $known['key_validity_days'] !== null
			? vcm_t('Known value for this provider: %d days (0 = per connection).', $known['key_validity_days'])
			: vcm_t('Empty = unknown or unlimited.'));
	$section->addInput(new Form_Input('expiry_date', vcm_t('Expiry date'), 'date', $e['expiry_date']))
		->setHelp(vcm_t('Optional, for providers that state an expiry date (YYYY-MM-DD).'));
	$section->addInput(new Form_Select('warn_mode', vcm_t('Warning'), $e['warn_mode'], array(
		'off' => vcm_t('Off'), 'days' => vcm_t('Warn after a number of days'), 'date' => vcm_t('Warn before the expiry date'))))
		->setHelp(vcm_t('Shown as a label in the overview: after the number of days since the key was imported or changed, or from 14 days before the expiry date.'));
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
