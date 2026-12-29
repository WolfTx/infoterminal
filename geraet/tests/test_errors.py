import errno
import http.client
import ssl
import subprocess
import unittest
import urllib.error

import support  # noqa: F401  (stellt den Suchpfad ein)

from infoterminal.errors import reason


class ReasonTest(unittest.TestCase):
    def test_words_without_details_of_the_program(self):
        refused = ConnectionRefusedError(errno.ECONNREFUSED, "Verbindungsaufbau abgelehnt")
        untrusted = ssl.SSLCertVerificationError(1, "certificate verify failed: self-signed certificate")
        for error, text in ((refused, "Verbindungsaufbau abgelehnt"),
                            (urllib.error.URLError(refused), "Verbindungsaufbau abgelehnt"),
                            (urllib.error.URLError(TimeoutError("timed out")), "Zeitüberschreitung"),
                            (untrusted, "certificate verify failed: self-signed certificate"),
                            (ValueError("Antwort größer als 2 MB"), "Antwort größer als 2 MB"),
                            (http.client.BadStatusLine("x"), "x"), (OSError(), "OSError")):
            with self.subTest(repr(error)):
                self.assertEqual(reason(error), text)

    def test_a_command_that_hangs_does_not_reveal_its_arguments(self):
        self.assertEqual(reason(subprocess.TimeoutExpired(["nmcli", "password", "geheim"], 90)), "Zeitüberschreitung")


if __name__ == "__main__":
    unittest.main()
