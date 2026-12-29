import { describe, expect, it } from 'vitest';
import { imageWidths } from '../../scripts/image-widths.mjs';
import { creditGroups, creditLine, licenceUrl, restPhotos } from '../../src/lib/photos';
import type { Bild } from '../../src/lib/types';

const image = (id: string, more: Partial<Bild> = {}): Bild => ({ id, alt: id, breite: 1, hoehe: 1, fokus: '50% 50%', basis: '', breiten: [1], vorschau: '', ruhezustand: true, ...more });

describe('Bilder', () => {
  const images = { see: image('see'), schnee: image('schnee', { saison: { von: 12, bis: 3 } }), herbst: image('herbst', { saison: { von: 10, bis: 11 } }), zimmer: image('zimmer', { ruhezustand: false }) };
  const ids = (day: string) => restPhotos(images, new Date(`${day}T12:00:00+01:00`)).map((i) => i.id);

  it('beginnt im Ruhezustand mit dem, was zur Jahreszeit passt', () => {
    expect(ids('2026-12-23')).toEqual(['schnee', 'see']);
    expect(ids('2027-10-05')).toEqual(['herbst', 'see']);
    expect(ids('2027-06-01')).toEqual(['see']);
  });

  it('liefert Bilder des Ruhezustands bis 4K, die übrigen bis 2560 Pixel', () => {
    expect(imageWidths(4000, true)).toEqual([480, 960, 1600, 2560, 3840]);
    expect(imageWidths(4000, false)).toEqual([480, 960, 1600, 2560]);
  });

  it('rechnet kein Bild hoch und spart Stufen, die der größten zu nahe kommen', () => {
    expect(imageWidths(2880, true)).toEqual([480, 960, 1600, 2880]);
    expect(imageWidths(2500, true)).toEqual([480, 960, 1600, 2500]);
    expect(imageWidths(1920, false)).toEqual([480, 960, 1600, 1920]);
    expect(imageWidths(1000, false)).toEqual([480, 1000]);
    expect(imageWidths(300, false)).toEqual([300]);
  });

  it('nennt Urheber und Lizenz, soweit bekannt', () => {
    expect(creditLine(image('a', { urheber: 'Liesel', lizenz: 'CC BY-SA 4.0' }), 'de')).toBe('Foto: Liesel, CC\u00a0BY\u2011SA\u00a04.0');
    expect(creditLine(image('a', { lizenz: 'CC0' }), 'en')).toBe('Photo: CC0');
    expect(creditLine(image('a'), 'it')).toBeUndefined();
  });

  it('fasst im Nachweis zusammen, was denselben Urheber und keine eigene Quelle hat', () => {
    const [a, b, c, d, e] = [image('a', { urheber: 'Tschager' }), image('b', { urheber: 'Liesel', lizenz: 'CC0', quelle: 'https://x/b' }), image('c', { urheber: 'Tschager' }), image('d', { urheber: 'Liesel', lizenz: 'CC0', quelle: 'https://x/d' }), image('e')];
    expect(creditGroups([a!, b!, c!, d!, e!]).map((group) => group.map((i) => i.id))).toEqual([['a', 'c'], ['b'], ['d']]);
  });

  it('kennt die Adresse der freien Lizenzen', () => {
    expect(licenceUrl('CC BY 3.0 DE', 'it')).toBe('https://creativecommons.org/licenses/by/3.0/de/deed.it');
    expect(licenceUrl('CC BY-SA 3.0', 'de')).toBe('https://creativecommons.org/licenses/by-sa/3.0/deed.de');
    expect(licenceUrl('CC0', 'it')).toBe('https://creativecommons.org/publicdomain/zero/1.0/deed.it');
    expect(licenceUrl('Public Domain', 'en')).toBeUndefined();
  });
});
