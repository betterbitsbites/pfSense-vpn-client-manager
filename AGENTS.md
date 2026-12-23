# pfSense VPN Client Manager – Regeln für die Entwicklung

Dieses Repo enthält das pfSense-Paket VPN Client Manager. Die mit dem Nutzer abgestimmte Spezifikation steht in **[docs/KONZEPT.md](docs/KONZEPT.md)**. Lies sie vollständig, bevor du planst oder Code schreibst, weil sie verbindlich ist; weiche nur nach Rückfrage davon ab.

## Rahmen

- Zielplattform: **pfSense CE 2.9.x** (eigene Box läuft mit 2.9.1), weil nur dort getestet wird. WireGuard-Paket muss installiert sein, OpenVPN ist im Basissystem.
- Paketname: `pfSense-pkg-VPNClientManager`, Aufbau wie ein FreeBSD-Port für pfSense-Pakete (Makefile, pkg-plist, `files/usr/local/pkg/*.xml` + `*.inc`, `files/usr/local/www/*.php`, `files/etc/inc/priv/*.priv.inc`), weil pfSense Pakete in dieser Form erwartet.
- Vorbild für Aufbau, Build und Releases: das eigene Paket **betterbitsbites/pfsense-limiter-toolkit** (ShaperClassGen), weil sich beide Pakete dann gleich pflegen lassen. Releases enthalten fertige Pakete pro pfSense-Version.
- Konfiguration nur über die internen PHP-Funktionen und `config.xml` von pfSense (z. B. `config_get_path`/`config_set_path`, `write_config`, Filter-/Routing-Reload), keine Shell-Hacks, weil pfSense Änderungen an `config.xml` vorbei beim nächsten Reload überschreibt.

## Konventionen

- GUI-Texte auf Englisch oder zweisprachig je nach Spracheinstellung der pfSense (gettext), weil das Paket öffentlich ist. Konzept und Notizen dürfen deutsch sein.
- Das Paket allgemein nutzbar halten, nicht auf ein bestimmtes Heimnetz zuschneiden, weil andere es ebenfalls installieren.
- Alle vom Paket angelegten Objekte bekommen eine eindeutige Beschreibung/Kennung, weil sie nur so wiedergefunden, verglichen (Soll/Ist) und entfernt werden können.
- Grundprinzipien aus dem Konzept gelten überall: nichts löschen oder deaktivieren, was noch benutzt wird; Änderungen an Bestehendem nur nach Bestätigung; Automatik erweitert nur, weil ein Fehler hier die Internetverbindung oder den VPN-Schutz kostet.
- Commit-Messages und Releases: **keine Links zu KI-Sitzungen** (z. B. `Claude-Session:`-Zeilen), weil sie auf private Gespräche zeigen und niemandem helfen.
- Vor dem Abschluss einer Arbeit `python3 harness/gate.py` ausführen, weil eine Änderung erst mit bestandenen Prüfungen fertig ist. Es führt die Prüfungen aus `harness/gate.json` aus. Gibt es `harness/FAILED`, anhalten und melden, weil dann drei Versuche in Folge gescheitert sind und ein Mensch nachsehen muss.
- Regeln nur in `AGENTS.md` und Skills nur in `.agents/skills/` ändern, danach `python3 harness/sync.py` ausführen, weil `CLAUDE.md`, `.claude/skills/` und die Stop-Hooks in `.claude/settings.json` und `.codex/hooks.json` erzeugt werden und Änderungen dort verloren gehen.

## Dokumentation

- READMEs (englisch/deutsch) beschreiben nur den aktuellen Stand, kurz: keine Phasen, keine früheren Versionen, keine Issue-Nummern, weil Leser wissen wollen, wie es jetzt funktioniert.
- `CHANGELOG.md` behält nur die letzten Versionen, weil Älteres in der Git-Historie steht.
- Auf GitHub bleibt nur das neueste Release; ältere Releases und Tags werden nach einem neuen Release gelöscht, weil niemand versehentlich ein veraltetes Paket installieren soll.

## Dateien

| Datei | Zweck |
|---|---|
| `files/usr/local/pkg/vpnclientmanager.inc` | Kern: Listen in `installedpackages/vpnclientmanager`, IDs, Namen/Namensvorlagen, Marker `[VCM:tN]`, Einstellungen, Anbieterwerte, Anbieter, Einträge, Install/Deinstall |
| `files/usr/local/pkg/vpnclientmanager_i18n.inc` | `vcm_lang()`, `vcm_t()`, Reiter, deutsches Wörterbuch |
| `files/usr/local/pkg/vpnclientmanager_locations.inc` | Eingebaute Standort-Kürzel, Ländernamen, eigene Kürzeltabelle |
| `files/usr/local/pkg/vpnclientmanager_import.inc` | Import: Normalisieren, Typ-Erkennung, WireGuard-/OpenVPN-Parser, Standort aus Dateinamen, Namen/Dubletten/VLAN-/Gültigkeits-Vorbelegung, Stapel unter `/var/db/vcm_import` (0600, 24 h) |
| `files/usr/local/pkg/vpnclientmanager_build.inc` | Sollzustand: WireGuard-Tunnel/Peer, OpenVPN-Client, CA/Zertifikat (Wiederverwendung), Interface, Gateway, freie Nummern, Namensprüfung, Vorschlag Standard-Gateway |
| `files/usr/local/pkg/vpnclientmanager_nat.inc` | Outbound-NAT: Regeln wie pfSense-Automatik, Sortierschlüssel (auch für „NAT aufräumen“), Einfügen ohne Verhaltensänderung, Modus |
| `files/usr/local/pkg/vpnclientmanager_apply.inc` | `vcm_call()`, Plan eines Imports (Änderungsliste + neue Config-Werte), Besitzprüfung bei Updates |
| `files/usr/local/pkg/vpnclientmanager_status.inc` | Status lesen: Tunnel, Handshake, Gateway (dpinger), VLANs aus eigenen NAT-Regeln, Schlüsselalter |
| `files/usr/local/pkg/vpnclientmanager_guard.inc` | Schutzprüfungen: wo Gateway, Interface und Monitor-IP noch benutzt werden |
| `files/usr/local/pkg/vpnclientmanager_actions.inc` | `vcm_paths_execute()` (ein `write_config`, Reloads), Aktionen (aktivieren, deaktivieren, wechseln, löschen, neu starten), NAT-Abdeckung, NAT aufräumen, Änderungstabelle |
| `files/usr/local/pkg/vpnclientmanager_pool.inc` | Monitoring-Pool: IPs (`monitorpool`; nie Namen aus pfSenses `listtags()` als Schlüssel, siehe `tests/php/listtags_test.php`), Belegung aus allen Gateways, freie IPs, Listen-Parser, Abgleich (nur ergänzen/markieren), Ping, Listen-URLs (`pool_urls`), Abruf, Cron (`vcm_pool_cron_sync`) |
| `files/usr/local/pkg/vpnclientmanager_soll.inc` | Soll/Ist: Abbild pro Teil (Feldlisten, Normalisierung, Geheimnisse als Hash), Vergleich `vcm_soll_diff`, Pflege in `vcm_paths_execute`, Zusammenführen beim Update (`vcm_soll_merge`), Grundlinie bei Install, Anzeige |
| `files/usr/local/pkg/vpnclientmanager_creds.inc` | Neue Zugangsdaten eines Eintrags: `vcm_creds_changed`, `vcm_creds_plan` (OpenVPN-Benutzer/Passwort, gemeinsamer WG-Schlüssel → Plan für `vcm_paths_execute`), Ablage für Geheimnisse zwischen Formular und Bestätigung (`vcm_stash_*`, 0600, 24 h) |
| `files/usr/local/pkg/vpnclientmanager_leak.inc` | Leak-Check v1 (nur lesen): VPN-Netze, WAN-Erkennung, Prüfungen `skip_rules`, `nat_wan`, `policy`, `policy_fallback`, `tag_block`, `ipv6` mit fester `id` (für v2), `vcm_leak_report()` |
| `files/usr/local/pkg/vpnclientmanager_cron.php` | Vom Cron aufgerufen: ruft die Pool-Listen und die Anbieterwerte ab, schreibt ins Systemlog |
| `files/usr/local/pkg/vpnclientmanager_providers.json` | Eingebaute Anbieterwerte (Format siehe Konzept) |
| `files/usr/local/www/vpn_vcm_*.php` | Seiten (Übersicht, Import, Anbieter, Monitoring-Pool, Leak-Check, Einstellungen, NAT aufräumen) |
| `files/usr/local/pkg/vpnclientmanager.xml`, `info.xml`, `priv.inc` | Paket-Metadaten, Menü, Privileg |
| `Makefile`, `pkg-plist` | Port-Form; `tools/plist_check.sh` hält `pkg-plist` und `files/` gleich |
| `install.sh`, `uninstall.sh`, `tools/build_release.sh`, `tools/release_targets.txt`, `.github/workflows/release.yml` | Bau auf der pfSense, Release-Pakete pro pfSense-Version |
| `harness/` | Prüflauf (`gate.py`, Prüfungen in `gate.json`) und Generator für werkzeugspezifische Agenten-Dateien (`sync.py`) |

Version steht in `VCM_VERSION` (vpnclientmanager.inc), `VERSION=` (install.sh), `PORTVERSION` (Makefile); immer alle zusammen ändern, weil sich GUI und Paket sonst widersprechen; dazu CHANGELOG.

## Texte

Quelltexte englisch, jeder sichtbare Text über `vcm_t('…')`, Übersetzung in `vcm_dict_de()`, weil die Oberfläche der Sprache der pfSense folgt. `tools/i18n_check.py` meldet fehlende Übersetzungen.

## Tests

```
python3 harness/gate.py     # tests/run.sh und tools/i18n_check.py in einem Lauf
tests/run.sh                # Lint, pkg-plist, alle tests/php/*_test.php
ONLY=pages tests/run.sh     # nur passende Tests
tests/serve.sh              # Seiten mit Stubs auf http://127.0.0.1:8765/
```

`tests/stubs/guiconfig.inc` bildet pfSense nach (Config, Form-Klassen, `pfSenseHeader`, Reload-Funktionen, die nur ins `vcm_call_log` schreiben; env `FAIL_<fn>` lässt eine scheitern, `WG_RUNNING`, `DEFAULT_GW`); `render_page()` in `tests/php/_boot.php` rendert eine Seite in einem eigenen Prozess mit GET/POST, Datei-Uploads und Config. Testdateien liegen in `tests/php/fixtures/` (erfundene Server, zufällige Schlüssel).
