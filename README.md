# pfSense VPN Client Manager

English · [Deutsch](README.de.md)

A pfSense package (`pfSense-pkg-VPNClientManager`, version 0.8.7) that imports
WireGuard and OpenVPN client files of VPN providers in bulk and manages the
tunnels. For every server it creates the tunnel, interface, gateway (with
monitor IP) and outbound NAT rules, and removes them cleanly again. Every
change is listed for confirmation first; nothing that is still in use is
deleted. The GUI is under **VPN > VPN Client Manager** (English or German,
following the pfSense language).

## Installation

Needs pfSense CE 2.9.x; for WireGuard tunnels the WireGuard package. On
pfSense as root:

    pkg-static delete -y pfSense-pkg-VPNClientManager
    fetch -o /tmp/vcm.pkg https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg
    pkg-static add /tmp/vcm.pkg

Replace `<version>` with `2.9.0`, `2.9.1` or `2.9.2`. The first line is only
needed for updates. The package is downloaded with `fetch` first: on pfSense
2.9.2 `pkg-static add` cannot verify the certificate of GitHub's download
server. Other versions: copy the repository to pfSense and run `sh install.sh`.

Removing the package keeps its settings and all tunnels, interfaces, gateways
and NAT rules it created.

## What it does

**Providers** – providers with a short name (e.g. `PRIV`) and entries below
them (one per account) with OpenVPN credentials and key validity. Built-in
values for 17 known providers. Changed credentials or a new shared WireGuard
key are written into all tunnels of the entry after a confirmation.

**Import** – upload several `.conf`/`.ovpn` files at once. The preview shows
type, location (from the file name), gateway and interface names, duplicates,
VLANs for the NAT rules and monitor IP; everything can be edited. After the
confirmation the package creates per server:
- the WireGuard tunnel and peer or the OpenVPN client (reusing an existing CA),
- the interface and the gateway,
- per selected VLAN two outbound NAT rules (switching outbound NAT to hybrid
  if needed).

Importing the same files again updates the tunnels. Imported files are
checked strictly; only known safe OpenVPN options are taken over.

**Overview** – all tunnels with tunnel and gateway state, latency, loss,
monitor IP, VLANs and key age. Restart, activate, deactivate, delete, change
monitor IP or VLANs, per tunnel or for several. The page names every place
that still uses a tunnel (rules, gateway groups, routes, NAT rules …) and
blocks the action; leftover gateways and NAT rules of other origin on a tunnel
interface can be removed from there. Tunnels changed outside the package are
marked *manually changed*. Interfaces without NAT rules to the tunnels are
listed with *Add to tunnels*.

**Monitoring pool** – monitor IPs for the gateways, added by hand (checked by
ping) or from online lists (one IPv4 per line; ready-made lists in
[lists/monitor-ips](lists/monitor-ips/)). IPs in use are never removed.

**Leak check** – per network sent through a VPN tunnel a traffic light: can
its traffic leave over WAN when the tunnel is down? Checks "skip rules when
gateway is down", WAN NAT, kill-switch rules and IPv6. Only reads.

**Tidy up NAT** (button in the overview) – sorts all outbound NAT rules
without changing what they match; preview and confirmation first.

**Settings** – name templates (e.g. `GWV4_{T}VPN_{LOC}_{SHORT}` →
`GWV4_WVPN_FRA_PRIV`), own location codes, list URLs and update interval.

## Limitations

- IPv4 only; IPv6 parts of imported files are left out.
- OpenVPN with Scramble (XOR) and TAP devices are not supported.
- The package privilege allows changing interfaces, gateways, NAT and
  certificates; give it only to administrators.

## Development

    tests/run.sh          # lint, pkg-plist check, tests
    tools/i18n_check.py   # missing German translations
    tests/serve.sh        # pages with stubs on http://127.0.0.1:8765/vpn_vcm_overview.php

Specification (German): [docs/KONZEPT.md](docs/KONZEPT.md).

## License

Apache License 2.0
