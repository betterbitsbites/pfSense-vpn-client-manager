# pfSense VPN Client Manager

[English](README.md) · Deutsch

Ein pfSense-Paket (`pfSense-pkg-VPNClientManager`, Version 0.8.7), das
WireGuard- und OpenVPN-Client-Dateien von VPN-Anbietern im Stapel importiert
und die Tunnel verwaltet. Pro Server legt es Tunnel, Interface, Gateway (mit
Monitor-IP) und Outbound-NAT-Regeln an und entfernt sie auch wieder sauber.
Jede Änderung wird vorher zur Bestätigung aufgelistet; was noch benutzt wird,
wird nicht gelöscht. Die Oberfläche liegt unter **VPN > VPN Client Manager**
(Englisch oder Deutsch, je nach Sprache der pfSense).

## Installation

Braucht pfSense CE 2.9.x, für WireGuard-Tunnel das WireGuard-Paket. Auf der
pfSense als root:

    pkg-static delete -y pfSense-pkg-VPNClientManager
    fetch -o /tmp/vcm.pkg https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg
    pkg-static add /tmp/vcm.pkg

`<version>` durch `2.9.0`, `2.9.1` oder `2.9.2` ersetzen. Die erste Zeile
braucht es nur beim Update. Das Paket wird zuerst mit `fetch` geladen: Auf
pfSense 2.9.2 kann `pkg-static add` das Zertifikat des GitHub-Downloadservers
nicht prüfen. Andere Versionen: Repository auf die pfSense kopieren und
`sh install.sh` ausführen.

Beim Entfernen des Pakets bleiben Einstellungen und alle angelegten Tunnel,
Interfaces, Gateways und NAT-Regeln erhalten.

## Funktionen

**Anbieter** – Anbieter mit Kürzel (z. B. `PRIV`) und darunter Einträge (einer
pro Konto) mit OpenVPN-Zugangsdaten und Schlüssel-Gültigkeit. Eingebaute Werte
für 17 bekannte Anbieter. Geänderte Zugangsdaten oder ein neuer gemeinsamer
WireGuard-Schlüssel werden nach Bestätigung in alle Tunnel des Eintrags
geschrieben.

**Import** – mehrere `.conf`/`.ovpn`-Dateien auf einmal hochladen. Die
Vorschau zeigt Typ, Standort (aus dem Dateinamen), Gateway- und
Interface-Namen, Dubletten, VLANs für die NAT-Regeln und Monitor-IP; alles ist
änderbar. Nach der Bestätigung legt das Paket pro Server an:
- den WireGuard-Tunnel mit Peer oder den OpenVPN-Client (vorhandene CA wird
  wiederverwendet),
- Interface und Gateway,
- pro gewähltem VLAN zwei Outbound-NAT-Regeln (Outbound-NAT wird bei Bedarf
  auf Hybrid gestellt).

Ein erneuter Import derselben Dateien aktualisiert die Tunnel. Importierte
Dateien werden streng geprüft; von OpenVPN werden nur bekannte sichere
Optionen übernommen.

**Übersicht** – alle Tunnel mit Tunnel- und Gateway-Status, Latenz, Verlust,
Monitor-IP, VLANs und Schlüsselalter. Neu starten, aktivieren, deaktivieren,
löschen, Monitor-IP oder VLANs ändern, einzeln oder für mehrere. Die Seite
nennt jede Stelle, die einen Tunnel noch nutzt (Regeln, Gateway-Gruppen,
Routen, NAT-Regeln …), und sperrt die Aktion; übrig gebliebene fremde
Gateways und NAT-Regeln auf einem Tunnel-Interface lassen sich dort
entfernen. Außerhalb des Pakets geänderte Tunnel werden als *manuell geändert*
markiert. Interfaces ohne NAT-Regeln zu den Tunneln erscheinen mit *Zu Tunneln
hinzufügen*.

**Monitoring-Pool** – Monitor-IPs für die Gateways, von Hand (per Ping
geprüft) oder aus Online-Listen (eine IPv4 pro Zeile; fertige Listen in
[lists/monitor-ips](lists/monitor-ips/)). Benutzte IPs werden nie entfernt.

**Leak-Check** – pro Netz, das durch einen VPN-Tunnel geht, eine Ampel: Kann
sein Verkehr bei ausgefallenem Tunnel über WAN hinaus? Prüft „Skip rules when
gateway is down“, WAN-NAT, Kill-Switch-Regeln und IPv6. Liest nur.

**NAT aufräumen** (Knopf in der Übersicht) – sortiert alle Outbound-NAT-Regeln,
ohne zu ändern, was sie erfassen; vorher Vorschau und Bestätigung.

**Einstellungen** – Namensvorlagen (z. B. `GWV4_{T}VPN_{LOC}_{SHORT}` →
`GWV4_WVPN_FRA_PRIV`), eigene Standort-Kürzel, Listen-URLs und
Abrufintervall.

## Grenzen

- Nur IPv4; IPv6-Anteile importierter Dateien werden weggelassen.
- OpenVPN mit Scramble (XOR) und TAP-Geräte werden nicht unterstützt.
- Das Recht für das Paket erlaubt Änderungen an Interfaces, Gateways, NAT und
  Zertifikaten; nur Administratoren geben.

## Entwicklung

    tests/run.sh          # Lint, pkg-plist-Prüfung, Tests
    tools/i18n_check.py   # fehlende deutsche Übersetzungen
    tests/serve.sh        # Seiten mit Stubs auf http://127.0.0.1:8765/vpn_vcm_overview.php

Spezifikation: [docs/KONZEPT.md](docs/KONZEPT.md).

## Lizenz

Apache License 2.0
