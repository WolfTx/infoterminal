import { describe, expect, it } from 'vitest';
import { isShort } from '../../src/lib/times';

describe('Zeiten auf den Hausseiten', () => {
  it('stehen groß, in jeder Sprache', () => {
    for (const value of ['7:30 bis 10:00 Uhr', 'dalle 7:30 alle 10:00', 'dalle 10:00 alle 12:30', '7:30 to 10:00', 'ab 15:00 Uhr', 'entro le 11:00']) expect(isShort(value), value).toBe(true);
  });

  it('bleiben als Satz in Textgröße, sonst füllen sie die ganze Spalte', () => {
    for (const value of ['am Vorabend bis 21:00 Uhr oder am Abreisetag ab 8:00 Uhr', 'Auskunft an der Rezeption', 'please ask at reception']) expect(isShort(value), value).toBe(false);
  });
});
