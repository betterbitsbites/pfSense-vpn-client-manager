<?php
/*
 * vpn_vcm_settings.php
 *
 * VPN Client Manager: settings (naming, location codes, provider values URL).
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

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Settings'));
$pglinks = array('', 'vpn_vcm_overview.php', '@self');

$input_errors = array();
$saved = false;
$s = vcm_settings();

if (isset($_POST['save'])) {
	$in = array();
	foreach (vcm_settings_defaults() as $k => $v) {
		$in[$k] = is_string($_POST[$k] ?? null) ? trim($_POST[$k]) : '';
	}
	$in['type_suffix'] = empty($_POST['type_suffix']) ? '' : 'on';
	$input_errors = vcm_settings_validate($in);
	if (!$input_errors) {
		vcm_settings_save($in);
		$saved = true;
	}
	$s = $in;
}

$fetched = null;
if (isset($_POST['fetch_provider_values'])) {
	$fetched = vcm_provider_values_fetch();
	if (!$fetched['ok']) {
		$input_errors[] = vcm_t('Provider values not fetched: %s', $fetched['error']);
	}
}

if (isset($_POST['unexclude']) && is_string($_POST['unexclude'])) {
	vcm_excluded_ifs_set(array_diff(vcm_excluded_ifs(), array($_POST['unexclude'])));
	write_config('VPN Client Manager: ' . vcm_t('%s checked again for VPN NAT rules', vcm_if_label($_POST['unexclude'])));
	$saved = true;
}

include('head.inc');
if ($input_errors) {
	print_input_errors($input_errors);
}
if ($saved) {
	print_info_box(vcm_t('Settings saved.'), 'success');
}
if ($fetched !== null && $fetched['ok']) {
	print_info_box(vcm_t('Provider values fetched: %d providers.', $fetched['count']), 'success');
}
vcm_tabs('settings');

$form = new Form();

$section = new Form_Section(vcm_t('Names'));
$section->addInput(new Form_Input('gw_template', vcm_t('Gateway name'), 'text', $s['gw_template']))
	->setHelp(vcm_t('Template for gateway names. {T} = W (WireGuard) or O (OpenVPN), {LOC} = location code (e.g. FRA, or the country code if the city is unknown), {SHORT} = short name of the provider. Example: GWV4_WVPN_FRA_PRIV.'));
$section->addInput(new Form_Input('if_template', vcm_t('Interface name'), 'text', $s['if_template']))
	->setHelp(vcm_t('Template for interface names, same placeholders. Example: I_WVPN_FRA_PRIV. Names that are already taken get a number appended.'));
$section->addInput(new Form_Select('naming_method', vcm_t('Tunnel description'), $s['naming_method'], vcm_naming_methods()))
	->setHelp(vcm_t('How the description of a new tunnel is formed. All names can be edited in the import preview.'));
$section->addInput(new Form_Input('name_prefix', vcm_t('Prefix'), 'text', $s['name_prefix']))
	->setHelp(vcm_t('Used by the method "Prefix + number".'));
$section->addInput(new Form_Checkbox('type_suffix', vcm_t('Type suffix'), vcm_t('Append _WG or _OVPN to the tunnel description'), $s['type_suffix'] === 'on'));
$form->add($section);

$section = new Form_Section(vcm_t('Location codes'));
$section->addInput(new Form_Textarea('location_codes', vcm_t('Own codes'), $s['location_codes']))
	->setHelp(vcm_t('One line per code: CODE=City, e.g. FRA=Frankfurt am Main. Lines starting with # are comments. Own codes extend the built-in table and take precedence over it.'));
$rows = '';
foreach (vcm_location_builtin() as $code => $city) {
	$rows .= '<tr><td>' . htmlspecialchars($code) . '</td><td>' . htmlspecialchars($city) . '</td></tr>';
}
$section->addInput(new Form_StaticText(vcm_t('Built-in codes'),
	'<details><summary>' . vcm_t('%d built-in codes (IATA airport and city codes)', count(vcm_location_builtin())) . '</summary>' .
	'<table class="table table-condensed table-striped"><tbody>' . $rows . '</tbody></table></details>'));
$form->add($section);

$section = new Form_Section(vcm_t('Known provider values'));
$section->addInput(new Form_Input('provider_values_url', vcm_t('Update URL'), 'text', $s['provider_values_url']))
	->setHelp(vcm_t('Optional URL of a provider values list (JSON, same format as the built-in list). Leave empty to use only the built-in list.') .
		((vcm_provider_values_status() !== '') ? ' ' . vcm_t('Last fetch: %s', htmlspecialchars(vcm_provider_values_status())) : ''));
$section->addInput(new Form_Select('update_interval', vcm_t('Update interval'), $s['update_interval'], vcm_update_intervals()))
	->setHelp(vcm_t('How often lists (provider values, monitoring pool) are fetched. Updates only add and mark, they never remove anything.'));
$form->add($section);

print $form;
if (trim((string)vcm_settings()['provider_values_url']) !== '') {
?>
<form method="post" action="vpn_vcm_settings.php" style="margin-bottom: 1em;">
	<button type="submit" name="fetch_provider_values" value="1" class="btn btn-default"><i class="fa-solid fa-download icon-embed-btn"></i><?=vcm_t('Fetch provider values now')?></button>
</form>
<?php
}

$ex = vcm_excluded_ifs();
?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Interfaces excluded from the VPN NAT check')?></h2></div>
	<div class="panel-body">
<?php if (!$ex): ?>
		<p><?=vcm_t('None. Interfaces are excluded with "Exclude deliberately" in the overview.')?></p>
<?php else: ?>
		<form method="post" action="vpn_vcm_settings.php">
		<ul>
<?php foreach ($ex as $ifk): ?>
			<li><?=htmlspecialchars(vcm_if_label($ifk))?> <button type="submit" class="btn btn-xs btn-default" name="unexclude" value="<?=htmlspecialchars($ifk)?>"><?=vcm_t('Check again')?></button></li>
<?php endforeach; ?>
		</ul>
		</form>
<?php endif; ?>
	</div>
</div>
<?php

include('foot.inc');
