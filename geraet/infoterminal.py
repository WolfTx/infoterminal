#!/usr/bin/env python3
"""Einstieg für den Befehl "infoterminal"; siehe infoterminal/cli.py."""

import sys

if sys.version_info < (3, 11):
    sys.exit("Das Info-Terminal braucht Python 3.11 oder neuer, hier läuft %d.%d." % sys.version_info[:2])

from infoterminal.cli import main

if __name__ == "__main__":
    sys.exit(main())
