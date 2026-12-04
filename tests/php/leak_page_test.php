<?php
require_once(__DIR__ . '/_boot.php');
$bad = '/PHP (Warning|Notice|Fatal|Deprecated)|Warning:|Notice:|Fatal error|Deprecated:/';
// without tunnels
$o = render_page('vpn_vcm_leak.php', array(), array(), $GLOBALS['config']);
check(!preg_match($bad, $o) && strpos($o, vcm_t('No VPN networks found: no tunnel has outbound NAT rules and no firewall rule uses a VPN gateway.')) !== false, 'no tunnels: info');
vcm_test_two_tunnels();
config_set_path('interfaces/wan/enable', '');
$o = render_page('vpn_vcm_leak.php', array(), array(), $GLOBALS['config']);
check(!preg_match($bad, $o), 'renders');
check(preg_match('/vcm-light-red.*LAN/s', $o) === 1 && strpos($o, 'IOT') !== false, 'networks with traffic light');
check(strpos($o, 'Skip rules when gateway is down') !== false && strpos($o, 'System &gt; Advanced &gt; Miscellaneous') !== false, 'reason and fix shown, escaped');
check(strpos($o, 'WRITE_CONFIG') === false, 'nothing written');
check(strpos(render_page('vpn_vcm_overview.php', array(), array(), $GLOBALS['config']), 'vpn_vcm_leak.php') !== false, 'tab in the overview');
