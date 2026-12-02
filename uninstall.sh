#!/bin/sh
# Removes the package. Settings and all tunnels, interfaces, gateways and NAT
# rules created by it stay in the configuration.
pkg delete -y pfSense-pkg-VPNClientManager
