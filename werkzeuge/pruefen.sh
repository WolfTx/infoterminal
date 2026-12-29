#!/usr/bin/env bash
# Prüft alles: Inhalte, Typen, Tests von Oberfläche, Server und Gerät, danach den fertigen Bau
# im Browser.
#
#   werkzeuge/pruefen.sh                 alles; baut dafür dist/ neu
#   werkzeuge/pruefen.sh --schnell       den Rundgang durch die Seiten nur auf Deutsch, TV und Handy
#   werkzeuge/pruefen.sh --ohne-browser  nur, was ohne Browser geht
#
# Teile, die nichts miteinander zu tun haben, laufen gleichzeitig. Ein Protokoll erscheint nur,
# wenn ein Teil durchfällt; was mangels Werkzeug übersprungen wurde, steht immer da.
# Exitcode 0 = alles bestanden.
set -uo pipefail
cd "$(dirname "$0")/.."

schnell='' browser=ja
for option in "$@"; do
  case "$option" in
    --schnell) schnell=ja ;;
    --ohne-browser) browser='' ;;
    *) echo "Unbekannte Option: $option" >&2; exit 2 ;;
  esac
done

ordner=$(mktemp -d "${TMPDIR:-/tmp}/pruefen-XXXXXX")
trap 'rm -rf "${ordner:?}"' EXIT
durchgefallen=0
namen=() nummern=()

# teil <Name> <Befehl …>: startet im Hintergrund, das Ergebnis meldet abwarten
teil() {
  local name=$1
  shift
  "$@" > "$ordner/${#namen[@]}.txt" 2>&1 &
  namen+=("$name")
  nummern+=("$!")
}

abwarten() {
  local i
  for i in "${!namen[@]}"; do
    if wait "${nummern[$i]}"; then
      echo "✓ ${namen[$i]}"
      grep -E '^– |\(übersprungen: |^OK \(skipped=' "$ordner/$i.txt" | sort -u | sed 's/^ */    /'
    else
      echo "✗ ${namen[$i]}"
      tail -n 60 "$ordner/$i.txt" | sed 's/^/    /'
      durchgefallen=1
    fi
  done
  namen=() nummern=()
}

syntax() {
  local datei gut=0
  while IFS= read -r datei; do
    case "$datei" in
      *.php) php -l "$datei" > /dev/null || gut=1 ;;
      *) bash -n "$datei" || gut=1 ;;
    esac
  done < <(find server werkzeuge paket \( -name '*.php' -o -name '*.sh' \) -type f; grep -lsE '^#!.*\b(ba)?sh\b' infoterminal paket/* 2> /dev/null)
  return "$gut"
}

teil "Inhalte vollständig und richtig aufgebaut" node web/scripts/build-content.mjs --pruefen
teil "Typen der Oberfläche" npm --prefix web run --silent pruefen
teil "Oberfläche: einzelne Funktionen" npm --prefix web test --silent
teil "Server" php server/tests/run.php
teil "Gerät" python3 -B -m unittest discover -s geraet/tests
teil "PHP und Shell lesbar" syntax
abwarten

if [[ -n "$browser" ]]; then
  teil "Gesamtbau" werkzeuge/bauen.sh
  abwarten
  if [[ "$durchgefallen" == 0 ]]; then
    # Zuerst, was auf Zeiten achtet. Neben dem Rundgang, der jeden Kern beschäftigt, kämen Tipps und Bilder zu spät.
    teil "Ohne Netz und Selbstaktualisierung" env INFOTERMINAL_TESTPORT=8151 node web/tests/browser/offline.mjs
    teil "Zustände: Rücksprung, Ruhe, Nacht, Fernsehen" env INFOTERMINAL_TESTPORT=8171 node web/tests/browser/zustaende.mjs
    teil "Dauerlauf" env INFOTERMINAL_TESTPORT=8172 node web/tests/browser/dauerlauf.mjs
    teil "Karte" env INFOTERMINAL_PORT=8173 node werkzeuge/karten/pruefen.mjs
    abwarten
    seiten=web/tests/browser/seiten.mjs
    if [[ -n "$schnell" ]]; then
      teil "Alle Seiten auf Deutsch" env INFOTERMINAL_TESTPORT=8161 node "$seiten" --schnell
    else
      teil "Alle Seiten: Fernseher" env INFOTERMINAL_TESTPORT=8161 node "$seiten" --groessen tv,4k,zoll43
      teil "Alle Seiten: kleinere Bildschirme" env INFOTERMINAL_TESTPORT=8162 node "$seiten" --groessen zoll24,zoll20,zoll15
      teil "Alle Seiten: Tablet und hochkant" env INFOTERMINAL_TESTPORT=8163 node "$seiten" --groessen tablet,hoch
      teil "Alle Seiten: Handy" env INFOTERMINAL_TESTPORT=8164 node "$seiten" --groessen handy,handyklein
    fi
    abwarten
  fi
fi

if [[ "$durchgefallen" == 0 ]]; then echo "Alles bestanden."; else echo "Nicht alles bestanden." >&2; fi
exit "$durchgefallen"
