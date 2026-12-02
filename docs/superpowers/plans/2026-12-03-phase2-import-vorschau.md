# Phase 2 – Import bis Vorschau: Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Version 0.2.0 bringt einen neuen Reiter *Import*. Der User wählt einen Eintrag, lädt mehrere WireGuard- und OpenVPN-Dateien gemischt hoch und bekommt eine editierbare Vorschau. Sie enthält Typ, Standort, Namen nach Schema, Dubletten, VLANs, Schlüssel-Gültigkeit und Hinweise. Angelegt wird in dieser Phase noch nichts; der Button „Anlegen“ ist sichtbar, aber gesperrt mit dem Hinweis „ab 0.3.0“.

**Architecture:** Parser und Erkennung sind reine Funktionen in `vpnclientmanager_import.inc` (Text rein, Array raus) und ohne pfSense testbar. Ein Upload wird als *Stapel* (Batch) geparst und als JSON-Datei mit Rechten 0600 unter `/var/db/vcm_import/<batch-id>.json` abgelegt. Die Datei enthält private Schlüssel und steht deshalb nicht in config.xml; sie wird beim Abbrechen gelöscht, sonst nach 24 h. Die Vorschau liest den Stapel und rechnet bei jedem POST die Ableitungen neu (Namen, Dubletten, Eindeutigkeit). Erst Phase 3 schreibt in die pfSense-Konfiguration.

**Tech Stack:** wie Phase 1 (PHP 8, pfSense CE 2.9.x, Tests mit Stubs).

**Spec:** [docs/KONZEPT.md](../../KONZEPT.md), Abschnitte „Namensschema“ und „Import-Ablauf“ Schritte 1–8. Schritt 9 (Monitor-IPs) gehört zum Pool in Phase 5, Schritt 10 (manuelle Änderungen) zur Soll/Ist-Erkennung in Phase 6, Schritt 11 (Anlegen) zu Phase 3. Roadmap: [2026-12-02-roadmap.md](2026-12-02-roadmap.md)

## Global Constraints

- Alles aus „Global Constraints“ von Phase 1 gilt weiter (Plattform, config-Zugriff nur über pfSense-Funktionen, `vcm_t()`, allgemein nutzbar, Namen nur `[A-Za-z0-9_]`, keine `Claude-Session:`-Zeilen).
- Nichts in dieser Phase ändert die pfSense-Konfiguration außer `last_vlans`/`last_vlans_mode` und `key_validity_days` des Eintrags. Die werden erst beim (in 0.3.0 freigeschalteten) Bestätigen gespeichert; in Phase 2 also gar nicht.
- IPv6 nur als Hinweis: IPv6-Adressen werden weggelassen, `AllowedIPs` bleibt unverändert (Konzept, „Geklärte Fragen“).
- Upload-Grenzen: höchstens 200 Dateien und 1 MiB pro Datei pro Stapel. Größere Dateien werden einzeln abgewiesen, die übrigen weiter verarbeitet.
- Private Schlüssel und Passwörter erscheinen nie im HTML der Vorschau. Angezeigt wird höchstens ein Fingerabdruck (die ersten 8 Zeichen des öffentlichen bzw. abgeleiteten Schlüssels).
- Version 0.2.0 an den drei Stellen (`VCM_VERSION`, `install.sh`, `Makefile`), CHANGELOG-Eintrag.

## Review Focus

1. **Dateien mit Windows-Zeilenenden, UTF-8-BOM oder UTF-16** (typisch bei Windows-Downloads). Erwartung: werden normal erkannt. Test in Task 1 (`normalize_*`).
2. **Uploads, die keine Konfiguration sind** (ZIP, Bild, leere Datei, über 1 MiB). Erwartung: Die Datei wird mit Grund abgewiesen, der Rest des Stapels läuft weiter. Test in Task 5 (`batch_rejects_*`).
3. **OpenVPN-Dateien, die CA/Schlüssel als externe Dateien referenzieren** (`ca ca.crt`). Erwartung: Wurde die Datei im selben Stapel mit hochgeladen, wird sie per Dateiname zugeordnet; sonst Fehler genau für diese Datei. Test in Task 2 (`ovpn_external_files`).
4. **Dieselbe Datei zweimal im Stapel / derselbe Name schon vergeben** (Gateway- oder Interface-Name existiert bereits auf der pfSense oder doppelt im Stapel). Erwartung: Nummer wird angehängt (`…_PRIV2`), von Hand eingegebene Dubletten werden als Fehler markiert. Tests in Task 4 (`names_unique_*`) und Task 6.
5. **Mehrere `[Peer]` oder `remote`-Zeilen.** Erwartung: WireGuard mit mehr als einem Peer wird abgewiesen (ein Tunnel = ein Server). OpenVPN mit mehreren `remote` übernimmt alle (Failover), der Standort kommt aus dem Dateinamen. Tests in Task 1 und 2.

---

## Dateistruktur

| Datei | Verantwortung |
|---|---|
| `files/usr/local/pkg/vpnclientmanager_import.inc` (neu) | Normalisieren, Typ-Erkennung, WireGuard-/OpenVPN-Parser, Standort-Erkennung, Namen/Ableitungen, Stapel (Batch) speichern/laden, LAN-Interfaces |
| `files/usr/local/www/vpn_vcm_import.php` (neu) | Reiter Import: Eintrag wählen, Upload, Vorschau |
| `files/usr/local/pkg/vpnclientmanager.inc` | bindet `_import.inc` ein; Version |
| `files/usr/local/pkg/vpnclientmanager_i18n.inc` | Reiter *Import* zwischen *Übersicht* und *Anbieter*; Übersetzungen |
| `tests/php/fixtures/` (neu) | erfundene Beispieldateien (keine echten Schlüssel/Server): `de-fra.conf`, `us_nyc.ovpn`, `ch.zrh.wg.conf`, `random.ovpn`, `crlf_bom.conf`, `utf16.conf`, `ext-ca.ovpn` + `ca.crt` |
| `tests/php/import_parse_test.php`, `import_location_test.php`, `import_derive_test.php`, `import_batch_test.php`, `import_page_test.php` (neu) | Tests |
| `pkg-plist`, `Makefile` | neue Dateien aufnehmen |

## Datenstruktur eines Stapels (`/var/db/vcm_import/<id>.json`)

```
id            16 Hex-Zeichen (random_bytes)
created       Unix-Zeit
entry         Eintrags-ID (e<N>)
files[]       name (Originalname), size, status ok|rejected|aux, reason (bei rejected),
              type wg|ovpn (bei ok), parsed (Parser-Ergebnis), aux = Hilfsdatei (.crt/.key/.pem/.txt)
rows[]        je importierbarer Datei (Reihenfolge = Upload):
              file (Index in files), include (bool), country, city_code, loc_status full|country|none,
              descr, gw_name, if_name, dup_tunnel (Tunnel-ID oder ''), dup_action update|new|skip,
              vlans (Liste Interface-Keys), warnings (Liste Texte), manual_names (bool: vom User editiert)
options       vlan_mode same|per_tunnel, vlans (bei same), key_validity_days, confirm_unknown_location (bool)
```

---

### Task 1: Normalisieren, Typ-Erkennung, WireGuard-Parser

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager_import.inc`, `tests/php/import_parse_test.php`, Fixtures `de-fra.conf`, `ch.zrh.wg.conf`, `crlf_bom.conf`, `utf16.conf`
- Modify: `vpnclientmanager.inc` (require), `tests/php/_boot.php` (lädt `_import.inc`)

**Interfaces:**
- Produces:
  - `vcm_normalize_text(string $raw): ?string` – UTF-16 LE/BE mit BOM → UTF-8; UTF-8-BOM entfernen; CRLF/CR → LF; enthält das Ergebnis NUL-Bytes oder ist es kein gültiges UTF-8 → `null` (Binärdatei).
  - `vcm_detect_type(string $text): ?string` – `'wg'`, wenn `[Interface]` mit `PrivateKey` **und** `[Peer]` mit `Endpoint` vorkommen (Groß-/Kleinschreibung der Schlüssel egal); `'ovpn'`, wenn eine Zeile `client` (oder `tls-client` + `pull`) und mindestens eine `remote`-Zeile vorkommen; sonst `null`.
  - `vcm_parse_wg(string $text): array` → `['ok'=>bool, 'errors'=>[], 'warnings'=>[], 'private_key', 'public_key_fp' (8 Zeichen aus `sodium_crypto_box_publickey_from_secretkey` wenn verfügbar, sonst ''), 'address' (erste IPv4 mit Präfix, z. B. `10.2.0.2/32`), 'address_v6_dropped' (Liste), 'dns' (Liste), 'mtu' ('' oder Zahl), 'peer' => ['public_key', 'preshared_key', 'endpoint_host', 'endpoint_port', 'allowed_ips', 'keepalive']]`.
  - Regeln: `PrivateKey`/`PublicKey`/`PresharedKey` müssen gültiges Base64 mit 32 Byte sein; Endpoint `host:port` oder `[v6]:port`; fehlender Port → 51820. Ist der Endpoint IPv6 und keine IPv4 vorhanden, ist das ein Fehler (v1 nur IPv4). Mehr als ein `[Peer]` → Fehler „Only one peer per file is supported.“. Keine IPv4-Adresse → Fehler. IPv6-Adressen → Warnung „IPv6 address %s is ignored (IPv4 only in this version).“

- [ ] **Step 1: Tests** – `normalize_crlf_bom`: Fixture mit BOM + CRLF → kein `\r`, beginnt mit `[Interface]`; `normalize_utf16`: UTF-16LE-Fixture → `vcm_detect_type() === 'wg'`; `normalize_binary`: `"PK\x03\x04\x00…"` → `null`; `detect`: WG-Fixture → `'wg'`, Text ohne `[Peer]` → `null`; `parse_wg_basic`: `de-fra.conf` → `address === '10.64.0.2/32'`, `peer.endpoint_host === 'de-fra.example-vpn.test'`, `endpoint_port === '51820'`, `allowed_ips === '0.0.0.0/0, ::/0'`; `parse_wg_v6`: `Address = 10.64.0.2/32, fd00::2/128` → 1 Warnung, `address_v6_dropped === ['fd00::2/128']`; `parse_wg_two_peers` → `ok === false`; `parse_wg_bad_key` (Key mit 31 Byte) → `ok === false`; `parse_wg_no_port` → Port `51820`.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL.
- [ ] **Step 3: Implementieren.**
- [ ] **Step 4: `tests/run.sh`** – Erwartung: alle `ok`.
- [ ] **Step 5: Commit** – `Import: Normalisieren, Typ-Erkennung, WireGuard-Parser`

### Task 2: OpenVPN-Parser

**Files:**
- Modify: `vpnclientmanager_import.inc`, `tests/php/import_parse_test.php`
- Create: Fixtures `us_nyc.ovpn` (inline `<ca>`, `<tls-crypt>`, `auth-user-pass`, zwei `remote`), `random.ovpn`, `ext-ca.ovpn` + `ca.crt`

**Interfaces:**
- Produces: `vcm_parse_ovpn(string $text, array $aux = []): array` – `$aux` = `[Dateiname => Inhalt]` der Hilfsdateien im Stapel. Ergebnis: `['ok', 'errors', 'warnings', 'remotes' => [['host','port','proto']], 'proto' (udp|tcp, Default udp; `udp4`/`tcp4-client` normalisiert), 'dev_type' (tun|tap), 'ca' (PEM), 'cert' (PEM|''), 'key' (PEM|''), 'tls' => ['mode' => ''|'auth'|'crypt'|'crypt-v2', 'key' => PEM, 'direction' => ''|'0'|'1'], 'auth_user_pass' (bool), 'cipher', 'data_ciphers' (Liste), 'auth' (Digest), 'compress' (''|Wert), 'custom' (Liste unbekannter Direktiven als Originalzeilen)]`.
- Bekannte Direktiven (werden auf GUI-Felder abgebildet und nicht in `custom` übernommen): `client, dev, proto, remote, resolv-retry, nobind, persist-key, persist-tun, remote-cert-tls, ca, cert, key, tls-auth, tls-crypt, tls-crypt-v2, key-direction, auth-user-pass, cipher, data-ciphers, data-ciphers-fallback, ncp-ciphers, auth, comp-lzo, compress, verb, mute, tun-mtu, fragment, mssfix, auth-nocache, script-security, up, down, pull, tls-client, redirect-gateway, setenv, block-outside-dns, route-method, route-delay, explicit-exit-notify, reneg-sec, ping, ping-restart, keepalive, sndbuf, rcvbuf, verify-x509-name, remote-random, server-poll-timeout, connect-retry`. Dazu bilden `verb, mute, script-security, up, down, block-outside-dns, route-method, route-delay, setenv, redirect-gateway` nichts ab und werden **verworfen** mit Warnung „Directive %s is ignored on pfSense.“; `redirect-gateway` bekommt den Zusatz, dass die Policy-Regeln des Users das Routing bestimmen. Alles andere (z. B. `ping-timer-rem`, `pull-filter`, `tls-cipher`) kommt nach `custom`.
- Fehler: keine `remote`-Zeile; keine CA (weder inline noch Hilfsdatei); referenzierte Datei fehlt im Stapel („File %s referenced by %s was not uploaded.“); `dev tap` (nicht unterstützt in v1). Remote mit IPv6-Adresse wird ausgelassen (Warnung), wenn noch eine andere übrig bleibt, sonst Fehler.

- [ ] **Step 1: Tests** – `ovpn_inline`: `us_nyc.ovpn` → `count(remotes) === 2`, `proto === 'udp'`, `tls.mode === 'crypt'`, `auth_user_pass === true`, `ca` beginnt mit `-----BEGIN CERTIFICATE-----`; `ovpn_custom`: Zeile `ping-timer-rem` landet in `custom`, `verb 3` nicht; `ovpn_ignored_warns`: `block-outside-dns` → 1 Warnung; `ovpn_external_files`: `ext-ca.ovpn` mit `['ca.crt' => …]` → `ok`, ohne → Fehler mit `ca.crt` im Text; `ovpn_no_remote` → Fehler; `ovpn_tap` → Fehler; `ovpn_proto_normalize`: `proto tcp-client` → `tcp`; `ovpn_key_direction`: `<tls-auth>` + `key-direction 1` → `tls.mode === 'auth'`, `direction === '1'`.
- [ ] **Step 2–4:** Tests ausführen (FAIL), implementieren, `tests/run.sh` (alle `ok`).
- [ ] **Step 5: Commit** – `Import: OpenVPN-Parser mit Custom Options und Hilfsdateien`

### Task 3: Standort-Erkennung

**Files:**
- Modify: `vpnclientmanager_import.inc`
- Create: `tests/php/import_location_test.php`

**Interfaces:**
- Consumes: `vcm_location_table()`, `vcm_country_names()`, `vcm_country_name()`, `vcm_location_city()` (Phase 1).
- Produces: `vcm_location_detect(string $filename, string $pattern = ''): array` → `['country' => ISO2|'', 'city_code' => CODE|'', 'city' => Name|'', 'status' => 'full'|'country'|'none']`.
- Algorithmus:
  1. Endung(en) entfernen (`.conf`, `.ovpn`, `.wg`, `.txt`, auch doppelt: `x.wg.conf`).
  2. Ist `$pattern` gesetzt und trifft es: Gruppe 1 = Land, Gruppe 2 = Stadtkürzel oder Stadtname (benannte Gruppen `country`/`city` haben Vorrang).
  3. Sonst Tokens: Split an `-`, `_`, `.`, Leerzeichen, Übergang Buchstaben/Ziffern (`fra01` → `fra`, `01`). Land = erstes Token, das ein Ländercode ist (2 Buchstaben; `uk` → `GB`). Stadt = erstes Token **nach dem Land**, das ein Kürzel der Tabelle ist, oder ein Token, das einem Stadtnamen der Tabelle entspricht (ohne Groß-/Kleinschreibung, Leerzeichen im Namen als `_`/`-` erlaubt: `new-york` → `NYC`). Ohne Landtoken wird auch das erste Token als Stadt geprüft (`fra-001.conf` → Stadt FRA, Land leer, Status `full`).
  4. Stadtname ohne Kürzel in der Tabelle → `city_code` = erste drei Buchstaben in Großbuchstaben, `city` = Name aus der Datei mit großem Anfangsbuchstaben.
  5. Mehrdeutig: Ein 2-Buchstaben-Token, das sowohl Land als auch Stadtkürzel sein könnte, wird als Land gelesen.
- Status: Stadt gefunden → `full` (auch ohne Land); nur Land → `country`; nichts → `none`.

- [ ] **Step 1: Tests** (`import_location_test.php`) – Tabelle der Fälle: `de-fra.conf` → DE/FRA/Frankfurt/full; `DE_FRA.ovpn` → gleich; `us.nyc.wg.conf` → US/NYC/New York/full; `uk-lon-01.conf` → GB/LON/London/full; `nl-amsterdam.ovpn` → NL/AMS/Amsterdam/full; `us-new-york-02.conf` → US/NYC/full; `fra-001.conf` → ''/FRA/full; `de-xyz.conf` → DE/''/country; `random.ovpn` → none; `ch-zrh_udp.ovpn` → CH/ZRH/full; Muster `/^(\w+)-srv\d+-(\w\w)$/` auf `berlin-srv3-de` mit benannten Gruppen-Alternative: `/^(?<city>\w+)-srv\d+-(?<country>\w\w)$/` → DE/BER/Berlin/full; eigene Kürzel aus den Einstellungen (`XYZ=Testcity`) → `de-xyz.conf` → full.
- [ ] **Step 2–4:** FAIL, implementieren, alle `ok`.
- [ ] **Step 5: Commit** – `Import: Standort-Erkennung aus Dateinamen`

### Task 4: Ableitungen – Namen, Dubletten, Anbieterwerte, LAN-Interfaces

**Files:**
- Modify: `vpnclientmanager_import.inc`
- Create: `tests/php/import_derive_test.php`

**Interfaces:**
- Consumes: `vcm_name_render`, `vcm_name_unique`, `vcm_sanitize_name`, `vcm_settings`, `vcm_entry`, `vcm_provider`, `vcm_provider_value_find`, `vcm_tunnels`.
- Produces:
  - `vcm_taken_names(): array` → `['gw' => [Namen aller Gateways aus config gateways/gateway_item], 'if' => [Beschreibungen aller Interfaces aus config interfaces]]`.
  - `vcm_row_names(array $row, array $file, array $entry, array $provider, array $settings): array` → `['descr', 'gw_name', 'if_name']` noch nicht eindeutig gemacht. Variablen: `T` = `W`/`O`, `LOC` = `city_code`, sonst `country`, sonst `XX`, `SHORT` = Kürzel des Anbieters. Beschreibung je Methode: `filename` → Dateiname ohne Endung, bereinigt; `endpoint` → erster Endpoint-/Remote-Host (Punkte → `_`), bereinigt; `prefix` → `<name_prefix>_<laufende Nummer>` (zweistellig, ab 01, je Stapel); mit `type_suffix` → `_WG`/`_OVPN` angehängt. Die Beschreibung ist ein Freitext und muss nicht eindeutig sein, wird aber auf 60 Zeichen gekürzt.
  - `vcm_rows_make_unique(array $rows, array $taken): array` – geht die Zeilen der Reihe nach durch (nur `include` und `dup_action !== 'skip'`) und macht `gw_name`/`if_name` mit `vcm_name_unique` eindeutig gegenüber `$taken` **und** den vorherigen Zeilen. Zeilen mit `manual_names` werden nicht umbenannt, sondern bekommen bei Kollision einen Fehler in `warnings` mit dem Präfix `ERROR:` (siehe Task 6). Bei `dup_action === 'update'` zählt der eigene alte Name nicht als vergeben.
  - `vcm_find_duplicate(string $filename, string $entry_id): string` – Tunnel-ID des Tunnels mit gleichem `filename` (ohne Groß-/Kleinschreibung) im selben Eintrag, sonst `''`.
  - `vcm_lan_interfaces(): array` → `[Interface-Key => ['descr', 'subnet' => 'a.b.c.d/nn']]` für alle aktivierten Interfaces mit statischer IPv4 und Subnetz, die kein Gateway haben (`gateway` leer) und kein VPN sind (`if` beginnt nicht mit `ovpn`, `tun_wg`, `wg`).
  - `vcm_key_validity_default(array $entry, ?array $known): array` → `['value' => …, 'source' => 'entry'|'known'|'', 'hint' => Text|'']`: Wert des Eintrags, sonst bekannter Wert, sonst leer; weicht der Eintragswert vom bekannten ab → Hinweis „Known value for %s: %d days.“; bekannter Wert `0` oder `≤ 7` → Warnung „%s: keys are valid only briefly (%s). The provider is hardly suitable for permanent use on pfSense.“
  - `vcm_vlan_default(array $entry, array $lan): array` → `['mode' => 'same'|'per_tunnel', 'vlans' => [...], 'dropped' => [...]]`: `last_vlans_mode === 'per_tunnel'` → leere Auswahl; sonst `last_vlans` geschnitten mit `$lan`; nicht mehr vorhandene → `dropped` (Hinweis).
  - `vcm_shared_wg_key(array $rows_parsed): ?array` – haben alle WG-Dateien des Stapels denselben PrivateKey und dieselbe Adresse (und es sind ≥ 2) → `['address' => …]` (Hinweis in der Vorschau: „All WireGuard files share one key – it will be stored with the entry.“), sonst `null`.

- [ ] **Step 1: Tests** – `row_names_default`: WG, FRA, Kürzel PRIV, Methode filename → `gw_name === 'GW_WVPNFRA_PRIV'`, `if_name === 'I_WVPNFRA_PRIV'`, `descr === 'de_fra'`; OVPN, nur Land DE → `GW_OVPNDE_PRIV`; Status none → `GW_WVPNXX_PRIV`; Methode prefix mit Suffix → `VPN_01_WG`; Methode endpoint → `de_fra_example_vpn_test`; `names_unique_against_config`: Config hat Gateway `GW_WVPNFRA_PRIV` → Zeile bekommt `GW_WVPNFRA_PRIV2`; `names_unique_in_batch`: zwei FRA-Zeilen → `…_PRIV` und `…_PRIV2`; `names_unique_manual_conflict`: manuelle Zeile mit vergebenem Namen → Warnung mit `ERROR:`; `names_unique_update_keeps_own`: Update des Tunnels `t1` mit `gw_name GW_WVPNFRA_PRIV` → behält den Namen; `duplicate`: Tunnel mit `filename de-fra.conf` in `e1` → `vcm_find_duplicate('DE-FRA.conf','e1') === 't1'`, in `e2` → `''`; `lan_interfaces`: Stub-Config → `lan`, `opt1`, `opt2` (nicht `wan`); `key_validity`: Eintrag leer + Surfshark → value 7, Warnung; Eintrag 30 + bekannt 365 → Hinweis; `vlan_default`: `last_vlans 'lan,opt9'` → vlans `['lan']`, dropped `['opt9']`; `shared_key`: zwei WG mit gleichem Key/Adresse → Treffer, mit verschiedenem → `null`.
- [ ] **Step 2–4:** FAIL, implementieren, alle `ok`.
- [ ] **Step 5: Commit** – `Import: Namen nach Schema, Dubletten, VLAN- und Gültigkeits-Vorbelegung`

### Task 5: Stapel – Upload verarbeiten, speichern, laden, aufräumen

**Files:**
- Modify: `vpnclientmanager_import.inc`
- Create: `tests/php/import_batch_test.php`

**Interfaces:**
- Consumes: Tasks 1–4.
- Produces:
  - `const VCM_IMPORT_DIR = '/var/db/vcm_import';`, `VCM_IMPORT_MAX_FILES = 200`, `VCM_IMPORT_MAX_SIZE = 1048576`, `VCM_IMPORT_TTL = 86400`.
  - `vcm_batch_create(string $entry_id, array $uploads): array` – `$uploads` = Liste `['name' => Originalname, 'content' => Rohinhalt]`. Schritte: Grenzen prüfen; normalisieren; Hilfsdateien (`.crt .pem .key .txt` ohne erkannten Typ) als `aux`; Typ erkennen (nicht erkannt → `rejected` „Not a WireGuard or OpenVPN client configuration.“); parsen (Fehler → `rejected` mit Parser-Fehlern); doppelte Dateinamen im Stapel → zweite `rejected` („Uploaded twice.“). Für jede `ok`-Datei eine Zeile mit Standort (Muster des Anbieters), Namen, Dublette (`dup_action` Default `update`), VLANs leer (bei `per_tunnel`); `options` aus `vcm_vlan_default`/`vcm_key_validity_default`. Zeilen mit `loc_status === 'none'` haben `include = false` bis zur Bestätigung. Danach `vcm_rows_make_unique`. Gibt den Stapel zurück (noch nicht gespeichert).
  - `vcm_batch_save(array $b): void` – legt `VCM_IMPORT_DIR` mit 0700 an, schreibt `<id>.json` mit 0600 (atomar über Temp-Datei + `rename`).
  - `vcm_batch_load(string $id): ?array` – nur `^[0-9a-f]{16}$`, sonst `null`; abgelaufene (älter als TTL) → löschen, `null`.
  - `vcm_batch_delete(string $id): void`, `vcm_batch_cleanup(): int` – löscht abgelaufene Stapel, Rückgabe Anzahl (beim Öffnen der Import-Seite aufgerufen).
  - `vcm_batch_apply_post(array $b, array $post): array` – übernimmt die Vorschau-Eingaben: je Zeile `include`, `country`, `city_code` (bei Änderung Stadtname neu aus der Tabelle, Status neu), `descr`, `gw_name`/`if_name` (abweichend vom berechneten → `manual_names = true`; leer → zurück auf Schema, `manual_names = false`), `dup_action`, `vlans` (bei `per_tunnel`); `options.vlan_mode`, `options.vlans`, `options.key_validity_days`. Namen werden mit `vcm_sanitize_name` bereinigt. Für Zeilen ohne manuelle Namen werden die Namen neu berechnet (Standort kann sich geändert haben), dann `vcm_rows_make_unique`.
  - `vcm_batch_errors(array $b): array` – Liste der Fehler, die ein Anlegen verhindern (in 0.3.0 benutzt; in 0.2.0 angezeigt): keine Zeile ausgewählt; Zeile mit `ERROR:`-Warnung; ausgewählte Zeile mit Status `none`; keine VLANs (Modus `same` ohne Auswahl, oder Zeile ohne VLANs bei `per_tunnel`) → Fehler „No VLAN selected for %s.“; ungültige Gültigkeit.

- [ ] **Step 1: Tests** – `batch_create_mixed`: Fixtures `de-fra.conf`, `us_nyc.ovpn`, `random.ovpn`, `ext-ca.ovpn`, `ca.crt` → 4 Zeilen (random mit `include === false`), `ca.crt` als `aux`; `batch_rejects_zip`: `"PK\x03\x04…"` → `rejected`, andere bleiben; `batch_rejects_empty_and_big`: leere Datei und 1 MiB + 1 → beide `rejected`; `batch_twice`: gleicher Name zweimal → zweite `rejected`; `batch_save_load`: speichern, laden → gleicher Inhalt; Dateirechte `0600` (`fileperms & 0777`); `batch_load_rejects_bad_id`: `'../x'` → `null`; `batch_expired`: `created` auf jetzt − 2 Tage → `vcm_batch_load` → `null`, Datei weg; `apply_post_location`: `city_code` → `AMS` ändert Namen zu `…AMS…`; `apply_post_manual_name`: `gw_name 'GW_TEST'` → `manual_names === true`, bleibt bei Standortänderung; leerer Name → zurück auf Schema; `batch_errors`: ohne VLANs → Fehler; mit `vlans ['lan']` und ohne Status-none-Zeile → `[]`.
- [ ] **Step 2–4:** FAIL, implementieren, alle `ok`.
- [ ] **Step 5: Commit** – `Import: Stapel verarbeiten, speichern, Eingaben der Vorschau übernehmen`

### Task 6: Reiter Import (Seite)

**Files:**
- Create: `files/usr/local/www/vpn_vcm_import.php`, `tests/php/import_page_test.php`
- Modify: `vpnclientmanager_i18n.inc` (Reiter `import` → „Import“ zwischen Übersicht und Anbieter; Übersetzungen), `tests/php/_boot.php` (`render_page` mit `$_FILES`: optionaler Parameter `$files = [name => [ ['name','content'] ... ]]`, legt Temp-Dateien an und baut `$_FILES` im PHP-Format für Mehrfach-Upload), `tests/php/_page.php`

**Interfaces:**
- Ablauf (eine Seite, Zustand über `?batch=<id>`):
  1. **Ohne Stapel:** Formular mit `entry` (Select aller Einträge wie `Privado_Home`; vorausgewählt ist `?entry=<id>`, falls angegeben – die Links „Import“ in der Anbieterliste setzen ihn –, sonst der erste Eintrag) und `files[]` (Mehrfach-Upload, `accept=".conf,.ovpn,.crt,.pem,.key,.txt"`). Ohne Einträge Hinweis mit Link zum Reiter Anbieter. Das Formular braucht `enctype="multipart/form-data"` (pfSense `Form`: `$form->setMultipartEncoding()`).
  2. **POST `upload`:** `$_FILES['files']` → Uploads; `vcm_batch_create` + `vcm_batch_save`; Weiterleitung `header('Location: vpn_vcm_import.php?batch=<id>')` (POST/Redirect/GET).
  3. **Vorschau (`?batch=`):** Kopf mit Eintrag, Anbieter, Anzahl Dateien; Liste abgewiesener Dateien mit Grund; Hinweise des Stapels (gemeinsamer WG-Schlüssel, Gültigkeitswarnung, weggefallene VLANs). Tabelle je Zeile: Checkbox `include[i]`, Typ (WG/OVPN), Dateiname, Land (Input 2), Stadtkürzel (Input 2–8), Stadtname (Text), Beschreibung, Gateway-Name, Interface-Name (Inputs), Dublette (Select update/new/skip, nur bei `dup_tunnel`), VLANs (Checkbox-Gruppe, nur bei `per_tunnel`), Warnungen (`ERROR:`-Zeilen rot ohne Präfix). Zeilen mit Status `none` markiert mit Text „Location not detected – import only after confirmation“ und eigener Checkbox. Darunter: VLAN-Modus (Radio *für alle gleich* / *pro Tunnel*), VLAN-Auswahl (Checkboxen aus `vcm_lan_interfaces()` mit Subnetz), Schlüssel-Gültigkeit (Zahl, mit Hinweis).
  4. **POST `refresh`:** `vcm_batch_apply_post` + speichern + Weiterleitung auf die Vorschau.
  5. **POST `cancel`:** `vcm_batch_delete`, zurück zu Schritt 1.
  6. **Button „Create“:** in 0.2.0 deaktiviert (`disabled`) mit Hinweis „Creating tunnels follows in version 0.3.0.“; darüber die Liste aus `vcm_batch_errors()`.
- In der Seite erscheinen keine privaten Schlüssel oder Passwörter, auch nicht in Hidden-Feldern.

- [ ] **Step 1: Tests** (`import_page_test.php`) – `import_tab`: GET zeigt `[Import]` zwischen Übersicht und Anbieter, ohne Einträge Hinweis auf Anbieter; `upload_redirects`: POST `upload` mit Eintrag und `de-fra.conf` + `us_nyc.ovpn` → Ausgabe enthält `Location: vpn_vcm_import.php?batch=` (Stub für `header()` gibt `HEADER: …` aus); `preview_shows_rows`: GET mit `batch` → enthält `GW_WVPNFRA_PRIV`, `GW_OVPNNYC_PRIV`, `de-fra.conf`, und **nicht** den PrivateKey-Text der Fixture; `preview_rejected_listed`: Stapel mit ZIP → Grund sichtbar; `refresh_changes_location`: POST `refresh` mit `city_code[0]=AMS` → danach Vorschau mit `GW_WVPNAMS_PRIV`; `create_disabled`: Vorschau enthält einen deaktivierten Create-Button; `cancel_deletes`: POST `cancel` → Stapel-Datei weg; `bad_batch_id`: `?batch=../../etc` → Fehlermeldung, kein Warning; `german`: deutsche Vorschau ohne fehlende Übersetzungen (`tools/i18n_check.py`).
- [ ] **Step 2–4:** FAIL, implementieren (Stub-Ergänzungen: `header()` kann im CLI nicht abgefangen werden → Seite ruft `vcm_redirect($url)` auf, das in pfSense `header('Location: …'); exit;` ausführt und im Stub `HEADER: Location: …` ausgibt; `Form::setMultipartEncoding()` im Stub), `tests/run.sh` und `tools/i18n_check.py` grün; `tests/serve.sh` und eine Vorschau im Browser ansehen (en/de).
- [ ] **Step 5: Commit** – `Reiter Import: Upload und Vorschau`

### Task 7: Version 0.2.0, Doku, Test auf der Box

**Files:**
- Modify: `vpnclientmanager.inc` (`VCM_VERSION`), `install.sh`, `Makefile` (`PORTVERSION`, neue Dateien im `do-install`), `pkg-plist`, `CHANGELOG.md`, `README.md`, `README.de.md`, `CLAUDE.md` (Dateitabelle), Roadmap (Phase 2 erledigt)

- [ ] **Step 1:** Version und Doku; `tests/run.sh && tools/i18n_check.py` grün (inkl. `plist ok`).
- [ ] **Step 2: Test auf der pfSense (durch den Nutzer)** – Repo per `fetch` holen und `sh install.sh` (wie bei 0.1.0); mit echten Dateien des eigenen Anbieters importieren (WireGuard und OpenVPN gemischt): Typ, Standort, Namen, Dubletten-Erkennung (gleiche Dateien erneut hochladen → erst nach Phase 3 sinnvoll), VLAN-Liste stimmt mit den eigenen VLANs überein, keine Schlüssel im Seitenquelltext (Browser: Seitenquelltext durchsuchen). Rückmeldung: Dateinamen-Muster, die nicht erkannt wurden.
- [ ] **Step 3: Commit, Merge, Push, Release `v0.2.0`** – nach Freigabe durch den Nutzer.
