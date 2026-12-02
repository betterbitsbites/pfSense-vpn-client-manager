<?php
/*
 * vpn_vcm_overview.php
 *
 * VPN Client Manager: overview of all managed tunnels, grouped by entry.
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

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Overview'));
$pglinks = array('', '@self', '@self');

$tunnels = vcm_tunnels();
$count = array();
foreach ($tunnels as $t) {
	$count[$t['entry'] ?? ''] = ($count[$t['entry'] ?? ''] ?? 0) + 1;
}

include('head.inc');
vcm_tabs('overview');

if (!$tunnels) {
	print_info_box(vcm_t('No managed tunnels yet. Import VPN files to get started.'), 'info', false);
}
?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Entries')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-striped table-hover table-condensed">
			<thead><tr><th><?=vcm_t('Entry')?></th><th><?=vcm_t('Provider')?></th><th><?=vcm_t('Tunnels')?></th></tr></thead>
			<tbody>
<?php foreach (vcm_entries() as $e):
	$p = vcm_provider($e['provider']); ?>
				<tr>
					<td><?=htmlspecialchars(vcm_entry_name($e))?></td>
					<td><?=htmlspecialchars($p['name'] ?? '?')?></td>
					<td><?=(int)($count[$e['id']] ?? 0)?></td>
				</tr>
<?php endforeach; ?>
<?php if (!vcm_entries()): ?>
				<tr><td colspan="3"><?=vcm_t('No entries yet.')?> <a href="vpn_vcm_providers.php"><?=vcm_t('Add a provider and an entry')?></a></td></tr>
<?php endif; ?>
			</tbody>
		</table>
	</div>
</div>
<?php
include('foot.inc');
