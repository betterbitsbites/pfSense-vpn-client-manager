# Phase 8 – Leak-Check v1 (0.8.0) Implementation Plan

> **For agentic workers:** REQUIRED SUB-SKILL: Use superpowers:executing-plans to implement this plan task-by-task. Steps use checkbox (`- [ ]`) syntax for tracking.

**Goal:** Prüfbericht pro VPN-VLAN, ob Verkehr bei ausgefallenem Tunnel ungeschützt über WAN gehen kann, mit Ampel und Begründung. Nur prüfen und berichten.

**Architecture:** Neue Datei `vpnclientmanager_leak.inc` liest nur die Config und liefert einen Bericht (globale Prüfungen + pro VLAN eine Liste von Prüfungen mit Stufe, Text und Hinweis zur Behebung). Neue Seite `vpn_vcm_leak.php` (Reiter „Leak check“) zeigt ihn. Die Prüfungen tragen eine feste `id`, damit Leak-Check v2 pro Prüfung eine Reparatur ergänzen kann.

**Tech Stack:** PHP 8 auf pfSense CE 2.9.x, Test-Stubs unter `tests/stubs`.

**Spec:** docs/KONZEPT.md, Abschnitt „Leak-Check“, IPv6-Punkt unter „Geklärte Fragen“, Roadmap Phase 8.

## Global Constraints

- Nur lesen, nichts schreiben (kein `write_config`, kein Reload).
- Nur IPv4 prüfen; IPv6 auf einem VPN-VLAN als Hinweis „läuft nicht über den Tunnel“.
- Jeder sichtbare Text über `vcm_t()`, deutsch in `vcm_dict_de()`; `tools/i18n_check.py` 0 Probleme.
- Keine Bootstrap-Zeilenklassen in Tabellen (dunkles Theme), Labels stattdessen.
- Version 0.8.0 an drei Stellen + CHANGELOG.

## Begriffe

- **VPN-Tunnel-Gateways:** `gw_name` aller Tunnel des Pakets.
- **VPN-Gateway einer Regel:** `gateway` ist ein VPN-Tunnel-Gateway oder eine Gateway-Gruppe, die eines enthält.
- **VPN-VLAN:** Quell-Interface einer eigenen NAT-Regel (`vcm_tunnel_nat_vlans`) oder Interface einer aktiven Filterregel mit VPN-Gateway (keine Floating-Regel).
- **WAN:** Interface, das nicht zu einem Tunnel des Pakets gehört, dessen Gerät nicht `ovpnc*`/`ovpns*`/`tun_wg*`/`wg*` ist und das ein Upstream-Gateway hat: `ipaddr` dynamisch (dhcp, pppoe, pptp, l2tp, ppp), `gateway` gesetzt oder Interface eines Eintrags in `gateways/gateway_item`.

## Prüfungen (`id`, Stufe bei Befund)

| id | Wo | Stufe | Befund |
|---|---|---|---|
| `skip_rules` | global, in jedem VLAN | bad | `system/skip_rules_gw_down` nicht gesetzt |
| `nat_wan` | pro VLAN × WAN | bad | Modus automatic (oder leer): immer. Hybrid: erste passende manuelle Regel auf dem WAN macht NAT, oder keine passt (dann die Automatik). Manuell: erste passende Regel macht NAT. Disabled: ok. „Passend“ = aktiv, Ziel-Interface umfasst das WAN (`vcm_nat_target_set`), Quelle überlappt das VLAN (`vcm_nat_sources_overlap`); `nonat` = sicher |
| `policy` | pro VLAN | warn | keine aktive Regel auf dem VLAN schickt Verkehr an ein VPN-Gateway |
| `policy_fallback` | pro VLAN | bad | eine VPN-Regel benutzt eine Gateway-Gruppe mit Nicht-VPN-Mitglied (Failover auf WAN) |
| `tag_block` | pro VLAN | warn | eine VPN-Regel des VLANs setzt kein `tag`, oder für ein Tag fehlt auf einem WAN eine aktive Floating-Regel `block`/`reject`, Richtung `out`/`any`/leer, `tagged` = Tag |
| `ipv6` | pro VLAN | warn | VLAN hat IPv6 (`ipaddrv6` gesetzt) |

VLAN-Ampel: schlechteste Stufe (bad rot, warn gelb, sonst grün).

## Review Focus

1. Kein WAN gefunden (z. B. nur statische WAN ohne Gateway-Eintrag): Bericht sagt das statt alles grün.
2. Hybrid-Modus mit `nonat`-Regel für das VLAN auf WAN vor anderen Regeln: grün für `nat_wan`.
3. Deaktivierte Regeln (Filter und NAT) zählen nie.
4. Regel mit Gateway-Gruppe aus VPN-Gateways zählt als VPN-Regel.
5. Seite ohne Tunnel: Hinweis, kein Fehler.

---

### Task 1: Bericht (`vpnclientmanager_leak.inc`)

**Files:** Create `files/usr/local/pkg/vpnclientmanager_leak.inc` (pkg-plist, Makefile, require in `vpnclientmanager.inc`); Test `tests/php/leak_test.php`.

**Produces:** `vcm_leak_report(): array('wans' => [ifk], 'global' => [check], 'vlans' => [ifk => array('label', 'level', 'checks' => [check])])`; check = `array('id', 'level' => ok|warn|bad, 'text', 'fix')`. `vcm_leak_wans(): [ifk]`, `vcm_leak_vpn_gateway($gw): bool`.

- [ ] Tests: zwei Tunnel (VLANs lan, opt1), Modus hybrid, kein skip → lan bad mit `skip_rules` und `nat_wan`; skip gesetzt + Modus advanced ohne WAN-Regel für lan → `nat_wan` ok; advanced mit WAN-Regel Quelle any → bad; hybrid mit `nonat`-Regel für lan auf wan → ok; deaktivierte NAT-Regel zählt nicht.
- [ ] Tests: Regel auf lan mit VPN-Gateway ohne Tag → `tag_block` warn; mit Tag `VPN` und Floating-Block `tagged=VPN` auf wan → ok; Gruppe aus VPN-Gateway zählt; ohne VPN-Regel → `policy` warn; `ipaddrv6` auf lan → `ipv6` warn; alles erfüllt → lan ok.
- [ ] Test: keine WAN → `global` enthält warn „no WAN found“.
- [ ] Implementieren, Suite grün, Commit.

### Task 2: Seite `vpn_vcm_leak.php` und Reiter

**Files:** Create `files/usr/local/www/vpn_vcm_leak.php`; Modify `vcm_tabs` (Reiter „Leak check“ nach „Monitoring pool“); Test `tests/php/leak_page_test.php`.

- Globale Prüfungen oben, dann Tabelle: VLAN (Ampelpunkt wie Übersicht), Prüfungen als Liste (Label OK/Warnung/Unsicher, Text, Hinweis). Ohne VPN-VLANs: Info-Box. Hilfe-Absatz: nur Prüfung, keine Änderung; IPv4.
- [ ] Test: Seite rendert ohne Warnungen, zeigt `vcm-light-red` für lan, keinen `WRITE_CONFIG`; ohne Tunnel Info-Text; Reiter in der Übersicht vorhanden.
- [ ] Implementieren, Suite grün, Commit.

### Task 3: Doku und Version 0.8.0

CHANGELOG, READMEs (Leak-Check), CLAUDE.md-Tabelle (neue Dateien), Roadmap ✓, Version an drei Stellen.

## Prüfliste auf der Box

- [ ] Leak-Check-Seite öffnen: VPN-VLANs erscheinen, WAN erkannt.
- [ ] „Skip rules when gateway is down“ aus → alle VLANs rot mit Begründung; einschalten → Punkt verschwindet (Bericht vor/nach).
- [ ] Outbound-NAT hybrid → `nat_wan` rot; auf manuell und WAN-Regel für ein VLAN löschen → grün für dieses VLAN.
- [ ] Tag in der VPN-Regel setzen + Floating-Block auf WAN mit „tagged“ → `tag_block` OK.

## Nach dem Review (umgesetzt)

- `nonat` zählt nur, wenn die Regel das ganze Netz abdeckt (Quelle any/Interface/umfassendes Netz, nicht invertiert, Ziel any, kein Protokoll/Port, IPv4).
- Floating-Sperre zählt nur ohne `nottagged`, für IPv4, ohne Protokoll-, Quell-/Ziel-Einschränkung und Zeitplan; Interface-Gruppen werden aufgelöst.
- WAN: nur aktivierte Interfaces; Gateway-Eintrag macht ein Interface nur zum WAN, wenn er das IPv4-Standard-Gateway (oder Mitglied der Standard-Gruppe) ist; ipsec/gif/gre ausgenommen.
- Gateway-Gruppe mit Nicht-VPN-Mitglied: `policy_fallback` (bad).
- Zurückgestellt: eigene NAT-Regeln, die deaktiviert sind, machen ein Netz trotzdem zum VPN-Netz (`vcm_tunnel_nat_vlans`).
