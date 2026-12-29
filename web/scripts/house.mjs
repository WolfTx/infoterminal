/**
 * Name, Telefon und Webseite des Hauses aus inhalte/haus.yaml, für alles, was schon vor den Inhalten
 * dasteht: Fenstertitel, der feste Text in index.html und der Name im Programm (src/lib/house.ts).
 */
import { readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { parse } from 'yaml';

export const house = parse(readFileSync(resolve(import.meta.dirname, '../../inhalte/haus.yaml'), 'utf8')).kontakt;

const web = typeof house.web === 'string' ? house.web : house.web.de;

/** Ersetzt in den HTML-Dateien %HAUS_NAME% und die übrigen Platzhalter */
export const placeholders = {
  '%HAUS_NAME%': house.name,
  '%HAUS_TELEFON%': house.telefon,
  '%HAUS_TELEFON_LINK%': house.telefon.replaceAll(' ', ''),
  '%HAUS_WEB%': web,
  '%HAUS_WEB_KURZ%': new URL(web).hostname.replace(/^www\./, ''),
};

/** Für „define“ in Vite und Vitest */
export const define = { __HAUS_NAME__: JSON.stringify(house.name) };
