#!/usr/bin/env bash
# Legt an, was die Vorführung mit Webserver außer dem Programm braucht: Einstellungen für Webspace und Laptop,
# einen Zugangscode und zwei Kennwörter. Übertragen wird nichts.
#
#   werkzeuge/vorfuehrung.sh <neuer Ordner> [Adresse]
#
# Ohne Adresse gilt https://vorschau.example, also nur ein Platzhalter. Der Ordner muss neu sein und außerhalb des Projekts
# liegen. Darin entstehen:
#
#   zugangsdaten.txt  Zugangscode und Kennwörter, zum Aufheben und Mitnehmen
#   webspace/         konfig/ und zugang/, von Hand auf den Webspace (server/LIESMICH.md)
#   laptop/           nach ~/.config/infoterminal/ (geraet/LIESMICH.md)
#
# Den Geräteschlüssel haben beide geheim.ini gemeinsam. Von den Kennwörtern stehen darin nur Prüfsummen.
set -euo pipefail
export LC_ALL=C

abbruch() {
  printf '%s\n' "$@" >&2
  exit 1
}

(($# == 1 || $# == 2)) || { echo "Aufruf: werkzeuge/vorfuehrung.sh <neuer Ordner> [Adresse]" >&2; exit 2; }
projekt=$(realpath "$(dirname "$(realpath "$0")")/..")
ordner=$(realpath -m -- "$1")
adresse=${2-https://vorschau.example}
adresse=${adresse%/}
name='[a-z0-9]([a-z0-9-]*[a-z0-9])?'
[[ "$adresse" =~ ^https://$name(\.$name)+$ ]] || abbruch "Die Adresse muss aussehen wie https://vorschau.example"
case "$ordner/" in
  "$projekt"/*) abbruch "$ordner liegt im Projekt. Kennwörter gehören nicht hinein." ;;
esac
[[ ! -e "$ordner" ]] || abbruch "$ordner gibt es schon. Die Schlüssel darin gelten vielleicht noch, deshalb bleibt alles, wie es ist."
command -v php > /dev/null || abbruch "Es fehlt das Programm php."

# Ohne i, l, o, 0 und 1: Beim Abtippen ist nichts zu verwechseln.
gruppe() { head -c 4096 /dev/urandom | tr -dc 'a-hjkmnp-z2-9' | cut -c1-4; }
code="$(gruppe)-$(gruppe)"
rezeption="$(gruppe)-$(gruppe)-$(gruppe)"
status="$(gruppe)-$(gruppe)-$(gruppe)"
schluessel=$(od -An -vtx1 -N32 /dev/urandom | tr -d ' \n')

umask 077
mkdir -p "$(dirname "$ordner")"
mkdir "$ordner"
fertig=''
trap '[[ -n "$fertig" ]] || rm -rf "${ordner:?}"' EXIT # Halbe Einstellungen nützen niemandem.
mkdir -p "$ordner"/webspace/{konfig,zugang} "$ordner/laptop"

cat > "$ordner/webspace/konfig/server.ini" << INI
; Was hier nicht steht, hat den Wert aus privat/server.beispiel.ini.

[allgemein]
oeffentliche_adresse = "$adresse"
demo = ja

[terminal]
; Leer heißt immer an. Sonst bleibt der Schirm schwarz, wenn jemand spät am Abend probiert.
betrieb_von = ""
betrieb_bis = ""

[fernsehen]
; Erst mit den Adressen eines Senders und seiner schriftlichen Erlaubnis: ja
aktiv = nein
INI
printf 'geraeteschluessel = "%s"\n' "$schluessel" | tee "$ordner/webspace/konfig/geheim.ini" > "$ordner/laptop/geheim.ini"
php_server() { INFOTERMINAL_KONFIG="$ordner/webspace/konfig" INFOTERMINAL_DATEN="$ordner/daten" php "$projekt/server/privat/bin/$1.php" "${@:2}"; }
php_server kennwort <<< "$rezeption" > /dev/null
php_server kennwort status <<< "$status" > /dev/null
php_server pruefen || abbruch "Der Server versteht die Einstellungen nicht."
: > "$ordner/webspace/zugang/$code"

cat > "$ordner/laptop/geraet.ini" << INI
; Was hier nicht steht, hat den Standardwert. Alle Einstellungen nennt geraet.beispiel.ini.

[anzeige]
adresse = "$adresse/terminal?zugang=$code"

[webcam]
; Landschaftsfotos, bis die Kamera hängt. Vor Gästen: nein.
beispielbilder = ja
INI

cat > "$ordner/zugangsdaten.txt" << TEXT
Infoterminal, Vorführung

Seite           $adresse
Zugangscode     $code

Verwaltung      $adresse/verwaltung
  Rezeption     $rezeption
  Statusseite   $status   (öffnet auch alles andere)

Ohne Programm   $adresse/terminal?zugang=$code
TEXT
rm -rf "${ordner:?}/daten"
fertig=ja

cat << TEXT
Angelegt in $ordner:
  zugangsdaten.txt  Zugangscode und Kennwörter
  webspace/         von Hand auf den Webspace: server/LIESMICH.md, Abschnitt „Auf dem Webspace“
  laptop/           auf den Laptop: geraet/LIESMICH.md
TEXT
