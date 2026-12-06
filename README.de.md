# pfSense VPN Client Manager

Ein pfSense-Paket mit GUI, das VPN-Client-Verbindungen (WireGuard und OpenVPN)
zu externen VPN-Anbietern per Datei-Import anlegt und komplett verwaltet:
Tunnel, Interface, Gateway (mit Monitor-IP) und Outbound-NAT, inklusive
sauberem Entfernen. English: [README.md](README.md). Konzept:
[docs/KONZEPT.md](docs/KONZEPT.md).

> **Stand: Version 0.8.0 (alle 8 Phasen).** Das Paket importiert
> Anbieter-Dateien, legt die Tunnel nach einer Bestätigung an, verwaltet sie
> in einer Übersicht, vergibt Monitor-IPs aus einem Pool, erkennt Änderungen
> von Hand, pflegt Zugangsdaten und Schlüssel und prüft auf Lecks
> ([Roadmap](docs/superpowers/plans/2026-12-02-roadmap.md)).

## Was 0.8.0 enthält

- **Leak-Check** (Reiter *Leak-Check*): für jedes Netz, das über einen
  VPN-Tunnel geht, eine Ampel mit Begründung, ob sein Verkehr bei
  ausgefallenem Tunnel über WAN hinausgehen kann: „Skip rules when gateway is
  down“ gesetzt, kein Outbound-NAT auf WAN für das Netz (Modus
  automatisch/hybrid, manuelle Regeln, „Do not NAT“), seine VPN-Regeln setzen
  ein Tag, das eine Floating-Regel auf jedem WAN ausgehend sperrt, und ein
  Hinweis, wenn das Netz IPv6 hat (nur IPv4 geht über die Tunnel). Er liest
  nur die Konfiguration und ändert nichts; jeder Befund nennt, wo man ihn
  behebt.
- **Neue Zugangsdaten** (Reiter *Anbieter*, Eintrag bearbeiten): Ein
  geänderter OpenVPN-Benutzername oder -Passwort oder ein neuer gemeinsamer
  WireGuard-Schlüssel (angeboten, wenn alle WireGuard-Dateien des Eintrags
  denselben Schlüssel hatten, z. B. Mullvad) wird nach einer Bestätigung mit
  Liste in alle Tunnel des Eintrags geschrieben; die Tunnel starten neu.
  Tunnel mit eigenem Schlüssel bleiben unverändert (Erneuerung über den
  Import neuer Dateien). Geheimnisse erscheinen nie auf einer Seite.
- **Schlüssel-Warnung** pro Eintrag (standardmäßig aus): nach einer Anzahl
  Tage seit Import oder Änderung des Schlüssels oder ab 14 Tage vor einem
  Ablaufdatum; als Label in der Übersicht.
- **Anbieterwerte per URL** (Reiter *Einstellungen*): Eine Liste im Format
  der eingebauten wird sofort oder per Cron nach dem Update-Intervall
  abgerufen und überlagert die eingebauten Werte pro Anbieter; eine ungültige
  Liste ändert nichts.

- **Manuelle Änderungen:** Das Paket merkt sich den Sollzustand jedes
  Objekts, das es angelegt hat (WireGuard-Tunnel und -Peer bzw.
  OpenVPN-Client, Interface, Gateway, eigene Outbound-NAT-Regeln), und
  vergleicht ihn mit der pfSense. Ein Tunnel, dessen Objekte außerhalb des
  Pakets geändert wurden, wird in der Übersicht als „manuell geändert“
  markiert, mit Teil und Feldern (z. B. „Gateway: monitor, latencyhigh“).
  Eigene Änderungen des Pakets (Aktivieren, Monitor-IP, NAT) verdecken nie
  eine manuelle Änderung in einem anderen Feld. Geheimnisse werden nur als
  Hash verglichen und nie angezeigt.
- **Update mit manuellen Änderungen:** Ein erneuter Import zeigt, was von
  Hand geändert wurde, und fragt pro Teil: manuelle Version behalten (nur die
  geänderten Felder bleiben, der Rest wird aus der Datei aktualisiert) oder
  wieder nach Schema anlegen. Vorausgewählt ist „behalten“.

- **Monitoring-Pool** (Reiter *Monitoring-Pool*): Monitor-IPs für die
  Gateways. Jede IP zeigt, welches Gateway sie benutzt, ermittelt aus *allen*
  Gateways (auch solchen, die nicht vom Paket stammen); Monitor-IPs von
  Gateways außerhalb des Pools werden aufgelistet und nie vergeben. IPs kommen
  von Hand hinzu (vorher per Ping geprüft, Warnung bei DNS-Servern und
  eigenen Adressen) oder aus Online-Textlisten (eine IPv4 pro Zeile,
  `#`-Kommentare), sofort abgerufen oder per Cron nach dem Update-Intervall
  aus den Einstellungen (03:17 täglich, sonntags oder am 1.). Listen ergänzen
  und markieren nur: Nicht mehr gelistete IPs werden als „nicht mehr in der
  Quelle“ markiert, IPs, die ein Gateway benutzt, werden nie entfernt.
  Fertige Listen nach Region (z. B. Deutschland, weltweit):
  [lists/monitor-ips](lists/monitor-ips/).
- **Import** vergibt freie Pool-IPs an neue Server; reicht der Pool nicht,
  fragt die Vorschau: stoppen oder den Rest ohne Monitoring anlegen.
- **Übersicht:** „Monitor-IP“ weist einem oder mehreren Tunneln eine
  Monitor-IP zu oder wechselt sie (leer = nächste freie Pool-IP). Ein Tunnel,
  dessen Monitor-IP in einer Firewall-Regel oder Portweiterleitung steckt
  (direkt oder über einen Alias), kann nicht deaktiviert oder gelöscht und
  seine Monitor-IP nicht gewechselt werden. Firewall-Regeln mit eigenem
  Gateway (Policy-Routing) zählen nicht: Sie nutzen die Route, die pfSense
  für die Monitor-IP anlegt, nicht.

- **Übersicht** (Reiter *Übersicht*): alle verwalteten Tunnel nach Eintrag,
  Typ und Standort gruppiert, mit Tunnelstatus (WireGuard: letzter
  Handshake), Gateway-Status, Latenz und Verlust, Monitor-IP bzw. „nicht
  überwacht“, VLANs und Schlüsselalter. Neu starten, Aktivieren,
  Deaktivieren und Löschen pro Tunnel oder für die angekreuzten; jede
  Änderung wird vorher zur Bestätigung aufgelistet. Steckt das Gateway noch
  in einer Policy-Regel, Gateway-Gruppe, statischen Route, als DNS-Gateway
  oder Standard-Gateway, sind Deaktivieren und Löschen gesperrt; Löschen
  außerdem, solange das Interface Firewall-Regeln, Port-Forwards, eigene
  NAT-Regeln, Gruppen, Shaper-Queues oder Bridges hat. Die Seite nennt jede
  Stelle. Outbound-NAT-Regeln auf dem Tunnel-Interface, die nicht zum Tunnel
  gehören (von Hand angelegt oder von einem früher gelöschten Interface
  übrig, dessen Nummer pfSense wiederverwendet hat), lassen sich dort mit
  „Diese NAT-Regeln entfernen“ entfernen (nach Bestätigung).
- **Wechseln:** Beim Aktivieren eines WireGuard-Tunnels, dessen Adresse ein
  anderer aktiver Tunnel nutzt, bietet die Seite an, die beiden zu wechseln.
- **Nicht abgedeckte Interfaces:** Ein Hinweis nennt Interfaces (z. B. ein
  neues VLAN) ohne Outbound-NAT-Regeln zu den Tunneln, mit „Zu Tunneln
  hinzufügen“ (Vorschau, Bestätigung) und „Bewusst ausnehmen“ (rückgängig in
  den Einstellungen).
- **NAT aufräumen:** sortiert alle Outbound-NAT-Regeln (nach Source, ISAKMP
  zuerst, WAN zuerst), ohne zu ändern, was sie treffen, und stellt Sources,
  die genau einem Interface-Subnetz entsprechen, auf „<Interface> subnets“
  um. Vorschau vorher/nachher, Auswahl pro Regel für größere Netze, Änderung
  erst nach Bestätigung.

- **Import** (Reiter *Import*): mehrere WireGuard- und OpenVPN-Dateien eines
  Eintrags auf einmal hochladen; die Vorschau zeigt Typ, Standort (aus dem
  Dateinamen), Gateway- und Interface-Namen nach Vorlage, Dubletten, VLANs für
  die NAT-Regeln, Monitor-IP, Schlüssel-Gültigkeit und Hinweise. Alles ist
  editierbar.
- **Anlegen:** Nach einer Bestätigungsseite mit allen Änderungen legt das
  Paket pro Server den WireGuard-Tunnel mit Peer bzw. den OpenVPN-Client an
  (vorhandene CA wird wiederverwendet), weist das Interface zu und aktiviert
  es, legt das Gateway an und pro gewähltem VLAN zwei Outbound-NAT-Regeln
  (ISAKMP und allgemein, Source „<Interface> subnets“) an der richtigen
  Stelle. Outbound-NAT wird bei Bedarf von automatisch auf hybrid umgestellt.
  Ein erneuter Import derselben Dateien aktualisiert die Tunnel statt sie zu
  verdoppeln.
- WireGuard-Server mit derselben Tunnel-Adresse (ein Schlüssel pro Account,
  z. B. Mullvad) werden alle angelegt, aber nur einer ist aktiv.

- **Anbieter** mit Kürzel (z. B. `PRIV` für Privado) und optionalem
  Dateinamen-Muster für den Standort; **Einträge** darunter (z. B.
  `Privado_Home`, einer pro Account) mit OpenVPN-Zugangsdaten,
  Schlüssel-Gültigkeit und optionaler Ablaufwarnung. Nichts lässt sich
  löschen, solange es noch benutzt wird.
- **Eingebaute Anbieterwerte** für 17 bekannte Anbieter (Kürzel,
  Endpoint-Domains, Schlüssel-Laufzeit, Hinweise). Jeder Wert nennt, ob er aus
  offizieller Doku oder aus Community-Berichten stammt.
- **Einstellungen:** Namensvorlagen für Gateways (`GWV4_{T}VPN_{LOC}_{SHORT}`,
  z. B. `GWV4_WVPN_FRA_PRIV`) und Interfaces (`I_{T}VPN_{LOC}_{SHORT}`, z. B.
  `I_WVPN_FRA_PRIV`), Methode für die Tunnel-Beschreibung, eigene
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
Die Adresse zeigt immer auf das neueste Release, dieselbe Zeile aktualisiert
also auch; vorher die alte Version entfernen (Einstellungen und Tunnel
bleiben):

    pkg-static delete -y pfSense-pkg-VPNClientManager
    pkg-static add https://github.com/betterbitsbites/pfSense-vpn-client-manager/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg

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
