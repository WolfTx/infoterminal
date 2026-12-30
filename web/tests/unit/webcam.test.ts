import { describe, expect, it } from 'vitest';
import type { Kamera, OffeneWebcam, Webcam } from '../../src/lib/types';
import { isCurrent, pictureLabel, pictureTitle, placesFrom, placeUrl, standpoint, takenAt } from '../../src/lib/webcam';

const picture = { url: '/b.jpg', breite: 1920, hoehe: 1080 };
const webcam = (more: Partial<Webcam> = {}): Webcam => ({ titel: 'Blick ins Tal', fremdeQuelle: null, beispiel: false, aufgenommen: '2026-12-23T12:05:00+01:00', gross: picture, klein: picture, verlauf: [], ...more });

describe('Webcam', () => {
  it('zeigt neben Uhr und Wetter nur ein Bild der letzten halben Stunde', () => {
    expect(isCurrent(webcam(), new Date('2026-12-23T12:34:00+01:00'))).toBe(true);
    expect(isCurrent(webcam(), new Date('2026-12-23T12:36:00+01:00'))).toBe(false);
    expect(isCurrent(null, new Date())).toBe(false);
  });

  it('sagt, wann und woher', () => {
    expect(pictureLabel(webcam(), 'de')).toBe('12:05');
    expect(pictureLabel(webcam({ fremdeQuelle: 'Webcam Latsch' }), 'it')).toBe('12:05 · Webcam Latsch');
    // Eine Uhrzeit gäbe dem Foto den Anschein einer Aufnahme von heute.
    expect(pictureLabel(webcam({ beispiel: true }), 'en')).toBe('sample picture');
  });

  it('nennt beim Beispielbild den Urheber in der gewählten Sprache', () => {
    const sample = webcam({ beispiel: true, titel: 'Foto: Berghotel Muster' });
    expect([pictureTitle(sample, 'it'), pictureTitle(sample, 'en')]).toEqual(['Foto: Berghotel Muster', 'Photo: Berghotel Muster']);
    expect(pictureTitle(webcam(), 'en')).toBe('Blick ins Tal');
  });
});

describe('Webcams der Umgebung', () => {
  const now = new Date('2026-12-23T11:45:00+01:00');
  const camera = (id: string, more: Partial<Kamera> = {}): Kamera => ({ id, name: id, text: '', hoehe: 3300, blick: 'S', entfernung: 14, ...more });
  const current = (id: string, aufgenommen = '2026-12-23T11:30:00+01:00'): OffeneWebcam => ({ id, aufgenommen, klein: picture, mittel: picture, gross: picture });

  it('zeigt nur Orte mit einem Bild von jetzt, in der Reihenfolge der Inhalte', () => {
    const cameras = [camera('cevedale'), camera('ortler'), camera('meran'), camera('bozen')];
    const pictures = [current('meran'), current('cevedale'), current('bozen', '2026-12-23T08:40:00+01:00'), current('unbekannt')];
    expect(placesFrom(cameras, pictures, now).map((place) => place.id)).toEqual(['cevedale', 'meran']);
    expect(placesFrom(cameras, null, now)).toEqual([]);
  });

  it('nennt das Datum, sobald die Aufnahme von einem anderen Tag ist', () => {
    expect(takenAt('2026-12-23T11:30:00+01:00', now, 'de')).toBe('11:30');
    expect(takenAt('2026-12-22T23:50:00+01:00', new Date('2026-12-23T00:10:00+01:00'), 'de')).toMatch(/22\.12\., 23:50/);
  });

  it('sagt in jeder Sprache, wie weit die Kamera weg ist, wo sie steht und wohin sie blickt', () => {
    expect(standpoint(camera('cevedale'), 'de')).toBe('14\u00a0km Luftlinie, Kamera auf 3.300\u00a0m, Blick nach Süden');
    expect(standpoint(camera('meran', { hoehe: 780, blick: 'NO', entfernung: 29 }), 'it')).toBe('29\u00a0km in linea d’aria, webcam a 780\u00a0m, vista verso nord-est');
    expect(standpoint(camera('cevedale'), 'en')).toBe('14\u00a0km as the crow flies, camera at 3,300\u00a0m, facing south');
  });

  it('verlinkt die Kamera beim Anbieter', () => {
    expect(placeUrl(camera('langenferner'))).toBe('https://www.foto-webcam.eu/webcam/langenferner/');
  });
});
