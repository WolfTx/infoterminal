import { describe, expect, it } from 'vitest';
import { buildPath, isEntrance, parentRoute, parseRoute } from '../../src/lib/route';
import { inSeason } from '../../src/lib/season';
import { wifiPayload } from '../../src/lib/qr';

describe('Adressen', () => {
  it('liest Sprache, Thema und Kennung', () => {
    expect(parseRoute('/it/wandern/zufrittsee')).toEqual({ lang: 'it', topic: 'wandern', id: 'zufrittsee' });
    expect(parseRoute('/de')).toEqual({ lang: 'de', topic: null, id: null });
    expect(parseRoute('/de/wandern/?q')).toEqual({ lang: 'de', topic: 'wandern', id: null });
  });

  it('fällt bei Unbekanntem auf die Startseite zurück', () => {
    expect(parseRoute('/fr/wandern', 'en')).toEqual({ lang: 'en', topic: null, id: null });
    expect(parseRoute('/de/schwimmbad')).toEqual({ lang: 'de', topic: null, id: null });
    expect(parseRoute('', 'it')).toEqual({ lang: 'it', topic: null, id: null });
    expect(parseRoute('/%E0%A4%A', 'de')).toEqual({ lang: 'de', topic: null, id: null });
    expect(parseRoute('/de/wandern/%E0%A4%A')).toEqual({ lang: 'de', topic: 'wandern', id: null });
  });

  it('baut dieselbe Adresse wieder zusammen', () => {
    for (const path of ['/de', '/it/zimmer/12', '/en/veranstaltungen/2026-12-24']) expect(buildPath(parseRoute(path))).toBe(path);
  });

  it('erkennt, wer zur Vordertür hereinkommt', () => {
    expect(isEntrance('/', false)).toBe(true);
    expect(isEntrance('/', true)).toBe(true);
    expect(['/de', '/it/'].map((path) => isEntrance(path, true))).toEqual([true, true]);
    expect(['/de', '/it/'].map((path) => isEntrance(path, false))).toEqual([false, false]);
    expect(['/de/wandern', '/en/zimmer/12', '/fr'].map((path) => isEntrance(path, true))).toEqual([false, false, false]);
  });

  it('kennt die übergeordnete Seite', () => {
    expect(buildPath(parentRoute(parseRoute('/de/wandern/zufrittsee')))).toBe('/de/wandern');
    expect(buildPath(parentRoute(parseRoute('/de/zimmer')))).toBe('/de/haus');
    expect(buildPath(parentRoute(parseRoute('/de/wetter')))).toBe('/de');
  });
});

describe('Saison', () => {
  it('geht auch über den Jahreswechsel', () => {
    expect(inSeason({ von: 6, bis: 10 }, 7)).toBe(true);
    expect(inSeason({ von: 6, bis: 10 }, 12)).toBe(false);
    expect(inSeason({ von: 12, bis: 3 }, 12)).toBe(true);
    expect(inSeason({ von: 12, bis: 3 }, 2)).toBe(true);
    expect(inSeason({ von: 12, bis: 3 }, 6)).toBe(false);
  });
});

describe('WLAN-Code', () => {
  it('schützt Sonderzeichen', () => {
    expect(wifiPayload('Haus;Gast', 'a:b\\c"d', 'WPA')).toBe('WIFI:T:WPA;S:Haus\\;Gast;P:a\\:b\\\\c\\"d;;');
    expect(wifiPayload('Gast', '', 'offen')).toBe('WIFI:T:nopass;S:Gast;;');
  });
});
