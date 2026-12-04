# Phase 6: Soll/Ist-Erkennung – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Version 0.6.0 – das Paket merkt sich pro Tunnel den Sollzustand seiner Objekte (WireGuard-Tunnel und -Peer bzw. OpenVPN-Client, Interface, Gateway, eigene NAT-Regeln), vergleicht ihn mit der pfSense, markiert Abweichungen in der Übersicht als „manuell geändert“ mit Teil und Feldern und fragt beim Server-Update pro Teil: manuelle Version behalten oder wieder nach Schema anlegen.

**Architecture:** Neue Datei `vpnclientmanager_soll.inc`. Ein *Abbild* ist pro Teil eine flache Feldliste (Feld → normalisierter Wert oder `null` = nicht vorhanden), gebildet von *einer* Funktion aus den Objekten – so entsteht der Sollzustand aus den gebauten Objekten und der Istzustand aus der Config auf dieselbe Weise. Der Sollzustand liegt im Tunnel-Datensatz als `soll` (base64-JSON; Geheimnisse nur als Hash). `vcm_paths_execute()` pflegt ihn bei jedem Schreiben des Pakets: Felder, die der Plan ändert, werden übernommen (Aktionen), ein Import setzt ihn ausdrücklich aus den gebauten Objekten (`$plan['soll']`). So verschwindet eine manuelle Änderung nie still.

**Tech Stack:** PHP 8, pfSense CE 2.9.x, Stubs aus `tests/stubs/guiconfig.inc`.

**Spec:** docs/KONZEPT.md, Abschnitt „Erkennung manueller Änderungen“, „Verwaltung & Übersicht“ (Spalte „manuell geändert“), Grundprinzipien.

## Global Constraints

- Gilt für Tunnel, Interface, Gateway (z. B. Monitor-IP, Schwellwerte) und NAT-Regeln.
- Markierung in der Übersicht mit Angabe des betroffenen Teils (und der Felder).
- Beim Server-Update: Unterschied zeigen, pro Teil „manuelle Version behalten“ oder „wieder nach Schema anlegen“; vorausgewählt „behalten“ (Grundprinzip: Bestehendes nur nach Bestätigung ändern).
- Geheimnisse (Private Key, Preshared Key, OpenVPN-Passwort, TLS-Schlüssel) nie im Klartext im Abbild und nie im HTML; nur „geändert“.
- Jeder sichtbare Text über `vcm_t()`, Deutsch in `vcm_dict_de()`, `tools/i18n_check.py` 0 Probleme; jede Ausgabe escaped.
- Commits ohne `Claude-Session:`, mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`. Merge und Release ohne Rückfrage (Nutzer, 2026-12-04).

## Entscheidungen (Rulings)

1. Soll = was das Paket zuletzt geschrieben hat (gleiche Bauregeln, Werte aus dem Tunnel-Datensatz und der Server-Datei). Eine geänderte Namensvorlage in den Einstellungen macht bestehende Tunnel *nicht* „manuell geändert“ – die Namen stehen im Tunnel-Datensatz.
2. Tunnel aus 0.5 und älter haben kein Abbild: Beim Paket-Install/Update wird der Istzustand einmal als Soll übernommen (vorher war keine Erkennung möglich).
3. Normalisierung gegen Fehlalarme nach „Speichern ohne Änderung“ in der pfSense-GUI: Schalterfelder (`enable`, `disabled`, `disable`, `monitor_disable`, `force_down`, `action_disable`, `nonlocalgateway`, `dpinger_dont_add_static_route`, `staticnatport`, `nonat`) zählen nur als vorhanden/nicht vorhanden; sonst gilt fehlend = leer; `custom_options` nach Zeilen/`;` getrennt und getrimmt; Adresslisten sortiert als `addr/mask`. Reihenfolge der NAT-Regeln zählt nicht (NAT aufräumen sortiert).
4. Fehlt ein Objekt ganz (außerhalb gelöscht), ist der Teil „fehlt“.
5. „Behalten“ beim Update überschreibt nur die manuell geänderten Felder des Teils nicht; die übrigen Felder kommen neu aus der Datei. Der Teil bleibt danach markiert (er ist ja weiter manuell). „Nach Schema“ schreibt den Teil vollständig neu; bei NAT werden die eigenen Regeln der behaltenen VLANs neu gebaut (an derselben Stelle).

## Review Focus

1. Paket-Aktion (Aktivieren, Monitor-IP, NAT ergänzen, NAT aufräumen) an einem Tunnel mit manueller Änderung in einem *anderen* Feld → die Markierung bleibt, nur die vom Paket geänderten Felder werden ins Soll übernommen.
2. GUI-„Speichern ohne Änderung“ (leere Felder hinzugefügt, Schalter als `''`/`true`/`yes`) → keine Markierung.
3. Update mit „behalten“ für das Gateway, dessen Monitor-IP und Schwellwerte von Hand geändert wurden → beide bleiben, Endpunkt-Änderung aus der Datei kommt trotzdem an.
4. Objekt außerhalb gelöscht → „fehlt“, kein PHP-Fehler; Update eines solchen Tunnels wird wie bisher von der Besitzprüfung abgelehnt.
5. Geheimnisse: Abbild und HTML enthalten weder Private Key noch Passwort im Klartext.

---

## File Structure

| Datei | Verantwortung |
|---|---|
| `files/usr/local/pkg/vpnclientmanager_soll.inc` (neu) | Abbild aus Objekten, Istzustand lesen, Kodieren, Vergleich, Pflege in `vcm_paths_execute`, Grundlinie bei Install |
| `files/usr/local/pkg/vpnclientmanager_actions.inc` | `vcm_paths_execute`: Abbild vorher/nachher, Soll übernehmen |
| `files/usr/local/pkg/vpnclientmanager_apply.inc` | `vcm_batch_plan`: Soll aus gebauten Objekten, „behalten“ überlagern, NAT nach Schema |
| `files/usr/local/pkg/vpnclientmanager_import.inc` | Vorschau: manuelle Abweichungen der Update-Zeilen, Wahl pro Teil |
| `files/usr/local/www/vpn_vcm_import.php`, `vpn_vcm_overview.php` | Anzeige |

### Task 1: Abbild, Vergleich, Pflege

**Produces:** `vcm_soll_parts($t, $objs)` → `part => array(field => string|null)` mit Teilen `tunnel` (wg-Tunnel oder OpenVPN-Client), `peer` (nur wg), `interface`, `gateway`, `nat` (Feld = Regel-Schlüssel `<vlan>|isakmp|all`, Wert = JSON der normalisierten Regel); `vcm_soll_objects($t)` → Objekte aus der Config (`null` = fehlt); `vcm_soll_get($t)`/`vcm_soll_encode($parts)`; `vcm_soll_diff($t)` → `part => list of array(field, soll, ist)`; `vcm_soll_baseline()` (Install).

- [ ] Test `tests/php/soll_test.php`: frisch importierter Tunnel (wg + ovpn) → keine Abweichung; Monitor-IP und `latencyhigh` von Hand geändert → `gateway` mit beiden Feldern; Peer-Endpoint geändert → `peer`; Interface-Beschreibung → `interface`; eigene NAT-Regel gelöscht → `nat`; Gateway gelöscht → `gateway` „fehlt“; GUI-Speichern (Schalter `enable` = `'1'`, leeres `latencylow` hinzugefügt) → keine Abweichung; Abbild enthält Private Key/Passwort nicht im Klartext.
- [ ] Test: Aktion „deaktivieren“ an einem Tunnel mit manueller Monitor-IP → danach nur noch `gateway.monitor` abweichend (die Schalter wurden übernommen); Monitor-IP über die Übersicht setzen → Markierung weg.
- [ ] Test: Tunnel ohne `soll` + `vcm_install()` → Abbild = Ist, keine Abweichung.
- [ ] Implementieren, Suite grün, Commit.

### Task 2: Update fragt pro Teil

**Produces:** Zeilenfeld `manual` (Teil → Abweichungen) und `keep` (Teil → bool, Vorgabe true) in `vcm_batch_derive`/`vcm_batch_apply_post` (`keep[<row>][<part>]` = `keep|schema`); `vcm_batch_plan` setzt `$plan['soll'][tid]`.

- [ ] Test `tests/php/import_soll_test.php`: Update mit manuellem Gateway (Monitor + Schwellwert) und geänderter Datei (neuer Endpoint): Vorgabe „behalten“ → Monitor/Schwellwert bleiben, Endpoint neu, `gateway` bleibt markiert, `peer` nicht; „nach Schema“ → Gateway wie gebaut, keine Markierung; NAT-Regel von Hand gelöscht + „nach Schema“ → Regel wieder da; Vorschau zeigt Teil, Feld, Soll und Ist (Geheimnisse nur „geändert“) und die Wahl; Bestätigungsseite nennt „manuelle Version behalten“.
- [ ] Implementieren, Suite grün, Commit.

### Task 3: Übersicht

- [ ] Test: Tunnel mit Abweichung zeigt Label „manually changed“ und die Teile mit Feldern; ohne Abweichung nichts; deutsch „manuell geändert“.
- [ ] Implementieren, Suite grün, Commit.

### Task 4: Version 0.6.0, Doku, Review, Release

CHANGELOG, READMEs, CLAUDE.md-Dateitabelle, Roadmap ✓, Prüfliste für die Box: GUI-Speichern ohne Änderung (Gateway, Interface, WG-Tunnel/Peer, OpenVPN-Client) → keine Markierung; Monitor-IP/Schwellwert von Hand → Markierung; Update mit „behalten“/„nach Schema“; Upgrade von 0.5 → keine Markierungen.

## Prüfliste auf der Box (0.6.0)

- [ ] Update von 0.5.x: Übersicht zeigt bei keinem Tunnel „manuell geändert“.
- [ ] In der pfSense-GUI ohne Änderung speichern: Gateway, Interface, WireGuard-Tunnel, WireGuard-Peer, OpenVPN-Client → weiterhin keine Markierung. (Falls doch: Feld aus der Markierung notieren – dann normalisiert das Paket es falsch.)
- [ ] Gateway: Monitor-IP oder „Latency thresholds“ von Hand ändern → Markierung „Gateway: monitor“ bzw. „latencylow/latencyhigh“.
- [ ] Eigene NAT-Regel von Hand löschen → Markierung „Outbound-NAT-Regeln“.
- [ ] Tunnel deaktivieren/aktivieren über das Paket → Markierung aus dem Schritt davor bleibt, keine neue.
- [ ] Gleiche Datei erneut importieren: Vorschau zeigt den Block „Manuelle Änderungen“, „behalten“ → Werte bleiben; zweiter Import mit „nach Schema anlegen“ → Werte wie vom Paket, Markierung weg.
