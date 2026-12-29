"""Höhenkacheln für die Schummerung der Karte (karten/relief.py) und die Silhouette (silhouette.py).

Quelle: Terrain Tiles auf AWS (Mapzen/Tilezen, offene Daten; Namensnennung siehe
https://github.com/tilezen/joerd/blob/master/docs/attribution.md). Sie reichen über Südtirol
hinaus, sind im Gelände aber bis zu 20 m ungenau: Höhen der Touren kommen aus tourhoehen.py.
Braucht numpy und Pillow (nur für die Entwicklung, nicht auf dem Gerät).
"""
from __future__ import annotations

import http.client
import io
import math
import os
import time
import urllib.request
from concurrent.futures import ThreadPoolExecutor
from functools import lru_cache
from pathlib import Path

import numpy as np
from PIL import Image

TILE_URL = "https://s3.amazonaws.com/elevation-tiles-prod/terrarium/{z}/{x}/{y}.png"
CACHE = Path(os.environ.get("INFOTERMINAL_GELAENDE", Path.home() / ".cache/infoterminal/gelaende"))


def fetch(url: str) -> bytes:
    """Ein Lauf holt Hunderte Kacheln; ein einzelner Abbruch soll ihn nicht beenden."""
    request = urllib.request.Request(url, headers={"User-Agent": "Infoterminal/0.1"})
    for wait in (1, 4, 10, None):
        try:
            with urllib.request.urlopen(request, timeout=30) as response:
                return response.read()
        except (OSError, http.client.HTTPException):
            if wait is None:
                raise
            time.sleep(wait)
    raise AssertionError


def tile_file(z: int, x: int, y: int) -> Path:
    """Pfad der Kachel im Zwischenspeicher; lädt sie bei Bedarf."""
    file = CACHE / str(z) / str(x) / f"{y}.png"
    if not file.exists():
        data = fetch(TILE_URL.format(z=z, x=x, y=y))
        file.parent.mkdir(parents=True, exist_ok=True)
        temporary = file.with_suffix(f".{os.getpid()}.tmp")
        temporary.write_bytes(data)
        temporary.replace(file)
    return file


@lru_cache(maxsize=512)
def tile(z: int, x: int, y: int) -> np.ndarray:
    """Höhen einer Kachel in Metern (256 × 256)."""
    rgb = np.asarray(Image.open(io.BytesIO(tile_file(z, x, y).read_bytes())).convert("RGB"), dtype=np.float64)
    return rgb[..., 0] * 256 + rgb[..., 1] + rgb[..., 2] / 256 - 32768


def to_pixel(lat: float, lon: float, z: int) -> tuple[float, float]:
    n = 256 * 2**z
    x = (lon + 180) / 360 * n
    y = (1 - math.asinh(math.tan(math.radians(lat))) / math.pi) / 2 * n
    return x, y


def tiles_for(west: float, south: float, east: float, north: float, z: int) -> list[tuple[int, int, int]]:
    x0, y0 = (int(v // 256) for v in to_pixel(north, west, z))
    x1, y1 = (int(v // 256) for v in to_pixel(south, east, z))
    return [(z, x, y) for x in range(x0, x1 + 1) for y in range(y0, y1 + 1)]


def download(west: float, south: float, east: float, north: float, z: int) -> list[Path]:
    with ThreadPoolExecutor(12) as pool:
        return list(pool.map(lambda t: tile_file(*t), tiles_for(west, south, east, north, z)))
