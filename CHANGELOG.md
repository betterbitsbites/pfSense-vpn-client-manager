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

## Earlier versions

Versions before 0.8.1 are in the git history (`git log`).
