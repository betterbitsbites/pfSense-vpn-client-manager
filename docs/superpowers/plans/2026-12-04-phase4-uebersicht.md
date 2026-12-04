# Phase 4: Übersicht, Aktionen, Schutzprüfungen, NAT-Abdeckung, NAT aufräumen – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Version 0.4.0 – die Übersicht zeigt alle verwalteten Tunnel mit Status und erlaubt Neu starten, Aktivieren/Deaktivieren (mit „Wechseln“ bei gleicher WireGuard-Adresse) und Löschen, einzeln und als Sammelaktion, gesperrt solange Gateway oder Interface noch benutzt werden; sie weist auf nicht abgedeckte VLANs hin und bringt auf Knopfdruck alle Outbound-NAT-Regeln verhaltensneutral in Ordnung.

**Architecture:** Wie Phase 3: reine Funktionen bauen aus der Config einen *Plan* (Änderungsliste + komplette neue Werte pro Config-Pfad), die Seite zeigt ihn zur Bestätigung, `vcm_paths_execute()` schreibt alles mit einem `write_config` und lädt danach in fester Reihenfolge neu (Fehler beim Neuladen werden gesammelt, nicht abgebrochen). Status wird nur gelesen (kein Live-Refresh). Neue Dateien: `vpnclientmanager_status.inc` (Status lesen), `vpnclientmanager_guard.inc` (Benutzt-Prüfungen), `vpnclientmanager_actions.inc` (Pläne für Aktionen, Abdeckung, NAT aufräumen). Die Übersicht bleibt eine Seite (`vpn_vcm_overview.php`), NAT aufräumen bekommt eine eigene (`vpn_vcm_natclean.php`, kein eigener Reiter, Button in der Übersicht).

**Tech Stack:** PHP 8 auf pfSense CE 2.9.x, interne Funktionen (`config_get_path`/`config_set_path`, `write_config`, `return_gateways_status`, `openvpn_get_active_clients`, `wg_get_status`, `openvpn_restart_by_vpnid`, `openvpn_resync`, `openvpn_delete`, `interface_bring_down`, `interface_configure`, `wg_resync`, `wg_tunnel_sync`, `setup_gateways_monitor`, `system_routing_configure`, `filter_configure`), Tests mit den Stubs aus `tests/stubs/guiconfig.inc`.

**Spec:** docs/KONZEPT.md (Abschnitte „Grundprinzipien“, „Verwaltung & Übersicht“, „NAT aufräumen“)

## Global Constraints

- Nichts löschen oder deaktivieren, was noch benutzt wird; das Tool zeigt, wo es benutzt wird.
- Jede Änderung an Bestehendem wird vorher angezeigt und erst nach Bestätigung ausgeführt (Neu starten ändert keine Config und braucht keine Bestätigung).
- Vom Paket angefasst werden nur Objekte mit dem Marker `[VCM:tN]` des Tunnels bzw. die im Tunnel-Datensatz stehen und deren Besitz `vcm_tunnel_ownership_errors()` bestätigt; Ausnahme ist „NAT aufräumen“, das auf ausdrückliche Bestätigung alle Outbound-NAT-Regeln umsortiert.
- Ein `write_config` pro bestätigter Aktion; Reload-Fehler werden auf der Ergebnisseite genannt.
- Jeder sichtbare Text über `vcm_t()`, Übersetzung in `vcm_dict_de()`, `tools/i18n_check.py` 0 Probleme; keine Geheimnisse im HTML; jede Ausgabe escaped.
- Commits ohne `Claude-Session:`-Zeilen, mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`; Push/Merge/Release nur nach Freigabe.
- Neue `.inc`-Dateien in `pkg-plist` und `Makefile` (`tools/plist_check.sh`), in `vpnclientmanager.inc` und `tests/php/_boot.php` einbinden.

## Review Focus

1. Tunnel, dessen Gateway in einer Policy-Regel steckt, wird in einer Sammelaktion mit anderen deaktiviert/gelöscht → nur dieser ist gesperrt, mit Ort der Benutzung; die anderen laufen (oder die ganze Aktion ist gesperrt – Plan sagt: gesperrte Tunnel werden aus der Aktion genommen und benannt, Rest läuft nach Bestätigung).
2. „Wechseln“ bei gleicher WireGuard-Adresse, während der aktive Tunnel in einer Policy-Regel steckt → Wechsel gesperrt, Aktivieren nicht möglich, Grund genannt.
3. Löschen eines Tunnels, dessen Interface Firewall-Regeln, Port-Forwards, fremde NAT-Regeln, Interface-Gruppen oder Shaper-Queues hat → gesperrt (pfSense selbst würde die Regeln stillschweigend mitlöschen).
4. NAT aufräumen mit `any`-Regeln, Aliasen, invertierter Source (`not`), IPv6-Regeln und deaktivierten Regeln → Reihenfolge zweier überlappender Regeln desselben Ziel-Interfaces bleibt erhalten; unbekannte Sources gelten als überlappend.
5. Tunnel, deren Objekte außerhalb des Pakets gelöscht wurden (Interface fehlt, Client fehlt) → Übersicht zeigt „fehlt“, Löschen räumt den Rest auf ohne Fehler, Aktivieren ist gesperrt.

---

## File Structure

| Datei | Verantwortung |
|---|---|
| `files/usr/local/pkg/vpnclientmanager_status.inc` (neu) | `vcm_tunnel_status($t, $ctx)`, `vcm_status_context()` (einmal pro Seitenaufruf: Gateway-Status, OpenVPN-Clients, WireGuard-Status), Schlüsselalter |
| `files/usr/local/pkg/vpnclientmanager_guard.inc` (neu) | `vcm_gateway_usage($name)`, `vcm_interface_usage($ifk, $tid)` → Liste lesbarer Orte |
| `files/usr/local/pkg/vpnclientmanager_actions.inc` (neu) | `vcm_action_plan($action, $ids, $opts)`, `vcm_paths_execute($plan, $msg)`, `vcm_restart($ids)`, `vcm_coverage()`, `vcm_coverage_plan($ifk, $tids)`, `vcm_natclean_plan($choices)` |
| `files/usr/local/pkg/vpnclientmanager_apply.inc` | `vcm_batch_execute` nutzt `vcm_paths_execute` (gemeinsamer Schreib-/Reload-Teil) |
| `files/usr/local/pkg/vpnclientmanager_nat.inc` | `vcm_nat_sources_overlap` berücksichtigt `not` und Aliase; `vcm_nat_sort_all($rules, $order)` |
| `files/usr/local/pkg/vpnclientmanager.inc` | Einstellung `excluded_ifs` (kommagetrennt), Includes, Version |
| `files/usr/local/www/vpn_vcm_overview.php` | Übersicht, Auswahl, Aktionen, Bestätigung, Ergebnis, Abdeckungs-Hinweis |
| `files/usr/local/www/vpn_vcm_natclean.php` (neu) | NAT aufräumen: Vorschau vorher/nachher, Auswahl pro Regel, Bestätigung |
| `files/usr/local/www/vpn_vcm_settings.php` | Liste „bewusst ausgenommene Interfaces“ mit Rückgängig |
| `tests/stubs/guiconfig.inc` | Stubs: `return_gateways_status`, `openvpn_get_active_clients`, `wg_get_status`, `openvpn_restart_by_vpnid`, `openvpn_delete`, `interface_bring_down`, `wg_ifconfig_if_updown` (env-gesteuert wie bisher) |

---

### Task 1: Gemeinsames Ausführen + Status lesen

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager_status.inc`, `files/usr/local/pkg/vpnclientmanager_actions.inc`
- Modify: `files/usr/local/pkg/vpnclientmanager_apply.inc` (`vcm_batch_execute`), `vpnclientmanager.inc`, `tests/php/_boot.php`, `tests/stubs/guiconfig.inc`, `pkg-plist`, `Makefile`
- Test: `tests/php/status_test.php`, `tests/php/apply_run_test.php` (muss unverändert grün bleiben)

**Interfaces:**
- Produces: `vcm_paths_execute(array $plan, string $msg): array` – `$plan` hat `paths`, `deletes` (Liste von Config-Pfaden, die entfernt werden), `tunnels` (zu speichernde Datensätze), `tunnels_delete` (IDs), `reload` = `{wg: names, wg_down: names, ovpn: client arrays, ovpn_delete: client arrays, if: keys, if_down: keys}`; Rückgabe `{ok, reload_errors}`. Reihenfolge: `interface_bring_down` (if_down) → `openvpn_delete` (ovpn_delete) → schreiben + ein `write_config` → `wg_resync` → `wg_tunnel_sync`/`wg_service_fpm_restart` → `openvpn_resync` → `interface_configure($if, false)` → `setup_gateways_monitor` → `system_routing_configure` → `filter_configure` → `services_unbound_configure`.
- Produces: `vcm_status_context(): array` und `vcm_tunnel_status(array $t, array $ctx): array` mit Feldern `present` (alle Objekte vorhanden: bool), `missing` (Liste: interface|tunnel|client|gateway), `enabled` (bool, aus Interface `enable`), `tunnel` (`up`|`down`|`disabled`|`unknown`), `handshake` (Sekunden seit letztem WireGuard-Handshake oder null), `gw_status` (`online`|`down`|`highloss`|`highdelay`|`unmonitored`|`unknown`), `delay`, `loss`, `monitor` (IP oder ''), `vlans` (Interface-Schlüssel aus den eigenen NAT-Regeln), `key_age_days`, `key_expires_in` (Tage oder null).

- [ ] **Step 1:** Test `status_test.php`: Tunnel aus `apply_run`-Setup anlegen; env `GW_STATUS='GW_WVPNFRA_PRIV:online:12.3:0.0'`, `WG_HANDSHAKE='tun_wg0:'.(time()-30)`, `OVPN_UP='1'` → `tunnel=up`, `handshake` 25–40, `gw_status=online`, `delay='12.3ms'`, `vlans=['lan','opt1']`; Interface aus Config entfernt → `present=false`, `missing=['interface']`; Monitor leer → `gw_status=unmonitored`; Schlüssel `key_date` vor 280 Tagen, Eintrag Gültigkeit 300 → `key_expires_in=20`.
- [ ] **Step 2:** Läuft rot (Funktionen fehlen).
- [ ] **Step 3:** Stubs ergänzen; `vcm_paths_execute` aus `vcm_batch_execute` herausziehen (diese ruft es danach auf); Status implementieren. `return_gateways_status(true)` einmal pro Seite; OpenVPN-Status über `openvpn_get_active_clients()` (vpnid → `status`), WireGuard über `wg_get_status()` (`[tun]['status']`, Peer `latest_handshake`).
- [ ] **Step 4:** `tests/run.sh` grün (inkl. `apply_run_test`).
- [ ] **Step 5:** Commit „Status lesen; Schreiben und Neuladen als gemeinsamer Teil“.

### Task 2: Schutzprüfungen

**Files:** Create `files/usr/local/pkg/vpnclientmanager_guard.inc`; Test `tests/php/guard_test.php`

**Interfaces:**
- Produces: `vcm_gateway_usage(string $name): array` – lesbare Orte: Firewall-Regel (Beschreibung oder Nummer + Interface) mit `gateway` = Name, Gateway-Gruppe, statische Route, DNS-Server-Gateway (`system/dnsNgw`), `gateways/defaultgw4`. Gateway-Gruppen, die das Gateway enthalten, zählen samt den Regeln, die die Gruppe nutzen.
- Produces: `vcm_interface_usage(string $ifk, string $tid): array` – Firewall-Regeln mit `interface` = $ifk (auch Floating mit Liste), Port-Forwards (`nat/rule`), 1:1-NAT, Outbound-NAT-Regeln auf $ifk ohne den Marker $tid, Interface-Gruppen (`ifgroups/ifgroupentry/members`), Shaper/Limiter (`shaper/queue` mit `interface` = $ifk), Bridges.

- [ ] **Step 1:** Test: Policy-Regel mit `gateway=GW_X` → ein Eintrag mit Regelbeschreibung; Gruppe `GRP` mit `GW_X|1|address` → Eintrag „Gateway-Gruppe GRP“; `defaultgw4=GW_X` → Eintrag; Regel auf Interface `opt3` → Interface-Nutzung; eigene NAT-Regel `[VCM:t1]` auf opt3 zählt nicht, fremde schon; Floating-Regel `interface='wan,opt3'` zählt.
- [ ] **Step 2:** rot. **Step 3:** implementieren. **Step 4:** grün. **Step 5:** Commit „Schutzprüfungen: wo Gateway und Interface benutzt werden“.

### Task 3: Aktionen planen und ausführen

**Files:** Modify `files/usr/local/pkg/vpnclientmanager_actions.inc`; Test `tests/php/actions_test.php`

**Interfaces:**
- Produces: `vcm_action_plan(string $action, array $tids, array $opts = []): array` mit `$action` ∈ `enable|disable|delete`; Rückgabe wie Batch-Plan plus `blocked` (`tid => [Gründe]`) und `switch` (`tid => anderer aktiver tid`). Gesperrte Tunnel werden aus der Aktion genommen; bleibt keiner übrig, hat der Plan `errors`.
- Produces: `vcm_restart(array $tids): array` → `{restarted: tids, errors}` (OpenVPN: `openvpn_restart_by_vpnid('client', vpnid)`; WireGuard: Tunnel down/up über `wg_ifconfig_if_updown`, danach `wg_tunnel_sync([name])` und `interface_configure(ifk)`).

Verhalten:
- **disable:** Interface ohne `enable`, Gateway `disabled`, WireGuard-Tunnel `enabled=no` bzw. OpenVPN `disable`, eigene NAT-Regeln `disabled`. Gesperrt, wenn `vcm_gateway_usage` nicht leer.
- **enable:** Umkehrung. Bei WireGuard: ist ein anderer aktiver Tunnel (verwaltet oder nicht) mit derselben Adresse aktiv → ohne `opts['switch']` gesperrt mit Angebot „Wechseln“ (`switch`); mit `opts['switch']` wird der andere deaktiviert (nur wenn verwaltet und seine Schutzprüfung leer ist, sonst gesperrt). Zwei Tunnel derselben Adresse in derselben Aktion → nur der erste wird aktiviert, die übrigen gesperrt.
- **delete:** entfernt eigene NAT-Regeln, Gateway, Interface (+ `interface_bring_down`), WireGuard-Tunnel + Peer bzw. OpenVPN-Client (+ `openvpn_delete`), eigenes Zertifikat (Marker dieses Tunnels, von keinem anderen Client benutzt), CA nur mit Marker des Pakets und von keinem Client/Zertifikat mehr benutzt, Tunnel-Datensatz. Gesperrt, wenn `vcm_gateway_usage` oder `vcm_interface_usage` nicht leer. Fehlende Objekte werden übersprungen. Objekte, die laut `vcm_tunnel_ownership_errors` nicht mehr dem Tunnel gehören, bleiben stehen und werden in der Änderungsliste als „bleibt (gehört nicht mehr zum Tunnel)“ genannt.

- [ ] **Step 1:** Tests: disable → Interface ohne enable, Gateway disabled, 4 eigene NAT-Regeln disabled, fremde unverändert; enable zurück; disable mit Policy-Regel → `blocked[t1]` mit Ort, keine Pfade; Sammel-disable t1 (gesperrt) + t2 → t2 läuft, t1 genannt; delete → alle Objekte weg, `counters` unverändert, fremde Regel bleibt; delete mit Firewall-Regel auf dem Interface → gesperrt; delete bei fehlendem Interface → Rest entfernt, kein Fehler; zwei WireGuard-Tunnel gleiche Adresse, t2 aus → enable t2 ohne switch gesperrt mit `switch[t2]=t1`, mit switch → t1 aus, t2 an; Policy-Regel auf t1 → Wechsel gesperrt; restart ruft die richtigen Funktionen.
- [ ] **Step 2:** rot. **Step 3:** implementieren (Pläne über `vcm_paths_execute`). **Step 4:** grün. **Step 5:** Commit „Aktionen: Aktivieren, Deaktivieren, Wechseln, Löschen, Neu starten“.

### Task 4: Übersicht

**Files:** Modify `files/usr/local/www/vpn_vcm_overview.php`; Test `tests/php/overview_test.php`

- Gruppierung Eintrag → Typ (OpenVPN/WireGuard) → Standort (Land, Stadt), sortiert nach Name.
- Spalten: Auswahl, Gateway-Name/Beschreibung, Standort, Tunnel (Status, bei WireGuard „Handshake vor N s/min/h“), Gateway (Status, Latenz, Verlust), Monitoring (IP oder Warnung „nicht überwacht“), VLANs (Beschreibungen), Schlüssel (Alter, „läuft in N Tagen ab“ ab 14 Tagen als Warnung), Zustand (aktiv/deaktiviert/„fehlt: …“).
- Aktionen pro Zeile (Neu starten, Aktivieren/Deaktivieren, Löschen) und als Sammelaktion für die angekreuzten. Neu starten wird sofort ausgeführt; alle anderen POSTen auf `?confirm=<action>&ids=…` → Bestätigungsseite mit Änderungsliste, gesperrten Tunneln samt Orten und ggf. Checkbox „Wechseln“ → „Ausführen“ → Ergebnis mit Reload-Fehlern.
- Kein Tunnel → bisheriger Hinweis bleibt.

- [ ] **Step 1:** Seitentests: Gruppenüberschriften in richtiger Reihenfolge; Status aus Stubs sichtbar; „nicht überwacht“; Bestätigung listet Änderungen und Sperren; Ausführen schreibt genau einmal; Neu starten ohne WRITE_CONFIG; deutsch ohne Warnungen; keine Geheimnisse.
- [ ] **Step 2–5:** rot, implementieren, grün, Commit „Übersicht mit Status und Aktionen“.

### Task 5: Nicht abgedeckte VLANs

**Files:** Modify `vpnclientmanager_actions.inc`, `vpnclientmanager.inc` (Einstellung `excluded_ifs`), `vpn_vcm_overview.php`, `vpn_vcm_settings.php`; Test `tests/php/coverage_test.php`

**Interfaces:**
- Produces: `vcm_coverage(): array` → `{uncovered: [ifk], partial: [ifk => [fehlende tids]]}` über `vcm_lan_interfaces()` ohne `excluded_ifs`; Regelbasis: eigene NAT-Regeln (Marker) mit `source/network` = ifk, nur aktive Tunnel.
- Produces: `vcm_coverage_plan(string $ifk, array $tids): array` – zwei Regeln pro Tunnel mit `vcm_nat_rules_for` + `vcm_nat_insert`, Tunnel-Datensatz `vlans` ergänzt.

Teilweise = das Interface fehlt bei einigen Tunneln eines Eintrags, während andere Interfaces bei allen Tunneln dieses Eintrags vorhanden sind. Vorbelegte Tunnel für „Zu Tunneln hinzufügen“ = die Tunnel, die die meisten anderen Interfaces haben (Maximum der Abdeckung).

- [ ] **Step 1:** Tests: neues Interface opt5 ohne Regeln → `uncovered=['opt5']`; opt1 nur bei t1 von zwei Tunneln, lan bei beiden → `partial['opt1']=['t2']`; `excluded_ifs=opt5` → nicht gemeldet; Plan erzeugt 2 Regeln pro gewähltem Tunnel an sortierter Stelle; Seite: Hinweis, „Zu Tunneln hinzufügen“ → Bestätigung → ein WRITE_CONFIG; „Bewusst ausnehmen“ → Einstellung gesetzt; Einstellungen zeigen Liste und „wieder prüfen“ entfernt den Eintrag.
- [ ] **Step 2–5:** rot, implementieren, grün, Commit „Hinweis auf nicht abgedeckte VLANs“.

### Task 6: NAT aufräumen

**Files:** Modify `vpnclientmanager_nat.inc`, `vpnclientmanager_actions.inc`; Create `files/usr/local/www/vpn_vcm_natclean.php`; Test `tests/php/natclean_test.php`

**Interfaces:**
- Produces: `vcm_nat_sort_all(array $rules, array $order): array` → `{rules, held: [index]}`; Kahn-Sortierung: Kante a→b, wenn a im Original vor b steht, beide dasselbe Ziel-Interface haben und `vcm_nat_sources_overlap` wahr ist; aus den freien Regeln wird jeweils die mit dem kleinsten `vcm_nat_sort_key` (bei Gleichstand: ursprüngliche Position) genommen; `held` = Regeln, deren Platz von der reinen Sortierung abweicht.
- Produces: `vcm_nat_source_options(array $rule): array` → `{exact: ifk|null, covered: [ifk]}`: exakt = Source-Netz (normalisiert) gleich dem Subnetz eines Interfaces; covered = Interfaces, deren Subnetz ganz im Source-Netz liegt.
- Produces: `vcm_natclean_plan(array $choices): array` – `$choices[index]` ∈ `keep|if:<ifk>|split`; exakte Treffer werden immer umgestellt; Plan enthält `before`/`after` für die Vorschau.
- `vcm_nat_sources_overlap`: `source/not` gesetzt oder Alias/unbekannt → überlappend.

- [ ] **Step 1:** Tests: gemischte Regeln (zwei Sources, WAN + zwei VPN-Ziele, ISAKMP/allgemein durcheinander) → Ergebnis wie das Beispiel im Konzept; `any`-Regel vor spezifischer auf gleichem Ziel bleibt davor und erscheint in `held`; Regel mit `192.168.0.0/23` bei LAN `/23` → umgestellt auf `lan`; bei LAN `/24` → Auswahl, vorbelegt keep, `split` erzeugt eine Regel pro abgedecktem Interface an sortierter Stelle; `not`-Source überlappt; Seite: Vorschau vorher/nachher, Auswahlfelder, Bestätigen → ein WRITE_CONFIG, `filter_configure` aufgerufen; Regelzahl ohne split unverändert.
- [ ] **Step 2–5:** rot, implementieren, grün, Commit „NAT aufräumen: sortieren ohne Verhaltensänderung, Source auf Interface-Subnetze“.

### Task 7: Version 0.4.0, Doku, Test auf der Box

- [ ] **Step 1:** Version in drei Stellen, CHANGELOG, READMEs, CLAUDE.md-Dateitabelle, Roadmap ✓; `tests/run.sh && tools/i18n_check.py` grün.
- [ ] **Step 2: Test auf der Box (Nutzer)** – vorher Config-Backup:
  - Übersicht: Status von Dublin (OpenVPN) stimmt mit Status › OpenVPN und Status › Gateways überein;
  - Testregel mit Gateway `GW_OVPNDUB_PRIV` → Deaktivieren und Löschen gesperrt mit Ort; Regel weg → Deaktivieren, Aktivieren, Neu starten;
  - neues Test-VLAN anlegen → Hinweis, „Zu Tunneln hinzufügen“, Regeln an der richtigen Stelle;
  - NAT aufräumen: Vorschau lesen, auf einer Config-Kopie ausführen und vergleichen;
  - Löschen eines Tunnels: alles weg, fremde Regeln unberührt.
- [ ] **Step 3:** Merge, Push, Release `v0.4.0` – nach Freigabe.
