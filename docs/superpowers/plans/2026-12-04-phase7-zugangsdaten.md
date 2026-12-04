# Phase 7 – Zugangsdaten und Schlüssel (0.7.0) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** OpenVPN-Zugangsdaten und gemeinsamen WireGuard-Schlüssel eines Eintrags ändern und nach Bestätigung in alle betroffenen Tunnel schreiben, Schlüssel-Warnungen anzeigen, Anbieterwerte per URL und Cron aktualisieren.

**Architecture:** Neue Datei `vpnclientmanager_creds.inc` baut aus Eintrag und neuen Werten einen Plan im bekannten Format von `vcm_paths_execute()` (Pfade, Reloads, Änderungsliste); Soll/Ist übernimmt die geschriebenen Felder automatisch über den Vorher-Schnappschuss. Neue Geheimnisse wandern zwischen Formular und Bestätigung nur über eine Ablage-Datei (0600, 24 h) unter `/var/db/vcm_import`, nie über die Seite. Anbieterwerte-Download landet base64-kodiert in der Paket-Config und überlagert die eingebaute Liste pro `id`.

**Tech Stack:** PHP 8 auf pfSense CE 2.9.x, Test-Stubs unter `tests/stubs`.

**Spec:** docs/KONZEPT.md, Abschnitt „Pflege von Zugangsdaten und Schlüsseln“ und Roadmap Phase 7.

## Global Constraints

- Geheimnisse (Passwort, privater Schlüssel) nie im HTML einer Seite, nie im Klartext im Sollzustand.
- Änderungen an Bestehendem nur nach Bestätigung; WireGuard-Tunnel mit eigenem (nicht gemeinsamem) Schlüssel bleiben unverändert.
- Warnung pro Eintrag, standardmäßig aus.
- Jeder sichtbare Text über `vcm_t()`, deutsch in `vcm_dict_de()`; `tools/i18n_check.py` 0 Probleme.
- Keine Bootstrap-Zeilenklassen in Tabellen (dunkles Theme), Labels stattdessen.
- Version 0.7.0 an drei Stellen + CHANGELOG.

## Review Focus

1. Passwort mit `&`, `<`, `"` oder Leerzeichen: kommt unverändert in `auth_pass` an und erscheint nirgends im HTML.
2. Eintrag mit gemischten WireGuard-Tunneln (gemeinsamer und eigener Schlüssel): nur die mit dem gemeinsamen Schlüssel ändern sich.
3. Bestätigung zweimal abgeschickt oder Ablage abgelaufen: nichts wird geschrieben, verständliche Meldung.
4. Heruntergeladene Anbieterliste ungültig oder Fehlerseite: eingebaute/letzte Liste bleibt, Fehler wird angezeigt.
5. Ein Eintrag ohne betroffene Tunnel: Speichern wie bisher ohne Bestätigungsseite.

---

### Task 1: Plan für neue Zugangsdaten (`vpnclientmanager_creds.inc`)

**Files:** Create `files/usr/local/pkg/vpnclientmanager_creds.inc` (pkg-plist, Makefile, `_boot.php`, require in `vpnclientmanager.inc`); Test `tests/php/creds_test.php`.

**Interfaces – Produces:**
- `vcm_creds_changed($old_entry, $in): array` – Liste der geänderten Arten aus `ovpn` (Benutzer oder nicht-leeres, anderes Passwort) und `wg` (nicht-leerer, anderer Schlüssel).
- `vcm_creds_plan($eid, $in): array` – `$in` mit `ovpn_user`, `ovpn_pass` (''=behalten), `wg_privkey` (''=behalten). Ergebnis: `errors`, `changes`, `paths`, `reload` (`ovpn` Client-Arrays, `wg` Namen), `tunnels` (WG-Tunnel mit `key_date` = heute), `entry` (neue Eintragszeile), `affected` (Anzahl geänderter Objekte).
- `vcm_stash_save($data): string` (Token 16 hex), `vcm_stash_load($token): ?array`, `vcm_stash_delete($token)`; Dateien `creds_<token>.json`.

- [ ] Test: zwei Tunnel (`vcm_test_two_tunnels`), Passwort ändern → `paths['openvpn/openvpn-client']` hat neues `auth_pass`, `reload['ovpn']` enthält den Client, Änderungsliste nennt den Client; Benutzer gleich + leeres Passwort → `affected === 0`.
- [ ] Test: gemeinsamer Schlüssel: Eintrag `wg_privkey` = Schlüssel des Tunnels → neuer Schlüssel landet in `privatekey`, `publickey` neu, `key_date` heute; zweiter WG-Tunnel mit eigenem Schlüssel bleibt, steht als „eigener Schlüssel“ in der Liste; ungültiger Schlüssel → Fehler.
- [ ] Test: `vcm_paths_execute` des Plans → Config geschrieben, Soll übernimmt das neue Passwort (keine „manuell geändert“-Markierung), Reload-Log hat `openvpn_resync`.
- [ ] Test: Ablage 0600, falsches Token → null, nach `delete` weg.
- [ ] Implementieren, Suite grün, Commit.

### Task 2: Eintragsformular mit Bestätigung

**Files:** Modify `files/usr/local/www/vpn_vcm_providers.php`; Test `tests/php/creds_page_test.php`.

- Feld „Neuer gemeinsamer WireGuard-Schlüssel“ (password, nur wenn der Eintrag einen gemeinsamen Schlüssel hat; Hilfe zeigt den öffentlichen Schlüssel des aktuellen).
- `save_entry` mit Änderung und `affected > 0` → Ablage, Bestätigungsseite `?act=creds&token=…` mit Änderungstabelle, „Ausführen“/„Zurück“. Ausführen: Ablage laden (fehlt → Fehlermeldung), Plan neu bauen, `vcm_paths_execute`, übrige Eintragsfelder mit speichern, Ablage löschen. Sonst wie bisher speichern.
- [ ] Test: Seite mit neuem Passwort `p&<"x` → Bestätigung zeigt Client, HTML enthält das Passwort nicht; Ausführen → Config hat Passwort; zweites Ausführen → Fehlermeldung, kein write.
- [ ] Test: ohne Tunnel → direkt gespeichert.
- [ ] Implementieren, Suite grün, Commit.

### Task 3: Schlüssel-Warnung

**Files:** Modify `vpnclientmanager_status.inc` (`vcm_key_warning($t): ?array(level, text)`), `vpn_vcm_overview.php`; Test `tests/php/key_warning_test.php`.

- `days`: Alter ≥ `warn_days` → warning „renew key“. `date`: abgelaufen → danger „expired on %s“; ≤ 14 Tage → warning „expires on %s“. `off` → null.
- [ ] Tests für alle Fälle mit gesetztem `key_date`; Übersicht zeigt Label.
- [ ] Implementieren, Suite grün, Commit.

### Task 4: Anbieterwerte per URL + Cron

**Files:** Modify `vpnclientmanager.inc` (`vcm_provider_values_fetch(): array(ok, count, error)`, Überlagerung in `vcm_provider_values()`), `vpnclientmanager_pool.inc` (Cron an, wenn Pool-Listen oder Anbieter-URL), `vpnclientmanager_cron.php`, `vpn_vcm_settings.php` (Knopf „Jetzt abrufen“, Stand); Test `tests/php/provider_fetch_test.php`.

- [ ] Test: gültige Liste mit geänderter Laufzeit für `privado` und neuem Anbieter → beides sichtbar; ungültige/Fehlerseite → Fehler, vorheriger Stand bleibt; Cron an bei nur Anbieter-URL.
- [ ] Implementieren, Suite grün, Commit.

### Task 5: Doku und Version 0.7.0

CHANGELOG, READMEs, CLAUDE.md-Tabelle (neue Datei), Roadmap ✓, Version an drei Stellen.

## Prüfliste auf der Box

- [ ] Eintrag mit OpenVPN-Tunneln: Passwort ändern → Bestätigung listet die Clients → Ausführen → Tunnel verbinden neu (Status/Log), keine Markierung „manuell geändert“.
- [ ] Falsches Passwort eintragen → Tunnel gehen auf „down“; richtiges zurück → wieder „up“.
- [ ] Eintrag mit gemeinsamem WireGuard-Schlüssel (z. B. Mullvad): neuen Schlüssel eintragen → alle WG-Tunnel des Eintrags bekommen ihn, Schlüsselalter 0 Tage.
- [ ] Warnung „nach 1 Tag“ einstellen → am nächsten Tag Label in der Übersicht.
- [ ] Anbieter-URL setzen, „Jetzt abrufen“ → Stand zeigt Anzahl; Cron-Eintrag unter Services > Cron vorhanden.
