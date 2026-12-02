# pfSense VPN Client Manager

Ein pfSense-Paket mit GUI, das VPN-Client-Verbindungen (WireGuard und OpenVPN)
zu externen VPN-Anbietern per Datei-Import anlegt und komplett verwaltet:
Tunnel, Interface, Gateway (mit Monitor-IP) und Outbound-NAT, inklusive
sauberem Entfernen. English: [README.md](README.md). Konzept:
[docs/KONZEPT.md](docs/KONZEPT.md).

> **Stand: Version 0.2.0 (Phase 2 von 8).** Das Paket lässt sich installieren,
> erscheint unter *VPN > VPN Client Manager* und verwaltet Anbieter, Einträge
> (Accounts) und Einstellungen und importiert Anbieter-Dateien bis zu einer
> editierbaren Vorschau. Das Anlegen der Tunnel folgt in der nächsten Phase ([Roadmap](docs/superpowers/plans/2026-12-02-roadmap.md)).

## Was 0.2.0 enthält

- **Import** (Reiter *Import*): mehrere WireGuard- und OpenVPN-Dateien eines
  Eintrags auf einmal hochladen; die Vorschau zeigt Typ, Standort (aus dem
  Dateinamen), Gateway- und Interface-Namen nach Vorlage, Dubletten, VLANs für
  die NAT-Regeln, Schlüssel-Gültigkeit und Hinweise. Alles ist editierbar.
  Angelegt wird noch nichts.

- **Anbieter** mit Kürzel (z. B. `PRIV` für Privado) und optionalem
  Dateinamen-Muster für den Standort; **Einträge** darunter (z. B.
  `Privado_Home`, einer pro Account) mit OpenVPN-Zugangsdaten,
  Schlüssel-Gültigkeit und optionaler Ablaufwarnung. Nichts lässt sich
  löschen, solange es noch benutzt wird.
- **Eingebaute Anbieterwerte** für 17 bekannte Anbieter (Kürzel,
  Endpoint-Domains, Schlüssel-Laufzeit, Hinweise). Jeder Wert nennt, ob er aus
  offizieller Doku oder aus Community-Berichten stammt.
- **Einstellungen:** Namensvorlagen für Gateways (`GW_{T}VPN{LOC}_{SHORT}`,
  z. B. `GW_WVPNFRA_PRIV`) und Interfaces (`I_{T}VPN{LOC}_{SHORT}`, z. B.
  `I_WVPNFRA_PRIV`), Methode für die Tunnel-Beschreibung, eigene
  Standort-Kürzel zusätzlich zur eingebauten IATA-Tabelle (z. B.
  `FRA=Frankfurt`), URL und Intervall für Listen-Updates.
- GUI auf Englisch und Deutsch (folgt der Spracheinstellung der pfSense).

## Installation

Voraussetzung: pfSense CE 2.9.x. Für WireGuard-Tunnel muss das
WireGuard-Paket installiert sein; OpenVPN ist im Basissystem.

### Fertiges Paket (pfSense CE 2.9.0, 2.9.1)

Auf der pfSense als root:

    pkg-static add https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg

`<version>` durch die eigene pfSense-Version ersetzen (`2.9.0` oder `2.9.1`).
Zum Aktualisieren vorher die alte Version entfernen (Einstellungen bleiben):

    pkg-static delete -y pfSense-pkg-VPNClientManager

### Auf der pfSense bauen

Repository auf die pfSense kopieren und als root ausführen (in der tcsh
vorher `sh` starten):

    sh install.sh

Die GUI liegt unter **VPN > VPN Client Manager**.

### Entfernen

    sh uninstall.sh

Beim Entfernen bleiben die Einstellungen und alle vom Paket angelegten Tunnel,
Interfaces, Gateways und NAT-Regeln erhalten; sie könnten noch benutzt werden.

## Entwicklung

    tests/run.sh          # Lint, pkg-plist-Prüfung, Tests
    tools/i18n_check.py   # fehlende deutsche Übersetzungen
    tests/serve.sh        # Seiten mit Stubs auf http://127.0.0.1:8765/vpn_vcm_overview.php

## Lizenz

Apache License 2.0
