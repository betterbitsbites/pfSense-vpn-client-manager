<?php
/*
 * vpn_vcm_natclean.php
 *
 * VPN Client Manager: "Tidy up NAT" – sorts all outbound NAT rules into a
 * fixed order without changing what they do, and sets sources to
 * "<interface> subnets". Preview first, changes only after confirmation.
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

$pgtitle = array(gettext('VPN'), vcm_t('VPN Client Manager'), vcm_t('Tidy up NAT'));
$pglinks = array('', 'vpn_vcm_overview.php', '@self');

$h = function ($s) {
	return htmlspecialchars((string)$s);
};
$choices = array();
foreach ((array)($_POST['choice'] ?? array()) as $i => $c) {
	if (is_string($c) && preg_match('/^(keep|split|if:[a-z0-9_]+)$/i', $c)) {
		$choices[(int)$i] = $c;
	}
}
/* the choices refer to rule positions: execute only on the rules that were previewed */
$state = sha1(serialize(array_values((array)config_get_path('nat/outbound/rule', array()))));
$messages = array();
$done = false;
if (isset($_POST['execute'])) {
	$plan = vcm_natclean_plan($choices);
	if (!hash_equals($state, (string)($_POST['state'] ?? ''))) {
		$messages[] = array('warning', vcm_t('The outbound NAT rules changed since the preview. Check the new preview.'));
	} elseif (!$plan['errors']) {
		$r = vcm_paths_execute($plan, 'VPN Client Manager: ' . vcm_t('outbound NAT rules tidied up'));
		$messages[] = array('success', vcm_t('The outbound NAT rules were tidied up.'));
		if ($r['reload_errors']) {
			$messages[] = array('warning', implode('; ', $r['reload_errors']));
		}
		$done = true;
	} else {
		$messages[] = array('warning', implode(' ', $plan['errors']));
	}
}

include('head.inc');
vcm_tabs('overview');
foreach ($messages as $m) {
	print_info_box($h($m[1]), $m[0], false);
}
if ($done) {
	print('<a href="vpn_vcm_overview.php" class="btn btn-default">' . vcm_t('Back to the overview') . '</a>');
	include('foot.inc');
	exit;
}

$plan = vcm_natclean_plan($choices);
$mode = (string)config_get_path('nat/outbound/mode', 'automatic');
if ($mode === 'automatic' || $mode === '' || $mode === 'disabled') {
	print_info_box($h(vcm_t('Outbound NAT is in mode "%s": the rules below are not used by pfSense.', $mode ?: 'automatic')), 'info', false);
}
$ifl = function ($k) use ($h) {
	return $h(vcm_if_label($k));
};
$src = function ($r) use ($h) {
	$s = $r['source'] ?? array();
	if (!is_array($s) || isset($s['any']) || ($s['network'] ?? '') === 'any') {
		return '*';
	}
	$n = (string)($s['network'] ?? '');
	$txt = (config_get_path("interfaces/{$n}") !== null) ? vcm_t('%s subnets', vcm_if_label($n)) : $n;
	return (isset($s['not']) ? '! ' : '') . $h($txt);
};
$table = function ($rules, $mark = array(), $held = array()) use ($h, $ifl, $src) {
	$o = '<table class="table table-condensed table-striped"><thead><tr><th>#</th><th>' . vcm_t('Interface') . '</th><th>' . vcm_t('Source') .
		'</th><th>' . vcm_t('Port') . '</th><th>' . vcm_t('Description') . '</th></tr></thead><tbody>';
	foreach ($rules as $i => $r) {
		$cls = in_array($i, $held, true) ? ' class="warning"' : (!empty($r['vcm_changed']) ? ' class="info"' : '');
		$o .= '<tr' . $cls . '><td>' . ($i + 1) . (isset($r['disabled']) ? ' <small>(' . vcm_t('off') . ')</small>' : '') . '</td><td>' . $ifl($r['interface'] ?? '') .
			'</td><td>' . $src($r) . '</td><td>' . $h((string)($r['dstport'] ?? '*')) . (isset($r['staticnatport']) ? ' <small>' . vcm_t('static port') . '</small>' : '') .
			'</td><td>' . $h((string)($r['descr'] ?? '')) . '</td></tr>';
	}
	return $o . '</tbody></table>';
};
?>
<form method="post" action="vpn_vcm_natclean.php">
<input type="hidden" name="state" value="<?=$h($state)?>">
<?php if ($plan['options']): ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Sources that are not exactly one interface')?></h2></div>
	<div class="panel-body">
		<table class="table table-condensed">
			<thead><tr><th>#</th><th><?=vcm_t('Source')?></th><th><?=vcm_t('Description')?></th><th><?=vcm_t('Choice')?></th></tr></thead>
			<tbody>
<?php foreach ($plan['options'] as $i => $o):
	$r = $plan['before'][$i];
	$cur = $choices[$i] ?? 'keep'; ?>
				<tr>
					<td><?=($i + 1)?></td><td><?=$h($o['cidr'])?><br><small><?=$h(vcm_t('covers %s', implode(', ', array_map('vcm_if_label', $o['covered']))))?></small></td>
					<td><?=$h((string)($r['descr'] ?? ''))?></td>
					<td><select class="form-control input-sm" name="choice[<?=$i?>]">
						<option value="keep"<?=($cur === 'keep') ? ' selected' : ''?>><?=vcm_t('leave unchanged')?></option>
<?php foreach ($o['covered'] as $k): ?>
						<option value="if:<?=$h($k)?>"<?=($cur === "if:{$k}") ? ' selected' : ''?>><?=$h(vcm_t('set to %s subnets', vcm_if_label($k)))?></option>
<?php endforeach; ?>
						<option value="split"<?=($cur === 'split') ? ' selected' : ''?>><?=$h(vcm_t('split: one rule per covered interface'))?></option>
					</select></td>
				</tr>
<?php endforeach; ?>
			</tbody>
		</table>
		<p class="help-block"><?=vcm_t('"Leave unchanged" keeps exactly what the rule matches today.')?></p>
	</div>
</div>
<?php endif; ?>
<?php if ($plan['errors']): ?>
<?php print_info_box($h(implode(' ', $plan['errors'])), 'info', false); ?>
<?php else: ?>
<div class="panel panel-default">
	<div class="panel-heading"><h2 class="panel-title"><?=vcm_t('Preview')?></h2></div>
	<div class="panel-body table-responsive">
		<p><?=vcm_t('Order: by source in the order of the interfaces, ISAKMP/static port rules first, then WAN before the other targets. Rules whose order matters (same target, overlapping sources) keep their order.')?></p>
		<p><span class="label label-info"><?=vcm_t('source changed')?></span> <span class="label label-warning"><?=vcm_t('kept back so that nothing changes')?></span></p>
		<div class="row">
			<div class="col-md-6"><h4><?=vcm_t('Before')?></h4><?=$table($plan['before'])?></div>
			<div class="col-md-6"><h4><?=vcm_t('After')?></h4><?=$table($plan['after'], array(), $plan['held'])?></div>
		</div>
	</div>
</div>
<?php endif; ?>
<nav class="action-buttons">
<?php if ($plan['options']): ?>
	<button type="submit" name="refresh" value="1" class="btn btn-primary"><i class="fa-solid fa-arrows-rotate icon-embed-btn"></i><?=vcm_t('Update preview')?></button>
<?php endif; ?>
<?php if (!$plan['errors']): ?>
	<button type="submit" name="execute" value="1" class="btn btn-success"><i class="fa-solid fa-check icon-embed-btn"></i><?=vcm_t('Execute')?></button>
<?php endif; ?>
	<a href="vpn_vcm_overview.php" class="btn btn-default"><i class="fa-solid fa-arrow-left icon-embed-btn"></i><?=vcm_t('Back to the overview')?></a>
</nav>
</form>
<?php
include('foot.inc');
