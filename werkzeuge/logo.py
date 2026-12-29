#!/usr/bin/env python3
"""Zeichnet das Logo des Musterhauses und die Symbole der App.

    werkzeuge/logo.py                       „Berghotel“ über „Muster“
    werkzeuge/logo.py "Hotel" "Beispiel"    kleine Zeile, große Zeile

Schreibt web/public/logo/haus.svg, web/public/logo/symbol.svg, web/public/apple-touch-icon.png und
paket/symbol.svg. Die Schrift wird zu Umrissen: Das Logo sieht überall gleich aus. Ein echtes Haus legt
stattdessen sein eigenes Logo als haus.svg ab, doppelt so breit wie hoch.

Braucht fontTools mit brotli, für das PNG außerdem sharp aus web/node_modules.
"""

import subprocess
import sys
from pathlib import Path

from fontTools.pens.svgPathPen import SVGPathPen
from fontTools.pens.transformPen import TransformPen
from fontTools.ttLib import TTFont

ROOT = Path(__file__).resolve().parent.parent
PUBLIC = ROOT / "web/public"
ACCENT, INK, GROUND, PAPER, GOLD = "#2b4fa3", "#171717", "#182c44", "#f6f5f1", "#d9a441"
WIDTH, HEIGHT = 384, 192


def outline(font: str, weight: int, text: str, size: float, spacing: float, baseline: float) -> tuple[str, float]:
    """Text als Pfad, waagrecht in der Mitte des Logos; dazu seine Breite."""
    file = TTFont(PUBLIC / "schriften" / font)
    glyphs, names = file.getGlyphSet(location={"wght": weight}), file.getBestCmap()
    scale = size / file["head"].unitsPerEm
    chosen = [glyphs[names[ord(letter)]] for letter in text]
    width = sum(glyph.width * scale + spacing for glyph in chosen) - spacing
    x, pen = (WIDTH - width) / 2, SVGPathPen(glyphs, ntos=lambda value: f"{value:.2f}".rstrip("0").rstrip("."))
    for glyph in chosen:
        glyph.draw(TransformPen(pen, (scale, 0, 0, -scale, x, baseline)))
        x += glyph.width * scale + spacing
    return pen.getCommands(), width


def logo(small: str, big: str) -> str:
    size = 74.0
    name, width = outline("playfair-display.woff2", 700, big, size, 0, 180)
    if width > WIDTH - 16:
        name, width = outline("playfair-display.woff2", 700, big, size * (WIDTH - 16) / width, 0, 180)
    line, _ = outline("inter.woff2", 600, small.upper(), 21, 7, 112)
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 {WIDTH} {HEIGHT}" role="img" aria-label="{small} {big}">'
        f'<circle cx="246" cy="25" r="11" fill="{GOLD}"/>'
        f'<path d="M96 82 146 34l17 15 31-41 34 43 12-11 48 42" fill="none" stroke="{ACCENT}" stroke-width="7"'
        ' stroke-linejoin="round" stroke-linecap="round"/>'
        f'<path d="M180 27l14 15 13-13" fill="none" stroke="{ACCENT}" stroke-width="5" stroke-linejoin="round" stroke-linecap="round"/>'
        f'<path fill="{INK}" d="{line}"/><path fill="{ACCENT}" d="{name}"/></svg>\n'
    )


def symbol(corner: int) -> str:
    return (
        f'<svg xmlns="http://www.w3.org/2000/svg" viewBox="0 0 64 64"><rect width="64" height="64" rx="{corner}" fill="{GROUND}"/>'
        f'<circle cx="46" cy="17" r="5" fill="{GOLD}"/>'
        f'<path d="M6 48 20 29l6 6 11-17 9 14 4-4 8 20z" fill="{PAPER}" stroke="{PAPER}" stroke-width="2" stroke-linejoin="round"/></svg>\n'
    )


def main() -> None:
    small, big = sys.argv[1:3] if len(sys.argv) > 2 else ("Berghotel", "Muster")
    (PUBLIC / "logo/haus.svg").write_text(logo(small, big), encoding="utf-8")
    (PUBLIC / "logo/symbol.svg").write_text(symbol(12), encoding="utf-8")
    (ROOT / "paket/symbol.svg").write_text(symbol(14), encoding="utf-8")
    # Ohne runde Ecken: Die schneidet das Handy selbst.
    script = "require('sharp')(Buffer.from(process.argv[1])).resize(180, 180).flatten().png().toFile(process.argv[2])"
    subprocess.run(["node", "-e", script, symbol(0).replace("<svg ", '<svg width="180" height="180" '), str(PUBLIC / "apple-touch-icon.png")],
                   cwd=ROOT / "web", check=True)


if __name__ == "__main__":
    main()
