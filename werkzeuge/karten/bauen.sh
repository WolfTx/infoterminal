#!/usr/bin/env bash
#
# Baut die Kartendaten für Terminal und Handy: alles, was die Karte braucht, liegt danach auf dem
# eigenen Server. Zur Laufzeit wird kein Kartendienst gefragt.
#
#   werkzeuge/karten/bauen.sh          baut, was fehlt
#   werkzeuge/karten/bauen.sh --neu    baut alles neu; schon Geladenes bleibt im Zwischenspeicher
#   KARTEN_STAND=20270301 werkzeuge/karten/bauen.sh --neu     mit neueren Kartendaten
#
# Ergebnis in web/public/karten/:
#   region.pmtiles         Karte als Vektorkacheln: Zoom 8–14 überall, Zoom 15 im Kernbereich
#   gelaende.pmtiles       Höhenmodell für die Schummerung (Terrarium-Kodierung, WebP verlustfrei)
#   hoehenlinien.pmtiles   Höhenlinien alle 100 m
#   punkte.json            Gipfel, Hütten, Haltestellen, Seen
#   schrift/               Schriftzeichen für die Beschriftung
#
# Quellen: OpenStreetMap über den Tagesbau von Protomaps (ODbL, Angabe „© OpenStreetMap“ ist
# Pflicht und steht in der Karte), Terrain Tiles auf AWS (Namensnennung auf der Quellenseite),
# Noto Sans (SIL OFL). Braucht Node, Python 3, curl und tar; das Programm pmtiles lädt das Skript
# selbst in den Zwischenspeicher.
set -euo pipefail
export PYTHONDONTWRITEBYTECODE=1

hier=$(cd "$(dirname "${BASH_SOURCE[0]}")" && pwd)
ziel=$(cd "$hier/../../web/public" && pwd)/karten
speicher=${INFOTERMINAL_SPEICHER:-$HOME/.cache/infoterminal}

# West, Süd, Ost, Nord. Kernbereich: Martell, Latsch, Goldrain, Schlanders, Laas.
REGION=10.42,46.38,11.25,46.78
KERN=10.58,46.42,11.00,46.70

# Protomaps hält Tagesbauten nur etwa eine Woche vor. Was einmal geladen ist, bleibt im
# Zwischenspeicher; für neuere Daten hier oder in KARTEN_STAND ein aktuelles Datum eintragen.
STAND=${KARTEN_STAND:-20261222}

PMTILES_VERSION=1.31.2
declare -A PMTILES_SUMME=(
  [x86_64]=3ed7dbf4ec2e6dfe5e25b6f70d1ffc932729f93c86db353bf514dd71010a312f
  [arm64]=f8bd47e7ea866863489cad588fbaf2f31f42e5821f7a03f009b3769f05801cb1
)
SCHRIFT_STAND=028c18f713baecad011301ff7a69acc39bcc2ae7
# Grundzeichen und Umlaute, lateinisch erweitert, Satzzeichen. Fehlt doch einmal ein Zeichen,
# zeichnet es der Browser selbst.
SCHRIFT_BEREICHE=(0-255 256-511 8192-8447)

neu=nein
case "${1:-}" in
  '') ;;
  --neu) neu=ja ;;
  *) sed -n '3,9s/^# \{0,1\}//p' "${BASH_SOURCE[0]}"; exit 2 ;;
esac

mkdir -p "$ziel/schrift" "$speicher/werkzeuge" "$speicher/karten"
arbeit=$(mktemp -d "$speicher/karten/bau.XXXXXX")
trap 'rm -rf "$arbeit"' EXIT

meldung() { printf '%s\n' "$*"; }
holen() { curl -fsSL --retry 4 --retry-all-errors --connect-timeout 20 -A 'Infoterminal/0.1' "$@"; }
fehlt() { [[ $neu == ja || ! -s "$ziel/$1" ]]; }

pmtiles_laden() {
  local art=x86_64 ordner
  [[ $(uname -m) == aarch64 ]] && art=arm64
  ordner="$speicher/werkzeuge/pmtiles-$PMTILES_VERSION"
  pmtiles="$ordner/pmtiles"
  [[ -x $pmtiles ]] && return
  meldung "Programm pmtiles $PMTILES_VERSION laden"
  holen -o "$arbeit/pmtiles.tar.gz" \
    "https://github.com/protomaps/go-pmtiles/releases/download/v$PMTILES_VERSION/go-pmtiles_${PMTILES_VERSION}_Linux_$art.tar.gz"
  sha256sum --quiet -c <<<"${PMTILES_SUMME[$art]}  $arbeit/pmtiles.tar.gz"
  mkdir -p "$ordner"
  tar -xzf "$arbeit/pmtiles.tar.gz" -C "$ordner" pmtiles
}

python_finden() {
  python=python3
  python3 -c 'import numpy, PIL, scipy, contourpy' 2>/dev/null && return
  local umgebung="$speicher/werkzeuge/python"
  python="$umgebung/bin/python"
  "$python" -c 'import numpy, PIL, scipy, contourpy' 2>/dev/null && return
  meldung 'Python-Pakete in eigene Umgebung laden (nichts am System)'
  python3 -m venv "$umgebung"
  "$python" -m pip install -q numpy Pillow scipy contourpy
}

# ausschnitt RAHMEN VON BIS: lädt einen Ausschnitt des Tagesbaus, setzt die Variable ausschnitt.
ausschnitt() {
  ausschnitt="$speicher/karten/$STAND-$1-z$2-$3.pmtiles"
  [[ -s $ausschnitt ]] && return
  meldung "Kartendaten vom $STAND laden: Zoom $2–$3, Rahmen $1"
  "$pmtiles" extract -q "https://build.protomaps.com/$STAND.pmtiles" "$arbeit/ausschnitt.pmtiles" \
    --bbox="$1" --minzoom="$2" --maxzoom="$3" || {
    meldung "Der Tagesbau $STAND ist nicht erreichbar. Ältere Bauten werden gelöscht: aktuelles Datum in KARTEN_STAND angeben."
    exit 1
  }
  mv "$arbeit/ausschnitt.pmtiles" "$ausschnitt"
}

pmtiles_laden

if fehlt region.pmtiles; then
  ausschnitt "$REGION" 8 14
  ueberall=$ausschnitt
  ausschnitt "$KERN" 15 15
  meldung 'Karte zusammensetzen'
  "$pmtiles" merge -q "$ueberall" "$ausschnitt" "$arbeit/region.pmtiles"
  "$pmtiles" verify -q "$arbeit/region.pmtiles"
  mv "$arbeit/region.pmtiles" "$ziel/"
fi

if fehlt punkte.json; then
  ausschnitt "$REGION" 15 15
  meldung 'Gipfel, Hütten und Haltestellen'
  node "$hier/punkte.mjs" "$ausschnitt" "$arbeit/punkte.json" "$KERN"
  mv "$arbeit/punkte.json" "$ziel/"
fi

for was in gelaende hoehenlinien; do
  fehlt "$was.pmtiles" || continue
  [[ $was == gelaende ]] && meldung 'Gelände' || meldung 'Höhenlinien'
  python_finden
  # shellcheck disable=SC2086
  "$python" "$hier/relief.py" "$was" ${REGION//,/ } "$arbeit/$was.mbtiles"
  "$pmtiles" convert -q "$arbeit/$was.mbtiles" "$arbeit/$was.pmtiles"
  "$pmtiles" verify -q "$arbeit/$was.pmtiles"
  mv "$arbeit/$was.pmtiles" "$ziel/"
done

for schnitt in Regular Medium Italic; do
  for bereich in "${SCHRIFT_BEREICHE[@]}"; do
    datei="schrift/noto-sans-${schnitt,,}/$bereich.pbf"
    [[ -s $ziel/$datei ]] && continue
    mkdir -p "$ziel/${datei%/*}"
    holen -o "$arbeit/zeichen.pbf" \
      "https://raw.githubusercontent.com/protomaps/basemaps-assets/$SCHRIFT_STAND/fonts/Noto%20Sans%20$schnitt/$bereich.pbf"
    mv "$arbeit/zeichen.pbf" "$ziel/$datei"
  done
done
if [[ ! -s $ziel/schrift/OFL.txt ]]; then
  holen -o "$ziel/schrift/OFL.txt" "https://raw.githubusercontent.com/protomaps/basemaps-assets/$SCHRIFT_STAND/fonts/OFL.txt"
fi

# Prüfsummen der Schriftzeichen: Sie kommen aus einem festen Stand und dürfen sich nie ändern.
(cd "$ziel/schrift" && sha256sum --quiet -c "$hier/schrift.sha256")

meldung "Fertig: $ziel"
(cd "$ziel" && du -sch --apparent-size region.pmtiles gelaende.pmtiles hoehenlinien.pmtiles punkte.json schrift | sed 's/^/  /')
