<?php
require_once(__DIR__ . '/_boot.php');
/* rules of ShaperClassGen (limiters per gateway) name the package and where to remove them */
config_set_path('filter/rule', array(
	array('descr' => 'SCG Gate GWV4_WVPN_FRA_PRIV down', 'gateway' => 'GWV4_WVPN_FRA_PRIV', 'interface' => 'lan'),
	array('descr' => 'own rule', 'gateway' => 'GWV4_WVPN_FRA_PRIV', 'interface' => 'lan'),
	array('descr' => 'anything', 'scg' => 'yes', 'gateway' => 'GWV4_WVPN_FRA_PRIV', 'interface' => 'lan'),
));
$u = vcm_gateway_usage('GWV4_WVPN_FRA_PRIV');
check(count($u) === 3, 'three uses');
check(strpos($u[0], 'ShaperClassGen') !== false && strpos($u[2], 'ShaperClassGen') !== false, 'ShaperClassGen rules named');
check(strpos($u[1], 'ShaperClassGen') === false, 'own rule not');
