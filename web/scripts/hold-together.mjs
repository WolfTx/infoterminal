/**
 * Hält in einer Zeile, was zusammengehört: Zahl und Einheit („12 km“, „17 Uhr“), Tag und Monat
 * („31. Oktober“), Linie und Nummer („Linie 262“), „Saison 2026“, Telefonnummern, „St. Maria“, „QR-Code“. In den
 * YAML-Dateien genügen normale Leerzeichen und Bindestriche; die geschützten setzt erst der Bau,
 * auch im fertigen HTML.
 */
const UNITS = [
  'km', 'm', 'cm', 'mm', 'kg', 'h', 'min', 'Min\\.', 'Std\\.', '€', '%', '°C', 'Euro', 'euro', 'Uhr',
  'Kilometern?', 'Metern?', 'Höhenmetern?', 'Minuten?', 'Stunden?', 'Tag(?:en?)?', 'Jahr(?:en?)?', 'Personen',
  'chilometr[oi]', 'metr[oi]', 'minut[oi]', 'or[ae]', 'giorn[oi]', 'ann[oi]', 'persone',
  'kilometres?', 'metres?', 'minutes?', 'hours?', 'days?', 'years?', 'seasons?', 'people',
].join('|');
const MONTHS = [
  'Jänner', 'Januar', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember',
  'gennaio', 'febbraio', 'marzo', 'aprile', 'maggio', 'giugno', 'luglio', 'agosto', 'settembre', 'ottobre', 'novembre', 'dicembre',
  'January', 'February', 'March', 'May', 'June', 'July', 'October', 'December',
].join('|');
const NAMED = 'Saison|stagione|Linien?|linea|linee|lines?|Bus|bus|autobus|Weg|sentiero|path|Ganda?|Nr\\.|n\\.|no\\.|ore|€';

const PAIRS = [
  new RegExp(`(?<=\\d) (?=(?:${UNITS})(?![\\p{L}\\d]))`, 'gu'),
  new RegExp(`(?<=(?<!\\d)\\d{1,2}[.°]?) (?=(?:${MONTHS})(?!\\p{L}))`, 'gu'),
  new RegExp(`(?<=(?<!\\p{L})(?:${NAMED})) (?=\\d)`, 'gu'),
  /(?<=(?<!\p{L})St\.) (?=\p{Lu})/gu,
  /(?<=\+\d[\d ]*) (?=\d)/g,
  // Gedankenstrich und Punkt in der Mitte stehen am Ende einer Zeile, nie am Anfang.
  /(?<=\S) (?=[–·] )/g,
];
const HYPHENS = /(?<=(?<![\p{L}\d@./-])(?:QR|E|e|Wi|\d{1,3}))-(?=Code|Mail|mail|Bike|bike|Fi|minute|hour|day)/gu;

export function holdTogether(text) {
  // Ein einzelnes Wort ist oft eine Kennung oder eine Adresse, die unverändert bleiben muss.
  if (!text.includes(' ')) return text;
  return PAIRS.reduce((result, pair) => result.replace(pair, '\u00a0'), text).replace(HYPHENS, '\u2011');
}
