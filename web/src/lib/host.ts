/** suedtirolmobil.info aus https://www.suedtirolmobil.info/de: zum Lesen und Abtippen */
export function host(url: string): string {
  return new URL(url).hostname.replace(/^www\./, '');
}

/** Satzzeichen am Ende gehören zum Satz, nicht zur Adresse. */
const ADDRESS = /((?:https?:\/\/|www\.)[^\s<>"]*[^\s<>".,;:!?)])/;

/** Zerlegt fremden Text an seinen Webadressen; nur diese Stücke haben eine url. */
export function linkParts(text: string): { text: string; url?: string }[] {
  return text
    .split(ADDRESS)
    .map((part, i) => (i % 2 ? { text: part, url: part.startsWith('www.') ? `https://${part}` : part } : { text: part }))
    .filter((part) => part.text);
}
