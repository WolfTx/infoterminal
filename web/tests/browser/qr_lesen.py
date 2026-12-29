"""Liest abfotografierte QR-Codes und vergleicht sie mit dem, was sie sagen sollen.

Aufruf: qr_lesen.py <ordner>; darin liegen die Bilder und liste.json: [{"datei", "seite", "text"}].
Exitcode 3, wenn OpenCV fehlt.
"""
import json
import sys
from pathlib import Path

try:
    import cv2
except ImportError:
    sys.exit(3)


def lesen(bild):
    """Beide Leser von OpenCV, auch vergrößert: Bei feinen Codes scheitert mal der eine, mal der andere."""
    for faktor in (1, 2, 3):
        gross = cv2.resize(bild, None, fx=faktor, fy=faktor, interpolation=cv2.INTER_CUBIC)
        for leser in (cv2.QRCodeDetector(), cv2.QRCodeDetectorAruco()):
            text = leser.detectAndDecode(gross)[0]
            if text:
                return text
    return ""


ordner = Path(sys.argv[1])
fehler = 0
for eintrag in json.loads((ordner / "liste.json").read_text()):
    gelesen = lesen(cv2.imread(str(ordner / eintrag["datei"])))
    if not gelesen or (eintrag["text"] and gelesen != eintrag["text"]):
        fehler += 1
        print(f"{eintrag['seite']}: gelesen „{gelesen}“, erwartet „{eintrag['text'] or 'irgendetwas'}“")
sys.exit(1 if fehler else 0)
