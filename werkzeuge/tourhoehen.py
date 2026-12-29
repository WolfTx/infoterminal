#!/usr/bin/env python3
"""Höhen für die Linien der Touren, aus dem Geländemodell des Landes Südtirol.

  tourhoehen.py EIN.gpx AUS.gpx            ergänzt oder ersetzt die Höhen aller Punkte
  tourhoehen.py punkt LAT LON [LAT LON …]  zeigt die Höhe einzelner Punkte

Quelle: Digitales Geländemodell 2,5 m der Autonomen Provinz Bozen – Südtirol (CC0), hier auf 5 m
gerechnet: https://data.civis.bz.it/de/dataset/modello-digitale-del-terreno-dtm-25m

Das Modell kennt nur den Boden. Auf Brücken und auf der Krone der Staumauer (Zufrittsee, 1850 m)
liegt der Weg höher; dort die Höhen danach von Hand anpassen.
Braucht numpy und Pillow (nur für die Entwicklung, nicht auf dem Gerät).
"""
from __future__ import annotations

import math
import os
import re
import sys
from functools import lru_cache
from pathlib import Path

import numpy as np
from PIL import Image

sys.path.insert(0, str(Path(__file__).resolve().parent))
import gelaende  # noqa: E402

SERVICE = (
    "https://geoservices9.civis.bz.it/geoserver/ows?service=WCS&version=2.0.1&request=GetCoverage"
    "&coverageId=p_bz-Elevation__DigitalTerrainModel-2.5m&subset=E({west},{east})&subset=N({south},{north})"
    "&scaleFactor=0.5&format=image/tiff"
)
CELL = 5
"""Meter je Bildpunkt nach der Verkleinerung"""
BLOCK = 2000
"""Meter Kantenlänge eines Ausschnitts, dazu ringsum MARGIN für die Übergänge"""
MARGIN = 10


def to_utm(lat: float, lon: float) -> tuple[float, float]:
    """ETRS89 / UTM 32N (EPSG:25832), das Bezugssystem des Landes. Reihe nach Krüger, unter 1 mm genau."""
    flattening = 1 / 298.257222101
    n = flattening / (2 - flattening)
    radius = 6378137.0 / (1 + n) * (1 + n**2 / 4 + n**4 / 64)
    series = (n / 2 - 2 / 3 * n**2 + 5 / 16 * n**3, 13 / 48 * n**2 - 3 / 5 * n**3, 61 / 240 * n**3)
    eccentricity = 2 * math.sqrt(n) / (1 + n)
    sine = math.sin(math.radians(lat))
    t = math.sinh(math.atanh(sine) - eccentricity * math.atanh(eccentricity * sine))
    offset = math.radians(lon - 9)
    xi = math.atan2(t, math.cos(offset))
    eta = math.asinh(math.sin(offset) / math.hypot(t, math.cos(offset)))
    north, east = xi, eta
    for j, factor in enumerate(series, 1):
        north += factor * math.sin(2 * j * xi) * math.cosh(2 * j * eta)
        east += factor * math.cos(2 * j * xi) * math.sinh(2 * j * eta)
    return 500000 + 0.9996 * radius * east, 0.9996 * radius * north


@lru_cache(maxsize=256)
def block(west: int, south: int) -> np.ndarray:
    """Höhen eines Ausschnitts, Zeile 0 im Norden. Einmal geladen, liegt er im Zwischenspeicher."""
    file = gelaende.CACHE / "land" / f"{west}-{south}.tif"
    if not file.exists():
        data = gelaende.fetch(SERVICE.format(west=west - MARGIN, east=west + BLOCK + MARGIN, south=south - MARGIN, north=south + BLOCK + MARGIN))
        file.parent.mkdir(parents=True, exist_ok=True)
        temporary = file.with_suffix(f".{os.getpid()}.tmp")
        temporary.write_bytes(data)
        temporary.replace(file)
    heights = np.asarray(Image.open(file), dtype=np.float64)
    size = (BLOCK + 2 * MARGIN) // CELL
    if heights.shape != (size, size):
        raise SystemExit(f"{file}: {heights.shape} statt {size} × {size} Punkte")
    return heights


def height(lat: float, lon: float) -> float:
    """Höhe in Metern, bilinear zwischen den vier Nachbarpunkten."""
    east, north = to_utm(lat, lon)
    west, south = int(east // BLOCK) * BLOCK, int(north // BLOCK) * BLOCK
    x = (east - (west - MARGIN)) / CELL - 0.5
    y = (south + BLOCK + MARGIN - north) / CELL - 0.5
    x0, y0 = int(x), int(y)
    fx, fy = x - x0, y - y0
    square = block(west, south)[y0 : y0 + 2, x0 : x0 + 2]
    if square.min() <= 0:
        raise SystemExit(f"{lat:.5f} {lon:.5f} liegt außerhalb des Geländemodells (nur Südtirol)")
    return float(np.array([1 - fy, fy]) @ square @ np.array([1 - fx, fx]))


def smooth(heights: list[float], distances: list[float], reach: float = 40.0) -> list[float]:
    """Gewichtetes Mittel entlang der Linie. Sonst zählt jede Unebenheit am Hang als Höhenmeter."""
    d, h = np.asarray(distances), np.asarray(heights)
    result = []
    for x in d:
        weights = np.maximum(0, 1 - np.abs(d - x) / reach)
        result.append(float(weights @ h / weights.sum()))
    return result


def add_heights(xml: str) -> str:
    pattern = re.compile(r"<trkpt\b([^>]*?)(?:/>|>(.*?)</trkpt>)", re.S)
    points = [
        (float(re.search(r'\blat="([^"]+)"', m[1])[1]), float(re.search(r'\blon="([^"]+)"', m[1])[1]))
        for m in pattern.finditer(xml)
    ]
    distances = [0.0]
    for (a, b), (c, d) in zip(points, points[1:]):
        distances.append(distances[-1] + math.hypot((c - a) * 111200, (d - b) * 111200 * math.cos(math.radians(a))))
    heights = iter(smooth([height(*p) for p in points], distances))

    def replace(m: re.Match) -> str:
        inner = re.sub(r"\s*<ele>.*?</ele>", "", m[2] or "", flags=re.S).strip()
        return f"<trkpt{m[1].rstrip()}><ele>{next(heights):.1f}</ele>{inner}</trkpt>"

    return pattern.sub(replace, xml)


def main(arguments: list[str]) -> int:
    match arguments:
        case ["punkt", *values] if values and len(values) % 2 == 0:
            for lat, lon in zip(values[::2], values[1::2]):
                print(f"{float(lat):.5f} {float(lon):.5f}  {height(float(lat), float(lon)):.0f} m")
        case [source, target]:
            Path(target).write_text(add_heights(Path(source).read_text(encoding="utf-8")), encoding="utf-8")
        case _:
            print(__doc__)
            return 2
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
