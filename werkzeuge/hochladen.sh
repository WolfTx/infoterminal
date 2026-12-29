#!/usr/bin/env bash
# Bringt dist/ auf den Webspace. Vorher werkzeuge/bauen.sh.
#
#   werkzeuge/hochladen.sh                         zeigt nur, was zu tun wäre
#   werkzeuge/hochladen.sh --wirklich              überträgt
#   werkzeuge/hochladen.sh --wirklich --erstmals   legt den Ordner dafür neu an
#
# Ein anderer Ordner als der unten eingetragene: --ziel <Ordner>
#
# Der Zugang (sftp.conf mit SFTP_HOST, SFTP_PORT und SFTP_USER, daneben sftp-passwort) liegt außerhalb des
# Projekts: in ~/.config/infoterminal/webspace oder dort, wohin INFOTERMINAL_ZUGANG zeigt.
#
# Im Zielordner entsteht dieselbe Aufteilung wie hier:
#
#   oeffentlich/   DocumentRoot der Domain
#   privat/        Programm
#   konfig/        server.ini und geheim.ini, von Hand abgelegt
#   daten/         was der Server sich merkt: Hinweis, Termine, Zählung
#   zugang/        Codes, von Hand abgelegt; solange es den Ordner gibt, kommt nur herein, wer einen hat
#
# konfig/, daten/ und zugang/ bekommen nur eine Sperre gegen Abrufe, ihren Inhalt fasst das Skript nie an.
# Beim ersten Mal legt es zugang/ leer an: Die Seite bleibt für alle zu, bis jemand sie öffnet.
#
# Auf dem Webspace können auch andere Seiten liegen. Übertragen wird deshalb nur in einen Ordner,
# in dem info-terminal.txt liegt, und neu angelegt wird er nur, wo noch nichts ist. Gelöscht wird
# nur, was dieses Skript selbst hochgeladen hat. Ordner, in die es nie schreiben darf, nennt
# INFOTERMINAL_GESPERRT, durch Leerzeichen getrennt.
#
# Der Probelauf baut keine Verbindung auf: Was oben liegt, steht in hochgeladen-<Ordner>.sha256
# neben diesem Skript. Stimmt das einmal nicht mehr, etwa nach einer zurückgespielten Sicherung,
# die Datei löschen; dann geht alles neu hinauf.
set -euo pipefail
export LC_ALL=C # byteweise sortieren: Nach deutscher Ordnung passen sort und comm nicht zusammen

# Gilt ohne --ziel. Der Ordner zählt ab dem, in dem man nach der Anmeldung steht.
ziel='public_html/infoterminal'

skript=$(realpath "$0")
cd "$(dirname "$skript")/.."

abbruch() {
  printf '%s\n' "$@" >&2
  exit 1
}

wirklich='' probelauf='' erstmals=''
while (($#)); do
  case "$1" in
    --ziel)
      (($# > 1)) || { echo "--ziel braucht einen Ordner." >&2; exit 2; }
      ziel=$2
      shift
      ;;
    --probelauf) probelauf=ja ;;
    --wirklich) wirklich=ja ;;
    --erstmals) erstmals=ja ;;
    *) echo "Unbekannte Option: $1" >&2; exit 2 ;;
  esac
  shift
done
[[ -z "$probelauf" ]] || wirklich=''

# --- Ziel ---

[[ -n "$ziel" ]] || abbruch "Es fehlt der Zielordner auf dem Webspace: --ziel <Ordner>, z. B. --ziel public_html/infoterminal"
ziel=${ziel%/}
# Nur eine Schreibweise: Mit "..", "./" oder "//" ließen sich die Sperren darunter umgehen.
teil='[A-Za-z0-9_][A-Za-z0-9._-]*'
[[ "$ziel" =~ ^$teil(/$teil)*$ ]] || abbruch \
  "Der Zielordner darf nur aus einfachen Namen bestehen, ohne Schrägstrich am Anfang, z. B. public_html/infoterminal"
case "/${ziel,,}/" in
  /public_html/) abbruch "public_html gehört einer anderen Seite. Das Terminal braucht einen eigenen Ordner darin." ;;
esac
read -ra gesperrt <<< "${INFOTERMINAL_GESPERRT:-}"
for name in "${gesperrt[@]}"; do
  [[ "/${ziel,,}/" != */"${name,,}"/* ]] || abbruch "$ziel gehört zu ${name,,}. Das Terminal braucht einen eigenen Ordner daneben."
done

# --- Bau ---

[[ -d dist/oeffentlich && -d dist/privat ]] || abbruch "dist/ fehlt. Zuerst werkzeuge/bauen.sh."

# Ein Komma kommt in keinem Ziel vor, so bekommt jedes seine eigene Datei.
stand="werkzeuge/hochgeladen-${ziel//\//,}.sha256"
ordner=$(mktemp -d "${TMPDIR:-/tmp}/hochladen-XXXXXX")
aufraeumen() {
  # Auch nach einem Abbruch, sobald oben etwas verändert ist
  [[ ! -d "$ordner/begonnen" ]] || cp "$ordner/oben" "$stand"
  rm -rf "${ordner:?}"
}
trap aufraeumen EXIT

# Eine Kopie, damit ein Bau, der währenddessen läuft, nichts durcheinanderbringt. Die Rechte gehen
# mit hinauf: Apache muss alles lesen können, schreiben soll nur der Besitzer.
bau="$ordner/bau"
mkdir "$bau"
cp -R dist/oeffentlich dist/privat "$bau/"
chmod -R u=rwX,go=rX "$bau"

fehlt=()
for datei in oeffentlich/{.htaccess,index.html,terminal.html,zugang.html,sw.js,sw-terminal.js,api/index.php,api/.user.ini,verwaltung/index.php,verwaltung/.user.ini} \
  privat/{.htaccess,pfade.php,version.txt,server.beispiel.ini,inhalte-server.json,bin/waechter.php,vorlagen/status.php}; do
  [[ -s "$bau/$datei" ]] || fehlt+=("  $datei")
done
((${#fehlt[@]} == 0)) || abbruch "dist/ ist unvollständig, es fehlt:" "${fehlt[@]}" "Zuerst werkzeuge/bauen.sh."

# In Namen deutet sftp Leerzeichen, Sterne und Anführungszeichen; Verweise legt es nicht an.
seltsam=$(cd "$bau" && { find . | grep '[^A-Za-z0-9._/-]' || true; find . ! -type f ! -type d; })
[[ -z "$seltsam" ]] || abbruch "Übertragen lassen sich nur gewöhnliche Dateien mit Namen aus A–Z, a–z, 0–9, Punkt, Strich und Unterstrich:" "$seltsam"

# --- Was ist zu tun? ---

(cd "$bau" && find oeffentlich privat -type f -print0 | sort -z | xargs -0 sha256sum) > "$ordner/neu"
if [[ -z "$erstmals" && -f "$stand" ]]; then cp "$stand" "$ordner/alt"; else : > "$ordner/alt"; fi

# Je Datei eine Zeile: neu, geändert, gleich oder gelöscht, dahinter der Pfad
awk '
  FILENAME == ARGV[1] { oben[$2] = $1; next }
  { print (!($2 in oben) ? "neu" : oben[$2] == $1 ? "gleich" : "geändert"), $2; delete oben[$2] }
  END { for (pfad in oben) print "gelöscht", pfad }
' "$ordner/alt" "$ordner/neu" | sort -k2 > "$ordner/plan"

auswahl() { awk -v arten=" $1 " 'index(arten, " " $1 " ") { print $2 }' "$ordner/plan"; }
anzahl() { auswahl "$1" | wc -l; }

menge=$(auswahl 'neu geändert' | (cd "$bau" && xargs -r stat -c %s) |
  awk '{ s += $1 } END { if (s < 1e6) printf "%.0f KB", s / 1e3; else printf "%.1f MB", s / 1e6 }')
{ grep -v '^gleich ' "$ordner/plan" || true; } | sed 's/^neu /neu      /'
echo
echo "Ziel: $ziel"
echo "Bau:  Fassung $(< "$bau/privat/version.txt") vom $(date -r dist/privat/version.txt '+%d.%m.%Y, %H:%M Uhr')"
echo "$(anzahl neu) neu, $(anzahl geändert) geändert (zusammen ${menge/./,}), $(anzahl gelöscht) zu löschen, $(anzahl gleich) unverändert"

if [[ -z "$(auswahl 'neu geändert gelöscht')" ]]; then
  echo "Oben liegt schon alles in dieser Fassung."
  exit 0
fi
if [[ -z "$wirklich" ]]; then
  echo "Probelauf: keine Verbindung, nichts übertragen. Zum Übertragen --wirklich anhängen."
  [[ -n "$erstmals" || -f "$stand" ]] || echo "Gibt es den Ordner noch nicht, kommt --erstmals dazu."
  exit 0
fi

# --- Zugang ---

# Der Zugang bleibt außerhalb des Projekts und steht in keiner Meldung.
zugang=$(realpath -m "${INFOTERMINAL_ZUGANG:-$HOME/.config/infoterminal/webspace}")
[[ -s "$zugang/sftp.conf" && -s "$zugang/sftp-passwort" ]] || abbruch "In $zugang fehlt sftp.conf oder sftp-passwort."
command -v sshpass > /dev/null && command -v sftp > /dev/null || abbruch "Es fehlt das Programm sshpass oder sftp."
# shellcheck source=/dev/null
source "$zugang/sftp.conf"
[[ -n "${SFTP_HOST:-}" && -n "${SFTP_USER:-}" ]] || abbruch "In $zugang/sftp.conf fehlt SFTP_HOST oder SFTP_USER."

exec 9< "$skript"
flock -n 9 || abbruch "Es läuft schon ein Hochladen."

# --- Übertragen ---

cat > "$bau/info-terminal.txt" << 'TEXT'
Infoterminal

Diesen Ordner füllt werkzeuge/hochladen.sh. Ohne diese Datei überträgt das Skript nichts,
damit es nie in einen fremden Ordner schreibt.

oeffentlich/   DocumentRoot der Domain
privat/        Programm
konfig/        server.ini und geheim.ini, von Hand abgelegt
daten/         was der Server sich merkt: Hinweis, Termine, Zählung
zugang/        Codes, von Hand abgelegt; solange es den Ordner gibt, kommt nur herein, wer einen hat
TEXT

# Alle Ordner, in denen die Dateien einer Liste liegen, übergeordnete zuerst
ordner_von() { awk '{ $0 = $2; while (sub(/\/[^\/]*$/, "")) print }' "$1" | sort -u; }

# Misslingt ein Befehl ohne Strich davor, hört sftp auf.
{
  if [[ -n "$erstmals" ]]; then
    # Entfernen lässt sich nur ein leerer Ordner. So ist sicher, dass hier noch nichts liegt; einen
    # leeren DocumentRoot hat vielleicht schon die Verwaltung der Domain angelegt, ein leeres zugang/ ein
    # abgerissener Versuch.
    echo "-mkdir $ziel"
    # Liegt hier schon ein Info-Terminal, misslingt das mkdir, und alles bleibt, wie es ist. Sonst nähme das
    # nächste rmdir einer Seite, für die es gerade keinen Code gibt, das Schloss weg.
    echo "-rmdir $ziel/info-terminal.txt"
    echo "mkdir $ziel/info-terminal.txt"
    echo "rmdir $ziel/info-terminal.txt"
    echo "-rmdir $ziel/oeffentlich"
    echo "-rmdir $ziel/zugang"
    echo "rmdir $ziel"
    echo "mkdir $ziel"
    # Zuerst verschlossen: Vielleicht führt schon eine Domain hierher.
    echo "mkdir $ziel/zugang"
    echo "put info-terminal.txt $ziel/info-terminal.txt"
  fi
  echo "get $ziel/info-terminal.txt ../info-terminal.txt"
  echo "lmkdir ../begonnen"
  for name in konfig daten; do
    echo "-mkdir $ziel/$name"
    echo "put privat/.htaccess $ziel/$name/.htaccess"
  done
  # Ohne mkdir: Fehlt der Ordner, ist die Seite mit Absicht offen.
  echo "-put privat/.htaccess $ziel/zugang/.htaccess"
  comm -13 <(ordner_von "$ordner/alt") <(ordner_von "$ordner/neu") | sed "s|^|-mkdir $ziel/|"
  # Seiten nach dem, was sie laden. Zuletzt, was die neue Fassung ausruft: die Service Worker mit
  # den Prüfsummen aller Dateien und die Versionsnummer.
  auswahl 'neu geändert' | awk -v ziel="$ziel" '{
    rang = /^(oeffentlich\/sw(-terminal)?\.js|privat\/version\.txt)$/ ? 3 : /\.html$/ ? 2 : 1
    print rang, "put", $0, ziel "/" $0
  }' | sort | cut -d' ' -f2-
  auswahl gelöscht | sed "s|^|-rm $ziel/|"
  comm -23 <(ordner_von "$ordner/alt") <(ordner_von "$ordner/neu") | sort -r | sed "s|^|-rmdir $ziel/|"
  # Kommt etwas an, gibt es den Ordner: Die Seite ist verschlossen.
  echo "-get $ziel/zugang/.htaccess ../verschlossen"
} > "$ordner/auftrag"

# Was gleich überschrieben wird, gilt als unbekannt, bis alles oben ist: Reißt die Verbindung ab,
# geht es beim nächsten Mal noch einmal hinauf, auch wenn der Bau dann ein anderer ist.
awk '
  FILENAME == ARGV[1] { if ($1 == "gleich" || $1 == "gelöscht") bekannt[$2] = 1; next }
  $2 in bekannt
' "$ordner/plan" "$ordner/alt" > "$ordner/oben"

echo
echo "Übertrage … Strg-C hält das nicht an."
code=0
# Eine einzige Anmeldung für alles: Zu viele haben auf diesem Webspace schon einmal zu einer
# Sperre geführt. In eigener Sitzung: Bei Strg-C ließe sftp sonst die laufende Datei halb oben liegen, machte
# mit der nächsten weiter und endete ohne Fehler.
(cd "$bau" && setsid --wait sshpass -f "$zugang/sftp-passwort" sftp -P "${SFTP_PORT:-22}" -o BatchMode=no -o PubkeyAuthentication=no \
  -o ConnectTimeout=20 -o ServerAliveInterval=15 -o ServerAliveCountMax=4 \
  -b - "$SFTP_USER@$SFTP_HOST") < "$ordner/auftrag" > /dev/null 2> "$ordner/meldungen" || code=$?

if ((code)); then
  case "$code" in
    5) echo "Der Webspace nimmt das Kennwort nicht an." ;;
    6 | 7) echo "Der Schlüssel des Webspace ist auf diesem Rechner nicht oder anders bekannt. Einmal von Hand mit sftp anmelden und ihn prüfen." ;;
    1)
      if [[ -d "$ordner/begonnen" ]]; then
        echo "Der Webspace hat einen Befehl abgelehnt."
      elif [[ -n "$erstmals" ]]; then
        echo "$ziel ist nicht leer oder lässt sich nicht anlegen. Stimmt der Ordner?"
        echo "Wurde das erste Hochladen unterbrochen, ohne --erstmals wiederholen."
      else
        echo "In $ziel liegt kein Info-Terminal. Stimmt der Ordner? Beim ersten Mal kommt --erstmals dazu."
      fi
      ;;
    *) echo "Die Verbindung zum Webspace kam nicht zustande oder ist abgerissen (Code $code)." ;;
  esac >&2
  # Bei einem abgelehnten Befehl zählt die letzte Zeile; davor stehen auch geduldete Fehlschläge.
  meldungen=$(tail -n $((code == 1 ? 1 : 3)) "$ordner/meldungen" | sed -E 's/[0-9]+(\.[0-9]+){3}|[0-9a-fA-F]*:[0-9a-fA-F:]+/…/g; s/^/  /')
  meldungen=${meldungen//"$SFTP_HOST"/…}
  echo "${meldungen//"$SFTP_USER"/…}" >&2
  [[ -d "$ordner/begonnen" ]] || abbruch "Es ist nichts übertragen."
  echo "Oben liegt nur ein Teil der neuen Fassung. Bitte wiederholen, ohne --erstmals." >&2
  # Ein put leert die Datei und füllt sie dann. Reißt die Leitung dazwischen ab, fehlen alle Regeln.
  [[ -n "$erstmals" ]] || ! grep -qF 'put oeffentlich/.htaccess ' "$ordner/auftrag" ||
    echo "Bis dahin steht eine verschlossene Seite womöglich offen, denn auch die .htaccess war dabei." >&2
  exit 1
fi

cp "$ordner/neu" "$ordner/oben"
echo "Fertig. Bitte prüfen: https://<Domain>/api/gesund nennt die Fassung."
if [[ -n "$erstmals" ]]; then
  echo "Noch ist die Seite für alle zu. Ein Code in zugang/ öffnet sie für die, die ihn haben, den Ordner löschen für alle."
  echo "Noch zu tun: Domain, Einstellungen und Cronjob, siehe server/LIESMICH.md, Abschnitt „Auf dem Webspace“."
elif [[ -e "$ordner/verschlossen" ]]; then
  echo "Die Seite ist verschlossen: Hinein kommt nur, wer einen Code aus zugang/ hat."
else
  echo "Die Seite ist für alle offen: Oben gibt es keinen Ordner zugang/."
fi
