#!/usr/bin/env python3
"""Nachgestellte Webcam für Tests und Vorführung.

Liefert die JPEG-Bilder eines Ordners im Wechsel, so wie eine IP-Kamera ihr Standbild, auf
Wunsch erst nach Anmeldung. Beispiel:

    python3 geraet/werkzeuge/kamera_nachbilden.py ~/Bilder/webcam --port 8090

Dazu in geraet.ini:

    [webcam]
    adresse = "http://127.0.0.1:8090/bild.jpg"
"""

from __future__ import annotations

import argparse
import base64
import hashlib
import hmac
import itertools
import re
import secrets
import threading
import time
from http.server import BaseHTTPRequestHandler, ThreadingHTTPServer
from pathlib import Path

REALM = "Nachgestellte Kamera"


class Camera(ThreadingHTTPServer):
    daemon_threads = True

    def __init__(self, address: tuple[str, int], folder: Path, seconds: float = 0, auth: str = "keine",
                 user: str = "", password: str = "", algorithm: str = "MD5"):
        super().__init__(address, Handler)
        self.folder = folder
        self.seconds = seconds
        self.auth, self.user, self.password, self.algorithm = auth, user, password, algorithm
        self.nonces: set[str] = set()
        self._count = itertools.count()
        self._lock = threading.Lock()

    def picture(self) -> Path | None:
        """Bei jedem Abruf das nächste Bild, mit --sekunden im festen Takt. Der Ordner wird
        jedes Mal neu gelesen, Bilder lassen sich also im Betrieb austauschen."""
        files = sorted(file for file in self.folder.iterdir() if file.suffix.lower() in (".jpg", ".jpeg"))
        if not files:
            return None
        with self._lock:
            turn = int(time.time() / self.seconds) if self.seconds else next(self._count)
        return files[turn % len(files)]


class Handler(BaseHTTPRequestHandler):
    server: Camera
    server_version = "Kamera"
    sys_version = ""

    def do_GET(self) -> None:
        if not self._allowed():
            self._refuse()
            return
        file = self.server.picture()
        if file is None:
            self.send_error(503, "Keine Bilder im Ordner")
            return
        data = file.read_bytes()
        self.send_response(200)
        self.send_header("Content-Type", "image/jpeg")
        self.send_header("Content-Length", str(len(data)))
        self.end_headers()
        self.wfile.write(data)

    def _allowed(self) -> bool:
        given = self.headers.get("Authorization", "")
        if self.server.auth == "keine":
            return True
        if self.server.auth == "basic":
            wanted = base64.b64encode(f"{self.server.user}:{self.server.password}".encode()).decode()
            return hmac.compare_digest(given, f"Basic {wanted}")
        return given.startswith("Digest ") and self._digest_fits(given)

    def _digest_fits(self, given: str) -> bool:
        parts = {name: quoted or plain for name, quoted, plain in re.findall(r'(\w+)=(?:"([^"]*)"|([^\s,]+))', given)}
        nonce = parts.get("nonce", "")
        if nonce not in self.server.nonces or parts.get("uri") != self.path:
            return False

        def digest(text: str) -> str:
            name = "sha256" if self.server.algorithm == "SHA-256" else "md5"
            return hashlib.new(name, text.encode(), usedforsecurity=False).hexdigest()

        secret = digest(f"{self.server.user}:{REALM}:{self.server.password}")
        request = digest(f"GET:{self.path}")
        wanted = digest(f"{secret}:{nonce}:{parts.get('nc')}:{parts.get('cnonce')}:auth:{request}")
        return hmac.compare_digest(parts.get("response", ""), wanted)

    def _refuse(self) -> None:
        self.send_response(401)
        if self.server.auth == "basic":
            self.send_header("WWW-Authenticate", f'Basic realm="{REALM}"')
        else:
            nonce = secrets.token_hex(16)
            self.server.nonces.add(nonce)
            self.send_header("WWW-Authenticate", f'Digest realm="{REALM}", qop="auth", '
                                                 f'algorithm={self.server.algorithm}, nonce="{nonce}"')
        self.send_header("Content-Length", "0")
        self.end_headers()

    def log_message(self, format: str, *args: object) -> None:
        print(time.strftime("%H:%M:%S"), format % args, flush=True)


def main() -> None:
    parser = argparse.ArgumentParser(description="Liefert die JPEG-Bilder eines Ordners im Wechsel, wie eine Webcam.")
    parser.add_argument("ordner", type=Path, help="Ordner mit JPEG-Bildern")
    parser.add_argument("--port", type=int, default=8090)
    parser.add_argument("--sekunden", type=float, default=0,
                        help="Bild erst nach dieser Zeit wechseln (sonst bei jedem Abruf)")
    parser.add_argument("--anmeldung", choices=("keine", "basic", "digest"), default="keine")
    parser.add_argument("--verfahren", choices=("MD5", "SHA-256"), default="MD5", help="Prüfsumme bei digest")
    parser.add_argument("--benutzer", default="kamera")
    parser.add_argument("--kennwort", default="kamera")
    options = parser.parse_args()
    if not options.ordner.is_dir():
        parser.error(f"Den Ordner {options.ordner} gibt es nicht.")
    # Nur für dieses Gerät erreichbar: Mit echten Kameras hat das nichts zu tun, aber fremde
    # Rechner im Netz gehen die Bilder nichts an.
    camera = Camera(("127.0.0.1", options.port), options.ordner, options.sekunden,
                    options.anmeldung, options.benutzer, options.kennwort, options.verfahren)
    print(f"Kamera: http://127.0.0.1:{options.port}/bild.jpg (Anmeldung: {options.anmeldung})\n"
          "Beenden: Strg+C", flush=True)
    try:
        camera.serve_forever()
    except KeyboardInterrupt:
        pass
    finally:
        camera.server_close()


if __name__ == "__main__":
    main()
