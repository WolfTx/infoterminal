"""Verbindung zum eigenen Server (Schnittstelle /api/… im Bauplan)."""

from __future__ import annotations

import http.client
import json
import secrets
import time
import urllib.error
import urllib.request
from collections.abc import Mapping
from typing import Any
from urllib.parse import urlsplit

from . import USER_AGENT
from .errors import UserError, reason

MAX_ANSWER = 2_000_000


class ApiError(UserError):
    """Der Server ist nicht erreichbar oder lehnt ab. status ist None, wenn gar keine
    Antwort kam; answer ist, was er dazu als JSON geschickt hat."""

    def __init__(self, message: str, status: int | None = None, answer: Any = None):
        super().__init__(message)
        self.status = status
        self.answer = answer


class NoRedirect(urllib.request.HTTPRedirectHandler):
    """urllib nähme den Geräteschlüssel bei einer Umleitung an jede fremde Adresse mit."""

    def redirect_request(self, *_: Any, **__: Any) -> None:
        return None


class Api:
    def __init__(self, base: str, key: str = "", timeout: float = 15.0):
        self.base = base.rstrip("/")
        self._key = key
        self._timeout = timeout
        handlers: list[urllib.request.BaseHandler] = [NoRedirect()]
        if urlsplit(base).hostname in ("127.0.0.1", "localhost", "::1"):
            # Ein Proxy aus der Umgebung könnte dieses Gerät gar nicht erreichen.
            handlers.append(urllib.request.ProxyHandler({}))
        self._opener = urllib.request.build_opener(*handlers)

    def get(self, path: str) -> Any:
        return self._send(urllib.request.Request(self.base + path))

    def post(self, path: str, value: Any) -> Any:
        body = json.dumps(value, ensure_ascii=False).encode()
        return self._send(urllib.request.Request(
            self.base + path, data=body, method="POST", headers={"Content-Type": "application/json; charset=utf-8"}))

    def upload(self, path: str, fields: Mapping[str, str], images: Mapping[str, bytes]) -> Any:
        """multipart/form-data: Textfelder und JPEG-Bilder."""
        boundary = "infoterminal-" + secrets.token_hex(16)
        body = bytearray()
        for name, text in fields.items():
            body += f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"\r\n\r\n{text}\r\n'.encode()
        for name, data in images.items():
            body += (f'--{boundary}\r\nContent-Disposition: form-data; name="{name}"; filename="{name}.jpg"\r\n'
                     "Content-Type: image/jpeg\r\n\r\n").encode() + data + b"\r\n"
        body += f"--{boundary}--\r\n".encode()
        return self._send(urllib.request.Request(
            self.base + path, data=bytes(body), method="POST",
            headers={"Content-Type": f"multipart/form-data; boundary={boundary}"}))

    def _send(self, request: urllib.request.Request) -> Any:
        request.add_header("User-Agent", USER_AGENT)
        request.add_header("Accept", "application/json")
        if self._key:
            request.add_header("X-Geraeteschluessel", self._key)
        try:
            with self._opener.open(request, timeout=self._timeout) as response:
                body = read_limited(response, MAX_ANSWER, self._timeout)
        except urllib.error.HTTPError as error:
            with error:
                answer = _read_error(error)
            raise ApiError(_explain(error.code, answer), error.code, answer) from None
        except (OSError, ValueError, http.client.HTTPException) as error:
            raise ApiError(f"{self.base} ist nicht erreichbar ({reason(error)})") from None
        try:
            return json.loads(body) if body.strip() else None
        except ValueError:
            raise ApiError(f"{request.selector} liefert kein JSON") from None


def _read_error(error: urllib.error.HTTPError) -> Any:
    try:
        return json.loads(error.read(10_000))
    except (OSError, ValueError):
        return None


def _explain(code: int, answer: Any) -> str:
    if code in (401, 403) and answer is not None:  # Der Zugangsschutz davor antwortet mit einer Seite, nicht mit JSON.
        return f"HTTP {code}: Der Server nimmt den Geräteschlüssel nicht an"
    if 300 <= code < 400:
        return f"HTTP {code}: Der Server leitet um, die Adresse in geraet.ini stimmt nicht genau"
    detail = answer.get("fehler") if isinstance(answer, dict) else None
    return f"HTTP {code} ({detail[:200]})" if isinstance(detail, str) else f"HTTP {code}"


def read_limited(response: Any, limit: int, seconds: float) -> bytes:
    """Liest höchstens limit Bytes und höchstens so lange. Das Zeitlimit von urllib gilt nur
    je Lesevorgang; eine tröpfelnde Gegenstelle hielte den Dienst sonst endlos fest."""
    deadline = time.monotonic() + seconds
    data = bytearray()
    while chunk := response.read1(65_536):
        data += chunk
        if len(data) > limit:
            raise ValueError(f"Antwort größer als {limit // 1_000_000} MB")
        if time.monotonic() > deadline:
            raise TimeoutError("Zeitüberschreitung beim Lesen")
    return bytes(data)
