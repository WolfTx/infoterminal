import { describe, expect, it } from 'vitest';
import { runningSeasons, type Season } from '../../src/lib/guestpass/seasons';
import { passViews } from '../../src/lib/guestpass/views';
import type { GuestPass } from '../../src/lib/types';

const season = (titel: string, von: string, bis: string): Season => ({ titel, von, bis, extras: [] });
const winter = season('Winter', '2026-12-01', '2027-04-01');
const spring = season('Frühling', '2027-03-20', '2027-06-30');
const titles = (time: string, seasons = [winter, spring]) => runningSeasons(seasons, new Date(time)).map((s) => s.titel);

describe('Saisonen des Guest Pass', () => {
  it('zeigt vor der Saison nichts', () => {
    expect(titles('2026-11-30T12:00:00+01:00')).toEqual([]);
  });

  it('zeigt die laufende Saison, auch über den Jahreswechsel', () => {
    expect(titles('2026-12-23T12:15:00+01:00')).toEqual(['Winter']);
    expect(titles('2027-01-15T12:00:00+01:00')).toEqual(['Winter']);
  });

  it('zählt den ersten und den letzten Tag ganz mit, nach Südtiroler Zeit', () => {
    expect(titles('2026-12-01T00:00:00+01:00')).toEqual(['Winter']);
    expect(titles('2027-04-01T23:59:00+02:00', [winter])).toEqual(['Winter']);
    expect(titles('2027-04-02T00:00:00+02:00', [winter])).toEqual([]);
  });

  it('zeigt zwei Saisonen, die sich überschneiden, in ihrer Reihenfolge', () => {
    expect(titles('2027-03-25T12:00:00+01:00')).toEqual(['Winter', 'Frühling']);
  });

  it('zeigt nach der letzten Saison nichts', () => {
    expect(titles('2027-07-01T12:00:00+02:00')).toEqual([]);
    expect(titles('2026-12-23T12:15:00+01:00', [])).toEqual([]);
  });
});

describe('Auswahl zum Guest Pass', () => {
  const pass: GuestPass = { titel: 'Guest Pass', kurz: '', einleitungHtml: '', gueltigkeit: [], saisonen: [winter, spring], fragen: [{ frage: '?', antwort: '!' }], links: [], stand: 'belegt' };
  const cards = (time: string, own = pass) => passViews(own, 'de', new Date(time)).map((v) => [v.id, v.line]);

  it('nennt bei den Extras die laufenden Saisonen', () => {
    expect(cards('2027-03-25T12:00:00+01:00')).toEqual([[null, 'Leistungen und Regeln'], ['extras', 'Winter, Frühling'], ['fragen', '1 Antwort']]);
  });

  it('lässt weg, wozu es nichts gibt', () => {
    expect(cards('2027-07-01T12:00:00+02:00', { ...pass, fragen: [] })).toEqual([[null, 'Leistungen und Regeln']]);
  });
});
