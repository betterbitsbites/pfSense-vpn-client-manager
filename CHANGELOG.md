# Changelog

## 0.8.6 – 2026-12-10

Security review fixes:

- **OpenVPN import:** remote hosts must be IPv4 addresses or host names and
  ports 1–65535; cipher, digest, data ciphers, tun-mtu and key direction are
  checked. A `;` in a remote host or port could otherwise add directives
  (e.g. `log <file>`) through the custom options. Inline blocks with a line
  starting with `<` are rejected, and a tls-crypt-v2 key must be exactly one
  key block of base64 lines (a crafted block could otherwise end early in
  OpenVPN and smuggle an `up` command). Custom option lines with `;` or line
  breaks are never written.
- **WireGuard import:** tunnel address prefix /16–/32 and a unicast address;
  AllowedIPs must be networks, PersistentKeepalive a number, MTU 576–9000,
  the endpoint an IPv4 address or host name.
- **Monitoring pool:** downloaded lists only bring public unicast IPv4
  addresses (no private, loopback, CGNAT, link-local, documentation,
  multicast or reserved ranges); the pool holds at most 2000 rows. VPN server
  and gateway addresses are flagged as poor monitor IPs and not handed out.
- **Overview:** Execute runs only the plan that was shown; if the
  configuration changed since the preview, it asks to check the new one.
- The package privilege carries pfSense's "root equivalent" warning.
- Cron also removes import batches and stashed credentials older than 24 h.
- Release workflow: actions pinned by commit, checkout keeps no token.

## 0.8.5 – 2026-12-06

- Monitor IP check: firewall rules with their own gateway (policy routing) no
  longer block deactivating or deleting a tunnel or changing its monitor IP;
  they do not use the route pfSense adds for the monitor IP.
- Deleting a tunnel blocked by outbound NAT rules on its interface that are
  not its own (no `[VCM:tN]` marker, e.g. made by hand or left over from an
  interface deleted earlier whose `optN` pfSense reused): the page offers
  "Remove these NAT rules" (confirmation lists each rule, rules without a
  description as number and source).

## 0.8.4 – 2026-12-05

- Leak check: new table "Rules with a VPN gateway" – every active pass rule
  whose gateway is a VPN gateway (of the package, on an OpenVPN client or
  WireGuard interface, or a group of them), on interface tabs and floating.
  Each needs protection for when its tunnel is down: a later block or reject
  rule in the same place that catches at least its traffic (same or broader
  source, destination, ports, protocol, IP version; for floating rules also
  floating, same "quick", at least the same interfaces and direction), or its
  tag blocked on WAN. A gateway group falling back to a non-VPN gateway is
  unsafe.
- The network view uses the same kill switch matching: a block rule with the
  same match as the VPN rule counts, not only one that blocks everything.

## 0.8.3 – 2026-12-05

- Leak check: a kill switch on the network counts as protection – an active
  block or reject rule after the VPN rules that drops all IPv4 traffic of the
  network (when a tunnel is down, "Skip rules when gateway is down" leaves
  out the VPN rule and the block rule stops the traffic). The tag block on
  WAN is still accepted as the other way.
- Only pass rules count as VPN rules: pfSense uses the gateway of a rule only
  for pass rules, a block rule with a gateway set is no VPN rule.
- A network protected this way (with "Skip rules" set and no gateway group
  falling back to WAN) is no longer marked unsafe because of outbound NAT on
  WAN: its traffic never reaches WAN.

## 0.8.2 – 2026-12-05

- Overview: a notice names other gateways on the interface of a tunnel
  (usually left over from an interface deleted earlier, whose number the
  tunnel got) with a "Remove" button. After a confirmation they are removed;
  a gateway that a group, rule, route or DNS server still uses stays, with
  the reason.

## 0.8.1 – 2026-12-05

- Activating a tunnel whose gateway was removed outside the package adds the
  gateway again (as last written, with its monitor IP) and points a WireGuard
  interface to it again; the confirmation lists both. A gateway with that name
  that was changed outside the package still blocks.
- New interfaces skip interface numbers that gateways of earlier deleted
  interfaces still name, so they no longer inherit such a gateway.

## 0.8.0 – 2026-12-05

Phase 8: leak check v1.

- New tab *Leak check*: for every network sent through a VPN tunnel a
  traffic light with reasons, whether its traffic can leave over WAN when the
  tunnel is down. Read only, every finding names where to fix it.
- Checks: "Skip rules when gateway is down" set; no outbound NAT on WAN for
  the network (automatic and hybrid mode, manual rules, "Do not NAT" rules
  that cover the whole network); a firewall rule sends the network to a VPN
  gateway; no gateway group of a VPN rule falls back to a non-VPN gateway;
  every VPN rule sets a tag that an active floating block rule drops going
  out on every WAN; a note when the network has IPv6 (only IPv4 goes through
  the tunnels).
- WAN interfaces: enabled interfaces with a dynamic address, a gateway set on
  the interface, or the IPv4 default gateway.

## 0.7.9 – 2026-12-04

- Fix: a tunnel whose interface was already removed by hand could not be
  deleted when rules still named that interface (e.g. the floating rules of
  ShaperClassGen). An interface that is gone is not checked any more.
- Interface check: rules of ShaperClassGen are named as such, with where to
  take the interface out of them first.

## 0.7.8 – 2026-12-04

- Fix: deleting or deactivating an OpenVPN tunnel hung in
  `interface_bring_down` (the tunnel device was destroyed while OpenVPN still
  held it). The OpenVPN client is now removed first (pfSense's
  `openvpn_delete` ends the process and removes its device); interfaces are
  only taken down, not destroyed. WireGuard interfaces are removed by the
  WireGuard package's own sync.

## 0.7.7 – 2026-12-04

- Overview: a traffic light before each gateway name. Green = used (gateway
  group, also as default gateway, firewall rule, static route, DNS server or
  default gateway) and on; yellow = on, but not used; red = off. The mouse
  over the dot lists where the tunnel is used.

## 0.7.6 – 2026-12-04

- New default name templates with an underscore before the location:
  `GWV4_{T}VPN_{LOC}_{SHORT}` and `I_{T}VPN_{LOC}_{SHORT}` (e.g.
  `GWV4_WVPN_FRA_PRIV`). Templates already saved in the settings stay as
  they are.

## 0.7.5 – 2026-12-04

- Overview: "VLANs" per tunnel and for the selected tunnels. Check the
  interfaces whose traffic may leave through the tunnel; the preview lists
  the own outbound NAT rules that are added or removed. A VLAN whose
  firewall rules still send traffic to the tunnel's gateway (directly or
  through a gateway group) is not removed; the tunnel is left out with the
  rule named.

## 0.7.4 – 2026-12-04

- Overview, "Monitor IP": the new monitor IP is chosen from a drop-down list
  of the free pool IPs (with their description); another IP can still be
  typed next to it and wins over the choice.

## 0.7.3 – 2026-12-04

- Protection checks: a firewall rule of the ShaperClassGen package (limiters
  per gateway) that blocks deactivating or deleting a tunnel is named as
  such, with where to remove it first (Firewall > Shaper Class Generator).

## 0.7.2 – 2026-12-04

- Fix: deleting tunnels hung on a box in a take-down step before the save,
  so nothing was deleted. The configuration is now saved first; interfaces
  are taken down afterwards with their old configuration, OpenVPN clients
  removed afterwards. Even if a step hangs, the tunnels are gone from the
  configuration (a reboot finishes the rest).
- While changes are applied, the page shows the running step and how long
  it runs (e.g. `interface_bring_down('opt22', true, …) (for 40 s)`) and no
  tunnel status, which could wait for that step.

## 0.7.1 – 2026-12-04

- Fix: activating, deactivating or deleting several tunnels, and creating
  tunnels in the import, ended with "The web server encountered an error"
  when the reloads took longer than the web server waits. The page now
  answers at once and the work goes on after it; the overview (or import
  page) shows "The changes are being applied" and reloads until the result
  is there.
- Reload steps that take 5 seconds or longer are written to the system log
  ("VPN Client Manager: … took … s"), to find what is slow on a box.

## 0.7.0 – 2026-12-04

Phase 7: credentials and keys.

- Entry form: a changed OpenVPN user name or password, or a new shared
  WireGuard key, is written into all tunnels of the entry after a
  confirmation page that lists the changed objects; the tunnels are
  restarted. WireGuard tunnels with an own key stay unchanged. New secrets
  wait between form and confirmation in a stash file (0600, 24 h), never in
  the page. The package's target state takes over the new values, so no
  "manually changed" mark appears.
- Key warning per entry (off by default): "renew the key" after a number of
  days, or "expires on" from 14 days before / "expired on" after the expiry
  date, as a label in the overview.
- Provider values by URL: "Fetch provider values now" in the settings and by
  cron after the update interval; the downloaded list overlays the built-in
  values per provider, an invalid list or error page changes nothing. The
  cron job now also runs when only a provider values URL is set.
- Entry form: optional "New tunnel address" with a new shared WireGuard key
  (Mullvad gives every key its own address): interface, gateway, tunnel
  record and entry get it. OpenVPN passwords are no longer trimmed (leading
  or trailing spaces stay).
- Fix: deleting (or changing) many tunnels at once could take longer than the
  web server waits; PHP stopped before saving, so the tunnels were taken down
  but stayed configured. The run now finishes even after the browser has
  given up.

## 0.6.4 – 2026-12-04

- Overview: the server address with port (WireGuard endpoint, OpenVPN
  server) is shown below the tunnel description; the headings "OpenVPN" and
  "WireGuard" are larger.

## 0.6.3 – 2026-12-04

- Import: OpenVPN files with "Scramble" (XOR obfuscation, e.g. PrivadoVPN)
  are rejected with a clear reason. The OpenVPN of pfSense does not support
  it; before, the directive was only dropped with a note and the tunnel
  would never have connected. Provider note for Privado says so.

## 0.6.2 – 2026-12-04

- Labels (states, actions, marks) on all pages of the package are larger
  (90 % instead of 75 %, semi-bold); orange labels have dark text.

## 0.6.1 – 2026-12-04

- Overview: deactivated tunnels are no longer shown in grey text; with the
  mouse over the row (lighter grey background) they were unreadable in the
  dark theme. The label "deactivated" shows the state.

## 0.6.0 – 2026-12-04

- Detection of manual changes: every tunnel keeps the target state of its
  objects (WireGuard tunnel and peer or OpenVPN client, interface, gateway
  with monitor IP and thresholds, own outbound NAT rules). The overview marks
  tunnels changed outside the package as "manually changed" and names the
  parts and fields. Package actions take over only the fields they change.
  Secrets are kept only as a hash and never shown.
- Update of a manually changed tunnel: the preview shows the differences and
  asks per part "keep manual version" (preselected) or "create by the
  scheme"; the confirmation lists the choice.
- On update, settings the package does not manage (e.g. made in the pfSense
  GUI) now stay in WireGuard tunnels, peers and OpenVPN clients; before they
  were replaced as a whole.
- Tunnels from older versions take their current state as target state when
  the package is updated.
## 0.5.2 – 2026-12-04

- Confirmation pages readable in the dark theme: actions like "created
  disabled" or "deactivate" are labels instead of a light yellow row with
  light text. The import preview marks a row without a detected location with
  a label instead of a coloured row. A test now finds coloured table rows in
  all pages.

## 0.5.1 – 2026-12-04

- Monitoring pool: added IPs were reported as added, but the pool stayed
  empty. pfSense reads the element name `pool` in config.xml always as a list
  (DHCP pools) and re-reads the file after every save, so the IPs sat one
  level deeper than the package looked. The pool is now stored as
  `monitorpool`; IPs saved by 0.5.0 are found and moved on the next save or
  update. A test checks every key of the package against pfSense's list of
  such names.

## 0.5.0 – 2026-12-04

- New tab *Monitoring pool*: monitor IPs with their use by all gateways,
  added by hand after a ping check (warnings for DNS servers and own interface
  addresses), removed only while no gateway uses them, checked by ping on
  demand. Monitor IPs of gateways outside the pool are listed.
- Online lists (plain text, one IPv4 per line, `#` comments) fetched now or
  by cron after the update interval (03:17; daily, Sundays or on the 1st).
  New IPs are added, IPs no longer listed are only marked; a list without any
  valid IP (e.g. an error page) changes nothing. Removing a list keeps its IPs.
- Import: new servers get free pool IPs; if the pool is too small the preview
  asks to stop or to create the rest without monitoring. Updates keep their
  monitor IP.
- Overview: "Monitor IP" assigns or changes monitor IPs (empty = next free
  pool IP), with a confirmation of the gateway change.
- Protection: a tunnel whose monitor IP is used in a firewall rule or port
  forward (directly or through a host/network alias) cannot be deactivated or
  deleted, and its monitor IP cannot be changed.
- Uninstalling removes the cron job.
- Updating the package keeps the cron job; at most 500 IPs are taken from one
  list; descriptions from lists are cleaned of control characters; DNS servers
  and interface addresses are never handed out automatically; changing a
  monitor IP removes the route of the old one; the "Monitor IP" form shows the
  IPs that will be set.

## 0.4.4 – 2026-12-04

- OpenVPN: after creating or activating, every switched-on client that is not
  running is started the way "Restart" does it. On the box, newly imported
  clients stayed down until they were started by hand.
- The package version is shown below the tabs on every page.

## 0.4.3 – 2026-12-04

- Overview readable in the dark theme: states as labels instead of coloured
  text, entry headings without the light background.
- A gateway without monitoring is shown as "online (not monitored)" only while
  its tunnel is up, otherwise as "not monitored" (pfSense always reports
  unmonitored gateways as online).

## 0.4.2 – 2026-12-04

- Tidy up NAT: the preview is one table in the new order with the previous
  position, "old → new" for changed sources and labels for "source changed"
  and "kept back"; coloured rows were unreadable in the dark theme and two
  tables side by side overlapped. A summary line counts moved, changed and
  kept-back rules.
- Tidy up NAT: only rules that really have to stay behind another rule are
  marked "kept back"; before, one moved rule marked every rule after it.
- Releases: "latest" moves to a new release only after its packages are
  uploaded, so `…/releases/latest/download/pfSense-<version>-pkg-VPNClientManager.pkg`
  always works; README shows it for installing and updating.

## 0.4.1 – 2026-12-04

- Default gateway name template is now `GWV4_{T}VPN{LOC}_{SHORT}` (e.g.
  `GWV4_WVPNFRA_PRIV`): the address family is part of the name, so an IPv6
  gateway of the same tunnel can be added later without renaming. Existing
  installations keep their saved template (change it under Settings).
- Re-importing an existing tunnel shows its current gateway and interface
  names in the preview; they were always kept, the preview showed the
  template name.

## 0.4.0 – 2026-12-04

Phase 4: overview, actions, protection checks, NAT coverage, NAT cleanup.

- Overview grouped by entry → type → location with tunnel state (WireGuard
  handshake, OpenVPN connection), gateway state with latency/loss (dpinger),
  monitor IP or "not monitored", VLANs from the tunnel's own NAT rules, key age
  and expiry, and missing objects.
- Actions per tunnel and for the selected ones: restart (no config change),
  activate, deactivate, delete. Activate/deactivate switch interface, tunnel or
  client, gateway and the tunnel's own NAT rules together; delete removes them,
  the tunnel's certificate and an unused CA created by the package. Every
  change is listed for confirmation; one write_config per action.
- Protection: deactivate and delete are blocked while the gateway is used by a
  policy rule (also through a gateway group), a gateway group, a static route,
  a DNS server or as default gateway; delete also while the interface has
  firewall rules, port forwards, 1:1 NAT, other outbound NAT rules, interface
  groups, shaper queues or bridges. Blocked tunnels are left out of a batch and
  named with the places.
- WireGuard tunnels with the same address: activating one offers "Switch"
  (deactivate the active one, activate this one), subject to the same checks.
- Notice for interfaces without (or with incomplete) outbound NAT rules to the
  tunnels, with "Add to tunnels" and "Exclude deliberately"; excluded
  interfaces are listed under Settings.
- Tidy up NAT: all outbound NAT rules in a fixed order without changing which
  rule matches first; exact interface subnets become "<interface> subnets";
  wider networks can be kept, set to one interface or split. Converted rules
  get address family IPv4, so they never start NATing IPv6; interfaces with
  virtual IPs and disabled interfaces are only offered as a choice. Rules on
  interface groups or "OpenVPN" count as the same target as their members.
  Execute refuses if the rules changed since the preview.
- WireGuard tunnels are switched on and off through their peer; the assigned
  tunnel itself stays enabled (the WireGuard package does not allow saving a
  disabled assigned tunnel). Import of a second tunnel with the same address
  does the same; older tunnels created disabled are switched to enabled.
- Delete protection also covers rules that use the interface as source or
  destination, DNS Resolver/Forwarder interfaces, virtual IPs, OpenVPN servers
  and clients and IPsec tunnels bound to the interface. Activate is blocked
  while the tunnel, client or gateway is missing.

## 0.3.3 – 2026-12-04

- "Upload and preview" and the "Save" buttons of providers and entries are
  coloured like pfSense's own buttons; before they looked disabled.
- Confirmed on a real box (pfSense 2.9.1): the outbound NAT rules are stored
  and shown as "<interface> subnets" → "<interface> address", in the right
  place.

## 0.3.2 – 2026-12-04

- Preview: notes about OpenVPN directives are combined into one line per
  file ("Ignored on pfSense: route, route-ipv6, verb …" and "Not taken over:
  …"); each directive is named once, even if it appears several times.
- The notes column and the city code field have a minimum width, so the notes
  no longer wrap after every word.

## 0.3.1 – 2026-12-03

Fixes from the first test on a real box.

- "Create" is always clickable: it takes over the inputs (e.g. VLANs chosen
  with "Select all") and returns to the preview if something is missing.
  Before, the button stayed disabled until "Update preview" was clicked.
- OpenVPN user name and password can be entered right in the preview; they
  are stored with the entry when the tunnels are created. The password is
  never shown again.
- `route` and `route-ipv6` lines are reported as ignored on pfSense (routing
  is set by policy rules) instead of as unsafe; `persist-remote-ip` is taken
  over.
- Wider input fields for description, gateway, interface and monitor IP.

## 0.3.0 – 2026-12-03

Phase 3: creating the tunnels.

- "Create" in the import preview leads to a confirmation page that lists every
  change (new, changed, removed, created disabled, NAT mode, default gateway);
  nothing is written before "Create now". All changes are saved with one
  write_config, then pfSense reloads WireGuard, OpenVPN, the interfaces,
  gateways, routing and the filter. Parts that could not be reloaded are named
  on the result page.
- Per server: WireGuard tunnel and peer (address on the assigned interface,
  gateway = own tunnel address, as in Netgate's recipe) or OpenVPN client
  (further remotes, tun-mtu, tls-crypt-v2 and known safe options such as
  mssfix or verify-x509-name as custom options – directives that could run
  programs or touch files are dropped with a warning; existing CAs and
  certificates are reused), interface assigned and
  enabled, gateway with the preview's monitor IP or without monitoring, and
  per selected VLAN an ISAKMP and a general outbound NAT rule with source
  "<interface> subnets", inserted at their sorted place without changing how
  existing rules match.
- Outbound NAT switches from automatic to hybrid when needed; "Default gateway
  IPv4" can be fixed to the current gateway when it is automatic.
- WireGuard servers with the same tunnel address: only one is active, the
  others are created disabled (hint: one key per server at the provider for
  parallel use).
- Importing the same file again updates the tunnel (keys, endpoint, remotes,
  VLANs) and keeps its names; dropped VLANs remove only the package's own NAT
  rules.
- Updates touch only objects that still belong to the tunnel; names are
  checked against the box again when creating. Without the WireGuard package,
  WireGuard files are blocked with a hint.
- Every object carries the marker `[VCM:t<N>]` in its description; the tunnel
  records keep the IDs of all objects.

## 0.2.0 – 2026-12-03

Phase 2: import up to the preview (nothing is created yet).

- New tab *Import*: choose an entry, upload several WireGuard and OpenVPN
  files mixed (plus referenced certificate/key files), review an editable
  preview; creating the tunnels follows in 0.3.0.
- Type detection by content; files with Windows line ends, UTF-8 BOM or
  UTF-16 are read normally; archives, empty and oversized files are rejected
  with a reason while the rest of the upload continues.
- WireGuard parser (one peer per file, IPv4 only; IPv6 addresses are dropped
  with a note) and OpenVPN parser (inline or uploaded CA/cert/key/tls keys,
  several remotes, unknown directives kept as custom options, directives that
  make no sense on pfSense dropped with a note).
- Location from the file name: country codes and names, IATA codes and city
  names (`de-fra`, `DE_FRA`, `us.nyc`, `nl-amsterdam`, `fra-001`,
  `Frankfurt-DE`), plus the provider's own pattern.
- Gateway and interface names by the templates, unique against the gateways
  and interfaces on the box and within the upload; manual names are kept.
- Duplicates by file name (update / create additionally / skip), VLANs
  preselected with the entry's last choice, key validity with warnings for
  very short lifetimes, note when all WireGuard files share one key.
- Preview: "select all" for servers and VLANs; the country is shown next to
  the city instead of as its own input (only the city code is edited).
- The import page shows PHP's limit of files per upload and warns when it
  was reached. Domain parts in file names (`de1012.nordvpn.com.udp.ovpn`) are
  not read as a city; unknown city words are marked as a guess to check.
- The upload is kept under `/var/db/vcm_import` (mode 0600, removed after
  24 h, on cancel or when the package is removed), not in config.xml; private
  keys never appear in the page.

## 0.1.0 – 2026-12-02

Phase 1: package skeleton and data model.

- Package `pfSense-pkg-VPNClientManager` with menu *VPN > VPN Client Manager*
  and tabs Overview, Providers, Settings (English/German).
- Providers (name, short name, location pattern, notes) and entries
  (accounts: OpenVPN credentials, key validity, expiry date, warning);
  deleting is refused while something still uses them.
- Built-in provider values for 17 providers (short name, endpoint domains,
  key validity, notes, source and confidence).
- Name templates for gateways (`GW_{T}VPN{LOC}_{SHORT}`) and interfaces
  (`I_{T}VPN{LOC}_{SHORT}`), unique names with a number suffix.
- Location code table: 192 IATA airport/city codes, ISO country names, own
  codes in the settings.
- Data in `installedpackages/vpnclientmanager` (readable XML); removing the
  package keeps it.
- `install.sh`, release build for pfSense 2.9.0 and 2.9.1, tests with stubs.
