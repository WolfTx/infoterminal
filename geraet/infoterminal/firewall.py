"""Regeln für nftables: Von außen kommt nur herein, was hier steht."""

from __future__ import annotations

from .settings import DeviceSettings

# Netzwerkkarte der Wartungsverbindung (remote.py).
REMOTE_INTERFACE = "wartung"

_HOUSE_4 = "{ 10.0.0.0/8, 172.16.0.0/12, 192.168.0.0/16, 169.254.0.0/16 }"
_HOUSE_6 = "{ fe80::/10, fc00::/7 }"


def rules(settings: DeviceSettings, ssh_in_house: bool) -> str:
    """Eine eigene Tabelle, damit sie anderen (Docker, ufw, NetworkManager) nicht in die Quere kommt."""
    lines = [
        "iif lo accept",
        "ct state established,related accept",
        "",
        "# Ohne diese Meldungen kommt IPv6 nicht zustande.",
        "icmpv6 type { nd-neighbor-solicit, nd-neighbor-advert, nd-router-advert } accept",
        "ip6 saddr fe80::/10 udp dport 546 accept",
        "",
        "# Fernwartung über WireGuard",
        f'iifname "{REMOTE_INTERFACE}" tcp dport 22 accept',
        f'iifname "{REMOTE_INTERFACE}" icmp type echo-request accept',
    ]
    if ssh_in_house:
        lines += ["", '# SSH aus dem Hausnetz, bis die Fernwartung steht ("infoterminal fernwartung")',
                  f"ip saddr {_HOUSE_4} tcp dport 22 accept", f"ip6 saddr {_HOUSE_6} tcp dport 22 accept"]
    if settings.own_server and settings.in_lan:
        lines += ["", "# Vorführung: die Seiten für Handys (im_hausnetz = ja)",
                  f"ip saddr {_HOUSE_4} tcp dport {settings.port} accept",
                  '# und im Vorführ-WLAN Adressen und Namen ("infoterminal hotspot")',
                  'iifname "wl*" udp dport { 53, 67 } accept', 'iifname "wl*" tcp dport 53 accept']
    body = "\n".join(f"\t\t{line}" if line else "" for line in lines)
    return f"""# Erzeugt von "infoterminal kiosk-einrichten"; Änderungen von Hand gehen beim nächsten Mal verloren.
# Hinaus darf das Gerät überallhin.
add table inet infoterminal
delete table inet infoterminal
table inet infoterminal {{
	chain eingang {{
		type filter hook input priority filter; policy drop;

{body}
	}}
}}
"""
