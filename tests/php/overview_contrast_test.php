<?php
// 0.4.3: overview readable in the dark theme; an unmonitored gateway is not reported "online"
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
vcm_test_two_tunnels(array('us_nyc.ovpn'));
$cfg = $GLOBALS['config'];
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg);
check(!preg_match($bad, $o), 'renders');
check(strpos($o, '<tr class="info">') === false, 'entry header row without the light info background');
check(preg_match('/class="text-(success|danger|warning|muted)"/', $o) === 0, 'states as labels, not coloured text');
check(preg_match('/<span class="label label-danger">down<\/span>/', $o) === 1, 'tunnel down as label');
check(strpos($o, 'online (not monitored)') === false && strpos($o, 'label label-default">not monitored') !== false, 'tunnel down: gateway only "not monitored"');
$o = render_page('vpn_vcm_overview.php', array(), array(), $cfg, array('OVPN_UP' => '1'));
check(strpos($o, 'online (not monitored)') !== false, 'tunnel up: gateway "online (not monitored)"');
