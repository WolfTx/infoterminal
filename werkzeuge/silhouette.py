#!/usr/bin/env python3
"""Berechnet die Silhouette der Ortlergruppe aus dem Höhenmodell.

Blick vom Vinschgau nach Süden: links Osten (Hasenöhrl), rechts Westen (Ortler). Für jede
Länge zählt der höchste Punkt im Breitenband der jeweiligen Kette. Das ist eine
Parallelansicht, keine Fotoperspektive, dafür stimmen Lage und Höhen untereinander.

Ergebnis: web/src/lib/skyline.json (Punkte als [Lage, Höhe in m]; 0 ist EAST, 1 ist WEST).
"""
from __future__ import annotations

import json
import sys
from pathlib import Path

import numpy as np

sys.path.insert(0, str(Path(__file__).parent))
import gelaende  # noqa: E402

EAST, WEST = 10.945, 10.505
# So weit geht es hinter WEST weiter: In der Bergansicht am Fernseher verdeckt der QR-Code die
# rechte Seite, und dort sollen nicht Königsspitze und Ortler stehen.
FAR_WEST = 10.36
ZOOM = 12
POINTS = 520

# Name, Breitenband (Süd, Nord)
RIDGES = [
    ("hauptkamm", 46.400, 46.560),
    ("vorderkamm", 46.560, 46.625),
]

# Amtliche Höhen (Hotelfakten bzw. Alpenvereinskarte); Lage in Grad
SUMMITS = [
    ("Hasenöhrl", 3257, 46.5405, 10.8590),
    ("Zufrittspitze", 3439, 46.4993, 10.7867),
    ("Cevedale", 3769, 46.4430, 10.6240),
    ("Königsspitze", 3851, 46.4786, 10.5686),
    ("Ortler", 3905, 46.5090, 10.5447),
]


def band(south: float, north: float) -> np.ndarray:
    """Höchster Punkt je Spalte zwischen EAST und FAR_WEST, Spalten von Ost nach West."""
    gelaende.download(FAR_WEST, south, EAST, north, ZOOM)
    left, top = gelaende.to_pixel(north, FAR_WEST, ZOOM)
    right, bottom = gelaende.to_pixel(south, EAST, ZOOM)
    x0, x1, y0, y1 = int(left), int(right), int(top), int(bottom)
    columns = np.full(x1 - x0, -np.inf)
    for tx in range(x0 // 256, (x1 - 1) // 256 + 1):
        for ty in range(y0 // 256, (y1 - 1) // 256 + 1):
            data = gelaende.tile(ZOOM, tx, ty)
            rows = slice(max(0, y0 - ty * 256), min(256, y1 - ty * 256))
            for column in range(max(0, x0 - tx * 256), min(256, x1 - tx * 256)):
                index = tx * 256 + column - x0
                columns[index] = max(columns[index], data[rows, column].max())
    return columns[::-1]


def simplify(points: list[tuple[float, float]], tolerance: float) -> list[tuple[float, float]]:
    """Douglas-Peucker; x wird auf die wahre Breite (rund 33.500 m) gestreckt."""
    if len(points) < 3:
        return points
    (x0, y0), (x1, y1) = points[0], points[-1]
    worst, index = 0.0, 0
    for i, (x, y) in enumerate(points[1:-1], 1):
        distance = abs(y - (y0 + (y1 - y0) * (x - x0) / (x1 - x0)))
        if distance > worst:
            worst, index = distance, i
    if worst <= tolerance:
        return [points[0], points[-1]]
    return simplify(points[: index + 1], tolerance)[:-1] + simplify(points[index:], tolerance)


def main() -> None:
    layers = []
    columns = int(gelaende.to_pixel(0, EAST, ZOOM)[0]) - int(gelaende.to_pixel(0, WEST, ZOOM)[0])
    step = (columns - 1) / (POINTS - 1)
    for name, south, north in RIDGES:
        values = band(south, north)
        sampled = np.interp(np.arange(0, len(values) - 1, step), np.arange(len(values)), values)
        points = [(i / (POINTS - 1), float(v)) for i, v in enumerate(sampled)]
        # Einzeln vereinfacht: Wo nur 0 bis 1 gezeigt wird, endet die Kette an einem eigenen Punkt.
        line = simplify(points[:POINTS], 14.0)[:-1] + simplify(points[POINTS - 1 :], 14.0)
        layers.append({"name": name, "punkte": [[round(x, 4), round(y)] for x, y in line]})
        print(f"{name}: {len(line)} Punkte, {min(p[1] for p in line):.0f}–{max(p[1] for p in line):.0f} m")
    summits = [
        {"name": name, "hoehe": height, "x": round((EAST - lon) / (EAST - WEST), 4)}
        for name, height, _lat, lon in SUMMITS
    ]
    target = Path(__file__).parent.parent / "web/src/lib/skyline.json"
    target.write_text(
        json.dumps({"breiteMeter": round((EAST - WEST) * 111320 * 0.6885), "ebenen": layers, "gipfel": summits}, ensure_ascii=False),
        encoding="utf-8",
    )
    print(target, f"{target.stat().st_size / 1000:.1f} kB")


if __name__ == "__main__":
    main()
