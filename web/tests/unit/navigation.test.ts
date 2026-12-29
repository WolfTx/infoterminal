import { afterAll, beforeEach, describe, expect, it, vi } from 'vitest';

// navigation liest beim Laden die Adresse; außerhalb des Browsers gibt es nur das Nötigste davon.
vi.stubGlobal('location', { hash: '' });
vi.stubGlobal('history', { replaceState: () => undefined });
vi.stubGlobal('addEventListener', () => undefined);
vi.stubGlobal('document', { documentElement: {} });
const { navigation } = await import('../../src/terminal/navigation.svelte');
afterAll(() => void vi.unstubAllGlobals());

const place = () => [navigation.route.lang, navigation.route.topic, navigation.route.id, navigation.top];

describe('Leseposition', () => {
  beforeEach(() => {
    navigation.reset();
    navigation.go('veranstaltungen', 'spaeter');
    navigation.top = 980;
  });

  it('bleibt beim Wechsel der Sprache stehen', () => {
    navigation.setLanguage('it');
    expect(place()).toEqual(['it', 'veranstaltungen', 'spaeter', 980]);
  });

  it('beginnt auf jeder neuen Seite oben und ist nach „Zurück“ wieder da, auch in einer anderen Sprache', () => {
    navigation.go('veranstaltungen', 'termin');
    expect(navigation.top).toBe(0);
    navigation.top = 120;
    navigation.replace('veranstaltungen', 'nachbar');
    expect(navigation.top, 'Blättern zum Nachbarn').toBe(0);
    navigation.setLanguage('en');
    navigation.back();
    expect(place()).toEqual(['en', 'veranstaltungen', 'spaeter', 980]);
  });

  it('bleibt stehen, wenn man die schon gewählte Karte noch einmal antippt', () => {
    navigation.replace('veranstaltungen', 'spaeter');
    expect(navigation.top).toBe(980);
  });

  it('beginnt oben, wenn „Zurück“ ohne Verlauf eine Ebene hinaufführt', () => {
    navigation.reset();
    navigation.replace('haus', 'wlan');
    navigation.top = 200;
    navigation.back();
    expect(place()).toEqual(['de', 'haus', null, 0]);
  });

  it('ist für den nächsten Gast vergessen, nach „Start“ wie nach dem Rücksprung', () => {
    for (const leave of [() => navigation.home(), () => navigation.reset()]) {
      navigation.go('veranstaltungen', 'spaeter');
      navigation.top = 500;
      navigation.go('veranstaltungen', 'termin');
      leave();
      expect(navigation.top).toBe(0);
      navigation.go('veranstaltungen', 'spaeter');
      expect(navigation.top).toBe(0);
      navigation.back();
      expect(navigation.isHome).toBe(true);
    }
  });
});
