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
$src = function ($s) use ($h) {
	if (!is_array($s) || isset($s['any']) || ($s['network'] ?? '') === 'any') {
		return '*';
	}
	$n = (string)($s['network'] ?? '');
	$txt = (config_get_path("interfaces/{$n}") !== null) ? vcm_t('%s subnets', vcm_if_label($n)) : $n;
	return (isset($s['not']) ? '! ' : '') . $h($txt);
};
/* one table in the new order; labels instead of row colours (readable in every theme) */
$table = function ($rules, $held) use ($h, $ifl, $src) {
	$o = '<table class="table table-condensed table-striped table-hover"><thead><tr><th>#</th><th>' . vcm_t('previously') . '</th><th>' . vcm_t('Interface') .
		'</th><th>' . vcm_t('Source') . '</th><th>' . vcm_t('Port') . '</th><th>' . vcm_t('Description') . '</th><th></th></tr></thead><tbody>';
	foreach ($rules as $i => $r) {
		$from = (int)($r['vcm_from'] ?? $i);
		$s = $src($r['source'] ?? null);
		$old = $src($r['vcm_old_source'] ?? ($r['source'] ?? null));
		$marks = '';
		if (!empty($r['vcm_changed'])) {
			$s = $old . ' → ' . $s;
			$marks .= ' <span class="label label-info">' . vcm_t('source changed') . '</span>';
		}
		if (in_array($i, $held, true)) {
			$marks .= ' <span class="label label-warning">' . vcm_t('kept back so that nothing changes') . '</span>';
		}
		$o .= '<tr><td>' . ($i + 1) . '</td><td>' . (($from !== $i) ? ($from + 1) : '<span class="text-muted">' . ($from + 1) . '</span>') .
			(isset($r['disabled']) ? ' <small>(' . vcm_t('off') . ')</small>' : '') . '</td><td>' . $ifl($r['interface'] ?? '') .
			'</td><td>' . $s . '</td><td>' . $h((string)($r['dstport'] ?? '*')) . (isset($r['staticnatport']) ? ' <small>' . vcm_t('static port') . '</small>' : '') .
			'</td><td>' . $h((string)($r['descr'] ?? '')) . '</td><td>' . $marks . '</td></tr>';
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
<?php
$moved = 0;
$changed = 0;
foreach ($plan['after'] as $i => $r) {
	$moved += ((int)($r['vcm_from'] ?? $i) !== $i) ? 1 : 0;
	$changed += !empty($r['vcm_changed']) ? 1 : 0;
}
?>
		<p><strong><?=$h(vcm_t('%1$d of %2$d rules move, %3$d sources change, %4$d rules are kept back.', $moved, count($plan['after']), $changed, count($plan['held'])))?></strong></p>
		<?=$table($plan['after'], $plan['held'])?>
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
