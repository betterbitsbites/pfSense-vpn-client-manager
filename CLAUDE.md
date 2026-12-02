# CLAUDE.md – pfSense VPN Client Manager

Dieses Repo enthält ein pfSense-Paket, das noch gebaut werden muss. Die vollständige, mit dem Nutzer abgestimmte Spezifikation steht in **[docs/KONZEPT.md](docs/KONZEPT.md)**. Lies sie vollständig, bevor du planst oder Code schreibst. Das Konzept ist verbindlich; weiche nur nach Rückfrage davon ab.

## Rahmen

- Zielplattform: **pfSense CE 2.9.x** (eigene Box läuft mit 2.9.1). WireGuard-Paket muss installiert sein, OpenVPN ist im Basissystem.
- Paketname: `pfSense-pkg-VPNClientManager`, Aufbau wie ein FreeBSD-Port für pfSense-Pakete (Makefile, pkg-plist, `files/usr/local/pkg/*.xml` + `*.inc`, `files/usr/local/www/*.php`, `files/etc/inc/priv/*.priv.inc`).
- Vorbild für Aufbau, Build und Releases: das eigene Paket **betterbitsbites/pfsense-limiter-toolkit** (ShaperClassGen). Releases enthalten fertige Pakete pro pfSense-Version.
- Konfiguration nur über die internen PHP-Funktionen und `config.xml` von pfSense (z. B. `config_get_path`/`config_set_path`, `write_config`, Filter-/Routing-Reload), keine Shell-Hacks.

## Konventionen

- GUI-Texte auf Englisch oder zweisprachig je nach Spracheinstellung der pfSense (gettext). Konzept und Notizen dürfen deutsch sein.
- Das Paket soll allgemein nutzbar sein, nicht auf ein bestimmtes Heimnetz zugeschnitten.
- Alle vom Paket angelegten Objekte bekommen eine eindeutige Beschreibung/Kennung, damit sie wiedergefunden, verglichen (Soll/Ist) und entfernt werden können.
- Grundprinzipien aus dem Konzept gelten überall: nichts löschen oder deaktivieren, was noch benutzt wird; Änderungen an Bestehendem nur nach Bestätigung; Automatik erweitert nur.
- Commit-Messages und Releases: **keine Claude-Session-Links** (keine `Claude-Session:`-Zeilen).

## Vorgehen beim Bau

1. Konzept lesen, offene Fragen (Abschnitt „Technische Hinweise & offene Punkte“) mit dem Nutzer klären.
2. Implementierungsplan in Phasen schreiben, z. B.: Datenmodell + Paketgerüst → Import (Typ-/Standort-Erkennung, Vorschau) → Anlegen von Tunnel/Interface/Gateway/NAT → Übersicht + Aktionen + Schutzprüfungen → Monitoring-Pool → Soll/Ist-Erkennung → Zugangsdaten/Schlüssel → Leak-Check.
3. Jede Phase so bauen, dass sie auf einer echten pfSense testbar ist.
