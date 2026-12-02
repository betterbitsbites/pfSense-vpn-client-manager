# pfSense VPN Client Manager

A pfSense package with a GUI to bulk-import and fully manage VPN client
connections (WireGuard and OpenVPN) to external VPN providers. For every
imported server it creates the tunnel, interface, gateway (with monitor IP) and
outbound NAT rules, and it removes them cleanly again.
German: [README.de.md](README.de.md). Concept: [docs/KONZEPT.md](docs/KONZEPT.md).

> **Status: version 0.2.0 (phase 2 of 8).** The package installs, adds
> *VPN > VPN Client Manager* and manages providers, entries (accounts) and
> settings, and imports provider files up to an editable preview. Creating
> the tunnels follows in the next phase
> ([roadmap](docs/superpowers/plans/2026-12-02-roadmap.md)).

## What is there in 0.2.0

- **Import** (tab *Import*): upload several WireGuard and OpenVPN files of an
  entry at once; the preview shows type, location (from the file name), gateway
  and interface names by the templates, duplicates, VLANs for the NAT rules,
  key validity and notes. All values can be edited. Nothing is created yet.

- **Providers** with a short name (e.g. `PRIV` for Privado) and an optional
  file name pattern for the location; **entries** below a provider (e.g.
  `Privado_Home`, one per account) with OpenVPN credentials, key validity and
  an optional expiry warning. Nothing can be deleted while something still
  uses it.
- **Built-in provider values** for 17 well-known providers (short name,
  endpoint domains, key validity, notes). Each value states whether it comes
  from official documentation or community reports.
- **Settings:** name templates for gateways (`GW_{T}VPN{LOC}_{SHORT}`, e.g.
  `GW_WVPNFRA_PRIV`) and interfaces (`I_{T}VPN{LOC}_{SHORT}`, e.g.
  `I_WVPNFRA_PRIV`), tunnel description method, own location codes on top of
  the built-in IATA table (e.g. `FRA=Frankfurt`), URL and interval for list
  updates.
- English and German GUI (follows the pfSense language setting).

## Installation

Requirements: pfSense CE 2.9.x. For WireGuard tunnels the WireGuard package
must be installed; OpenVPN is part of the base system.

### Ready-made package (pfSense CE 2.9.0, 2.9.1)

On pfSense as root:

    pkg-static add https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg

Replace `<version>` with your pfSense version (`2.9.0` or `2.9.1`). To
update, remove the old version first (settings are kept):

    pkg-static delete -y pfSense-pkg-VPNClientManager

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
