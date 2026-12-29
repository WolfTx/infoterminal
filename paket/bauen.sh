#!/usr/bin/env bash
# Packt das gebaute Programm als Debian-Paket, für die Vorführung und für den Kiosk.
#
#   paket/bauen.sh                 nimmt dist/, legt das Paket in paket/ ab
#   paket/bauen.sh --dist ORDNER   nimmt einen anderen Bau
#   paket/bauen.sh --nach ORDNER   legt das Paket woanders ab
#
# Braucht keine root-Rechte. Vorher werkzeuge/bauen.sh ausführen.
set -euo pipefail
cd "$(dirname "$0")/.."

name=infoterminal
dist=dist
ziel=paket
while [[ $# -gt 0 ]]; do
  case "$1" in
    --dist | --nach)
      [[ -n "${2:-}" ]] || { echo "Nach $1 fehlt der Ordner." >&2; exit 2; }
      if [[ "$1" == --dist ]]; then dist=$2; else ziel=$2; fi
      shift 2
      ;;
    *) echo "Unbekannte Option: $1" >&2; exit 2 ;;
  esac
done

for datei in oeffentlich/terminal.html oeffentlich/index.html oeffentlich/lizenzen.txt oeffentlich/api/index.php \
  oeffentlich/verwaltung/index.php privat/pfade.php privat/bin/kennwort.php privat/bin/waechter.php \
  privat/bin/auffrischen.php privat/bin/pruefen.php privat/version.txt; do
  if [[ ! -e "$dist/$datei" ]]; then
    echo "$dist/$datei fehlt: Das Programm ist noch nicht (vollständig) gebaut. Zuerst: werkzeuge/bauen.sh" >&2
    exit 1
  fi
done
version=$(sed -n 's/^VERSION = "\(.*\)"$/\1/p' geraet/infoterminal/__init__.py)
if [[ "$(< "$dist/privat/version.txt")" != "$version" ]]; then
  echo "$dist/ hat Fassung $(< "$dist/privat/version.txt"), das Geräteprogramm $version. Zuerst: werkzeuge/bauen.sh" >&2
  exit 1
fi

ordner=$(mktemp -d "${TMPDIR:-/tmp}/paket-XXXXXX")
trap 'rm -rf "${ordner:?}"' EXIT
programm=$ordner/usr/share/$name
doku=$ordner/usr/share/doc/$name
mkdir -p "$ordner/DEBIAN" "$ordner/usr/bin" "$programm/geraet" "$programm/server/entwicklung" "$doku" \
  "$ordner/usr/share/applications" "$ordner/usr/share/icons/hicolor/scalable/apps"

# Das Programm liegt genauso beieinander wie im Projekt; danach suchen es paths.py und router.php.
cp -a infoterminal "$programm/"
cp -a "$dist" "$programm/dist"
cp -a geraet/infoterminal geraet/infoterminal.py geraet/kiosk geraet/beispielbilder geraet/geraet.beispiel.ini \
  geraet/geheim.beispiel.ini "$programm/geraet/"
cp -a server/entwicklung/router.php "$programm/server/entwicklung/"
cp -a server/server.beispiel.ini "$programm/server/"
find "$programm" -name __pycache__ -type d -prune -exec rm -rf {} +
ln -s "../share/$name/infoterminal" "$ordner/usr/bin/infoterminal"

cp paket/infoterminal.desktop "$ordner/usr/share/applications/$name.desktop"
cp paket/symbol.svg "$ordner/usr/share/icons/hicolor/scalable/apps/$name.svg"
cp paket/copyright paket/Kurzanleitung.md "$doku/"
mv "$programm/geraet/kiosk/LIESMICH.md" "$doku/Kiosk.md"

chmod -R u=rwX,go=rX "$ordner"
sed -e "s/@VERSION@/$version/" -e "s/@GROESSE@/$(du -sk --apparent-size "$ordner/usr" | cut -f1)/" paket/control > "$ordner/DEBIAN/control"
install -m 755 paket/postinst paket/prerm "$ordner/DEBIAN/"

mkdir -p "$ziel"
paket=$ziel/${name}_${version}_all.deb
# Fast alles darin ist schon gepackt (Bilder, Schriften, Karte): Stärkere Verfahren brauchten achtmal so
# lang und sparten nichts.
dpkg-deb --root-owner-group -Zgzip --build "$ordner" "$paket" > /dev/null
echo "Fertig: $paket ($(du -h "$paket" | cut -f1))"
if command -v lintian > /dev/null; then
  # Nicht für das Archiv von Debian gedacht: keine Handbuchseite, keine Änderungsliste. Die Dienste legt
  # erst kiosk-einrichten an, deshalb darf postinst sie selbst neu starten.
  lintian --suppress-tags no-manual-page,no-changelog,maintainer-script-calls-systemctl "$paket" || true
fi
