<?php
global $priv_list;

$priv_list['page-vpn-vpnclientmanager'] = array();
$priv_list['page-vpn-vpnclientmanager']['name'] = "WebCfg - VPN: VPN Client Manager";
$priv_list['page-vpn-vpnclientmanager']['descr'] = "Allow access to the VPN Client Manager pages.";
/* the pages change interfaces, gateways, outbound NAT, certificates and VPN clients */
$priv_list['page-vpn-vpnclientmanager']['warn'] = "standard-warning-root";
$priv_list['page-vpn-vpnclientmanager']['match'] = array();
$priv_list['page-vpn-vpnclientmanager']['match'][] = "vpn_vcm_*";
