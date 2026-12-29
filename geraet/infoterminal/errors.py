"""Fehler, deren Text für Menschen gedacht ist."""

import subprocess
import urllib.error


class UserError(Exception):
    """Der Befehl zeigt nur den Text, ohne Einzelheiten aus dem Programm."""


def reason(error: Exception) -> str:
    """Was schiefging, in Worten und ohne "[Errno 111]" davor. Die Texte liefert das System in
    seiner Sprache."""
    cause = error.reason if isinstance(error, urllib.error.URLError) else error
    if isinstance(cause, (TimeoutError, subprocess.TimeoutExpired)):
        return "Zeitüberschreitung"
    return getattr(cause, "strerror", None) or str(cause) or type(cause).__name__
