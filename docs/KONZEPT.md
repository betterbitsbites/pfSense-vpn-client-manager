# pfSense VPN-Client-Manager – Konzept

Stand: 2026-12-02

## Ziel & Abgrenzung

Ein eigenes pfSense-Paket mit GUI legt beliebig viele VPN-Client-Verbindungen (WireGuard und OpenVPN) per Datei-Import an und verwaltet sie komplett. Heute braucht jeder Server fünf Handgriffe: Tunnel, Interface, Gateway, Policy-Regeln, NAT. Das Paket übernimmt alles davon außer den Policy-Regeln.

**Das Paket legt an und verwaltet:** Tunnel, Interface, Gateway (inkl. Monitor-IP), Outbound-NAT-Regeln.

**Das Paket legt nicht an:** Policy-Regeln und Gateway-Gruppen. Beides bleibt beim User; das Paket prüft aber, ob sie seine Gateways benutzen.

Ein Vorbild gibt es nicht: Das Netgate-Paket „OpenVPN Client Import“ (nur pfSense Plus) importiert jeweils eine einzelne .ovpn-Datei als Client-Instanz, ohne Interface, Gateway, NAT oder Verwaltung. Übernommen wird von dort: unbekannte Direktiven landen in den Custom Options, CA und Zertifikate werden nicht doppelt angelegt.

## Grundprinzipien

Diese Regeln gelten im ganzen Tool:

- **Nichts löschen oder deaktivieren, was noch benutzt wird.** Steckt ein Gateway oder eine Monitor-IP noch in einer Policy-Regel oder Gateway-Gruppe des Users, blockiert das Tool und zeigt, wo es benutzt wird.
- **Der User bestätigt.** Jede Änderung an bestehenden Tunneln (Update, Passwort, Schlüssel, manuelle Änderungen) wird vorher angezeigt und erst nach Bestätigung ausgeführt.
- **Fragen statt raten.** Wo es mehrere sinnvolle Wege gibt, bietet das Tool alle Optionen an.
- **Letzte Wahl vorauswählen.** Eingaben wie VLANs oder Gültigkeit sind beim nächsten Import mit der letzten Wahl des Users vorbelegt.
- **Automatik erweitert nur.** Automatische Abläufe (z. B. Listen-Updates) fügen hinzu und markieren, sie entfernen nie etwas.

## Aufbau der GUI

Das Paket erscheint unter VPN mit diesen Reitern:

| Reiter | Inhalt |
| --- | --- |
| Übersicht | Alle verwalteten Tunnel, gruppiert nach Anbieter → Typ → Standort, mit Status und Aktionen; Button „NAT aufräumen“ |
| Import | Datei-Upload, Vorschau, Bestätigung |
| Anbieter | Anbieter mit Namensmuster und Einträgen (Zugangsdaten, Schlüssel, Gültigkeit) |
| Monitoring Pool | Monitor-IPs, Belegung durch Gateways, Listen-URLs |
| Leak-Check | Prüfbericht pro VLAN |
| Einstellungen | Namensmethode, Standort-Kürzeltabelle, URL für bekannte Anbieterwerte, Update-Intervall |

## Anbieter & Einträge

Das Tool kennt zwei Ebenen: den Anbieter (z. B. „Privado“) und darunter beliebig viele Einträge („Privado_Home“, „Privado_2“). Den Teil hinter dem Unterstrich wählt der User frei; typischer Fall sind mehrere Accounts beim selben Anbieter.

| Ebene | Hält |
| --- | --- |
| Anbieter | Kürzel für Interface-Namen (z. B. `PRIV`), Namensmuster für die Standort-Erkennung (optional), bekannte Schlüssel-Gültigkeit und Hinweise |
| Eintrag | OpenVPN-Zugangsdaten, gemeinsamer WireGuard-Schlüssel (falls vorhanden), Gültigkeit bzw. Ablaufdatum, Warnzeit, zuletzt gewählte VLANs |

In der Übersicht ist jeder Eintrag eine eigene Gruppe.

## Namensschema

Gateway- und Interface-Namen folgen einem festen Schema. Es ist in den Einstellungen als Vorlage hinterlegt und vorbelegt mit:

| Objekt | Vorlage | Beispiel |
| --- | --- | --- |
| Gateway | `GWV4_{T}VPN_{LOC}_{SHORT}` | `GWV4_WVPN_FRA_PRIV`, `GWV4_OVPN_AMS_PRIV` |
| Interface | `I_{T}VPN_{LOC}_{SHORT}` | `I_WVPN_FRA_PRIV` |

- `GWV4_`: In pfSense gehört jedes Gateway zu genau einer Adressfamilie. Steht die Familie im Namen, passt später ein IPv6-Gateway desselben Tunnels (`GWV6_…`) daneben, ohne dass etwas umbenannt werden muss.
- `{T}`: `W` für WireGuard, `O` für OpenVPN.
- `{LOC}`: Standort-Kürzel aus der Erkennung (z. B. `FRA`); ist nur das Land bekannt, der Ländercode (z. B. `DE`).
- `{SHORT}`: Kürzel des Anbieters (z. B. `PRIV` für Privado). Es wird beim Anbieter gespeichert und aus den bekannten Anbieterwerten vorbelegt.
- Ist ein Name schon vergeben (z. B. zwei Server desselben Anbieters in Frankfurt → `GWV4_WVPNFRA_PRIV`), hängt das Tool eine Nummer an (`GWV4_WVPNFRA_PRIV2`). Der Name bleibt in der Vorschau editierbar.
- Konvention außerhalb des Pakets: WAN-Gateways heißen `GW_WAN<Art>` (z. B. `GW_WANDVB`, `GW_WAN5G`), Interfaces allgemein `I_<Name>`. Das Paket legt keine WAN-Gateways an.

## Import-Ablauf

Der Import läuft immer über eine Vorschau; angelegt wird erst nach Bestätigung.

1. **Anbieter wählen** – vorhandenen Eintrag wählen oder neuen anlegen; gilt für den ganzen Stapel.
2. **Dateien hochladen** – mehrere WireGuard- und OpenVPN-Dateien gemischt.
3. **Typ erkennen** – WireGuard an den Abschnitten `[Interface]`/`[Peer]` mit PrivateKey und Endpoint, OpenVPN an `client`, `remote` und eingebetteten Zertifikaten.
4. **Standort erkennen** aus dem Dateinamen.
   - Eingebaute Erkennung für gängige Muster (Land und Kürzel getrennt durch `-`, `_` oder `.`, z. B. `de-fra`, `DE_FRA`).
   - Optional ein eigenes Muster pro Anbieter, wird bei jedem Import benutzt.
   - Kürzel werden über eine erweiterbare Tabelle übersetzt (FRA → Frankfurt), vorbefüllt mit Flughafen-Codes.
   - Land erkannt, Stadt nicht → Standort „unbekannt“.
   - Weder Land noch Stadt → Server markiert, wird nur auf ausdrückliche Bestätigung importiert.
5. **Namen vergeben** – Gateway- und Interface-Namen nach dem Namensschema (siehe „Namensschema“); die Tunnel-Beschreibung nach der vorab gewählten Namensmethode (Dateiname, Server/Endpoint, Präfix + Nummer, optional Typkürzel WG/OVPN). Namen werden auf Buchstaben, Ziffern und Unterstrich bereinigt und sind in der Vorschau editierbar.
6. **Dubletten prüfen** – über den Dateinamen. Pro Dublette: bestehenden Tunnel aktualisieren, zusätzlich neu anlegen oder überspringen.
7. **VLANs wählen** für die NAT-Regeln.
   - Schalter: „für alle gleich“ oder „pro Tunnel einzeln“.
   - Neue Server: letzte VLAN-Wahl vorausgewählt; hatte der letzte Import pro Tunnel unterschiedliche VLANs, ist nichts vorausgewählt.
   - Updates: die VLANs, die dem Server aktuell zugeordnet sind (aus den bestehenden NAT-Regeln).
   - VLANs, die es nicht mehr gibt, fallen aus der Vorauswahl, mit Hinweis.
8. **Gültigkeit der Schlüssel** abfragen.
   - Vorausgewählt: letzter Wert des Users für diesen Anbieter; sonst der bekannte Wert; sonst leer.
   - Weicht der User-Wert vom bekannten ab → Hinweis.
   - Sehr kurze Laufzeit (z. B. Surfshark ca. 7 Tage, Hide.me pro Verbindung) → Warnung, dass der Anbieter für den Dauerbetrieb auf der pfSense kaum geeignet ist. Import bleibt möglich.
   - Anbieter wird über Endpoint-Domain und gewählten Anbieternamen erkannt.
9. **Monitor-IPs zuteilen** aus dem Pool. Reicht der Pool nicht, fragt das Tool: Import stoppen oder restliche Gateways ohne Monitoring anlegen.
10. **Manuelle Änderungen** bei Updates anzeigen; pro Teil fragen, ob die manuelle Version bleibt.
11. **Bestätigen und anlegen.**

## Was pro Tunnel angelegt wird

| Objekt | Details |
| --- | --- |
| Tunnel | WireGuard-Tunnel + Peer bzw. OpenVPN-Client-Instanz; CA/Zertifikate nur, wenn noch nicht vorhanden; unbekannte OpenVPN-Direktiven in Custom Options |
| Interface | Zugewiesen und aktiviert, bei WireGuard mit statischer Tunnel-Adresse |
| Gateway | Eine Monitor-IP aus dem Pool oder Monitoring aus |
| Outbound-NAT | Pro gewähltem VLAN zwei Regeln auf die Tunnel-Adresse, wie pfSense sie im automatischen Modus erzeugt: zuerst ISAKMP (UDP/500, Static Port), dann die allgemeine Regel. Source ist immer „<Interface> subnets“, nie eine IP-Adresse. Die Regeln werden gleich an der richtigen Stelle der Sortierung eingefügt (siehe „NAT aufräumen“). NAT-Modus wird bei Bedarf von „automatisch“ auf „hybrid“ umgestellt |

Zu jedem Tunnel speichert das Tool: Anbieter-Eintrag, ursprünglichen Dateinamen, Standort, IDs aller angelegten Objekte, zugeordnete VLANs, Importdatum und Schlüsseldatum. Alle Objekte bekommen eine eindeutige Beschreibung, damit sie wiedergefunden werden.

## Monitoring-Pool

pfSense verlangt pro Gateway eine eigene Monitor-IP, weil es für jede eine statische Route anlegt. Der Pool verwaltet diese Adressen in einem eigenen Reiter.

- **Pool-Liste:** Der User legt IPs an; vor dem Eintragen prüft das Tool, ob die IP auf Ping antwortet.
- **Belegung:** Alle Gateways der pfSense erscheinen als Belegung, auch nicht vom Tool angelegte. Jede IP zeigt, welches Gateway sie benutzt.
- **Automatische Zuteilung:** Beim Import nimmt das Tool freie IPs aus dem Pool.
- **Online-Listen:** Eine oder mehrere URLs (z. B. GitHub) liefern IP-Listen, regelmäßig abgerufen (etwa wöchentlich, per Cron).
  - Das Update fügt nur neue IPs hinzu.
  - Es entzieht keinem Gateway eine IP und löscht nichts.
  - IPs, die nicht mehr in der Quelle stehen, werden als „nicht mehr in der Quelle“ markiert.
- **Action-Buttons:** Ping prüfen, Liste jetzt abrufen, markierte IPs entfernen usw. Der Entfernen-Button lässt IPs aus, die noch von einem Gateway benutzt werden, und weist darauf hin.
- **Ohne Monitoring:** Gateways ohne Monitor-IP sind in der Übersicht dauerhaft deutlich markiert; eine IP kann nachträglich zugewiesen werden.

## Verwaltung & Übersicht

Die Übersicht gruppiert alle Tunnel nach Anbieter-Eintrag → Typ (OpenVPN/WireGuard) → Standort und aktualisiert sich beim Neuladen (kein Live-Refresh).

**Spalten pro Tunnel:** Name, Standort, Tunnelstatus (bei WireGuard letzter Handshake), Latenz und Paketverlust (aus dpinger), Monitoring (IP oder Warnung „nicht überwacht“), VLANs, Schlüsselalter bzw. Ablauf, Markierung „manuell geändert“.

**Aktionen pro Tunnel und als Sammelaktion** (mehrere ankreuzen):

- Neu starten
- Aktivieren / Deaktivieren – betrifft alles Zugehörige: Tunnel, Gateway, NAT-Regeln
- Löschen – entfernt Tunnel, Interface, Gateway und NAT-Regeln
- Monitor-IP nachträglich zuweisen

**Nicht abgedeckte Interfaces (VLANs):** Wird nach dem Import ein neues VLAN/Interface angelegt, fehlen ihm die Outbound-NAT-Regeln auf die VPN-Interfaces. Die Übersicht prüft bei jedem Aufruf alle internen Interfaces (dieselbe Liste wie beim Import: aktiv, statische IPv4, kein WAN, kein VPN) gegen die NAT-Regeln der verwalteten Tunnel und zeigt einen deutlichen Hinweis:

- **Nicht abgedeckt:** Das Interface hat zu keinem verwalteten Tunnel eine NAT-Regel.
- **Teilweise abgedeckt:** Das Interface hat Regeln zu einigen, aber nicht allen Tunneln eines Eintrags, während andere Interfaces alle haben (schwächerer Hinweis, mit Liste der fehlenden Tunnel).

Pro Hinweis zwei Aktionen:

- **Zu Tunneln hinzufügen:** Auswahl der Einträge/Tunnel (vorbelegt mit denen, die die meisten anderen Interfaces haben), Vorschau der neuen Regeln (ISAKMP + allgemein, Source „<Interface> subnets“, gleich einsortiert), Anlegen erst nach Bestätigung. Bestehende Regeln werden nicht verändert.
- **Bewusst ausnehmen:** Das Interface soll nicht über VPN gehen (z. B. Management); der Hinweis verschwindet. Die Liste der ausgenommenen Interfaces steht in den Einstellungen und ist dort rückgängig zu machen.

Die VLAN-Auswahl beim Import bietet „Alle auswählen“ / „Keine auswählen“.

**Gleiche WireGuard-Tunnel-Adresse:** Manche Anbieter (z. B. Mullvad, NordVPN) vergeben pro Schlüssel eine Tunnel-Adresse, die für alle Server gilt; pfSense kann eine Adresse nur auf einem Interface gleichzeitig betreiben.

- Beim Import werden alle Tunnel angelegt, aber pro Adresse nur einer aktiv; die übrigen werden deaktiviert angelegt. Das gilt auch gegenüber Tunneln, die schon auf der Box sind. Die Vorschau zeigt das und erklärt: Für parallelen Betrieb pro Server einen eigenen Schlüssel beim Anbieter erzeugen (z. B. weiteres „Gerät“ im Account).
- Beim Aktivieren eines Tunnels (Einzel- oder Sammelaktion, jede Stelle, die einen Tunnel einschaltet) prüft das Tool, ob schon ein Tunnel mit derselben Adresse aktiv ist. Wenn ja, bietet es „Wechseln“ an: den anderen deaktivieren und diesen aktivieren, nach Bestätigung. Die Schutzprüfungen unten gelten dabei für den zu deaktivierenden Tunnel.

**Schutzprüfungen vor Deaktivieren und Löschen:** Steckt das Gateway noch in einer Policy-Regel oder Gateway-Gruppe des Users, ist die Aktion gesperrt. Das Tool zeigt, wo das Gateway benutzt wird. Grund: Beim Deaktivieren eines Gateways in einer Policy-Regel kann der Verkehr ungeschützt über WAN gehen.

## NAT aufräumen

Eine eigene Aktion (Button in der Übersicht) bringt **alle** Outbound-NAT-Regeln der pfSense in eine feste Ordnung, auch die des Users und die beim Wechsel auf „hybrid“ erzeugten „Auto created rule“. Sie läuft nur auf Knopfdruck, zeigt eine Vorschau vorher/nachher und ändert erst nach Bestätigung.

**Sortierung:**

- Gruppen nach Source, in der Interface-Reihenfolge der pfSense (LAN, dann die OPT-Interfaces wie unter Interfaces).
- Innerhalb einer Source zuerst alle ISAKMP-/Static-Port-Regeln, dann die allgemeinen Regeln.
- Innerhalb beider Blöcke die Ziel-Interfaces in fester Reihenfolge: WAN zuerst, dann die übrigen nach Interface-Reihenfolge.

```
I_DNS  -> WAN         ISAKMP
I_DNS  -> VPN_FRA     ISAKMP
I_DNS  -> WAN         *
I_DNS  -> VPN_FRA     *
I_LAN  -> WAN         ISAKMP
...
```

**Verhalten darf sich nicht ändern:** Bei Outbound-NAT gewinnt die erste passende Regel desselben Ziel-Interfaces. Zwei Regeln auf demselben Ziel-Interface, deren Treffer sich überschneiden (z. B. „any“ vor einer bestimmten Source), behalten deshalb ihre Reihenfolge zueinander. Die Vorschau zeigt, wo die Sortierung deshalb nicht ganz erreicht wird.

**Source auf „<Interface> subnets“ umstellen:**

- Entspricht das Source-Netz einer Regel genau dem Subnetz eines Interfaces, wird es auf „<Interface> subnets“ umgestellt.
- Passt es nicht genau (z. B. `192.168.0.0/23`, LAN ist aber `192.168.0.0/24`), fragt die Vorschau pro Regel: unverändert lassen, auf ein bestimmtes Interface umstellen oder in eine Regel pro abgedecktem Interface aufteilen. Vorausgewählt ist „unverändert lassen“, mit Hinweis, welche Interfaces das Netz abdeckt.

Vom Paket angelegte Regeln (siehe „Was pro Tunnel angelegt wird“) sind schon passend angelegt und einsortiert.

## Erkennung manueller Änderungen

Das Tool erzeugt für jedes seiner Objekte im Hintergrund den Sollzustand: so, wie es das Objekt mit den aktuellen Einstellungen heute anlegen würde. Diesen vergleicht es mit dem Istzustand in der pfSense.

- Gilt für Tunnel, Interface, Gateway (z. B. Monitor-IP, Schwellwerte) und NAT-Regeln.
- Weicht ein Objekt ab, wird der Tunnel in der Übersicht als „manuell geändert“ markiert, mit Angabe des betroffenen Teils.
- Bei einem Server-Update zeigt das Tool den Unterschied und fragt pro Teil: manuelle Version behalten oder wieder nach Schema anlegen.
- Manuell geänderte Monitor-IPs erscheinen automatisch richtig im Monitoring-Pool, da der Pool alle Gateways ausliest.

## Leak-Check

Der Leak-Check prüft pro VLAN, ob Verkehr bei ausgefallenem Tunnel ungeschützt über WAN gehen kann, und zeigt eine Ampel mit Begründung. Er prüft und berichtet nur, keine automatische Reparatur.

| Prüfung | Unsicher, wenn |
| --- | --- |
| „Skip rules when gateway is down“ (System › Advanced › Miscellaneous) | nicht gesetzt – Regeln mit totem Gateway greifen dann ohne Gateway |
| Outbound-NAT | für ein VPN-VLAN existiert noch eine NAT-Regel auf WAN (z. B. aus dem automatischen Modus) |
| Absicherung per Blockregel | keine Tag-basierte Floating-Regel blockt markierten VPN-Verkehr auf WAN |

## Pflege von Zugangsdaten und Schlüsseln

- **OpenVPN-Passwort ändern:** pro Eintrag. Das Tool zeigt alle betroffenen Tunnel, nach Bestätigung schreibt es die neuen Daten und startet die Tunnel neu.
- **Gemeinsamer WireGuard-Schlüssel:** Haben beim Import alle Dateien eines Eintrags denselben privaten Schlüssel und dieselbe Tunnel-Adresse (z. B. Mullvad), speichert das Tool ihn beim Eintrag. Ein neuer Schlüssel wird einmal eingetragen und nach Bestätigung in alle WireGuard-Tunnel des Eintrags geschrieben. Bei unterschiedlichen Schlüsseln läuft die Erneuerung über den erneuten Import.
- **Schlüsselalter:** Das Tool merkt sich Import- bzw. Änderungsdatum und zeigt das Alter in der Übersicht.
- **Warnung:** pro Eintrag einstellbar, standardmäßig aus. Entweder „warnen nach X Tagen“ oder „läuft ab am …“ (z. B. Proton, das ein Ablaufdatum nennt).
- **Bekannte Anbieterwerte:** eingebaute Liste (`vpnclientmanager_providers.json`) mit Kürzel, Endpoint-Domains, Schlüssel-Laufzeiten und Hinweisen für die bekanntesten Anbieter, optional per URL aktualisierbar (wie der Monitoring-Pool). Jeder Wert nennt seine Quelle und ob sie offiziell oder nur aus Community-Berichten stammt; die Vorschau zeigt das an.

## Technische Festlegungen

- pfSense-Paket mit den internen PHP-Funktionen von pfSense (`config_get_path`/`config_set_path`, `write_config`, Reloads). Paketname `pfSense-pkg-VPNClientManager`.
- Gateway-Namen: nur Buchstaben, Ziffern, Unterstrich.
- WireGuard-Paket muss installiert sein; OpenVPN ist im Basissystem.
- Nur IPv4. IPv6-Anteile (Adressen, IPv6-Endpoints, falls IPv4 vorhanden) werden weggelassen und in der Vorschau gemeldet; `AllowedIPs` bleibt unverändert. Der Leak-Check weist darauf hin, dass IPv6 nicht über den Tunnel läuft.
- **Online-Listen (Monitoring-Pool):** Text, eine IPv4-Adresse pro Zeile; `#` leitet einen Kommentar ein, hinter der IP wird er zur Beschreibung. Leere und ungültige Zeilen werden übersprungen und im Abrufbericht gemeldet. Nur öffentliche Unicast-Adressen werden übernommen.
- **Anbieterwerte-Liste:** JSON, eingebaut und per URL im selben Format:
  ```json
  {
    "version": 1,
    "providers": [
      {"id": "surfshark", "names": ["Surfshark"], "endpoint_domains": ["surfshark.com"],
       "key_validity_days": 7, "expiry_date_in_config": false,
       "short": "SURF", "note": "Keys expire after about 7 days.",
       "confidence": "community", "sources": ["https://…"]}
    ]
  }
  ```
  `key_validity_days`: Tage; `0` = Schlüssel gilt nur pro Verbindung; `null` = unbegrenzt/unbekannt. `note` ist englisch (Übersetzung im Paket).
- **Standard-Gateway:** Steht „Default gateway IPv4“ auf „Automatic“, bietet die Import-Vorschau an, es fest auf das aktuell genutzte Gateway (bzw. die Gruppe) zu setzen.
- **Outbound-NAT in `config.xml`:** Regeln in `nat/outbound/rule`; „<Interface> subnets“ als Source ist der Interface-Schlüssel in `source/network` (z. B. `opt3`), Übersetzung auf die Interface-Adresse `target` = `<if>ip`. ISAKMP-Regel = `dstport` 500 + `staticnatport`, allgemeine Regel ohne Port.
- **WireGuard** nach Netgate-Rezept: Adresse auf dem zugewiesenen Interface, Gateway-IP = eigene Tunnel-Adresse, Monitor-IP muss eine andere sein. OpenVPN-Client-Interfaces haben ein dynamisches Gateway; ihre Beschreibung hat höchstens 25 Zeichen.

## Quellen

- [Netgate: OpenVPN Client Import Package](https://docs.netgate.com/pfsense/en/latest/packages/openvpn-client-import.html)
- [Mullvad: Key-Rotation](https://mullvad.net/en/blog/automatic-wireguard-key-rotation-broken-app-version-20205)
- [Proton VPN: WireGuard-Schlüsselrotation](https://protonvpn.com/support/?p=3564)
- [OPNsense-Doku: Proton-Configs mit Ablaufdatum](https://docs.opnsense.org/manual/how-tos/wireguard-client-proton.html)
- [GL.iNet-Forum: Surfshark-Schlüssel ca. 7 Tage](https://forum.gl-inet.com/t/create-surfshark-wireguard-configuration-files-on-openwrt/21548)
- [GL.iNet-Doku: Hide.me-Schlüssel pro Verbindung](https://docs.gl-inet.com/router/en/4/tutorials/how_to_get_configuration_files_from_wireguard_service_providers/)
