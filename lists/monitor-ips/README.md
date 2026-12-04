# Monitor IP lists

Lists for the *Monitoring pool* tab of the VPN Client Manager, one file per
region. Format: one IPv4 address per line, text after `#` is the description,
lines starting with `#` are comments.

| File | Region | Use as list URL |
|---|---|---|
| [de.txt](de.txt) | Germany | `https://raw.githubusercontent.com/betterbitsbites/pfSense-vpn-client-manager/main/lists/monitor-ips/de.txt` |
| [global.txt](global.txt) | Worldwide | `https://raw.githubusercontent.com/betterbitsbites/pfSense-vpn-client-manager/main/lists/monitor-ips/global.txt` |

Paste the URL under *Monitoring pool › Lists › Add list*, then *Fetch now*.
The package only adds IPs and marks IPs that disappear from a list; it never
removes an IP a gateway uses.

A good monitor IP answers ping reliably, is not a DNS server of the firewall
itself (pfSense routes the monitor IP through the gateway) and is used by only
one gateway. New regions: add a file `<country code>.txt` and a line here.
