# pfSense VPN Client Manager

A pfSense package with a GUI to bulk-import and fully manage VPN client
connections (WireGuard and OpenVPN) to external VPN providers. For every
imported server it creates the tunnel, interface, gateway (with monitor IP) and
outbound NAT rules, and it removes them cleanly again.
German: [README.de.md](README.de.md). Concept: [docs/KONZEPT.md](docs/KONZEPT.md).

> **Status: version 0.8.0 (all 8 phases).** The package imports provider
> files, creates the tunnels after a confirmation, manages them in an
> overview, hands out monitor IPs from a pool, detects manual changes,
> maintains credentials and keys and checks for leaks
> ([roadmap](docs/superpowers/plans/2026-12-02-roadmap.md)).

## What is there in 0.8.0

- **Leak check** (tab *Leak check*): for every network sent through a VPN
  tunnel a traffic light with reasons, whether its traffic can leave over WAN
  when the tunnel is down: "Skip rules when gateway is down" set, no outbound
  NAT on WAN for the network (automatic/hybrid mode, manual rules, "Do not
  NAT"), its VPN rules set a tag that a floating rule blocks out on every WAN,
  and a note when the network has IPv6 (only IPv4 goes through the tunnels).
  It only reads the configuration and changes nothing; every finding names
  where to fix it.
- **New credentials** (tab *Providers*, edit an entry): a changed OpenVPN
  user name or password, or a new shared WireGuard key (offered when all
  WireGuard files of the entry had the same key, e.g. Mullvad), is written
  into all tunnels of the entry after a confirmation that lists them; the
  tunnels are restarted. Tunnels with an own key are left alone (renew them by
  importing new files). Secrets never appear in a page.
- **Key warning** per entry (off by default): after a number of days since
  the key was imported or changed, or from 14 days before an expiry date; a
  label in the overview.
- **Provider values by URL** (tab *Settings*): a list in the format of the
  built-in one is fetched now or by cron after the update interval and
  overlays the built-in values per provider; an invalid list changes nothing.

- **Manual changes:** the package remembers the target state of every object
  it made (WireGuard tunnel and peer or OpenVPN client, interface, gateway,
  own outbound NAT rules) and compares it with pfSense. A tunnel whose objects
  were changed outside the package is marked "manually changed" in the
  overview, with the part and the fields (e.g. "Gateway: monitor,
  latencyhigh"). Changes the package makes itself (activate, monitor IP, NAT)
  never hide a manual change in another field. Secrets are compared only as a
  hash and never shown.
- **Update with manual changes:** importing a server again shows what was
  changed by hand and asks per part: keep the manual version (only the changed
  fields stay, the rest is updated from the file) or create it again by the
  scheme. "Keep" is preselected.

- **Monitoring pool** (tab *Monitoring pool*): monitor IPs for the gateways.
  Each IP shows which gateway uses it, taken from *all* gateways (also those
  not made by this package); monitor IPs of gateways outside the pool are
  listed and never handed out. IPs are added by hand (checked by ping first,
  warning for DNS servers and own addresses) or from online text lists (one
  IPv4 per line, `#` comments), fetched now or by cron after the update
  interval in the settings (03:17 daily, Sundays or on the 1st). Lists only
  add and mark: IPs no longer listed are marked "no longer in the source",
  IPs a gateway uses are never removed. Ready-made lists by region (e.g.
  Germany, worldwide): [lists/monitor-ips](lists/monitor-ips/).
- **Import** hands out free pool IPs to new servers; when the pool is too
  small the preview asks: stop, or create the rest without monitoring.
- **Overview:** "Monitor IP" assigns or changes the monitor IP of one or
  several tunnels (empty = next free pool IP). A tunnel whose monitor IP is
  used in a firewall rule or port forward (directly or through an alias)
  cannot be deactivated or deleted, and its monitor IP cannot be changed.
  Firewall rules with their own gateway (policy routing) do not count: they
  do not use the route pfSense adds for the monitor IP.

- **Overview** (tab *Overview*): all managed tunnels grouped by entry, type
  and location with tunnel state (WireGuard: last handshake), gateway state,
  latency and loss, monitor IP or "not monitored", VLANs and key age. Restart,
  activate, deactivate and delete per tunnel or for the selected tunnels;
  every change is listed for confirmation first. A tunnel whose gateway is
  still used (policy rule, gateway group, static route, DNS server, default
  gateway) cannot be deactivated or deleted; deleting is also blocked while
  its interface has firewall rules, port forwards, own NAT rules, groups,
  shaper queues or bridges. The page names every place. Outbound NAT rules
  on the tunnel interface that are not the tunnel's own (made by hand, or
  left over from an interface deleted earlier whose number pfSense reused)
  can be removed from there with "Remove these NAT rules" (confirmation
  first).
- **Switch:** activating a WireGuard tunnel whose address is used by another
  active tunnel offers to switch them.
- **Uncovered interfaces:** a notice names interfaces (e.g. a new VLAN) without
  outbound NAT rules to the tunnels, with "Add to tunnels" (preview,
  confirmation) and "Exclude deliberately" (undo under Settings).
- **Tidy up NAT:** sorts all outbound NAT rules (by source, ISAKMP first, WAN
  first) without changing what they match, and sets sources that are exactly
  an interface subnet to "<interface> subnets". Preview before/after, a choice
  per rule for wider networks, changes only after confirmation.

- **Import** (tab *Import*): upload several WireGuard and OpenVPN files of an
  entry at once; the preview shows type, location (from the file name), gateway
  and interface names by the templates, duplicates, VLANs for the NAT rules,
  monitor IP, key validity and notes. All values can be edited.
- **Create:** after a confirmation page listing every change, the package
  creates per server the WireGuard tunnel and peer or the OpenVPN client
  (reusing an existing CA), assigns and enables the interface, adds the
  gateway and, per selected VLAN, two outbound NAT rules (ISAKMP and general,
  source "<interface> subnets") at the right place. Outbound NAT switches from
  automatic to hybrid if needed. Importing the same files again updates the
  existing tunnels instead of duplicating them.
- WireGuard servers that share one tunnel address (one key per account, e.g.
  Mullvad) are all created, but only one of them is active.

- **Providers** with a short name (e.g. `PRIV` for Privado) and an optional
  file name pattern for the location; **entries** below a provider (e.g.
  `Privado_Home`, one per account) with OpenVPN credentials, key validity and
  an optional expiry warning. Nothing can be deleted while something still
  uses it.
- **Built-in provider values** for 17 well-known providers (short name,
  endpoint domains, key validity, notes). Each value states whether it comes
  from official documentation or community reports.
- **Settings:** name templates for gateways (`GWV4_{T}VPN_{LOC}_{SHORT}`, e.g.
  `GWV4_WVPN_FRA_PRIV`) and interfaces (`I_{T}VPN_{LOC}_{SHORT}`, e.g.
  `I_WVPN_FRA_PRIV`), tunnel description method, own location codes on top of
  the built-in IATA table (e.g. `FRA=Frankfurt`), URL and interval for list
  updates.
- English and German GUI (follows the pfSense language setting).

## Installation

Requirements: pfSense CE 2.9.x. For WireGuard tunnels the WireGuard package
must be installed; OpenVPN is part of the base system.

### Ready-made package (pfSense CE 2.9.0, 2.9.1)

On pfSense as root:

    pkg-static add https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg

Replace `<version>` with your pfSense version (`2.9.0` or `2.9.1`). The URL
always points to the newest release, so the same line also updates; remove
the old version first (settings and tunnels are kept):

    pkg-static delete -y pfSense-pkg-VPNClientManager
    pkg-static add https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg

### Build on pfSense

Copy the repository to pfSense and run as root (in tcsh run `sh` first):

    sh install.sh

The GUI is under **VPN > VPN Client Manager**.

### Removal

    sh uninstall.sh

Removing the package keeps its settings and every tunnel, interface, gateway
and NAT rule it created; they may still be in use.

## Development

    tests/run.sh          # lint, pkg-plist check, tests
    tools/i18n_check.py   # missing German translations
    tests/serve.sh        # pages with stubs on http://127.0.0.1:8765/vpn_vcm_overview.php

## License

Apache License 2.0
