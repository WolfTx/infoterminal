import { describe, expect, it } from 'vitest';
import { frameOf } from '../../src/lib/map/model';
import { again, distance, later, listPlaces, overviewMarkers, visitInfo, wayMarkers } from '../../src/lib/places/places';
import { LANGS, type HausKontakt, type Lang, type Ort, type Tour } from '../../src/lib/types';

const house = { name: 'Berghotel Muster', lat: 46.55, lon: 10.78 } as HausKontakt;
const place = (id: string, rest: Partial<Ort> = {}): Ort => ({ id, art: 'burg', titel: id, kurz: '', textHtml: '', ort: 'Morter', lat: 46.6, lon: 10.81, hinweise: [], stand: 'belegt', ...rest });

const kastelbell = place('kastelbell', { offen: [{ von: '04-01', bis: '10-31' }] });
const culturamartell = place('culturamartell', { offen: [{ von: '01-02', bis: '03-31' }, { von: '05-02', bis: '10-31' }] });
const stallwies = place('stallwies', { offen: [{ von: '05-01', bis: '10-31' }, { von: '12-01', bis: '03-31' }] });
/** Hinein kommt man nur auf dem Schluchtenweg. */
const gorge = place('schlucht', { tour: 'schluchtenweg' });
const gorgeTrail = { id: 'schluchtenweg', art: 'wandern', typ: 'wanderung', hoechsterPunkt: 2320, saison: { von: 6, bis: 10, text: '' } } as Tour;
const list = (places: Ort[], today: string) => listPlaces(places, [gorgeTrail], today);

describe('Übersicht', () => {
  const ids = (today: string) => list([kastelbell, place('kirche'), culturamartell, stallwies], today).map(({ place: { id }, number }) => `${number} ${id}`);

  it('zeigt Offenes zuerst und nummeriert danach; in beiden Gruppen bleibt die Reihenfolge', () => {
    expect(ids('2026-07-15')).toEqual(['1 kastelbell', '2 kirche', '3 culturamartell', '4 stallwies']);
    expect(ids('2026-12-23')).toEqual(['1 kirche', '2 stallwies', '3 kastelbell', '4 culturamartell']);
    expect(ids('2027-01-02')).toEqual(['1 kirche', '2 culturamartell', '3 stallwies', '4 kastelbell']);
  });

  it('stellt nach hinten, was man auf einer Tour erkundet, die nicht zur Jahreszeit passt', () => {
    const order = (today: string) => list([gorge, place('kirche'), kastelbell], today).map(({ place: { id }, fits }) => (fits ? id : `(${id})`));
    expect(order('2026-12-23')).toEqual(['kirche', '(schlucht)', '(kastelbell)']);
    expect(order('2026-10-31')).toEqual(['schlucht', 'kirche', 'kastelbell']);
    expect(order('2026-11-01')).toEqual(['kirche', '(schlucht)', '(kastelbell)']);
    expect(list([gorge], '2026-12-23')[0]!.way).toEqual({ tour: gorgeTrail, obstacle: 'lawinen' });
  });

  const reopens = (item: Ort, ...days: string[]) => days.map((today) => list([item], today)[0]!.reopens);

  it('zählt den ersten und den letzten Tag noch dazu', () => {
    expect(reopens(kastelbell, '2027-03-31', '2027-04-01', '2027-10-31', '2027-11-01')).toEqual(['2027-04-01', null, null, '2028-04-01']);
  });

  it('nennt den nächsten Öffnungstag, auch im neuen Jahr und zwischen zwei Zeiträumen', () => {
    expect(reopens(culturamartell, '2026-12-23', '2027-01-01', '2027-04-15')).toEqual(['2027-01-02', '2027-01-02', '2027-05-02']);
  });

  it('versteht einen Zeitraum über Neujahr hinweg', () => {
    expect(reopens(stallwies, '2026-11-30', '2026-12-01', '2026-12-31', '2027-01-01', '2027-03-31', '2027-04-01')).toEqual(['2026-12-01', null, null, null, null, '2027-05-01']);
  });

  it('hält Orte ohne Angabe für offen', () => {
    expect(reopens(place('kirche'), '2026-12-23')).toEqual([null]);
  });

  it('sagt Monat oder Tag, ab wann es wieder losgeht', () => {
    expect(['2027-04-01', '2027-01-02'].map((day) => again(day, 'de'))).toEqual(['Wieder ab April', 'Wieder ab 2. Jänner']);
    expect(['2027-04-01', '2027-01-02', '2027-05-08', '2027-05-11'].map((day) => again(day, 'it'))).toEqual(['Di nuovo da aprile', 'Di nuovo dal 2 gennaio', 'Di nuovo dall’8 maggio', 'Di nuovo dall’11 maggio']);
    expect(['2027-04-01', '2027-01-02'].map((day) => again(day, 'en'))).toEqual(['Back in April', 'Back on 2 January']);
  });

  it('sagt „Wieder ab“ nur, wo geschlossen ist, sonst „Geeignet ab“', () => {
    const says = (item: Ort, lang: Lang, today = '2026-12-23') => later(list([item], today)[0]!, lang);
    expect(LANGS.map((lang) => says(gorge, lang))).toEqual(['Geeignet ab Juni', 'Consigliato da giugno', 'Best from June']);
    expect(says({ ...gorge, offen: [{ von: '07-01', bis: '08-31' }] }, 'de')).toBe('Wieder ab Juli');
    expect([says(gorge, 'de', '2027-06-01'), says(place('kirche'), 'de')]).toEqual([undefined, undefined]);
  });
});

describe('Orte auf der Karte', () => {
  it('tragen dieselben Nummern wie die Auswahl, das Haus trägt keine', () => {
    const markers = overviewMarkers(list([kastelbell, place('juval')], '2026-12-23'), house);
    expect(markers.map(({ id, number }) => [id, number])).toEqual([['juval', 1], ['kastelbell', 2], ['haus', undefined]]);
  });

  it('treten zurück, solange sie geschlossen sind oder die Jahreszeit nicht passt', () => {
    const markers = overviewMarkers(list([kastelbell, gorge, place('juval')], '2026-12-23'), house);
    expect(markers.map(({ id, selected }) => [id, selected])).toEqual([['juval', true], ['kastelbell', false], ['schlucht', false], ['haus', undefined]]);
  });

  it('zeigen beim einzelnen Ort den ganzen Weg ab dem Haus', () => {
    const [west, south, east, north] = frameOf([], wayMarkers(place('juval', { lat: 46.65, lon: 10.97 }), house));
    expect(west).toBeLessThanOrEqual(house.lon);
    expect(south).toBeLessThanOrEqual(house.lat);
    expect(east).toBeGreaterThanOrEqual(10.97);
    expect(north).toBeGreaterThanOrEqual(46.65);
  });
});

describe('Angaben für den Besuch', () => {
  it('stehen in der gewünschten Reihenfolge und nur, wenn sie bekannt sind', () => {
    const castle = place('juval', { eintritt: '15 €', anreise: 'Mit Bus und Bahn' });
    expect(visitInfo(castle, ['anreise', 'oeffnung', 'eintritt'], 'de')).toEqual([
      { was: 'Vom Hotel aus', wann: 'Mit Bus und Bahn' },
      { was: 'Eintritt', wann: '15 €' },
    ]);
    expect(visitInfo(castle, ['oeffnung'], 'it')).toEqual([]);
  });

  it('nennen über der Telefonnummer, wer abhebt', () => {
    const numberOf = (name?: string) => visitInfo(place('latsch', { kontakt: { telefon: '123', ...(name ? { name } : {}) } }), ['telefon'], 'en');
    expect(numberOf('Tourismusverein')).toEqual([{ was: 'Tourismusverein', wann: '123' }]);
    expect(numberOf()).toEqual([{ was: 'Phone', wann: '123' }]);
    expect(visitInfo(place('see'), ['telefon'], 'de')).toEqual([]);
  });

  it('fassen Hinweise zu einem Absatz zusammen', () => {
    const pool = place('see', { hinweise: ['Der Weg ist gesperrt.', 'Bitte Hunde anleinen.'] });
    expect(visitInfo(pool, ['hinweise'], 'de')).toEqual([{ was: 'Gut zu wissen', wann: 'Der Weg ist gesperrt. Bitte Hunde anleinen.' }]);
    expect(visitInfo(place('see'), ['hinweise'], 'de')).toEqual([]);
  });
});

describe('Entfernung vom Hotel', () => {
  it('steht in der Schreibweise der Sprache', () => {
    const juval = place('juval', { entfernungKm: 22.5 });
    expect(distance(juval, 'de')).toBe('22,5\u00a0km vom Hotel');
    expect(distance(juval, 'it')).toBe('a 22,5\u00a0km dall’hotel');
    expect(distance(juval, 'en')).toBe('22.5\u00a0km from the hotel');
  });

  it('fehlt, solange sie nicht eingetragen ist, auch wenn eine im Text steht', () => {
    expect(distance(place('juval', { anreise: '22,5 km bis zum Parkplatz.' }), 'de')).toBeUndefined();
  });
});
