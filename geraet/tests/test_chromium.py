import json
import os
import shutil
import subprocess
import sys
import tempfile
import unittest
from pathlib import Path

from support import GERAET, PORT, FolderTest, wait_for


@unittest.skipUnless(shutil.which("php") and shutil.which("Xvfb") and shutil.which("chromium"),
                     "PHP, Xvfb oder Chromium fehlt")
class ChromiumTest(FolderTest):
    """Mit echtem Chromium auf einem unsichtbaren Bildschirm. Zeigt, ob die Schalter in der
    installierten Version noch wirken; Chromium übergeht unbekannte ohne Meldung."""

    def test_full_screen_touch_and_sound(self):
        self.configure(f"[anzeige]\nport = {PORT}\nim_hausnetz = nein\nbrowser = chromium\n[meldung]\naktiv = nein\n")
        # Chromium legt in TMPDIR einen Socket an und startet nicht, wenn dessen Pfad zu lang ist.
        short = tempfile.TemporaryDirectory(dir="/tmp")
        self.addCleanup(short.cleanup)
        os.environ["TMPDIR"] = short.name
        with subprocess.Popen(["Xvfb", ":72", "-screen", "0", "1920x1080x24", "-nolisten", "tcp"],
                              stdout=subprocess.DEVNULL, stderr=subprocess.DEVNULL) as screen:
            self.addCleanup(screen.terminate)
            wait_for(Path("/tmp/.X11-unix/X72").exists)
            with subprocess.Popen([sys.executable, str(GERAET / "infoterminal.py"), "start", "--zoll", "65"],
                                  stdout=subprocess.PIPE, stderr=subprocess.STDOUT, text=True) as program:
                # Endet das Programm von selbst, sagt seine Ausgabe mehr als ein Warten bis zum Schluss.
                wait_for(lambda: self.lines("daten/test-lebenszeichen.json") or program.poll() is not None, 30)
                program.terminate()
                output, _ = program.communicate(timeout=20)
            screen.terminate()
        self.assertEqual(program.returncode, 0, output)
        seen = json.loads(self.lines("daten/test-lebenszeichen.json")[0])
        self.assertEqual((seen["suche"], seen["touch"], seen["ton"]), ("?zoll=65", True, "running"))
        self.assertGreaterEqual(seen["breite"], 1918)
        self.assertGreaterEqual(seen["hoehe"], 1078)


if __name__ == "__main__":
    unittest.main()
