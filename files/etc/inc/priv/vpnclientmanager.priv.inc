<?php
global $priv_list;

$priv_list['page-vpn-vpnclientmanager'] = array();
$priv_list['page-vpn-vpnclientmanager']['name'] = "WebCfg - VPN: VPN Client Manager";
$priv_list['page-vpn-vpnclientmanager']['descr'] = "Allow access to the VPN Client Manager pages.";
$priv_list['page-vpn-vpnclientmanager']['match'] = array();
$priv_list['page-vpn-vpnclientmanager']['match'][] = "vpn_vcm_*";
