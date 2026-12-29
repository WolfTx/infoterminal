"""Wo liegt was: Programm, Einstellungen, Laufzeitdaten."""

from __future__ import annotations

import os
from dataclasses import dataclass
from pathlib import Path

APP = "infoterminal"
SYSTEM_CONFIG = Path("/etc") / APP
SYSTEM_DATA = Path("/var/lib") / APP
INSTALLED = Path("/usr/share") / APP  # Programmordner des Pakets
# So steht der Befehl in den Meldungen, zum Abtippen: Aus dem Paket kennt ihn das System, aus dem
# Projektordner nicht.
COMMAND = "infoterminal" if Path(__file__).resolve().parents[2] == INSTALLED else "./infoterminal"


@dataclass(frozen=True)
class Paths:
    root: Path
    config: Path
    data: Path

    @property
    def is_kiosk(self) -> bool:
        """Eingerichtet mit "infoterminal kiosk-einrichten": Die Teile laufen als Dienste."""
        return self.config == SYSTEM_CONFIG

    # Programm -----------------------------------------------------------------------------

    @property
    def public(self) -> Path:
        """DocumentRoot des gebauten Programms."""
        return self.root / "dist" / "oeffentlich"

    @property
    def router(self) -> Path:
        return self.root / "server" / "entwicklung" / "router.php"

    @property
    def device_template(self) -> Path:
        return self.root / "geraet" / "geraet.beispiel.ini"

    @property
    def sample_pictures(self) -> Path:
        return self.root / "geraet" / "beispielbilder"

    @property
    def server_template(self) -> Path:
        return self.root / "server" / "server.beispiel.ini"

    # Einstellungen ------------------------------------------------------------------------

    @property
    def device_ini(self) -> Path:
        return self.config / "geraet.ini"

    @property
    def server_ini(self) -> Path:
        return self.config / "server.ini"

    @property
    def secrets_ini(self) -> Path:
        return self.config / "geheim.ini"

    # Laufzeitdaten ------------------------------------------------------------------------

    @property
    def runtime(self) -> Path:
        """Was gerade läuft: Sperren, Prozessnummern, letzter Stand der Dienste."""
        return self.data / "lauf"

    @property
    def logs(self) -> Path:
        return self.data / "protokoll"

    @property
    def lan_file(self) -> Path:
        """Adresse für die QR-Codes; der Server liest sie für /api/konfiguration."""
        return self.data / "hausnetz.json"


def find_paths(env: dict[str, str] | None = None) -> Paths:
    """Umgebungsvariablen gehen vor. Sonst gilt: Liegt eine geraet.ini in /etc, ist das ein
    eingerichteter Kiosk, und auch eine Anmeldung zur Wartung soll dessen Einstellungen
    sehen statt leerer im eigenen Benutzerordner."""
    env = dict(os.environ) if env is None else env
    home = Path(env.get("HOME") or Path.home())
    kiosk = (SYSTEM_CONFIG / "geraet.ini").exists()
    config = SYSTEM_CONFIG if kiosk else home / ".config" / APP
    data = SYSTEM_DATA if kiosk else home / ".local" / "share" / APP
    root = Path(__file__).resolve().parents[2]
    return Paths(
        root=Path(env["INFOTERMINAL_WURZEL"]).resolve() if env.get("INFOTERMINAL_WURZEL") else root,
        config=Path(env["INFOTERMINAL_KONFIG"]).absolute() if env.get("INFOTERMINAL_KONFIG") else config,
        data=Path(env["INFOTERMINAL_DATEN"]).absolute() if env.get("INFOTERMINAL_DATEN") else data,
    )
