# Phase 1 – Paketgerüst + Datenmodell: Implementierungsplan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:subagent-driven-development (recommended) or superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Ein installierbares Paket `pfSense-pkg-VPNClientManager` 0.1.0 mit Menü unter VPN. Die Reiter *Übersicht* (noch leer), *Anbieter* (Anbieter + Einträge) und *Einstellungen* funktionieren und speichern in `config.xml`. Dazu kommen ein Test-Harness und der Release-Build.

**Architecture:** Kernlogik als reine PHP-Funktionen in `files/usr/local/pkg/vpnclientmanager*.inc`. Seiten in `files/usr/local/www/vpn_vcm_*.php` bleiben dünn: Eingaben lesen, Kernfunktion aufrufen, ausgeben. Die Daten liegen lesbar als XML unter `installedpackages/vpnclientmanager` (Listen als `…/item`), Zugriff nur über `config_get_path`/`config_set_path`/`write_config`. Tests laufen lokal mit PHP-CLI gegen Stubs der pfSense-Funktionen, nach dem Muster des eigenen Pakets pfsense-limiter-toolkit (`../pfsense-limiter-toolkit/tests/`).

**Tech Stack:** PHP 8 (pfSense CE 2.9.x), pfSense-Paket-XML, FreeBSD `pkg create`, Bash/PHP-CLI für Tests, Python 3 für den i18n-Check, GitHub Actions (vmactions/freebsd-vm) für Releases.

**Spec:** [docs/KONZEPT.md](../../KONZEPT.md) · Roadmap: [2026-12-02-roadmap.md](2026-12-02-roadmap.md)

## Global Constraints

- Zielplattform pfSense CE 2.9.x (Testbox 2.9.1); Release-Pakete für `2.9.0 FreeBSD:16:amd64` und `2.9.1 FreeBSD:16:amd64`.
- Paketname `pfSense-pkg-VPNClientManager`, interner Name `vpnclientmanager`, Repo `betterbitsbites/pfSense-vpn-client-manager`, Lizenz wie Vorbild (Apache 2.0).
- Konfiguration nur über `config_get_path`/`config_set_path`/`config_del_path`/`write_config`, keine Shell-Hacks.
- GUI-Texte englisch im Quelltext, jede sichtbare Zeichenkette über `vcm_t('…')`; deutsche Übersetzung in `vcm_dict_de()`; Sprache folgt `system/language` (beginnt mit `de` → Deutsch).
- Allgemein nutzbar: keine Interface-Namen, Adressen oder Anbieterdaten eines bestimmten Netzes in Code, Doku oder Tests (Test-Stubs nutzen erfundene Werte).
- Kennung angelegter Objekte: `[VCM:<tunnel-id>]` am Anfang der Beschreibung.
- Namen (Tunnel/Gateway): nur `[A-Za-z0-9_]`.
- Version steht an drei Stellen: `VCM_VERSION` in `vpnclientmanager.inc`, `VERSION=` in `install.sh`, `PORTVERSION` im `Makefile`; dazu CHANGELOG-Eintrag.
- Deinstallation entfernt nichts aus `config.xml` und keine angelegten Objekte (Grundprinzip „nichts löschen, was noch benutzt wird“).
- Commits ohne `Claude-Session:`-Zeilen.

## Review Focus

1. **Liste mit genau einem Element / leere Liste in config.xml.** pfSense liest `<item>` immer als Liste, eine leere Liste kann aber als `''` oder als fehlender Schlüssel zurückkommen. Erwartung: `vcm_list_get()` liefert immer ein Array von Arrays. Test in Task 3 (`list_get_normalizes`).
2. **Frische Installation ohne jeden `installedpackages/vpnclientmanager`-Knoten** oder ein älterer Knoten mit fehlenden Schlüsseln. Erwartung: alle Getter liefern Defaults, keine PHP-Warnings. Test in Task 3 (`settings_defaults_on_empty_config`).
3. **Anbieter/Eintrag löschen, solange etwas daran hängt.** Erwartung: Löschen wird mit Begründung verweigert (Anbieter mit Einträgen, Eintrag mit Tunneln). Tests in Task 4.
4. **Namen aus Sonderzeichen/Umlauten/nur Ziffern** (`"Privado Zürich #2"`, `"123"`, `"___"`). Erwartung: gültiger, nicht leerer Name, beginnt mit Buchstabe, max. 31 Zeichen. Test in Task 3 (`sanitize_name_*`).
5. **Kaputte Zeilen in der eigenen Kürzeltabelle** (`FRA Frankfurt`, `=Berlin`, `TOOLONGCODE1=X`). Erwartung: gültige Zeilen werden übernommen, ungültige als Fehler mit Zeilennummer gemeldet, nichts wird gespeichert, solange Fehler bestehen. Test in Task 5.

---

## Dateistruktur

| Datei | Verantwortung |
|---|---|
| `files/usr/local/pkg/vpnclientmanager.inc` | Kern: Konstanten, Listen-Helfer, IDs, Namensbereinigung, Marker, Einstellungen, Anbieter, Einträge, Tunnel-Datensätze (nur Lesen), Install/Deinstall |
| `files/usr/local/pkg/vpnclientmanager_i18n.inc` | `vcm_lang()`, `vcm_t()`, `vcm_dict_de()`, `vcm_tabs()` |
| `files/usr/local/pkg/vpnclientmanager_providers.json` | Eingebaute Anbieterwerte (Kürzel, Endpoint-Domains, Schlüssel-Laufzeit, Hinweis, Quelle) |
| `files/usr/local/pkg/vpnclientmanager_locations.inc` | Eingebaute Standort-Kürzel (Flughafen-/Metropolcodes → Stadt), Ländercodes, Parser für die eigene Tabelle |
| `files/usr/local/pkg/vpnclientmanager.xml` | Paket-XML: Menü VPN › VPN Client Manager, Install/Deinstall-Hooks |
| `files/usr/local/share/pfSense-pkg-VPNClientManager/info.xml` | Paket-Info |
| `files/etc/inc/priv/vpnclientmanager.priv.inc` | Privileg `page-vpn-vpnclientmanager` (match `vpn_vcm_*`) |
| `files/usr/local/www/vpn_vcm_overview.php` | Reiter Übersicht (Phase 1: Hinweis „noch keine Tunnel“, Liste der Einträge) |
| `files/usr/local/www/vpn_vcm_providers.php` | Reiter Anbieter: Anbieter und Einträge anlegen, bearbeiten, löschen |
| `files/usr/local/www/vpn_vcm_settings.php` | Reiter Einstellungen |
| `Makefile`, `pkg-plist` | Port-Form (wie FreeBSD-Port für pfSense-Pakete) |
| `install.sh`, `uninstall.sh` | Bau mit `pkg create` auf der pfSense und Installation; `--build <ABI> <file>` nur bauen |
| `tools/build_release.sh`, `tools/release_targets.txt`, `.github/workflows/release.yml` | Release-Assets pro pfSense-Version |
| `tools/i18n_check.py`, `tools/plist_check.sh` | Fehlende Übersetzungen; `pkg-plist` ↔ `files/` |
| `tests/run.sh`, `tests/setup.sh`, `tests/serve.sh`, `tests/stubs/*`, `tests/php/_boot.php`, `tests/php/*_test.php` | Test-Harness |
| `README.md`, `README.de.md`, `CHANGELOG.md`, `LICENSE`, `.gitignore` | Doku |

## Datenmodell (`installedpackages/vpnclientmanager`)

```
settings/
  naming_method        filename | endpoint | prefix          (Default: filename)
  name_prefix          string                                 (Default: VPN)
  type_suffix          '' | on   (hängt _WG / _OVPN an)       (Default: '')
  location_codes       Freitext, eine Zeile "CODE=Stadt"      (Default: '')
  provider_values_url  URL oder ''                            (Default: '')
  gw_template          Vorlage Gateway-Name                   (Default: GW_{T}VPN{LOC}_{SHORT})
  if_template          Vorlage Interface-Name                 (Default: I_{T}VPN{LOC}_{SHORT})
  update_interval      off | daily | weekly | monthly         (Default: weekly)
counters/ p, e, t      zuletzt vergebene Nummer je Art
providers/item[]       id(p<N>), name, short, pattern, notes
entries/item[]         id(e<N>), provider, suffix, ovpn_user, ovpn_pass,
                       wg_privkey, wg_address, key_validity_days, expiry_date (YYYY-MM-DD),
                       warn_mode (off|days|date), warn_days, last_vlans (Komma-Liste Interface-Keys),
                       last_vlans_mode (same|per_tunnel)
tunnels/item[]         (ab Phase 3 befüllt) id(t<N>), entry, type (wg|ovpn), filename, name,
                       country, city, wg_tun, ovpn_vpnid, if_key, gw_name, monitor_ip,
                       vlans (Komma-Liste), imported (Unix-Zeit), key_date (Unix-Zeit)
```

Verschachtelte Listen werden als Komma-Strings gespeichert, damit kein weiterer XML-Listentag nötig ist.

---

### Task 1: Test-Harness und Lint

**Files:**
- Create: `tests/run.sh`, `tests/setup.sh`, `tests/stubs/guiconfig.inc`, `tests/stubs/head.inc`, `tests/stubs/foot.inc`, `tests/php/_boot.php`, `tests/php/harness_test.php`, `tests/README.md`, `.gitignore`

**Interfaces:**
- Produces: `tests/run.sh` (Lint aller `files/**/*.php|*.inc`, dann jedes `tests/php/[!_]*_test.php`; steht in Zeile 2 eines Tests `// env: VCM_LANG=de_DE`, setzt run.sh diese Variable für den Lauf; Exit ≠ 0 bei `FAIL`, `PHP Warning|Notice|Fatal|Parse`). `tests/setup.sh` kopiert Pakete nach `tests/.work` und ersetzt per `sed` die Pfade `/usr/local/pkg/vpnclientmanager*.inc` → `.work/…` und `/var/db/`, `/var/run/` → `.work/db/`, `.work/run/`. `_boot.php` stellt `check(bool $cond, string $msg): void` und `render_page(string $page, array $post = [], array $get = [], array $config = null): string` bereit. `render_page` startet einen PHP-Subprozess, setzt `$_SERVER['REQUEST_METHOD']`, `$_POST`, `$_GET`, lädt optional eine Config als JSON (Env `CFG`), bindet die Seite ein und gibt die Ausgabe einschließlich der `WRITE_CONFIG:`-Zeilen zurück.
- Stub `guiconfig.inc` (nach `../pfsense-limiter-toolkit/tests/stubs/guiconfig.inc`): `$config` mit `system/language` aus Env `VCM_LANG` (Default `en_US`), Interfaces `wan, lan, opt1 (IOT), opt2 (GUEST)`; Funktionen `config_get_path`, `config_set_path`, `config_del_path`, `write_config` (gibt `WRITE_CONFIG: <msg>` aus), `print_input_errors`, `print_info_box`, `display_top_tabs`, `get_configured_interface_with_descr`, `gettext`, `htmlspecialchars` ist eingebaut. `head.inc`/`foot.inc` geben `<html>`/`</html>` aus.

- [ ] **Step 1: Harness-Test schreiben** – `tests/php/harness_test.php`: `check(config_get_path('system/language') === 'en_US', 'stub config loaded')`; `config_set_path('a/b', 'x'); check(config_get_path('a/b') === 'x', 'set/get roundtrip')`; `config_del_path('a/b'); check(config_get_path('a/b', 'd') === 'd', 'del')`.
- [ ] **Step 2: `tests/run.sh` ausführen** – Erwartung: schlägt fehl, solange Stub/Boot fehlen.
- [ ] **Step 3: Harness, Stubs, `.gitignore` (`tests/.work/`, `dist/`, `CLAUDE.local.md`) anlegen.**
- [ ] **Step 4: `tests/run.sh`** – Erwartung: `lint ok`, `ok   stub config loaded`, `all tests passed`.
- [ ] **Step 5: Commit** – `git commit -m "Test-Harness mit pfSense-Stubs"`

### Task 2: i18n

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager_i18n.inc`, `tools/i18n_check.py`, `tests/php/i18n_test.php`, `tests/php/i18n_de_test.php`

**Interfaces:**
- Produces: `vcm_lang(): string` (`'de'|'en'`, Cache pro Request; `system/language` beginnt mit `de`, Groß-/Kleinschreibung egal → `de`), `vcm_t(string $en, ...$args): string` (Übersetzung, danach `vsprintf` nur wenn `$args` nicht leer), `vcm_dict_de(): array`, `vcm_tabs(string $active): void` (ruft `display_top_tabs` mit den Reitern in der Reihenfolge des Konzepts; in Phase 1 nur `overview` → `/vpn_vcm_overview.php` „Overview“, `providers` → `/vpn_vcm_providers.php` „Providers“, `settings` → `/vpn_vcm_settings.php` „Settings“; spätere Phasen fügen ihre Reiter an der richtigen Stelle ein).
- `tools/i18n_check.py`: nach `../pfsense-limiter-toolkit/tools/i18n_check.py`, sucht `vcm_t('…')`/`vcm_t("…")` in `files/**`, meldet Texte ohne Eintrag in `vcm_dict_de()`, Exit 1 bei Fehlenden.

- [ ] **Step 1: Test schreiben** – `i18n_test.php` (EN) und `i18n_de_test.php` (Zeile 2: `// env: VCM_LANG=de_DE`). EN: `check(vcm_t('Settings') === 'Settings', 'en passthrough')`, `check(vcm_t('%d tunnels', 3) === '3 tunnels', 'sprintf')`. DE: `check(vcm_t('Settings') === 'Einstellungen', 'de dict')`, `check(vcm_t('%d tunnels', 3) === '3 Tunnel', 'de sprintf')`. Tabs: Ausgabe von `vcm_tabs('settings')` per Output-Buffer enthält `[Settings]` bzw. `[Einstellungen]` (aktiver Reiter in Klammern laut Stub).
- [ ] **Step 2: Test ausführen** – Erwartung: FAIL (`vcm_t` undefined).
- [ ] **Step 3: `vpnclientmanager_i18n.inc` und `tools/i18n_check.py` implementieren.**
- [ ] **Step 4: `tests/run.sh && tools/i18n_check.py`** – Erwartung: alles ok, keine fehlenden Übersetzungen.
- [ ] **Step 5: Commit** – `git commit -m "i18n: vcm_t, deutsches Wörterbuch, Reiter"`

### Task 3: Kern – Listen, IDs, Namen, Marker, Einstellungen

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager.inc`, `tests/php/core_test.php`, `tests/php/settings_test.php`

**Interfaces:**
- Produces:
  - `const VCM_VERSION = '0.1.0'; const VCM_CFG = 'installedpackages/vpnclientmanager';`
  - `vcm_list_get(string $key): array` – liest `VCM_CFG/<key>/item`, liefert `array_values` aller Array-Elemente; `''`, `null` und fehlende Schlüssel → `[]`.
  - `vcm_list_set(string $key, array $rows): void` – schreibt `VCM_CFG/<key>/item` (leere Liste → `config_del_path` des Knotens `<key>`).
  - `vcm_next_id(string $kind): string` – `$kind` ∈ `p|e|t`, erhöht `VCM_CFG/counters/<kind>`, liefert z. B. `'e3'`. IDs werden nie wiederverwendet.
  - `vcm_sanitize_name(string $s, int $max = 31): string` – Umlaute transliterieren (`ä→ae`, `ö→oe`, `ü→ue`, `ß→ss`, Rest per `iconv('UTF-8','ASCII//TRANSLIT')`), alles außer `[A-Za-z0-9_]` → `_`, Mehrfach-`_` zusammenfassen, `_` an den Rändern entfernen; leer oder beginnt mit Ziffer → Präfix `VPN_`; auf `$max` kürzen und danach Rand-`_` erneut entfernen. (Die 31 Zeichen sind die angenommene Grenze für Gateway-Namen; beim Test auf der Box prüfen, siehe Task 8.)
  - `vcm_marker(string $tid): string` → `"[VCM:$tid]"`; `vcm_marker_parse(string $descr): ?string` → Tunnel-ID, wenn `$descr` mit `[VCM:t<Ziffern>]` beginnt, sonst `null`.
  - `vcm_settings_defaults(): array`, `vcm_settings(): array` (Defaults gemerged mit gespeicherten Werten, unbekannte Schlüssel verworfen), `vcm_settings_validate(array $in): array` (Liste von Fehlertexten über `vcm_t`; prüft Enum-Werte, `name_prefix` nicht leer und nach Bereinigung unverändert, URL leer oder `http(s)://…` per `filter_var`, `location_codes` per `vcm_location_parse_user` aus Task 5 – bis dahin nur Typprüfung), `vcm_settings_save(array $s): void` (speichert nur bekannte Schlüssel, `write_config('VPN Client Manager: settings saved')`).
  - `vcm_tunnels(): array` = `vcm_list_get('tunnels')` (in Phase 1 nur gelesen).
  - `vcm_name_render(string $tpl, array $vars, int $max = 31): string` – ersetzt `{T}`, `{LOC}`, `{SHORT}` (fehlende Variable → leer), danach `vcm_sanitize_name($s, $max)`.
  - `vcm_name_unique(string $name, array $taken, int $max = 31): string` – Vergleich ohne Groß-/Kleinschreibung; ist `$name` vergeben, wird `2`, `3`, … angehängt, die Basis vorher so gekürzt, dass das Ergebnis `$max` nicht überschreitet.
  - Settings-Validierung: `gw_template`/`if_template` nicht leer, nur `[A-Za-z0-9_]` und Platzhalter `{T}`, `{LOC}`, `{SHORT}`, müssen `{LOC}` enthalten.

- [ ] **Step 1: Tests schreiben**
  - `core_test.php`:
    - `list_get_normalizes`: `config_set_path(VCM_CFG.'/providers', '')` → `vcm_list_get('providers') === []`; fehlender Knoten → `[]`; ein Element `['item'=>[['id'=>'p1']]]` → `count === 1`.
    - `list_set_empty_removes`: nach `vcm_list_set('providers', [])` ist `config_get_path(VCM_CFG.'/providers')` `null`.
    - `next_id`: zweimal `vcm_next_id('e')` → `'e1'`, `'e2'`; `vcm_next_id('p')` → `'p1'`.
    - `sanitize_name_*`: `'Privado Zürich #2'` → `'Privado_Zuerich_2'`; `'123'` → `'VPN_123'`; `'___'` → `'VPN'`; `'de-fra.wg'` → `'de_fra_wg'`; `str_repeat('a', 40)` → Länge 31.
    - `name_render`: `vcm_name_render('GW_{T}VPN{LOC}_{SHORT}', ['T'=>'W','LOC'=>'FRA','SHORT'=>'PRIV']) === 'GW_WVPNFRA_PRIV'`; `vcm_name_render('I_{T}VPN{LOC}_{SHORT}', ['T'=>'O','LOC'=>'DE','SHORT'=>'PRIV']) === 'I_OVPNDE_PRIV'`; ohne `SHORT` → `'GW_WVPNFRA'`.
    - `name_unique`: `vcm_name_unique('GW_WVPNFRA_PRIV', ['gw_wvpnfra_priv']) === 'GW_WVPNFRA_PRIV2'`; mit zusätzlich `'GW_WVPNFRA_PRIV2'` vergeben → `'GW_WVPNFRA_PRIV3'`; frei → unverändert; 31 Zeichen langer vergebener Name → Ergebnis Länge 31, endet auf `2`.
    - `marker`: `vcm_marker('t12') === '[VCM:t12]'`; `vcm_marker_parse('[VCM:t12] Privado') === 't12'`; `vcm_marker_parse('x [VCM:t12]') === null`; `vcm_marker_parse('[VCM:12]') === null`.
  - `settings_test.php`:
    - `settings_defaults_on_empty_config`: ohne Knoten liefert `vcm_settings()` genau die Defaults aus dem Datenmodell (`naming_method === 'filename'`, `update_interval === 'weekly'`, …).
    - `settings_partial_merge`: gespeichert nur `name_prefix = 'NET'` → `vcm_settings()['name_prefix'] === 'NET'`, Rest Defaults.
    - `settings_validate`: `gw_template = 'GW_{T}VPN'` (ohne `{LOC}`) → 1 Fehler; `if_template = 'I-{LOC}'` → 1 Fehler; `naming_method = 'foo'` → 1 Fehler; `provider_values_url = 'ftp://x'` → 1 Fehler; `name_prefix = 'a b'` → 1 Fehler; Defaults → 0 Fehler.
    - `settings_save_writes_config`: Ausgabe enthält `WRITE_CONFIG: VPN Client Manager: settings saved`; ein unbekannter Schlüssel `evil` landet nicht in `config_get_path(VCM_CFG.'/settings')`.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL (Funktionen undefiniert).
- [ ] **Step 3: Funktionen in `vpnclientmanager.inc` implementieren** (bindet `vpnclientmanager_i18n.inc` ein).
- [ ] **Step 4: `tests/run.sh`** – Erwartung: alle `ok`.
- [ ] **Step 5: Commit** – `git commit -m "Kern: Listen, IDs, Namen, Marker, Einstellungen"`

### Task 4: Anbieter und Einträge

**Files:**
- Modify: `files/usr/local/pkg/vpnclientmanager.inc`
- Create: `tests/php/providers_test.php`

**Interfaces:**
- Consumes: `vcm_list_get`, `vcm_list_set`, `vcm_next_id`, `vcm_sanitize_name`, `vcm_tunnels` (Task 3).
- Produces:
  - `vcm_providers(): array`, `vcm_provider(string $id): ?array`.
  - `vcm_provider_validate(array $p): array` – `name` nicht leer, bereinigt gleich Eingabe (es wird Teil des Eintragsnamens), eindeutig (ohne Beachtung der Groß-/Kleinschreibung, eigener Datensatz ausgenommen); `short` 2–6 Zeichen `[A-Za-z0-9]`, eindeutig; `pattern` leer oder gültige PCRE (`@preg_match` ≠ `false`).
  - `vcm_provider_save(array $p): string` – ohne `id` neu (`vcm_next_id('p')`), sonst ersetzen; Felder `id, name, short, pattern, notes` (`short` wird groß geschrieben gespeichert); `write_config`; gibt ID zurück. Validierung macht der Aufrufer.
  - `vcm_provider_delete(string $id): array` – Fehlerliste; verweigert, wenn Einträge mit `provider === $id` existieren („Provider %s still has %d entries.“).
  - `vcm_entries(?string $provider = null): array`, `vcm_entry(string $id): ?array`.
  - `vcm_entry_name(array $e): string` → `<Anbietername>_<suffix>`.
  - `vcm_entry_validate(array $e): array` – Anbieter existiert; `suffix` nicht leer, bereinigt gleich Eingabe; Eintragsname eindeutig; `key_validity_days` leer oder Ganzzahl ≥ 0; `expiry_date` leer oder `YYYY-MM-DD` gültig; `warn_mode` ∈ `off|days|date`; bei `days` ist `warn_days` Ganzzahl ≥ 1, bei `date` ist `expiry_date` gesetzt.
  - `vcm_entry_save(array $e): string` – Felder laut Datenmodell; leeres `ovpn_pass` beim Bearbeiten behält das gespeicherte Passwort (Formular zeigt es nie an); `write_config`.
  - `vcm_entry_delete(string $id): array` – verweigert, wenn `vcm_tunnels()` Datensätze mit `entry === $id` hat („Entry %s is still used by %d tunnels.“).

- [ ] **Step 1: Tests schreiben** (`providers_test.php`)
  - `provider_crud`: speichern → `vcm_providers()` hat 1 Element mit `id === 'p1'`; bearbeiten mit `id` ändert `notes`, Anzahl bleibt 1.
  - `provider_short`: `short 'priv'` gespeichert als `'PRIV'`; `short 'P'` → Fehler; zweiter Anbieter mit `short 'PRIV'` → Fehler.
  - `provider_validate`: leerer Name → Fehler; `'Pri vado'` → Fehler; Duplikat `'privado'` zu bestehendem `'Privado'` → Fehler; Pattern `'(['` → Fehler; Pattern `'/^(\w\w)-(\w+)/'` → kein Fehler.
  - `entry_crud_and_name`: Eintrag `suffix 'Home'` zu `p1` → `vcm_entry_name(...) === 'Privado_Home'`.
  - `entry_password_kept`: speichern mit `ovpn_pass 'secret'`, erneut speichern mit `ovpn_pass ''` → gespeichert bleibt `'secret'`.
  - `entry_validate`: `warn_mode 'days'` ohne `warn_days` → Fehler; `expiry_date '2026-02-30'` → Fehler; `key_validity_days '-1'` → Fehler.
  - `delete_blocked_while_used`: `vcm_provider_delete('p1')` mit 1 Eintrag → 1 Fehler, Anbieter bleibt; Tunnel-Datensatz `['id'=>'t1','entry'=>'e1']` per `vcm_list_set('tunnels', …)` → `vcm_entry_delete('e1')` liefert 1 Fehler; ohne Tunnel → `[]` und Eintrag weg; danach `vcm_provider_delete('p1')` → `[]`.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL.
- [ ] **Step 3: Implementieren.**
- [ ] **Step 4: `tests/run.sh`** – Erwartung: alle `ok`.
- [ ] **Step 5: Commit** – `git commit -m "Anbieter und Einträge mit Löschschutz"`

### Task 5: Standort-Kürzeltabelle

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager_locations.inc`, `tests/php/locations_test.php`
- Modify: `files/usr/local/pkg/vpnclientmanager.inc` (`vcm_settings_validate` nutzt den Parser)

**Interfaces:**
- Produces:
  - `vcm_location_builtin(): array` – Kürzel (Großbuchstaben) → Stadt (englisch). Vorbefüllt mit IATA-Flughafen- und Metropolcodes der Städte, in denen große VPN-Anbieter Server betreiben (mindestens 150 Einträge; Metropolcodes wie `LON`, `NYC`, `PAR`, `STO`, `TYO`, `MIL`, `WAS`, `CHI` stehen neben den Flughafencodes).
  - `vcm_country_names(): array` – ISO-3166-1-alpha-2 → englischer Name, vollständig; zusätzlich `UK` → `United Kingdom`.
  - `vcm_location_parse_user(string $text): array` → `['table' => [CODE => Stadt], 'errors' => [Text mit Zeilennummer]]`. Format: eine Zeile `CODE=Stadt`, `#` beginnt einen Kommentar, Leerzeilen ignoriert; CODE 2–8 Zeichen `[A-Za-z0-9]` (wird groß geschrieben), Stadt nicht leer.
  - `vcm_location_table(): array` – eingebaute Tabelle, überschrieben/ergänzt durch die gültigen Zeilen aus `vcm_settings()['location_codes']`.
  - `vcm_location_city(string $code): ?string`, `vcm_country_name(string $iso2): ?string` (beide ohne Beachtung der Groß-/Kleinschreibung).

- [ ] **Step 1: Tests schreiben** (`locations_test.php`)
  - `builtin`: `vcm_location_city('fra') === 'Frankfurt'`, `'AMS'` → `'Amsterdam'`, `'LON'` → `'London'`, `'NYC'` → `'New York'`, `'ZRH'` → `'Zurich'`; `count(vcm_location_builtin()) >= 150`.
  - `countries`: `'de'` → `'Germany'`, `'UK'` und `'GB'` → `'United Kingdom'`, `'CH'` → `'Switzerland'`, `'XX'` → `null`.
  - `parse_user_errors`: Text `"# own\nFRA=Frankfurt am Main\nFRA Frankfurt\n=Berlin\nTOOLONGCODE1=X\nmuc=Munich\n"` → `table === ['FRA'=>'Frankfurt am Main','MUC'=>'Munich']`, `count(errors) === 3`, erster Fehler enthält `'3'` (Zeilennummer).
  - `user_overrides_builtin`: Einstellung `location_codes = "FRA=Frankfurt am Main"` → `vcm_location_city('FRA') === 'Frankfurt am Main'`.
  - `settings_validate_codes`: `vcm_settings_validate` mit fehlerhafter Tabelle liefert die Fehler des Parsers.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL.
- [ ] **Step 3: Implementieren.**
- [ ] **Step 4: `tests/run.sh`** – Erwartung: alle `ok`.
- [ ] **Step 5: Commit** – `git commit -m "Standort-Kürzeltabelle mit eigener Erweiterung"`

### Task 5b: Eingebaute Anbieterwerte

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager_providers.json`, `tests/php/provider_values_test.php`
- Modify: `files/usr/local/pkg/vpnclientmanager.inc`

**Interfaces:**
- Format laut Konzept („Geklärte Fragen“), je Anbieter: `id`, `names` (Liste), `short` (2–6 Zeichen, eindeutig), `endpoint_domains` (Liste, Suffix-Vergleich), `key_validity_days` (int ≥ 0 oder `null`), `expiry_date_in_config` (bool), `note` (englisch), `confidence` (`official|community|unknown`), `sources` (URL-Liste).
- Inhalt: die bekanntesten Anbieter (mindestens Mullvad, Proton VPN, NordVPN, Surfshark, ExpressVPN, Private Internet Access, CyberGhost, IVPN, Windscribe, AirVPN, hide.me, PureVPN, IPVanish, PrivadoVPN, TorGuard, Perfect Privacy, AzireVPN) mit den recherchierten Werten; Unbelegtes bleibt `null` mit `confidence: unknown`.
- Produces: `vcm_provider_values(): array` (eingebaute Liste; ab Phase 7 überlagert durch die URL-Liste), `vcm_provider_values_validate(array $doc): array` (Fehlerliste: `version === 1`, Pflichtfelder, Typen, eindeutige `id`/`short`), `vcm_provider_value_find(string $name, string $endpoint_host = ''): ?array` (Treffer über `names` ohne Groß-/Kleinschreibung oder Endpoint-Host mit Suffix `.<domain>` bzw. gleich `<domain>`).
- Anbieter-Formular (Task 6): Beim Anlegen wird `short` aus `vcm_provider_value_find($name)` vorbelegt; die Anbieterliste zeigt Laufzeit und Hinweis der bekannten Werte.

- [ ] **Step 1: Tests schreiben** – `builtin_valid`: `vcm_provider_values_validate(json_decode(file_get_contents(<json>), true)) === []`, mindestens 17 Anbieter; `find_by_name`: `'privadovpn'` und `'Privado'` → `short === 'PRIV'`; `find_by_endpoint`: `('', 'de-fra.prod.surfshark.com')` → `id === 'surfshark'`, `key_validity_days === 7`; `('', 'evilsurfshark.com')` → `null`; `hideme_per_connection`: `key_validity_days === 0`; `validate_rejects`: doppelte `short` → Fehler, `key_validity_days: "7"` (String) → Fehler.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL.
- [ ] **Step 3: JSON und Funktionen anlegen.**
- [ ] **Step 4: `tests/run.sh`** – Erwartung: alle `ok`.
- [ ] **Step 5: Commit** – `git commit -m "Eingebaute Anbieterwerte"`

### Task 6: GUI-Seiten Übersicht, Anbieter, Einstellungen

**Files:**
- Create: `files/usr/local/www/vpn_vcm_overview.php`, `files/usr/local/www/vpn_vcm_providers.php`, `files/usr/local/www/vpn_vcm_settings.php`, `tests/php/pages_test.php`, `tests/serve.sh`
- Modify: `tests/setup.sh` (Seiten mitkopieren), `files/usr/local/pkg/vpnclientmanager_i18n.inc` (Übersetzungen)

**Interfaces:**
- Consumes: alle Funktionen aus Task 2–5.
- Seitenaufbau wie pfSense-Seiten: `require_once('guiconfig.inc')`, Paket-`.inc`, `$pgtitle = [vcm_t('VPN'), vcm_t('VPN Client Manager'), vcm_t('<Reiter>')]`, `include('head.inc')`, `vcm_tabs()`, Formulare mit pfSense-Form-Klassen (`Form`, `Form_Section`, `Form_Input`, `Form_Select`, `Form_Checkbox`, `Form_Textarea`) – in den Stubs als minimale Klassen nachgebildet, die Name, Label und Wert als HTML ausgeben.
- **Übersicht:** Hinweis „No managed tunnels yet. Import VPN files to get started.“; darunter Tabelle der Einträge (Eintragsname, Anbieter, Anzahl Tunnel = 0).
- **Anbieter:** Tabelle Anbieter → Einträge darunter, Aktionen Bearbeiten/Löschen; Formular `?act=provider[&id=]` und `?act=entry[&id=]&provider=`; POST `save_provider` / `save_entry` / `delete_provider` / `delete_entry` → Validierung → Fehler mit `print_input_errors` oder speichern + `print_info_box`. Passwortfeld vom Typ `password`, immer leer gerendert, Hilfetext „Leave empty to keep the stored password.“. Die Felder `last_vlans`/`last_vlans_mode` erscheinen nicht im Formular (setzt der Import).
- **Einstellungen:** Felder laut Datenmodell; `location_codes` als Textarea mit Hilfetext zum Format; darunter einklappbar die eingebaute Tabelle (nur lesend). POST `save` → `vcm_settings_validate` → `vcm_settings_save`.

- [ ] **Step 1: Tests schreiben** (`pages_test.php`, nutzt `render_page`)
  - `pages_render`: jede der drei Seiten per GET → Ausgabe ohne `PHP Warning|Notice`, enthält Reiterleiste mit `[Overview]`/`[Providers]`/`[Settings]` an der jeweils richtigen Stelle.
  - `settings_post_ok`: POST `save=1, naming_method=prefix, name_prefix=NET, update_interval=daily, …` → Ausgabe enthält `WRITE_CONFIG:`.
  - `settings_post_invalid`: POST `naming_method=foo` → enthält `ERRORS:`, kein `WRITE_CONFIG:`.
  - `provider_post_and_entry`: POST `save_provider=1, name=Privado` → `WRITE_CONFIG:`; mit Config aus dem vorigen Lauf (Stub gibt nach `write_config` die Config als JSON in die Datei aus Env `CFG_OUT` aus) POST `save_entry=1, provider=p1, suffix=Home` → `WRITE_CONFIG:`; GET Übersicht zeigt `Privado_Home`.
  - `password_never_rendered`: Config mit Eintrag `ovpn_pass=secret` → GET `?act=entry&id=e1` enthält nicht `secret`.
  - `delete_entry_blocked`: Config mit Tunnel auf `e1` → POST `delete_entry=1, id=e1` → `ERRORS:` und kein `WRITE_CONFIG:`.
  - `german`: mit `VCM_LANG=de_DE` enthält die Einstellungsseite `Einstellungen`.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL.
- [ ] **Step 3: Seiten, Form-Stubs und `tests/serve.sh` (PHP-Built-in-Server auf `127.0.0.1:8765` mit `tests/.work` als Root) implementieren; Übersetzungen ergänzen.**
- [ ] **Step 4: `tests/run.sh && tools/i18n_check.py`** – Erwartung: alle `ok`, keine fehlenden Übersetzungen. Zusätzlich `tests/serve.sh` starten und die drei Seiten im Browser ansehen (en und de).
- [ ] **Step 5: Commit** – `git commit -m "GUI: Übersicht, Anbieter, Einstellungen"`

### Task 7: Paketdateien, Build und Release

**Files:**
- Create: `files/usr/local/pkg/vpnclientmanager.xml`, `files/usr/local/share/pfSense-pkg-VPNClientManager/info.xml`, `files/etc/inc/priv/vpnclientmanager.priv.inc`, `Makefile`, `pkg-plist`, `install.sh`, `uninstall.sh`, `tools/build_release.sh`, `tools/release_targets.txt`, `tools/plist_check.sh`, `.github/workflows/release.yml`, `LICENSE`
- Modify: `files/usr/local/pkg/vpnclientmanager.inc` (Install/Deinstall), `tests/run.sh` (ruft `tools/plist_check.sh`)
- Test: `tests/php/install_test.php`

**Interfaces:**
- Vorlage jeweils die gleichnamigen Dateien in `../pfsense-limiter-toolkit/` (Namen ersetzt: `ShaperClassGen` → `VPNClientManager`, `shaperclassgen` → `vpnclientmanager`).
- `vpnclientmanager.xml`: `<name>vpnclientmanager</name>`, `<version>%%PKGVERSION%%</version>`, `<include_file>/usr/local/pkg/vpnclientmanager.inc</include_file>`, ein `<menu>`: Name `VPN Client Manager`, Section `VPN`, URL `/vpn_vcm_overview.php`; Hooks `vcm_install();` / `vcm_deinstall();`.
- `info.xml`: Kategorie `Security`, `configurationfile` `vpnclientmanager.xml`.
- `priv.inc`: `page-vpn-vpnclientmanager`, Name „WebCfg - VPN: VPN Client Manager“, match `vpn_vcm_*`.
- `vcm_install(): void` – legt fehlende Settings mit Defaults an (bestehende bleiben unverändert), `write_config` nur, wenn sich etwas geändert hat. `vcm_deinstall(): void` – ändert nichts an der Config, schreibt nur einen Syslog-Hinweis (`log_error`), dass angelegte Tunnel und Einstellungen erhalten bleiben.
- `Makefile`: Port-Form (`PORTNAME= pfSense-pkg-VPNClientManager`, `PORTVERSION= 0.1.0`, `CATEGORIES= security`, `do-install` kopiert `files/` nach `${STAGEDIR}`, `%%PKGVERSION%%` per `${REINPLACE_CMD}`).
- `pkg-plist`: alle Dateien unter `files/` als Pfade ohne `/usr/local/`-Präfix, wo FreeBSD-Ports das erwarten (`pkg/…`, `www/…`, `share/…`), und `/etc/inc/priv/…` absolut.
- `tools/plist_check.sh`: vergleicht die sortierte Dateiliste aus `files/` mit `pkg-plist` (nach derselben Präfix-Regel) und gibt Unterschiede aus; Exit 1 bei Abweichung.
- `install.sh`: `VERSION="0.1.0"`, baut mit `pkg create` (wie Vorbild), Ausgabe am Ende: `GUI: VPN > VPN Client Manager`.
- `tools/release_targets.txt`: `2.9.0 FreeBSD:16:amd64` und `2.9.1 FreeBSD:16:amd64`; Asset-Name `pfSense-<version>-pkg-VPNClientManager.pkg`.

- [ ] **Step 1: Tests schreiben** – `install_test.php`: `install_on_empty` → nach `vcm_install()` existiert `VCM_CFG/settings` mit Defaults, Ausgabe enthält `WRITE_CONFIG:`; `install_keeps_settings` → bestehende `name_prefix = 'NET'` bleibt, kein zweites `WRITE_CONFIG:` bei unverändertem Stand; `deinstall_keeps_config` → nach `vcm_deinstall()` ist `config_get_path(VCM_CFG)` unverändert, kein `WRITE_CONFIG:`. Dazu `tools/plist_check.sh` in `tests/run.sh`.
- [ ] **Step 2: Tests ausführen** – Erwartung: FAIL.
- [ ] **Step 3: Paketdateien, Hooks, Build-Skripte, Workflow anlegen.**
- [ ] **Step 4: `tests/run.sh`** – Erwartung: `plist ok`, alle `ok`. Zusätzlich `xmllint --noout files/usr/local/pkg/vpnclientmanager.xml files/usr/local/share/pfSense-pkg-VPNClientManager/info.xml` ohne Fehler, falls xmllint vorhanden.
- [ ] **Step 5: Commit** – `git commit -m "Paketdateien, install.sh, Release-Build"`

### Task 8: Doku, Version 0.1.0, Test auf der echten pfSense

**Files:**
- Create: `CHANGELOG.md`, `README.de.md`
- Modify: `README.md`, `CLAUDE.md` (Abschnitte „Files“, „Testing“ wie im Vorbild ergänzen)

- [ ] **Step 1: README (en/de) mit Installation (`fetch` des Release-Pakets + `pkg add`, alternativ `sh install.sh`), Status „Phase 1“, CHANGELOG 0.1.0.**
- [ ] **Step 2: `tests/run.sh && tools/i18n_check.py`** – Erwartung: alles grün.
- [ ] **Step 3: Test auf der pfSense 2.9.1 (durch den Nutzer, Anleitung liefern)**
  1. Repo auf die Box kopieren, `sh install.sh` als root → Ausgabe endet mit `GUI: VPN > VPN Client Manager`.
  2. Menü VPN › VPN Client Manager öffnet die Übersicht; Reiter Anbieter/Einstellungen erreichbar.
  3. Anbieter `Testanbieter` + Eintrag `Home` anlegen; Einstellungen ändern; Seite neu laden → Werte bleiben.
  4. `Diagnostics › Backup & Restore` → `config.xml` enthält `<vpnclientmanager>` mit `<providers><item>…`.
  5. Sprache auf Deutsch stellen → Texte deutsch.
  6. Gateway-Namenslänge prüfen: unter System › Routing › Gateways von Hand ein Gateway mit 31 und mit 32 Zeichen Namen anlegen; Ergebnis als Konstante `VCM_NAME_MAX` übernehmen (Default von `vcm_sanitize_name`) und im Plan für Phase 3 vermerken.
  7. `sh uninstall.sh` → Menü weg, `<vpnclientmanager>` bleibt in `config.xml`; erneute Installation zeigt die alten Werte.
- [ ] **Step 4: Commit + Tag** – `git commit -m "0.1.0: Paketgerüst und Datenmodell"`; Push und Release `v0.1.0` erst nach Freigabe durch den Nutzer.
