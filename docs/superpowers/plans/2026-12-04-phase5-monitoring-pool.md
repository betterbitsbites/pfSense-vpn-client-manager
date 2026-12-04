# Phase 5: Monitoring-Pool – Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Version 0.5.0 – ein Reiter *Monitoring-Pool* verwaltet Monitor-IPs (von Hand mit Ping-Prüfung, aus Online-Listen per Cron), zeigt ihre Belegung durch *alle* Gateways der pfSense, der Import teilt freie IPs automatisch zu, und die Übersicht kann einem Tunnel nachträglich eine Monitor-IP zuweisen oder sie wechseln.

**Architecture:** Neue Datei `vpnclientmanager_pool.inc` mit reinen Funktionen (Liste lesen/schreiben, Belegung aus `gateways/gateway_item`, freie IPs, Listen-Parser, Abgleich mit der Quelle, Ping, Abruf). Pool-Daten liegen unter `installedpackages/vpnclientmanager/pool` (IPs) und `.../pool_urls` (Listen). Der Abruf läuft per Cron über `vpnclientmanager_cron.php` (eingerichtet mit pfSenses `install_cron_job`, Intervall aus der vorhandenen Einstellung „Update interval“). Zuweisen in der Übersicht nutzt das Plan → Bestätigung → `vcm_paths_execute()`-Muster aus Phase 4. Ping und HTTP-Abruf gehen über zwei kleine Wrapper (`vcm_ping`, `vcm_http_get`), die in den Tests per env ersetzt werden.

**Tech Stack:** PHP 8 auf pfSense CE 2.9.x; `config_get_path`/`config_set_path`, `write_config`, `install_cron_job`, `setup_gateways_monitor`, `system_routing_configure`; `/sbin/ping` (FreeBSD: `-c 1 -t 2`); PHP-curl für den Abruf. Tests mit den Stubs aus `tests/stubs/guiconfig.inc`.

**Spec:** docs/KONZEPT.md (Abschnitte „Grundprinzipien“, „Monitoring-Pool“, „Import-Ablauf“ Schritt 9, „Verwaltung & Übersicht“ – Monitor-IP nachträglich zuweisen; geklärte Frage „Format der Online-Listen“)

## Global Constraints

- Automatik erweitert nur: Der Listen-Abruf fügt neue IPs hinzu und markiert verschwundene als „nicht mehr in der Quelle“; er löscht nichts und entzieht keinem Gateway eine IP.
- Entfernen aus dem Pool lässt IPs aus, die ein Gateway benutzt, und nennt sie.
- Belegung = alle Gateways der pfSense, auch fremde; die wirksame Monitor-IP ist `monitor`, sonst (ohne `monitor_disable`) die Gateway-Adresse selbst, wie in `gwlb.inc`.
- Listenformat: Text, eine IPv4 pro Zeile, `#` leitet einen Kommentar ein, Kommentar hinter der IP = Beschreibung; Leerzeilen ignoriert, ungültige Zeilen übersprungen und im Abrufbericht gezählt/genannt.
- Änderungen an Gateways (Monitor-IP zuweisen/wechseln) nur nach Bestätigung, ein `write_config`; nur Gateways mit dem Marker des Tunnels.
- Nichts deaktivieren oder löschen, was noch benutzt wird: Deaktivieren/Löschen eines Tunnels ist gesperrt, solange seine Monitor-IP in einer Firewall-Regel (Destination/Source als Adresse oder über einen Host-Alias) steckt (Grundprinzip „Monitor-IP in einer Policy-Regel“).
- Jeder sichtbare Text über `vcm_t()`, Übersetzung in `vcm_dict_de()`, `tools/i18n_check.py` 0 Probleme; jede Ausgabe escaped; Shell nur mit `escapeshellarg` und nur für `ping`.
- Neue Dateien in `pkg-plist` und `Makefile`, in `vpnclientmanager.inc` und `tests/php/_boot.php` einbinden.
- Commits ohne `Claude-Session:`-Zeilen, mit `Co-Authored-By: Claude Opus 5.5 <noreply@anthropic.com>`; Push/Merge/Release nur nach Freigabe.

## Review Focus

1. Listen-Abruf, während eine Pool-IP von einem Gateway benutzt wird und aus der Quelle verschwindet → IP bleibt, wird markiert, Gateway unverändert; kommt sie zurück, verschwindet die Markierung.
2. Import mit mehr Servern als freie Pool-IPs → die ersten bekommen IPs, die übrigen sind deutlich „ohne Monitoring“, Anlegen nur nach ausdrücklicher Wahl „ohne Monitoring anlegen“; zwei Zeilen bekommen nie dieselbe IP, auch nicht mit IPs, die ein fremdes Gateway nutzt.
3. Kaputte Listen (HTML-Fehlerseite, IPv6, CIDR, `1.2.3.4 # x` mit Tab, CRLF, BOM, sehr groß) → nur gültige IPv4 übernommen, Bericht nennt Zahl und Beispiele der übersprungenen Zeilen; Abruf-Fehler (Timeout, 404) ändern nichts am Pool.
4. Pool-IP ist ein DNS-Server der pfSense oder die Adresse eines Interfaces → Hinweis beim Eintragen (Monitor-Route würde DNS über den Tunnel zwingen).
5. Cron-Lauf ohne GUI-Kontext (CLI, keine Session) und bei Intervall „Aus“ → kein Cron-Eintrag; Deinstallation entfernt den Cron-Eintrag.

---

## File Structure

| Datei | Verantwortung |
|---|---|
| `files/usr/local/pkg/vpnclientmanager_pool.inc` (neu) | Pool-Datenmodell, Belegung, freie IPs, Parser, Abgleich, Ping, Abruf, Cron einrichten |
| `files/usr/local/pkg/vpnclientmanager_cron.php` (neu) | CLI-Einstieg für den Cron: alle Listen abrufen, Ergebnis ins Log |
| `files/usr/local/www/vpn_vcm_pool.php` (neu) | Reiter *Monitoring-Pool*: IPs + Belegung, Hinzufügen mit Ping, Ping prüfen, Entfernen, Listen-URLs, „jetzt abrufen“ mit Bericht |
| `files/usr/local/pkg/vpnclientmanager_i18n.inc` | Reiter „Monitoring Pool“ zwischen Anbieter und Einstellungen |
| `files/usr/local/pkg/vpnclientmanager_import.inc` | Vorbelegung der Monitor-IP aus freien Pool-IPs, Pool-erschöpft-Hinweis + Wahl |
| `files/usr/local/pkg/vpnclientmanager_actions.inc` | `vcm_monitor_plan($assign)` (Zuweisen/Wechseln), Ausführen |
| `files/usr/local/pkg/vpnclientmanager_guard.inc` | `vcm_monitor_usage($ip)` (Firewall-Regeln, Host-Aliase) für Deaktivieren/Löschen |
| `files/usr/local/www/vpn_vcm_overview.php` | Aktion „Monitor-IP zuweisen“ pro Tunnel und für die ausgewählten |
| `files/usr/local/pkg/vpnclientmanager.inc` | Includes, Cron bei Install/Einstellungen speichern, Entfernen bei Deinstall |
| `tests/stubs/guiconfig.inc` | Stubs `install_cron_job`; env `PING_OK` (Liste antwortender IPs), `HTTP_<n>`/Fixture-Dateien für den Abruf |

---

### Task 1: Pool-Datenmodell, Belegung, Parser, Abgleich

**Files:** Create `vpnclientmanager_pool.inc`; Modify `vpnclientmanager.inc`, `_boot.php`, `pkg-plist`, `Makefile`; Test `tests/php/pool_test.php`

**Interfaces – Produces:**
- `vcm_pool(): array` – Liste `{ip, descr, source ('manual'|url-id), added (Y-m-d), missing_since ('' oder Y-m-d), ping ('ok'|'fail'|''), ping_at}`; `vcm_pool_set(array $items)`.
- `vcm_pool_usage(): array` – ip ⇒ Liste `{gw, tid|null}` aus allen Gateways (wirksame Monitor-IP).
- `vcm_pool_free(array $taken = []): array` – Pool-IPs ohne Benutzer, ohne `missing_since`, ohne `ping = fail`, nicht in `$taken`, in Pool-Reihenfolge.
- `vcm_pool_parse_list(string $text): array` – `{items: [{ip, descr}], skipped: n, examples: [Zeilen ≤ 5]}`; BOM/CRLF/Tabs, Duplikate einmal.
- `vcm_pool_merge(array $pool, array $parsed, string $source, string $today): array` – `{pool, added, marked, unmarked}`; nur Einträge mit derselben `source` werden markiert; manuell eingetragene IPs werden nie markiert.
- `vcm_pool_add(array $ips, string $descr, bool $force): array` – mit `vcm_ping`; `{added, failed (antworten nicht, nicht übernommen außer $force), invalid, duplicate, warnings (DNS-Server/Interface-Adresse)}`.
- `vcm_pool_remove(array $ips): array` – `{removed, kept_in_use: ip ⇒ gw}`.

Tests: Belegung mit fremdem Gateway und mit Gateway ohne `monitor` (Gateway-Adresse zählt), `monitor_disable` zählt nicht; Parser-Fälle aus Review Focus 3; Merge: neu, verschwunden (markiert, benutzt bleibt), zurück (Markierung weg), manuell nie markiert; Add: antwortet nicht → nicht übernommen, mit force übernommen; DNS-Warnung; Remove lässt benutzte aus.

### Task 2: Abruf + Cron

**Files:** Create `vpnclientmanager_cron.php`; Modify `vpnclientmanager_pool.inc`, `vpnclientmanager.inc` (Install/Deinstall/Settings speichern), `vpn_vcm_settings.php`; Test `tests/php/pool_fetch_test.php`

**Interfaces – Produces:**
- `vcm_pool_urls(): array` `{id, url, descr, last_fetch, last_result}`; `vcm_pool_url_save`, `vcm_pool_url_delete` (die IPs der Liste bleiben im Pool und werden als „nicht mehr in der Quelle“ markiert).
- `vcm_http_get(string $url): array` `{ok, body, error}` (curl, Timeout 20 s, max 1 MiB, nur http/https).
- `vcm_pool_fetch(?string $id = null): array` – Bericht pro Liste `{url, ok, added, marked, unmarked, skipped, examples, error}`; ein `write_config` am Ende, nur wenn sich etwas geändert hat.
- `vcm_pool_cron_sync()` – `install_cron_job(cmd, aktiv, Minute 17, Stunde 3, …)` nach Intervall (`daily`: täglich, `weekly`: Sonntag, `monthly`: am 1.), bei `off` oder ohne URLs entfernt.

Tests: Abruf mit Fixture-Text → Bericht; 404/Timeout → Pool unverändert, Fehler im Bericht; Cron-Aufrufe pro Intervall, `off` entfernt; Deinstall entfernt Cron.

### Task 3: Reiter Monitoring-Pool

**Files:** Create `vpn_vcm_pool.php`; Modify `vpnclientmanager_i18n.inc` (Reiter); Test `tests/php/pool_page_test.php`

Tabelle: IP, Beschreibung, Quelle, Belegung (Gateway, Tunnel des Pakets oder „fremd“), Ping (Ergebnis + Zeit), Status-Labels („frei“, „belegt“, „nicht mehr in der Quelle“, „antwortet nicht“). Darunter Belegung durch Gateways, deren Monitor-IP nicht im Pool ist (nur Anzeige). Formulare: IPs hinzufügen (Textfeld, mehrere Zeilen im Listenformat, Ping-Prüfung, Häkchen „auch ohne Antwort übernehmen“), Auswahl: „Ping prüfen“, „Entfernen“; Listen-URLs hinzufügen/entfernen, „Jetzt abrufen“ (einzeln/alle) mit Bericht. Alles POST, Ausgabe escaped, Labels statt Zeilenfarben.

### Task 4: Import teilt Monitor-IPs zu

**Files:** Modify `vpnclientmanager_import.inc`, `vpn_vcm_import.php`; Test `tests/php/import_pool_test.php`

- Neue Zeilen ohne eingegebene Monitor-IP bekommen beim Erzeugen der Vorschau die nächste freie Pool-IP (`vcm_pool_free` mit den schon vergebenen der anderen Zeilen); Updates behalten ihre Monitor-IP.
- Reicht der Pool nicht: Hinweis über der Tabelle mit der Wahl „Import stoppen“ / „restliche Gateways ohne Monitoring anlegen“; „Anlegen“ führt erst weiter, wenn die zweite Wahl getroffen ist (Option `no_monitor_ok` im Stapel).
- Eine Pool-IP, die beim Ausführen inzwischen belegt ist, ergibt den bekannten Fehler „Monitor-IP … wird schon von Gateway … benutzt“ (vorhandene Prüfung).

### Task 5: Monitor-IP nachträglich zuweisen + Schutzprüfung

**Files:** Modify `vpnclientmanager_actions.inc`, `vpnclientmanager_guard.inc`, `vpn_vcm_overview.php`; Test `tests/php/monitor_assign_test.php`

- `vcm_monitor_plan(array $assign)` – tid ⇒ IP (leer = nächste freie): setzt `monitor`, entfernt `monitor_disable` am eigenen Gateway; Wechsel einer vorhandenen IP ist erlaubt (alte IP wird im Pool frei). Gesperrt, wenn IP belegt oder Gateway nicht im Besitz. Reload: `setup_gateways_monitor`, `system_routing_configure`.
- Übersicht: Button „Monitor-IP zuweisen“ bei nicht überwachten Tunneln und als Sammelaktion; Bestätigungsseite mit Auswahl der IP pro Tunnel (Vorbelegung nächste freie).
- `vcm_monitor_usage($ip)`: Firewall-Regeln mit der IP als Source/Destination-Adresse oder über einen Host-Alias, der sie enthält → sperrt Deaktivieren und Löschen des Tunnels (wie `vcm_gateway_usage`).

### Task 6: Version 0.5.0, Doku, Test auf der Box

CHANGELOG, READMEs (Reiter, Cron), CLAUDE.md-Dateitabelle (`pool.inc`, `cron.php`, `vpn_vcm_pool.php`), Roadmap ✓, Prüfliste für die Box: IPs von Hand mit Ping, Liste abrufen (z. B. eigene Datei auf GitHub), `crontab -l | grep vcm`, Import mit Pool, Pool erschöpft, Zuweisen in der Übersicht, dpinger-Status danach, Löschen gesperrt bei Regel auf die Monitor-IP.

## Prüfliste auf der Box (0.5.0)

- [ ] Reiter *Monitoring-Pool*: bestehende Monitor-IPs aller Gateways erscheinen unter „außerhalb des Pools“ bzw. als „belegt“.
- [ ] IPs von Hand hinzufügen: antwortende werden übernommen, stumme nur mit „Auch ohne Antwort übernehmen“; Warnung bei einem DNS-Server des Systems.
- [ ] Liste hinzufügen (eigene Textdatei, z. B. raw-URL auf GitHub), „Jetzt abrufen“: Bericht stimmt; IP aus der Datei entfernen, erneut abrufen → „nicht mehr in der Quelle“.
- [ ] Update-Intervall auf täglich: `crontab -l | grep vpnclientmanager` zeigt `17 3 * * *`; auf „Aus“ → Eintrag weg.
- [ ] Import mit Pool: neue Server bekommen freie Pool-IPs; Pool zu klein → Frage „stoppen / ohne Monitoring anlegen“.
- [ ] Übersicht „Monitor-IP“ für einen unüberwachten Tunnel: Gateway zeigt danach Latenz/Verlust (dpinger), Status „online“.
- [ ] Firewall-Regel mit der Monitor-IP als Ziel anlegen: Deaktivieren/Löschen des Tunnels gesperrt, Grund genannt; Wechsel der Monitor-IP abgelehnt.
- [ ] Paket entfernen: Cron-Eintrag ist weg.
