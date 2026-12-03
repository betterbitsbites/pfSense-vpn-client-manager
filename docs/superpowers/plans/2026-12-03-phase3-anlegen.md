# Phase 3 – Anlegen: Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Version 0.3.0 schaltet „Anlegen“ im Import frei. Nach einer Bestätigungsseite legt das Paket pro Server an: WireGuard-Tunnel + Peer bzw. OpenVPN-Client (CA/Zertifikat ohne Dubletten), zugewiesenes und aktiviertes Interface, Gateway (Monitor-IP aus der Vorschau oder Monitoring aus) und pro gewähltem VLAN zwei Outbound-NAT-Regeln (ISAKMP + allgemein, Source „<Interface> subnets“, gleich einsortiert). Bestehende Tunnel (Dublette „aktualisieren“) werden nach Bestätigung aktualisiert.

**Architecture:** Drei Schichten. (1) *Bauen* (`vpnclientmanager_build.inc`): reine Funktionen, die aus Stapel-Zeile, Eintrag und Einstellungen die pfSense-Config-Arrays erzeugen (Sollzustand; Phase 6 vergleicht später genau diese mit dem Ist). (2) *NAT* (`vpnclientmanager_nat.inc`): Regel-Bau, Sortierschlüssel und Einfüge-Position; Phase 4 („NAT aufräumen“) nutzt denselben Sortierschlüssel. (3) *Anwenden* (`vpnclientmanager_apply.inc`): plant alle Änderungen eines Stapels als Liste (für die Bestätigungsseite), schreibt sie mit **einem** `write_config()` und ruft danach die Reload-Funktionen von pfSense auf. Alle Reload-Aufrufe laufen über `vcm_call()`, das in Tests protokolliert und auf der Box die echte Funktion aufruft.

**Tech Stack:** wie Phase 1/2 (PHP 8, pfSense CE 2.9.x, WireGuard-Paket, Tests mit Stubs).

**Spec:** [docs/KONZEPT.md](../../KONZEPT.md): „Was pro Tunnel angelegt wird“, „Import-Ablauf“ Schritte 7, 9 (bis Phase 5: Feld pro Zeile), 11, „Gleiche WireGuard-Tunnel-Adresse“, „Pflege von Zugangsdaten“ (gemeinsamer Schlüssel beim Eintrag), „Geklärte Fragen“ vom 2026-12-03. Roadmap: [2026-12-02-roadmap.md](2026-12-02-roadmap.md)

## Global Constraints

- Alles aus Phase 1/2 gilt weiter (config nur über `config_get_path`/`config_set_path`/`config_del_path`/`write_config`, `vcm_t()`, allgemein nutzbar, Namen `[A-Za-z0-9_]`, keine `Claude-Session:`-Zeilen, private Schlüssel/Passwörter nie im HTML).
- Jedes angelegte Objekt trägt den Marker `[VCM:t<N>]` am Anfang seiner Beschreibung (Tunnel, Peer, OpenVPN-Client, CA/Zertifikat nur wenn neu angelegt, Gateway, NAT-Regeln). Interfaces haben keine freie Beschreibung (die Beschreibung ist der Name `I_…`); sie werden über `if_key` im Tunnel-Datensatz gefunden.
- Nichts Bestehendes ändern ohne Bestätigung: Die Bestätigungsseite listet jede Änderung (neu / geändert / Modus-Umstellung / Standard-Gateway / deaktiviert wegen gleicher Adresse). Erst „Jetzt anlegen“ schreibt.
- Nichts löschen: Beim Update eines Tunnels werden nur dessen eigene Objekte geändert; abgewählte VLANs entfernen nur die eigenen NAT-Regeln dieses Tunnels (über den Marker), nie fremde.
- Pro Adresse höchstens ein aktiver WireGuard-Tunnel (Konzept, „Gleiche WireGuard-Tunnel-Adresse“); die übrigen werden deaktiviert angelegt.
- Namenslänge: Gateway ≤ 31 Zeichen; Interface-Beschreibung ≤ 31, bei OpenVPN ≤ 25 (pfSense-Grenze); reservierte pf-Wörter sind verboten.
- Version 0.3.0 an den drei Stellen, CHANGELOG.

## Review Focus

1. **Zweiter Import desselben Anbieters / bestehende Objekte auf der Box** (tun_wg0 und opt5 schon vergeben, CA schon vorhanden). Erwartung: nächste freie Nummern, CA wird wiederverwendet, nichts Fremdes überschrieben. Tests in Task 2, 3, 4.
2. **NAT-Modus „automatic“ und „advanced“ und Regeln des Users dazwischen.** Erwartung: automatic → hybrid (angezeigt), advanced bleibt; neue Regeln stehen bei ihrer Source vor fremden Regeln mit anderem Ziel, ohne die Reihenfolge fremder Regeln zu ändern; Separatoren verschieben sich mit. Tests in Task 5.
3. **Teilweiser Fehler beim Anwenden** (ein Reload schlägt fehl, Box wird mitten drin neu geladen). Erwartung: config.xml ist vollständig (ein `write_config`), die Ergebnisseite nennt, was nicht neu geladen wurde; ein erneuter Klick legt nichts doppelt an (Stapel nach Erfolg gelöscht, Dubletten-Erkennung greift). Test in Task 7.
4. **OpenVPN ohne Zugangsdaten im Eintrag, aber `auth-user-pass` in der Datei.** Erwartung: Fehler in der Vorschau, Anlegen gesperrt. Test in Task 6.
5. **Gleiche WireGuard-Adresse im Stapel und gegenüber bestehenden Tunneln.** Erwartung: genau einer aktiv, Hinweis in Vorschau und Bestätigung. Test in Task 6.

---

## Dateistruktur

| Datei | Verantwortung |
|---|---|
| `files/usr/local/pkg/vpnclientmanager_build.inc` (neu) | Sollzustand: WG-Tunnel/Peer, OpenVPN-Client, CA/Zertifikat (mit Wiederverwendung), Interface, Gateway; Zuteilung freier Nummern |
| `files/usr/local/pkg/vpnclientmanager_nat.inc` (neu) | NAT-Regeln bauen, Sortierschlüssel, Einfüge-Position, Separatoren, Modus |
| `files/usr/local/pkg/vpnclientmanager_apply.inc` (neu) | Plan eines Stapels (Liste der Änderungen), Ausführen, Reloads über `vcm_call()`, Tunnel-Datensätze |
| `files/usr/local/pkg/vpnclientmanager.inc` | bindet die neuen Dateien ein; `vcm_tunnel_*` |
| `files/usr/local/pkg/vpnclientmanager_import.inc` | Monitor-IP pro Zeile, VLAN-Vorbelegung bei Updates aus den eigenen NAT-Regeln, Fehler für fehlende OpenVPN-Zugangsdaten |
| `files/usr/local/www/vpn_vcm_import.php` | Spalte Monitor-IP, Option Standard-Gateway, „Anlegen“ → Bestätigung → Ergebnis |
| `tests/stubs/guiconfig.inc` | Stubs für die pfSense-Reloads (protokollieren nur), Beispiel-Gateways |

## Datenmodell: Tunnel-Datensatz (`tunnels/item`)

```
id            t<N>
entry         e<N>
type          wg | ovpn
filename      ursprünglicher Dateiname
country, city_code, city, descr
gw_name       Name des Gateways
if_key        optN
wg_name       tun_wgN            (nur wg)
wg_pubkey     öffentlicher Schlüssel des Peers (nur wg; findet den Peer)
wg_address    Tunnel-Adresse a.b.c.d/32 (nur wg)
ovpn_vpnid    vpnid des Clients  (nur ovpn)
caref, certref  nur wenn vom Paket angelegt (sonst leer)
vlans         Komma-Liste der Interface-Schlüssel mit NAT-Regeln
monitor       Monitor-IP oder leer
imported      YYYY-MM-DD   key_date YYYY-MM-DD
```

---

### Task 1: Tunnel-Datensatz und Aufruf-Hülle

**Files:** Modify `vpnclientmanager.inc`; Create `vpnclientmanager_apply.inc` (nur `vcm_call`); Modify `tests/stubs/guiconfig.inc`; Test `tests/php/tunnels_test.php`

**Interfaces – Produces:**
- `vcm_tunnel($id): ?array`, `vcm_tunnel_save(array $t): string` (vergibt `t<N>` bei leerer id, gibt id zurück, ohne `write_config`), `vcm_tunnel_by_object(string $kind, string $value): ?array` (kind: `gw`, `if`, `wg`, `vpnid`).
- `vcm_call(string $fn, ...$args)`: ruft `$fn` auf, wenn vorhanden; sonst Eintrag `"missing $fn"` in `$GLOBALS['vcm_call_log']`; in Tests protokollieren die Stubs `"$fn(" . json_encode($args) . ")"` dort.

- [ ] **Step 1:** Tests `tunnel_save_assigns_id`, `tunnel_save_updates`, `tunnel_by_object_*`, `call_logs_missing`.
- [ ] **Step 2:** `ONLY=tunnels tests/run.sh` → FAIL.
- [ ] **Step 3:** Implementieren; Stubs für `wg_resync`, `wg_tunnel_sync`, `wg_is_service_running` (gibt env `WG_RUNNING` zurück), `wg_service_fpm_restart`, `openvpn_resync`, `interface_configure`, `setup_gateways_monitor`, `system_routing_configure`, `filter_configure`, `mark_subsystem_dirty`, `send_event`, `services_unbound_configure` – alle nur mit Protokoll-Eintrag.
- [ ] **Step 4:** `tests/run.sh` → `all tests passed`. Commit „Tunnel-Datensatz und Aufruf-Hülle“.

### Task 2: Bauen – WireGuard

**Files:** Create `vpnclientmanager_build.inc`; Test `tests/php/build_wg_test.php`

**Interfaces – Produces:**
- `vcm_next_free(array $taken, string $prefix, int $start): string` (z. B. `tun_wg`, 0 → `tun_wg2`).
- `vcm_alloc_names(int $wg, int $ovpn, int $ifs): array` → `['wg' => [...], 'vpnid' => [...], 'if' => [...]]`; berücksichtigt `installedpackages/wireguard/tunnels/item`, `openvpn/openvpn-client|openvpn-server` (vpnid), `interfaces`.
- `vcm_build_wg_tunnel(array $parsed, string $wg_name, string $descr, bool $enabled, int $listenport): array` → Felder wie das Paket: `name, enabled yes|no, descr, listenport, privatekey, publickey, mtu` (aus der Datei, sonst 1420), `addresses => ['row' => []]` (die Adresse kommt auf das Interface, Netgate-Rezept).
- `vcm_build_wg_peer(array $parsed, string $wg_name, string $descr): array` → `enabled yes, tun, descr, endpoint, port, persistentkeepalive, publickey, presharedkey, allowedips => ['row' => [['address','mask','descr']]]` (AllowedIPs unverändert, auch IPv6).
- `vcm_wg_listenports(): array`, `vcm_next_wg_port(array $used): int` ab 51820.

Öffentlicher Schlüssel des Tunnels: `sodium_crypto_scalarmult_base` (wie Phase 2); fehlt die Funktion, bleibt `publickey` leer und `vcm_call('wg_gen_publickey', $priv)` füllt ihn auf der Box (Ruling-Kandidat, auf der Box prüfen).

- [ ] **Step 1:** Tests `wg_tunnel_fields`, `wg_peer_allowedips_unchanged` (IPv6 bleibt), `alloc_skips_existing` (Config mit `tun_wg0`, `opt3`, vpnid 1 → `tun_wg1`, `opt4`, 2), `alloc_many` (3 WG im Stapel → drei verschiedene), `listenport_unique`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren. **Step 4:** grün, Commit „Bauen: WireGuard“.

### Task 3: Bauen – OpenVPN mit CA/Zertifikat

**Files:** Modify `vpnclientmanager_build.inc`; Test `tests/php/build_ovpn_test.php`

**Interfaces – Produces:**
- `vcm_pem_normalize(string $pem): string` (nur der BEGIN…END-Block, `\n`, ohne Leerzeilen).
- `vcm_ca_find_or_build(string $pem, string $descr): array` → `['refid' => …, 'new' => ?array]` (`new` = CA-Array `refid, descr, crt (base64), prv ''`, nur wenn keine CA mit gleichem normalisierten PEM existiert).
- `vcm_cert_find_or_build(string $crt, string $key, string $caref, string $descr): array` (gleich, `cert/item`).
- `vcm_build_ovpn_client(array $parsed, array $entry, int $vpnid, string $caref, string $certref, string $descr, bool $enabled): array` mit:
  - `mode p2p_tls`, `dev_mode tun`, `interface wan`, `protocol` UDP4/TCP4 aus erstem Remote, `server_addr/server_port` = erster Remote;
  - weitere Remotes als Zeilen `remote <host> <port> <proto>` in `custom_options`;
  - `tls` = base64 des Schlüssels, `tls_type` auth|crypt, `tlsauth_keydir` default|0|1; tls-crypt-v2 als Inline-Block in `custom_options` (auf der Box prüfen);
  - `digest` aus `auth` (Standard SHA256 wie pfSense), `data_ciphers` aus `data-ciphers`/`cipher`, `data_ciphers_fallback` aus `cipher`, `allow_compression`/`compression` aus `compress`/`comp-lzo`;
  - `auth_user/auth_pass` aus dem Eintrag, wenn `auth_user_pass`; `remote_cert_tls` wenn gesetzt; `create_gw v4only`; `route_no_pull yes` und `route_no_exec yes` (kein Default-Route-Übernehmen, damit der Verkehr nur über Policy-Regeln geht); `custom_options` = Custom-Zeilen des Parsers + Remotes; `description` = Marker + Beschreibung.

- [ ] **Step 1:** Tests `ovpn_client_fields` (Fixture `us_nyc.ovpn`), `ovpn_extra_remotes_in_custom`, `ovpn_credentials_from_entry`, `ca_reused_when_same_pem` (gleiche CA mit anderem Zeilenumbruch → keine neue), `ca_new_when_different`, `cert_optional` (nur CA + user/pass → `certref` leer).
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren. **Step 4:** grün, Commit „Bauen: OpenVPN, CA und Zertifikat“.

### Task 4: Bauen – Interface und Gateway

**Files:** Modify `vpnclientmanager_build.inc`; Test `tests/php/build_if_gw_test.php`

**Interfaces – Produces:**
- `vcm_build_interface(string $type, string $realif, string $descr, string $address, string $gw_name, bool $enabled): array` → WG: `if tun_wgN, descr, enable, ipaddr a.b.c.d, subnet 32, gateway <gw_name>`; OVPN: `if ovpncN, descr, enable` (keine IP, dynamisches Gateway).
- `vcm_build_gateway(string $type, string $if_key, string $name, string $wg_ip, string $monitor, string $descr): array` → `interface, gateway (WG: eigene Tunnel-IP, OVPN: dynamic), name, weight 1, ipprotocol inet, descr`; Monitor leer → `monitor_disable` = `''` (gesetzt) und kein `monitor`; Monitor = Gateway-IP ist ein Fehler.
- `vcm_name_errors(string $name, string $kind): array` – Länge (gw 31, if 31, if_ovpn 25), Zeichen, reserviert (`vcm_pf_reserved()` Liste der pf-Schlüsselwörter wie pfSense `get_pf_reserved`).
- `vcm_default_gw_proposal(): ?array` → wenn `gateways/defaultgw4` leer oder „automatic“: `['current' => <Name des aktuell aktiven Default-Gateways>]` (auf der Box `vcm_call('get_gateways')` mit Flag „isdefaultgw“, sonst erstes WAN-Gateway); sonst null.

- [ ] **Step 1:** Tests `if_wg_static32`, `if_ovpn_none`, `gw_wg_own_ip`, `gw_ovpn_dynamic`, `gw_monitor_empty_disables`, `gw_monitor_same_as_gw_error`, `name_errors_ovpn_25`, `default_gw_proposal_when_automatic`, `default_gw_none_when_set`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren. **Step 4:** grün, Commit „Bauen: Interface und Gateway“.

### Task 5: NAT – Regeln, Sortierung, Einfügen

**Files:** Create `vpnclientmanager_nat.inc`; Test `tests/php/nat_test.php`

**Interfaces – Produces:**
- `vcm_nat_rules_for(string $src_if, string $vpn_if, string $marker, string $label): array` → zwei Regeln wie pfSense automatisch: ISAKMP `interface <vpn_if>, source[network] <src_if>, destination[any], dstport 500, target <vpn_if>ip, staticnatport, descr "<marker> ISAKMP <label>"`; allgemein ohne Port, `descr "<marker> <label>"`.
- `vcm_nat_sort_key(array $rule, array $if_order): array` → `[Index der Source in der Interface-Reihenfolge (unbekannt/any = ans Ende), 0 = ISAKMP/static-port | 1 = allgemein, Index des Ziel-Interfaces (wan zuerst)]`.
- `vcm_nat_insert(array $rules, array $new, array $if_order): array` → neue Liste; jede neue Regel kommt vor die erste bestehende Regel mit größerem Sortierschlüssel, aber nie vor eine Regel mit **demselben Ziel-Interface und überlappender Source** (Verhalten bleibt gleich); bestehende Regeln behalten ihre Reihenfolge.
- `vcm_nat_shift_separators(array $seps, array $inserted_positions): array` – `nat/outbound/separator` (Feld `row` = `fr<N>`) wandern mit.
- `vcm_nat_mode_change(): ?string` → `'hybrid'` wenn Modus `automatic` (oder leer), sonst null (advanced/hybrid/disabled bleiben; bei `disabled` Fehler in der Vorschau).
- `vcm_interface_order(): array` – Schlüssel in der Reihenfolge von `config['interfaces']` (wan, lan, opt1…).

- [ ] **Step 1:** Tests `rules_like_automatic`, `sort_key_order`, `insert_into_empty`, `insert_between_sources` (Regeln für lan und opt2 vorhanden → neue opt1-Regeln dazwischen), `insert_isakmp_before_general`, `insert_keeps_foreign_order`, `insert_not_before_overlapping_same_target` (User-Regel „any → opt5“ vor der Einfügestelle bleibt davor), `separators_shift`, `mode_automatic_to_hybrid`, `mode_advanced_kept`, `mode_disabled_error`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren. **Step 4:** grün, Commit „NAT: Regeln, Sortierung, Einfügen“.

### Task 6: Plan eines Stapels

**Files:** Modify `vpnclientmanager_apply.inc`, `vpnclientmanager_import.inc`; Test `tests/php/apply_plan_test.php`

**Interfaces – Consumes:** Tasks 2–5, Stapel aus Phase 2 (`rows`, `files[].parsed`, `options`).
**Interfaces – Produces:**
- Zeilenfelder neu: `monitor` (Vorschau-Eingabe, IPv4 oder leer), Option `set_default_gw` (bool, Standard true wenn Vorschlag existiert).
- `vcm_batch_errors()` erweitert: fehlende OpenVPN-Zugangsdaten bei `auth-user-pass`, ungültige Monitor-IP, Monitor-IP doppelt im Stapel oder an anderem Gateway der Box, Namensfehler (`vcm_name_errors`), NAT-Modus `disabled`.
- Updates: `vcm_vlan_default()` liefert bei `dup_action=update` die VLANs aus `vlans` des bestehenden Tunnels (Konzept Schritt 7).
- `vcm_batch_plan(array $batch): array` → `['changes' => [[kind, action new|update|disable|mode|default_gw|entry, label, detail]], 'objects' => …interne Arrays…, 'errors' => [...]]`. Reihenfolge: Modus, Standard-Gateway, je Tunnel (Tunnel/Client, CA/Cert, Interface, Gateway, NAT), Eintrag (letzte VLANs, Gültigkeit, gemeinsamer Schlüssel).
- Gleiche WG-Adresse: pro Adresse bleibt aktiv, was schon aktiv auf der Box ist; sonst die erste Zeile des Stapels. Alle übrigen: Tunnel `enabled no`, Interface ohne `enable`, Gateway mit `disabled`, NAT-Regeln mit `disabled`; Änderung `disable` mit Grund.
- Update (`dup_action=update`): Tunnel-/Client-Felder ersetzen (Schlüssel, Endpoint, Remotes, CA neu suchen), Namen und `if_key` bleiben; VLAN-Differenz → eigene NAT-Regeln dazu bzw. eigene Regeln (Marker + VLAN) entfernen.

- [ ] **Step 1:** Tests `plan_new_wg` (alle Objekte, Marker), `plan_new_ovpn_reuses_ca`, `plan_mode_change_listed`, `plan_default_gw_listed`, `plan_same_address_one_active` (zwei Dateien gleiche Adresse → eine `disable`), `plan_same_address_existing_active` (bestehender aktiver Tunnel → beide neuen `disable`), `plan_update_keeps_names`, `plan_update_vlan_diff` (nur eigene Regeln entfernt), `errors_ovpn_missing_credentials`, `errors_monitor_*`, `vlan_default_update_from_tunnel`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren. **Step 4:** grün, Commit „Plan eines Stapels“.

### Task 7: Ausführen

**Files:** Modify `vpnclientmanager_apply.inc`; Test `tests/php/apply_run_test.php`

**Interfaces – Produces:** `vcm_batch_execute(array $batch): array` → `['ok' => bool, 'tunnels' => [ids], 'log' => [Zeilen], 'reload_errors' => [...]]`.

Ablauf: `vcm_batch_plan` erneut (Stand der Box kann sich geändert haben; bei Fehlern abbrechen ohne Schreiben) → alle `config_set_path`/`config_del_path` → Tunnel-Datensätze → Eintrag (`last_vlans`, `last_vlans_mode`, `key_validity_days`, gemeinsamer WG-Schlüssel `wg_privkey`/`wg_address` wenn `shared_wg`) → **ein** `write_config("VPN Client Manager: …")` → Reloads in dieser Reihenfolge: `wg_resync`; WG-Dienst starten, wenn nicht aktiv (`wg_service_fpm_restart`), sonst `wg_tunnel_sync(names, true)`; `openvpn_resync('client', $c)` je Client; `interface_configure($if, true)` je Interface; `setup_gateways_monitor`; `system_routing_configure`; `filter_configure`; `services_unbound_configure`. Fehlt eine Funktion oder wirft sie, steht das in `reload_errors`, der Rest läuft weiter. Danach Stapel löschen.

- [ ] **Step 1:** Tests `execute_writes_once`, `execute_objects_in_config` (Pfade `installedpackages/wireguard/tunnels/item`, `…/peers/item`, `openvpn/openvpn-client`, `ca`, `cert`, `interfaces/optN`, `gateways/gateway_item`, `nat/outbound/rule`, `nat/outbound/mode`, `gateways/defaultgw4`), `execute_reload_order`, `execute_reload_error_continues`, `execute_twice_no_duplicate` (zweiter Lauf mit neuem Stapel derselben Dateien → Dublette, `update` ändert nur), `execute_entry_updated`, `execute_aborts_on_plan_error`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren. **Step 4:** grün, Commit „Anlegen ausführen“.

### Task 8: Seite – Monitor-IP, Bestätigung, Ergebnis

**Files:** Modify `vpn_vcm_import.php`; Test `tests/php/import_page_test.php`

- Vorschau: Spalte „Monitor-IP“ (leer = nicht überwacht), Kasten „Standard-Gateway“ mit Checkbox (nur wenn Vorschlag), Hinweise gleiche Adresse und NAT-Modus.
- „Anlegen“ aktiv, wenn `vcm_batch_errors` leer → POST `create` speichert Eingaben und leitet auf `?batch=…&confirm=1`.
- Bestätigungsseite: Tabelle aller Änderungen aus `vcm_batch_plan` (Art, Aktion, Objekt, Detail – ohne Schlüssel/Passwörter), Buttons „Jetzt anlegen“ (POST `execute`) und „Zurück zur Vorschau“.
- Ergebnis: Erfolgsmeldung mit Anzahl, Liste der Tunnel, `reload_errors` als Warnung, Link zur Übersicht.

- [ ] **Step 1:** Tests `monitor_column`, `default_gw_box`, `create_redirects_to_confirm`, `confirm_lists_changes_without_secrets`, `execute_shows_result` (Stub-Config hat danach `tun_wg0`), `create_blocked_with_errors`, `german_confirm`.
- [ ] **Step 2:** FAIL. **Step 3:** Implementieren, Übersetzungen. **Step 4:** grün, `tools/i18n_check.py` 0 Probleme, Commit „Import: Bestätigen und anlegen“.

### Task 9: Version 0.3.0, Doku, Test auf der Box

**Files:** `vpnclientmanager.inc`, `install.sh`, `Makefile` (neue Dateien), `pkg-plist`, `CHANGELOG.md`, `README.md`, `README.de.md`, `CLAUDE.md` (Dateitabelle), Roadmap.

- [ ] **Step 1:** Version und Doku; `tests/run.sh && tools/i18n_check.py` grün.
- [ ] **Step 2: Test auf der Box (Nutzer)** – vorher Config-Backup (Diagnostics › Backup). Prüfen:
  - ein WireGuard- und ein OpenVPN-Server importieren, Bestätigungsseite lesen, anlegen;
  - Tunnel kommt hoch (Status › WireGuard bzw. OpenVPN), Interface hat IP, Gateway erscheint mit dem richtigen Namen;
  - Firewall › NAT › Outbound: Modus, neue Regeln mit Source „<Interface> subnets“, an der richtigen Stelle;
  - Policy-Regel von Hand auf das neue Gateway → Verkehr des VLANs geht über das VPN;
  - Dateien erneut importieren → Dublette „aktualisieren“ → Bestätigung zeigt Änderungen, nichts doppelt;
  - `<tls-crypt-v2>` (falls der Anbieter es nutzt) und Mehrfach-`remote`: Verbindung kommt zustande.
- [ ] **Step 3:** Commit, Merge, Push, Release `v0.3.0` – nach Freigabe.
