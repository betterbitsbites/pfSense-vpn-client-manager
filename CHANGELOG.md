# Changelog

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
