<?php
/*
 * vpn_vcm_leak.php
 *
 * VPN Client Manager: leak check v1 – report per VPN network whether traffic
 * can leave unprotected over WAN when its tunnel is down. Checks and reports
 * only, changes nothing.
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

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Leak check'));
$pglinks = array('', 'vpn_vcm_overview.php', '@self');

$h = function ($s) {
	return htmlspecialchars((string)$s);
};
$report = vcm_leak_report();
$colors = array('ok' => '#5cb85c', 'warn' => '#f0ad4e', 'bad' => '#d9534f');
$lights = array('ok' => 'green', 'warn' => 'yellow', 'bad' => 'red');
$labels = array('ok' => array('success', vcm_t('OK')), 'warn' => array('warning', vcm_t('Warning')), 'bad' => array('danger', vcm_t('Unsafe')));
$label = function ($lv) use ($labels, $h) {
	return '<span class="label label-' . $labels[$lv][0] . '">' . $h($labels[$lv][1]) . '</span>';
};

include('head.inc');
vcm_tabs('leak');
foreach ($report['global'] as $c) {
	print_info_box($h($c['text']), ($c['level'] === 'bad') ? 'danger' : 'warning', false);
}
if (!$report['vlans'] && !$report['rules']) {
	print_info_box($h(vcm_t('No VPN networks found: no tunnel has outbound NAT rules and no firewall rule uses a VPN gateway.')), 'info', false);
}
?>
<?php if ($report['vlans']): ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Networks sent through VPN tunnels')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-condensed">
			<thead><tr><th><?=vcm_t('Network')?></th><th><?=vcm_t('Checks')?></th></tr></thead>
			<tbody>
<?php foreach ($report['vlans'] as $ifk => $v): ?>
				<tr>
					<td style="white-space: nowrap;"><i class="fa-solid fa-circle vcm-light-<?=$lights[$v['level']]?>" style="color: <?=$colors[$v['level']]?>; margin-right: 0.4em;"></i><strong><?=$h($v['label'])?></strong></td>
					<td>
<?php foreach ($v['checks'] as $c): ?>
						<div style="margin-bottom: 0.4em;"><?=$label($c['level'])?> <?=$h($c['text'])?>
<?php if ($c['level'] !== 'ok' && $c['fix'] !== ''): ?>
							<br><small><?=vcm_t('Fix:')?> <?=$h($c['fix'])?></small>
<?php endif; ?>
						</div>
<?php endforeach; ?>
					</td>
				</tr>
<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
<?php endif; ?>
<?php if ($report['rules']): ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Rules with a VPN gateway')?></h2></div>
	<div class="panel-body table-responsive">
		<table class="table table-condensed">
			<thead><tr><th><?=vcm_t('Rule')?></th><th><?=vcm_t('Check')?></th></tr></thead>
			<tbody>
<?php foreach ($report['rules'] as $r): ?>
				<tr>
					<td><i class="fa-solid fa-circle vcm-light-<?=$lights[$r['level']]?>" style="color: <?=$colors[$r['level']]?>; margin-right: 0.4em;"></i><?=$h($r['label'])?></td>
					<td><?=$label($r['level'])?> <?=$h($r['text'])?></td>
				</tr>
<?php endforeach; ?>
			</tbody>
		</table>
	</div>
</div>
<?php endif; ?>
<p class="help-block"><?=vcm_t('The leak check only reads the configuration and changes nothing. It checks IPv4; WAN interfaces found: %s.', $h($report['wans'] ? implode(', ', array_map('vcm_if_label', $report['wans'])) : '–'))?>
	<i class="fa-solid fa-circle" style="color: #5cb85c"></i> <?=vcm_t('green: no leak found')?> &nbsp;
	<i class="fa-solid fa-circle" style="color: #f0ad4e"></i> <?=vcm_t('yellow: protection incomplete')?> &nbsp;
	<i class="fa-solid fa-circle" style="color: #d9534f"></i> <?=vcm_t('red: traffic can leave over WAN when a tunnel is down')?></p>
<?php
include('foot.inc');
