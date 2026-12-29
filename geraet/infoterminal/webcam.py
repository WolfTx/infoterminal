"""Webcam-Brücke: holt das Standbild der Kamera im Hausnetz und gibt es an den Server. Solange es
in der Vorführung keine Kamera gibt, schickt sie Beispielbilder."""

from __future__ import annotations

import base64
import hashlib
import http.client
import itertools
import re
import secrets
import urllib.error
import urllib.request
from collections.abc import Callable, Iterable
from dataclasses import dataclass
from datetime import datetime, timedelta, timezone
from email.utils import parsedate_to_datetime
from pathlib import Path

from . import USER_AGENT
from .api import Api, ApiError, NoRedirect, read_limited
from .errors import UserError, reason
from .files import read_json, write_json
from .images import BadImage, Picture, prepare
from .paths import Paths
from .services import StateLog, backoff, now
from .settings import DeviceSettings

TIMEOUT = 20.0
MAX_IMAGE = 25_000_000

# Die eigene Kamera hat keinen Titel: Der Server setzt den Namen des Hauses ein.
OWN_TITLE = ""

# Viele Kameras sperren das Konto nach einigen falschen Anmeldungen, oft für eine halbe Stunde.
_AFTER_REFUSAL = 1800.0


class CameraError(UserError):
    """Die Kamera liefert kein Bild. wait: So lange (Sekunden) hat ein neuer Versuch keinen Sinn."""

    def __init__(self, message: str, wait: float = 0.0):
        super().__init__(message)
        self.wait = wait


@dataclass(frozen=True)
class Shot:
    data: bytes
    modified: datetime | None  # Last-Modified, falls die Gegenstelle es angibt
    credit: str = ""  # nur beim Beispielbild: von wem das Foto ist


# Anmeldung --------------------------------------------------------------------------------
#
# urllib kann Digest zwar, probiert ein falsches Kennwort aber fünfmal hintereinander und kennt
# SHA-256 erst ab Python 3.14.

Challenge = tuple[str, dict[str, str]]

_CHALLENGE = re.compile(r'([\w-]+)\s*=\s*(?:"((?:[^"\\]|\\.)*)"|([^\s,"]+))|([\w-]+)(?=[\s,]|$)')


def parse_challenges(headers: Iterable[str]) -> list[Challenge]:
    """WWW-Authenticate in Verfahren und Angaben zerlegen. Mehrere Verfahren stehen je nach
    Kamera in mehreren Zeilen oder durch Komma getrennt in einer."""
    found: list[Challenge] = []
    for header in headers:
        for name, quoted, plain, scheme in _CHALLENGE.findall(header):
            if scheme:
                found.append((scheme.lower(), {}))
            elif found:
                found[-1][1][name.lower()] = quoted or plain
    return found


def digest_authorization(details: dict[str, str], user: str, password: str, path: str,
                         cnonce: str | None = None) -> str:
    """Kopfzeile Authorization nach RFC 7616 (und RFC 2069 für alte Kameras ohne qop)."""
    algorithm = details.get("algorithm", "MD5")
    name, _, session = algorithm.upper().partition("-SESS")
    method = {"MD5": "md5", "SHA-256": "sha256", "SHA": "sha1"}.get(name)
    offered = {part.strip().lower() for part in details.get("qop", "").split(",")} - {""}
    if method is None or "nonce" not in details or (offered and "auth" not in offered):
        raise CameraError("Die Kamera verlangt eine Art der Digest-Anmeldung, die hier nicht vorgesehen ist.")

    def digest(text: str) -> str:
        return hashlib.new(method, text.encode(), usedforsecurity=False).hexdigest()

    realm, nonce = details.get("realm", ""), details["nonce"]
    cnonce = cnonce or secrets.token_hex(8)
    first = digest(f"{user}:{realm}:{password}")
    if algorithm.upper().endswith("-SESS"):
        first = digest(f"{first}:{nonce}:{cnonce}")
    second = digest(f"GET:{path}")
    middle = f"{nonce}:00000001:{cnonce}:auth" if offered else nonce
    quoted_user = re.sub(r'(["\\])', r"\\\1", user)
    parts = [f'username="{quoted_user}"', f'realm="{realm}"', f'nonce="{nonce}"', f'uri="{path}"',
             f'response="{digest(f"{first}:{middle}:{second}")}"']
    if "algorithm" in details:
        parts.append(f"algorithm={algorithm}")
    if "opaque" in details:
        parts.append(f'opaque="{details["opaque"]}"')
    if offered:
        parts += ["qop=auth", "nc=00000001", f'cnonce="{cnonce}"']
    # Kopfzeilen gehen als Latin-1 hinaus; so kommen Umlaute im Namen trotzdem als UTF-8 an.
    return ("Digest " + ", ".join(parts)).encode().decode("latin-1")


# Kamera -----------------------------------------------------------------------------------


class Camera:
    def __init__(self, url: str, auth: str = "keine", user: str = "", password: str = ""):
        self._url = url
        self._auth = auth
        self._user = user
        self._password = password
        # Mit Kennwort nie einer Umleitung folgen. Ohne ist sie bei Kameras im Internet üblich.
        self._opener = urllib.request.build_opener(*([] if auth == "keine" else [NoRedirect()]))

    def fetch(self) -> Shot:
        """Ein Standbild. Je Aufruf höchstens ein Anmeldeversuch."""
        try:
            if self._auth == "basic":
                pair = base64.b64encode(f"{self._user}:{self._password}".encode()).decode()
                return self._get(f"Basic {pair}")
            try:
                return self._get()
            except urllib.error.HTTPError as refusal:
                if refusal.code != 401 or self._auth != "digest":
                    raise
                return self._get(self._answer(refusal))
        except urllib.error.HTTPError as error:
            raise self._explain(error) from None
        except (OSError, ValueError, http.client.HTTPException) as error:
            raise CameraError(f"Die Kamera ist nicht erreichbar ({reason(error)}).") from None

    def _get(self, authorization: str = "") -> Shot:
        request = urllib.request.Request(self._url, headers={"User-Agent": USER_AGENT, "Accept": "image/jpeg"})
        if authorization:
            request.add_unredirected_header("Authorization", authorization)
        with self._opener.open(request, timeout=TIMEOUT) as response:
            return Shot(read_limited(response, MAX_IMAGE, TIMEOUT), _parse_date(response.headers.get("Last-Modified")))

    def _answer(self, refusal: urllib.error.HTTPError) -> str:
        with refusal:
            challenges = parse_challenges(refusal.headers.get_all("WWW-Authenticate", []))
        offers = [details for scheme, details in challenges if scheme == "digest"]
        if not offers:
            raise self._explain(refusal)
        # Bietet die Kamera mehrere Verfahren an, das stärkere nehmen.
        details = max(offers, key=lambda offer: offer.get("algorithm", "").upper().startswith("SHA-256"))
        return digest_authorization(details, self._user, self._password, urllib.request.Request(self._url).selector)

    def _explain(self, error: urllib.error.HTTPError) -> CameraError:
        offers = parse_challenges(error.headers.get_all("WWW-Authenticate", []))
        error.close()
        if error.code == 401:
            schemes = [scheme for scheme, _ in offers]
            if schemes and self._auth not in schemes:
                return CameraError(f"Die Kamera verlangt die Anmeldung {' oder '.join(dict.fromkeys(schemes))}; "
                                   f"in geraet.ini steht [webcam] anmeldung = {self._auth}.", _AFTER_REFUSAL)
            return CameraError("Die Kamera nimmt Benutzer oder Kennwort nicht an.", _AFTER_REFUSAL)
        if error.code == 403:
            return CameraError("Die Kamera verweigert das Bild (HTTP 403).", _AFTER_REFUSAL)
        if 300 <= error.code < 400:
            return CameraError("Die Kamera leitet auf eine andere Adresse um; bitte gleich diese in geraet.ini eintragen.")
        return CameraError(f"Die Kamera antwortet mit HTTP {error.code}.")


def _parse_date(text: str | None) -> datetime | None:
    try:
        date = parsedate_to_datetime(text) if text else None
    except (TypeError, ValueError):
        return None
    return date.replace(tzinfo=timezone.utc) if date and date.tzinfo is None else date


def taken_at(shot: Shot, foreign: bool) -> datetime:
    """Wann das Bild entstand. Die eigene Kamera nimmt es beim Abruf auf, und ihre Uhr geht oft
    falsch. Eine fremde hält ihr Bild auf einem Webserver vor; steht sie still, soll das
    Terminal nicht behaupten, es sei von jetzt."""
    present = datetime.now(timezone.utc)
    if foreign and shot.modified and present - timedelta(days=366) < shot.modified < present + timedelta(minutes=5):
        return min(shot.modified, present)
    return present


# Beispielbilder ---------------------------------------------------------------------------


class SamplePictures:
    """Fotos, die den Platz der Kamera halten, bis sie hängt: eines nach dem anderen, passend zur
    Jahreszeit. Alle einer Jahreszeit haben denselben Bildnachweis. Er wird zum Titel, und nur
    Bilder mit gleichem Titel ergeben am Server einen gemeinsamen Tagesverlauf."""

    _WINTER = ("winter", "Foto: Syrio, CC BY-SA 4.0")
    _SUMMER = ("sommer", "Foto: Whgler, CC BY-SA 4.0")

    def __init__(self, folder: Path, clock: Callable[[], datetime] = datetime.now):
        self._folder = folder
        self._clock = clock
        self._turn = itertools.count()

    def fetch(self) -> Shot:
        season, credit = self._WINTER if self._clock().month in (12, 1, 2, 3) else self._SUMMER
        files = sorted((self._folder / season).glob("*.jpg"))
        if not files:
            raise CameraError(f"In {self._folder / season} fehlen die Beispielbilder. Die Installation ist unvollständig.")
        return Shot(files[next(self._turn) % len(files)].read_bytes(), None, credit)


# Dienst -----------------------------------------------------------------------------------


@dataclass(frozen=True)
class Transfer:
    big: Picture
    small: Picture
    taken: datetime
    is_new: bool  # falsch: dasselbe Bild wie beim letzten Mal, nicht noch einmal hochgeladen


def state_file(paths: Paths) -> Path:
    return paths.runtime / "webcam.json"


class WebcamBridge:
    name = "webcam"

    def __init__(self, paths: Paths, settings: DeviceSettings, password: str, api: Api):
        self._file = state_file(paths)
        self._settings = settings
        self._api = api
        self._camera = (SamplePictures(paths.sample_pictures) if settings.shows_samples else
                        Camera(settings.camera_url, settings.camera_auth, settings.camera_user, password))
        self._last = b""
        self._failures = 0
        self._log = StateLog()

    def transfer(self) -> Transfer:
        """Einmal holen und hochladen."""
        shot = self._camera.fetch()
        source = self._settings.camera_source
        taken = taken_at(shot, foreign=bool(source))
        big, small = prepare(shot.data)
        # Eine hängende Kamera liefert stundenlang dasselbe Bild. Es wieder als neu zu melden,
        # verdeckte den Ausfall; so sieht der Server am Alter, dass etwas nicht stimmt.
        fingerprint = hashlib.sha256(shot.data).digest()
        if fingerprint == self._last:
            return Transfer(big, small, taken, is_new=False)
        fields = {"aufgenommen": taken.astimezone().isoformat(timespec="seconds"),
                  "fremde_quelle": source, "titel": shot.credit or source or OWN_TITLE}
        if shot.credit:
            fields["beispiel"] = "1"
        self._api.upload("/api/webcam", fields, {"bild": big.data, "klein": small.data})
        self._last = fingerprint
        write_json(self._file, {"bild": taken.astimezone().isoformat(timespec="seconds"), "versuch": now(), "fehler": None})
        return Transfer(big, small, taken, is_new=True)

    def run(self) -> float:
        usual = self._settings.camera_minutes * 60.0
        try:
            done = self.transfer()
        except (CameraError, BadImage, ApiError) as error:
            self._failures += 1
            self._log.problem(f"Webcam: {error}")
            write_json(self._file, {**read_json(self._file), "versuch": now(), "fehler": str(error)})
            return max(backoff(self._failures, 30, max(usual, 1800.0)), getattr(error, "wait", 0.0))
        self._failures = 0
        if done.is_new:
            self._log.fine("Webcam: Beispielbild hochgeladen, denn es ist keine Kamera eingetragen."
                           if self._settings.shows_samples else "Webcam: Bild geholt und hochgeladen.")
        else:
            # Die Kamera antwortet wieder: Der Fehler von vorhin gilt nicht mehr, das Alter des Bildes schon.
            write_json(self._file, {**read_json(self._file), "versuch": now(), "fehler": None})
            self._log.problem("Webcam: Die Kamera liefert immer wieder dasselbe Bild.")
        return usual
