# Changelog

## 0.2.0 – 2026-12-03

Phase 2: import up to the preview (nothing is created yet).

- New tab *Import*: choose an entry, upload several WireGuard and OpenVPN
  files mixed (plus referenced certificate/key files), review an editable
  preview; creating the tunnels follows in 0.3.0.
- Type detection by content; files with Windows line ends, UTF-8 BOM or
  UTF-16 are read normally; archives, empty and oversized files are rejected
  with a reason while the rest of the upload continues.
- WireGuard parser (one peer per file, IPv4 only; IPv6 addresses are dropped
  with a note) and OpenVPN parser (inline or uploaded CA/cert/key/tls keys,
  several remotes, unknown directives kept as custom options, directives that
  make no sense on pfSense dropped with a note).
- Location from the file name: country codes and names, IATA codes and city
  names (`de-fra`, `DE_FRA`, `us.nyc`, `nl-amsterdam`, `fra-001`,
  `Frankfurt-DE`), plus the provider's own pattern.
- Gateway and interface names by the templates, unique against the gateways
  and interfaces on the box and within the upload; manual names are kept.
- Duplicates by file name (update / create additionally / skip), VLANs
  preselected with the entry's last choice, key validity with warnings for
  very short lifetimes, note when all WireGuard files share one key.
- Preview: "select all" for servers and VLANs; the country is shown next to
  the city instead of as its own input (only the city code is edited).
- The import page shows PHP's limit of files per upload and warns when it
  was reached. Domain parts in file names (`de1012.nordvpn.com.udp.ovpn`) are
  not read as a city; unknown city words are marked as a guess to check.
- The upload is kept under `/var/db/vcm_import` (mode 0600, removed after
  24 h, on cancel or when the package is removed), not in config.xml; private
  keys never appear in the page.

## 0.1.0 – 2026-12-02

Phase 1: package skeleton and data model.

- Package `pfSense-pkg-VPNClientManager` with menu *VPN > VPN Client Manager*
  and tabs Overview, Providers, Settings (English/German).
- Providers (name, short name, location pattern, notes) and entries
  (accounts: OpenVPN credentials, key validity, expiry date, warning);
  deleting is refused while something still uses them.
- Built-in provider values for 17 providers (short name, endpoint domains,
  key validity, notes, source and confidence).
- Name templates for gateways (`GW_{T}VPN{LOC}_{SHORT}`) and interfaces
  (`I_{T}VPN{LOC}_{SHORT}`), unique names with a number suffix.
- Location code table: 192 IATA airport/city codes, ISO country names, own
  codes in the settings.
- Data in `installedpackages/vpnclientmanager` (readable XML); removing the
  package keeps it.
- `install.sh`, release build for pfSense 2.9.0 and 2.9.1, tests with stubs.
