import { readdirSync, readFileSync } from 'node:fs';
import { join } from 'node:path';
import { describe, expect, it } from 'vitest';
import { parse } from 'yaml';
import { holdTogether } from '../../scripts/hold-together.mjs';
import { phoneParts, telHref } from '../../src/lib/phone';
import { LANGS, type Lang } from '../../src/lib/types';

const calls = (text: string) => phoneParts(text).flatMap(({ href }) => href ?? []);

describe('Nummern im laufenden Text', () => {
  it('werden zu Anrufen, der Text bleibt derselbe', () => {
    const text = 'Auskunft: +39\u00a00471\u00a0220880, dann Taste\u00a01, oder +39 339 99 43 116.';
    expect(calls(text)).toEqual(['tel:+390471220880', 'tel:+393399943116']);
    expect(phoneParts(text).map((part) => part.text).join('')).toBe(text);
  });

  it('werden zu einer SMS, wo eine verlangt ist', () => {
    for (const text of ['SMS an +39 339 9943116', 'un SMS al +39 339 9943116', 'For deaf people: text +39 339 9943116']) expect(calls(text)).toEqual(['sms:+393399943116']);
    expect(calls('SMS an +39 339 9943116 oder Anruf unter +39 0471 220880')).toEqual(['sms:+393399943116', 'tel:+390471220880']);
  });

  it('nehmen nicht mit, was dahinter steht', () => {
    for (const after of [' 8:00 bis 12:00 Uhr', ' 9–12 Uhr', ' 24.12.2026', ' 15,50 €', '. 2026 gibt es', ', 112']) expect(calls(`Telefon +39 0473 623109${after}`)).toEqual(['tel:+390473623109']);
  });

  it('gibt es nicht ohne Landesvorwahl', () => {
    for (const text of ['Rufen Sie 112', '116117', '803 116', '18:30 bis 20:00 Uhr', 'Mi 23.12.2026', '1.234,50 €', '39020 Martell', 'IT01234567890', 'IT000000X0XXXXXXXX', 'Linie 262, 2.320 m', '+10 bis +15 Grad', '+2.000 m']) expect(calls(text)).toEqual([]);
  });
});

/** Alles, was in den Inhalten in drei Sprachen steht, so wie es auf die Seiten kommt */
const inhalte = join(import.meta.dirname, '../../../inhalte');
const files = readdirSync(inhalte, { recursive: true, encoding: 'utf8' }).filter((file) => file.endsWith('.yaml')).map((file) => parse(readFileSync(join(inhalte, file), 'utf8')) as unknown);

function collect(node: unknown, visit: (key: string, value: unknown) => void): void {
  if (node === null || typeof node !== 'object') return;
  for (const [key, value] of Object.entries(node)) {
    if (key === 'intern') continue;
    visit(key, value);
    collect(value, visit);
  }
}

describe('Die Inhalte des Hauses', () => {
  const texts: Record<Lang, string[]> = { de: [], it: [], en: [] };
  const numbers: string[] = [];
  collect(files, (key, value) => {
    if (typeof value !== 'string') return;
    if (LANGS.includes(key as Lang)) texts[key as Lang].push(holdTogether(value));
    if (key === 'telefon' || key === 'nummer') numbers.push(holdTogether(value));
  });

  it.each(LANGS)('auf %s: jede Nummer lässt sich wählen, sonst nichts', (lang) => {
    const parts = texts[lang].flatMap(phoneParts);
    const links = parts.flatMap(({ href }) => href ?? []);
    expect(links.length).toBeGreaterThan(5);
    for (const href of links) expect(href).toMatch(/^(tel|sms):\+39\d{8,10}$/);
    for (const { text, href } of parts) if (!href) expect(text).not.toContain('+39');
    expect(links.filter((href) => href.startsWith('sms:'))).toEqual(['sms:+393399943116']);
  });

  it('nennen in allen Sprachen dieselben Nummern', () => {
    const all = (lang: Lang) => texts[lang].flatMap(calls);
    expect(all('it')).toEqual(all('de'));
    expect(all('en')).toEqual(all('de'));
  });

  it('haben nur Kontakte, die sich wählen lassen', () => {
    expect(numbers.length).toBeGreaterThan(5);
    for (const number of numbers) expect(telHref(number)).toMatch(/^tel:\+?\d+$/);
  });
});
