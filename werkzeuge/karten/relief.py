#!/usr/bin/env python3
"""Baut aus dem Höhenmodell die Kacheln für Schummerung und Höhenlinien.

  relief.py gelaende WEST SUED OST NORD ZIEL.mbtiles
  relief.py hoehenlinien WEST SUED OST NORD ZIEL.mbtiles

Das Höhenmodell der Terrain Tiles stammt hier aus Radardaten mit rund 30 m Auflösung und hat in
steilen Flanken einzelne Löcher und Spitzen. Ohne Bereinigung sieht die Schummerung pockennarbig
aus, und um jedes Loch zieht sich ein Kringel aus Höhenlinien. Deshalb werden Ausreißer ersetzt
und die Höhen leicht geglättet. Für Höhenangaben zu Touren ist das Ergebnis nicht gedacht, dafür
gibt es werkzeuge/tourhoehen.py.

Braucht numpy, Pillow, scipy und contourpy (nur für die Entwicklung).
"""
from __future__ import annotations

import gzip
import io
import json
import math
import sqlite3
import sys
import time
import urllib.error
from concurrent.futures import ThreadPoolExecutor
from pathlib import Path

import contourpy
import numpy as np
from PIL import Image
from scipy import ndimage

sys.path.insert(0, str(Path(__file__).resolve().parent.parent))
import gelaende  # noqa: E402

Bounds = tuple[float, float, float, float]

SOURCE_SIZE = 256
TILE_SIZE = 512
TERRAIN_ZOOMS = range(8, 13)

CONTOUR_STEP = 100
CONTOUR_MAIN = 500
# Zoomstufe → Abstand der Linien. Darüber vergrößert die Karte die Kacheln der letzten Stufe.
CONTOUR_ZOOMS = {11: CONTOUR_MAIN, 12: CONTOUR_STEP}
EXTENT = 4096
# Kürzere geschlossene Linien sind fast immer Rauschen auf Kuppen und in Mulden.
SHORTEST_RING = 500


def tile_range(bounds: Bounds, z: int) -> tuple[int, int, int, int]:
    tiles = gelaende.tiles_for(*bounds, z)
    return min(t[1] for t in tiles), min(t[2] for t in tiles), max(t[1] for t in tiles), max(t[2] for t in tiles)


def meters_per_pixel(bounds: Bounds, z: int) -> float:
    """Kantenlänge eines Rasterpunkts der Quellkacheln in der Mitte des Ausschnitts"""
    return 40075016.7 * math.cos(math.radians((bounds[1] + bounds[3]) / 2)) / (SOURCE_SIZE * 2**z)


def download(tiles: list[tuple[int, int, int]]) -> None:
    """Lädt fehlende Kacheln. Der Speicherdienst trennt bei vielen Anfragen gelegentlich die Verbindung."""
    for attempt in range(6):
        try:
            with ThreadPoolExecutor(8) as pool:
                list(pool.map(lambda t: gelaende.tile_file(*t), tiles))
            return
        except (urllib.error.URLError, ConnectionError, TimeoutError) as error:
            if attempt == 5:
                raise
            print(f"  Abruf unterbrochen ({error}), nächster Versuch", file=sys.stderr)
            time.sleep(2 * (attempt + 1))


def heights(z: int, x0: int, y0: int, x1: int, y1: int, blur: float) -> np.ndarray:
    """Bereinigtes Höhenraster der Quellkacheln x0–x1, y0–y1.

    Rundum wird eine Kachel mehr geladen, damit Filter am Rand keine Kante erzeugen."""
    columns, rows = range(x0 - 1, x1 + 2), range(y0 - 1, y1 + 2)
    download([(z, x, y) for x in columns for y in rows])
    raster = np.block([[gelaende.tile(z, x, y) for x in columns] for y in rows]).astype(np.float32)
    median = ndimage.median_filter(raster, 7)
    deviation = np.abs(raster - median)
    roughness = ndimage.uniform_filter(np.minimum(deviation, 30), 15)
    raster = np.where(deviation > 8 + 3 * roughness, median, raster)
    raster = ndimage.gaussian_filter(raster, blur)
    return raster[SOURCE_SIZE:-SOURCE_SIZE, SOURCE_SIZE:-SOURCE_SIZE]


class MBTiles:
    """Zwischenformat, das „pmtiles convert“ versteht."""

    def __init__(self, path: str, metadata: dict[str, str]):
        Path(path).unlink(missing_ok=True)
        self.db = sqlite3.connect(path)
        self.db.execute("CREATE TABLE metadata (name TEXT, value TEXT)")
        self.db.execute("CREATE TABLE tiles (zoom_level INTEGER, tile_column INTEGER, tile_row INTEGER, tile_data BLOB)")
        self.db.executemany("INSERT INTO metadata VALUES (?, ?)", metadata.items())
        self.count = 0
        self.size = 0

    def add(self, z: int, x: int, y: int, data: bytes) -> None:
        # MBTiles zählt die Zeilen von Süden nach Norden
        self.db.execute("INSERT INTO tiles VALUES (?, ?, ?, ?)", (z, x, 2**z - 1 - y, data))
        self.count += 1
        self.size += len(data)

    def close(self) -> None:
        self.db.execute("CREATE UNIQUE INDEX tile_index ON tiles (zoom_level, tile_column, tile_row)")
        self.db.commit()
        self.db.close()


# --- Gelände ------------------------------------------------------------------------------


def round_heights(raster: np.ndarray, z: int, meters_per_pixel: float) -> np.ndarray:
    """Rundet so grob, wie es in der Schummerung nicht auffällt. Halbiert die Dateigröße.

    In der Ebene würden grobe Stufen als Terrassen sichtbar, am Hang gehen sie unter. In kleinen
    Zoomstufen ist ein Pixel breiter, dort darf auch die Stufe höher sein."""
    slope = np.hypot(*np.gradient(raster, meters_per_pixel))
    step = 0.25 * 2 ** (TERRAIN_ZOOMS[-1] - z) * np.select([slope < 0.06, slope < 0.2], [1, 2], 4)
    return np.round(raster / step) * step


def terrarium(raster: np.ndarray) -> np.ndarray:
    """Höhen in Farbwerte: Rot × 256 + Grün + Blau / 256 − 32768"""
    value = np.round((raster.astype(np.float64) + 32768) * 256).astype(np.int64)
    return np.stack([value >> 16, (value >> 8) & 255, value & 255], axis=-1).astype(np.uint8)


def webp(pixels: np.ndarray) -> bytes:
    out = io.BytesIO()
    Image.fromarray(pixels).save(out, "WEBP", lossless=True, quality=100, method=6)
    return out.getvalue()


def build_terrain(bounds: Bounds, target: str) -> MBTiles:
    west, south, east, north = bounds
    archive = MBTiles(target, {
        "name": "Gelände",
        "format": "webp",
        "type": "baselayer",
        "bounds": f"{west},{south},{east},{north}",
        "minzoom": str(TERRAIN_ZOOMS[0]),
        "maxzoom": str(TERRAIN_ZOOMS[-1]),
        "encoding": "terrarium",
    })
    for z in TERRAIN_ZOOMS:
        x0, y0, x1, y1 = tile_range(bounds, z)
        # Eine Kachel mit 512 Punkten fasst vier der Quelle aus der nächsten Zoomstufe.
        raster = heights(z + 1, 2 * x0, 2 * y0, 2 * x1 + 1, 2 * y1 + 1, blur=1.4)
        pixels = terrarium(round_heights(raster, z, meters_per_pixel(bounds, z + 1)))
        places = [(x, y) for x in range(x0, x1 + 1) for y in range(y0, y1 + 1)]

        def encode(place: tuple[int, int]) -> bytes:
            left, top = (place[0] - x0) * TILE_SIZE, (place[1] - y0) * TILE_SIZE
            return webp(pixels[top : top + TILE_SIZE, left : left + TILE_SIZE])

        with ThreadPoolExecutor() as pool:
            for (x, y), data in zip(places, pool.map(encode, places)):
                archive.add(z, x, y, data)
    return archive


# --- Höhenlinien --------------------------------------------------------------------------


def varint(value: int) -> bytes:
    out = bytearray()
    while value > 127:
        out.append(value & 127 | 128)
        value >>= 7
    out.append(value)
    return bytes(out)


def field(number: int, data: bytes) -> bytes:
    return varint(number << 3 | 2) + varint(len(data)) + data


def packed(values: list[int]) -> bytes:
    return b"".join(map(varint, values))


def zigzag(value: int) -> int:
    return value << 1 if value >= 0 else -value * 2 - 1


def line_geometry(lines: list[np.ndarray]) -> list[int]:
    """Befehle nach der Vector-Tile-Spezifikation: 1 = Anfang, 2 = Linie bis"""
    commands: list[int] = []
    x = y = 0
    for line in lines:
        for i, (px, py) in enumerate(line.tolist()):
            if i == 0:
                commands.append(1 << 3 | 1)
            elif i == 1:
                commands.append(len(line) - 1 << 3 | 2)
            commands += [zigzag(px - x), zigzag(py - y)]
            x, y = px, py
    return commands


def contour_tile(levels: dict[int, list[np.ndarray]]) -> bytes:
    """Kachel mit einer Ebene „hoehenlinien“; jede Höhe ist ein Objekt mit den Feldern hoehe und haupt."""
    features = []
    values = [varint(5 << 3) + varint(height) for height in levels]
    values += [varint(7 << 3) + varint(flag) for flag in (0, 1)]
    for index, (height, lines) in enumerate(levels.items()):
        main = len(levels) + (height % CONTOUR_MAIN == 0)
        features.append(field(2, field(2, packed([0, index, 1, main])) + varint(3 << 3) + varint(2) + field(4, packed(line_geometry(lines)))))
    layer = field(1, b"hoehenlinien") + b"".join(features) + field(3, b"hoehe") + field(3, b"haupt")
    layer += b"".join(field(4, v) for v in values) + varint(5 << 3) + varint(EXTENT) + varint(15 << 3) + varint(2)
    return gzip.compress(field(3, layer), 9, mtime=0)


def simplify(points: np.ndarray, tolerance: float) -> np.ndarray:
    """Douglas-Peucker ohne Rekursion"""
    keep = np.zeros(len(points), bool)
    keep[[0, -1]] = True
    stack = [(0, len(points) - 1)]
    while stack:
        first, last = stack.pop()
        if last - first < 2:
            continue
        a, b = points[first], points[last]
        between = points[first + 1 : last] - a
        direction = b - a
        length = math.hypot(*direction)
        distance = np.hypot(*between.T) if length == 0 else np.abs(between[:, 0] * direction[1] - between[:, 1] * direction[0]) / length
        index = int(distance.argmax())
        if distance[index] > tolerance:
            middle = first + 1 + index
            keep[middle] = True
            stack += [(first, middle), (middle, last)]
    return points[keep]


def clip(line: np.ndarray, x0: float, y0: float, x1: float, y1: float) -> list[np.ndarray]:
    """Zerlegt eine Linie in die Stücke innerhalb des Rahmens. Je ein Punkt außerhalb bleibt stehen,
    damit die Linie bis zum Kachelrand reicht; was übersteht, schneidet die Karte ab."""
    inside = (line[:, 0] >= x0) & (line[:, 0] <= x1) & (line[:, 1] >= y0) & (line[:, 1] <= y1)
    touched = inside.copy()
    touched[1:] |= inside[:-1]
    touched[:-1] |= inside[1:]
    edges = np.flatnonzero(np.diff(np.concatenate(([0], touched.view(np.int8), [0]))))
    return [line[a:b] for a, b in zip(edges[::2], edges[1::2]) if b - a > 1]


def build_contours(bounds: Bounds, target: str) -> MBTiles:
    west, south, east, north = bounds
    layer = {"id": "hoehenlinien", "fields": {"hoehe": "Number", "haupt": "Boolean"}, "minzoom": min(CONTOUR_ZOOMS), "maxzoom": max(CONTOUR_ZOOMS)}
    archive = MBTiles(target, {
        "name": "Höhenlinien",
        "format": "pbf",
        "type": "overlay",
        "bounds": f"{west},{south},{east},{north}",
        "minzoom": str(min(CONTOUR_ZOOMS)),
        "maxzoom": str(max(CONTOUR_ZOOMS)),
        "json": json.dumps({"vector_layers": [layer]}),
    })
    source_zoom = 13
    sx0, sy0, sx1, sy1 = tile_range(bounds, source_zoom)
    raster = heights(source_zoom, sx0, sy0, sx1, sy1, blur=2.6)
    generator = contourpy.contour_generator(z=raster, name="serial", line_type=contourpy.LineType.Separate)
    pixel = meters_per_pixel(bounds, source_zoom)
    start = math.ceil(float(raster.min()) / CONTOUR_STEP) * CONTOUR_STEP
    contours: dict[int, list[np.ndarray]] = {}
    for height in range(start, int(raster.max()) + 1, CONTOUR_STEP):
        lines = []
        for line in generator.lines(height):
            length = np.hypot(*np.diff(line, axis=0).T).sum() * pixel
            if length < SHORTEST_RING and np.array_equal(line[0], line[-1]):
                continue
            # Rasterpunkte liegen in der Mitte der Pixel. Erst vereinfachen, dann zerschneiden:
            # So treffen sich die Linien benachbarter Kacheln.
            lines.append(simplify(line, 0.35) + 0.5)
        contours[height] = lines
    for z, step in CONTOUR_ZOOMS.items():
        x0, y0, x1, y1 = tile_range(bounds, z)
        size = SOURCE_SIZE * 2 ** (source_zoom - z)
        margin = size / 64
        for x in range(x0, x1 + 1):
            for y in range(y0, y1 + 1):
                left, top = x * size - sx0 * SOURCE_SIZE, y * size - sy0 * SOURCE_SIZE
                levels: dict[int, list[np.ndarray]] = {}
                for height, lines in contours.items():
                    if height % step:
                        continue
                    pieces = []
                    for line in lines:
                        low, high = line.min(0), line.max(0)
                        if high[0] < left or low[0] > left + size or high[1] < top or low[1] > top + size:
                            continue
                        for part in clip(line, left - margin, top - margin, left + size + margin, top + size + margin):
                            pixels = np.round((part - (left, top)) * EXTENT / size).astype(int)
                            changed = np.concatenate(([True], np.any(np.diff(pixels, axis=0) != 0, axis=1)))
                            if changed.sum() > 1:
                                pieces.append(pixels[changed])
                    if pieces:
                        levels[height] = pieces
                if levels:
                    archive.add(z, x, y, contour_tile(levels))
    return archive


def main(arguments: list[str]) -> int:
    match arguments:
        case ["gelaende" | "hoehenlinien" as what, west, south, east, north, target]:
            bounds = (float(west), float(south), float(east), float(north))
            archive = build_terrain(bounds, target) if what == "gelaende" else build_contours(bounds, target)
            archive.close()
            print(f"  {archive.count} Kacheln, {archive.size / 1e6:.1f} MB")
        case _:
            print(__doc__)
            return 2
    return 0


if __name__ == "__main__":
    sys.exit(main(sys.argv[1:]))
