#!/usr/bin/env bash
# Baut das ganze Programm nach dist/: Karten, Inhalte, Oberfläche für Terminal und Handy, Server.
#
#   werkzeuge/bauen.sh               alles prüfen und bauen
#   werkzeuge/bauen.sh --teilweise   nur für die Entwicklung: unvollständige Inhalte sind erlaubt
#
# dist/ läuft danach ohne Änderung auf diesem Gerät ("./infoterminal start") und auf dem
# Webspace (werkzeuge/hochladen.sh). Nichts darin von Hand ändern.
set -euo pipefail
cd "$(dirname "$0")/.."

teilweise=()
for option in "$@"; do
  case "$option" in
    --teilweise) teilweise=(--teilweise) ;;
    *) echo "Unbekannte Option: $option" >&2; exit 2 ;;
  esac
done

version=$(node -p "require('./web/package.json').version")
geraet=$(sed -n 's/^VERSION = "\(.*\)"$/\1/p' geraet/infoterminal/__init__.py)
if [[ "$version" != "$geraet" ]]; then
  echo "Zwei Fassungen: web/package.json hat $version, geraet/infoterminal/__init__.py hat $geraet." >&2
  exit 1
fi

[[ -d web/node_modules ]] || npm --prefix web ci
werkzeuge/karten/bauen.sh
node web/scripts/build-content.mjs "${teilweise[@]}"
node werkzeuge/karten/standbilder.mjs
npm --prefix web run --silent bauen

# Erst daneben fertig zusammenstellen, dann tauschen: Ein laufender Server sieht nie einen
# halben Bau, und bricht etwas ab, bleibt der alte stehen.
neu=dist.neu
rm -rf "$neu"
mkdir -p "$neu"
cp -a web/dist "$neu/oeffentlich"
cp -a server/oeffentlich/. "$neu/oeffentlich/"
cp -a server/privat "$neu/privat"
cp -a server/server.beispiel.ini "$neu/privat/"
echo "$version" > "$neu/privat/version.txt"

rm -rf dist.alt
[[ ! -d dist ]] || mv dist dist.alt
mv "$neu" dist
rm -rf dist.alt
echo "Fertig: dist/ (Fassung $version, $(du -sh dist | cut -f1))"
