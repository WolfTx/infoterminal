import { describe, expect, it } from 'vitest';
import { holdTogether } from '../../scripts/hold-together.mjs';

/** Geschützte Leerzeichen und Bindestriche sichtbar machen */
const shown = (text: string) => holdTogether(text).replaceAll('\u00a0', '_').replaceAll('\u2011', '=');

describe('holdTogether', () => {
  it('hält Zahl und Einheit zusammen', () => {
    expect(shown('Nach 12 km und 340 m Aufstieg, rund 2 h 30 min')).toBe('Nach 12_km und 340_m Aufstieg, rund 2_h 30_min');
    expect(shown('Von 7:30 bis 10 Uhr, 6 € pro Person')).toBe('Von 7:30 bis 10_Uhr, 6_€ pro Person');
    expect(shown('circa 45 minuti, dalle ore 8')).toBe('circa 45_minuti, dalle ore_8');
    expect(shown('Die Karte für 1 Tag kostet 22 €, für 3 Tage 30 €')).toBe('Die Karte für 1_Tag kostet 22_€, für 3_Tage 30_€');
  });

  it('hält Tag und Monat, Linie und Nummer zusammen', () => {
    expect(shown('Bis 31. Oktober fährt die Linie 262')).toBe('Bis 31._Oktober fährt die Linie_262');
    expect(shown('dal 1° maggio al 31 ottobre, linea 262')).toBe('dal 1°_maggio al 31_ottobre, linea_262');
    expect(shown('Until 31 October, line 262')).toBe('Until 31_October, line_262');
    expect(shown('hin und zurück (Saison 2026)')).toBe('hin und zurück (Saison_2026)');
    expect(shown('andata e ritorno (stagione 2026), return (2026 season)')).toBe('andata e ritorno (stagione_2026), return (2026_season)');
  });

  it('hält Telefonnummern, St. und kurze Wörter mit Bindestrich zusammen', () => {
    expect(shown('Tel. +39 0473 000 000 oder 112')).toBe('Tel. +39_0473_000_000 oder 112');
    expect(shown('Nach St. Maria in der Schmelz')).toBe('Nach St._Maria in der Schmelz');
    expect(shown('Der QR-Code, Ihr E-Bike-Verleih, free Wi-Fi, a 10-minute walk')).toBe('Der QR=Code, Ihr E=Bike-Verleih, free Wi=Fi, a 10=minute walk');
  });

  it('stellt Gedankenstrich und Mittelpunkt nicht an den Zeilenanfang', () => {
    expect(shown('marzo – novembre · tutti i giorni')).toBe('marzo_– novembre_· tutti i giorni');
  });

  it('lässt alles andere in Ruhe, auch HTML, Kennungen und Adressen', () => {
    expect(shown('1956 gebaut, 3 mal täglich, 13–17 Uhr')).toBe('1956 gebaut, 3 mal täglich, 13–17_Uhr');
    for (const word of ['e-bike', 'https://e-bike.example/e-bike', 'info@e-mail.example', 'mtb-stallwies']) expect(shown(word)).toBe(word);
    expect(shown('Siehe www.e-bike.example')).toBe('Siehe www.e-bike.example');
    expect(shown('<p>Zimmer 105 hat <strong>2 Mansarden</strong>.</p>')).toBe('<p>Zimmer 105 hat <strong>2 Mansarden</strong>.</p>');
    expect(shown('Seit 2026 Maibaum')).toBe('Seit 2026 Maibaum');
  });
});
