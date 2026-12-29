import { describe, expect, it } from 'vitest';
import { monthOf } from '../../src/lib/season';
import { notice } from '../../src/lib/tours/notice';
import { listTours, monthName, nextStart, obstacle, seasonSpan } from '../../src/lib/tours/tours';
import { facts, summary, tag, tourKind, warning } from '../../src/lib/tours/words';
import type { Lang, Lawinen, LawinenStufe, Tour } from '../../src/lib/types';
import type { Danger } from '../../src/lib/weather/avalanche';

function tour(id: string, von: number, bis: number, more: Partial<Tour> = {}): Tour {
  return {
    id,
    art: 'wandern',
    typ: 'wanderung',
    titel: id,
    schwierigkeit: 'leicht',
    dauerMinuten: 150,
    laengeKm: 7.2,
    aufstieg: 1340,
    tiefsterPunkt: 1200,
    hoechsterPunkt: 1800,
    rundweg: false,
    saison: { von, bis, text: '' },
    ...more,
  } as Tour;
}

/** Eine Stufe oberhalb und eine unterhalb der Waldgrenze, gültig wie der Bericht vom 23. Dezember */
const report = (above: LawinenStufe['stufe'], below: LawinenStufe['stufe'] | null): Lawinen =>
  ({
    hoechste: Math.max(above, below ?? 0),
    stufen: [{ stufe: above, von: 'waldgrenze', bis: null }, ...(below ? [{ stufe: below, von: null, bis: 'waldgrenze' }] : [])],
    gueltigBis: '2026-12-23T17:00:00+01:00',
  }) as Lawinen;

const ids = (tours: Tour[], month: number, danger: Danger = null) => listTours(tours, 'wandern', month, danger).map(({ tour: { id }, number, fits }) => `${number} ${id}${fits ? '' : ' später'}`);

describe('monthOf', () => {
  it('rechnet in der Zeit von Südtirol, auch über den Jahreswechsel', () => {
    expect(monthOf(new Date('2026-12-31T22:59:00Z'))).toBe(12);
    expect(monthOf(new Date('2026-12-31T23:01:00Z'))).toBe(1);
    expect(monthOf(new Date('2026-06-30T22:01:00Z'))).toBe(7);
  });
});

describe('listTours', () => {
  const tours = [tour('hochtour', 7, 9), tour('rad', 1, 12, { art: 'rad' }), tour('talweg', 1, 12), tour('lyfialm', 12, 3), tour('waalweg', 3, 11)];

  it('stellt nach vorn, was in die Jahreszeit passt, und nummeriert durch', () => {
    expect(ids(tours, 12)).toEqual(['1 talweg', '2 lyfialm', '3 hochtour später', '4 waalweg später']);
    expect(ids(tours, 7)).toEqual(['1 hochtour', '2 talweg', '3 waalweg', '4 lyfialm später']);
  });

  it('zeigt nur Touren der gewünschten Art', () => {
    expect(listTours(tours, 'rad', 12, null).map(({ tour: { id } }) => id)).toEqual(['rad']);
    expect(listTours([], 'rad', 12, null)).toEqual([]);
  });

  it('stellt Wintertouren mit zu großer Lawinengefahr hinter die übrigen, aber vor andere Jahreszeiten', () => {
    const winter = [tour('schneeschuh', 12, 3, { typ: 'winter', hoechsterPunkt: 2261 }), tour('hochtour', 7, 9), tour('schmelz', 12, 3, { typ: 'winter', hoechsterPunkt: 1560 })];
    expect(ids(winter, 12, report(3, 2))).toEqual(['1 schmelz', '2 schneeschuh später', '3 hochtour später']);
    expect(ids(winter, 12, report(2, 1))).toEqual(['1 schneeschuh', '2 schmelz', '3 hochtour später']);
  });

  it('stellt ohne gültigen Bericht dorthin, was durch steiles Gelände führt', () => {
    const winter = [tour('schneeschuh', 12, 3, { typ: 'winter', steileHaenge: true }), tour('hochtour', 7, 9, { steileHaenge: true }), tour('schmelz', 12, 3, { typ: 'winter' })];
    expect(ids(winter, 12, 'unbekannt')).toEqual(['1 schmelz', '2 schneeschuh später', '3 hochtour später']);
    // Solange der Bericht noch geholt wird, zählt sie nicht als passend, bleibt aber an ihrem Platz.
    expect(ids(winter, 12, null)).toEqual(['1 schneeschuh später', '2 schmelz', '3 hochtour später']);
  });
});

describe('nextStart', () => {
  const start = (tours: Tour[], month: number) => nextStart(listTours(tours, 'wandern', month, null), month);

  it('findet den nächsten Saisonbeginn, auch im neuen Jahr', () => {
    expect(start([tour('alm', 5, 10), tour('radweg', 3, 11)], 12)).toBe(3);
    expect(start([tour('winter', 12, 3)], 7)).toBe(12);
    expect(start([tour('jaenner', 1, 2)], 12)).toBe(1);
  });
});

describe('seasonSpan', () => {
  it('nennt Monate in jeder Sprache', () => {
    expect(seasonSpan({ von: 6, bis: 10, text: '' }, 'de')).toBe('Juni bis Oktober');
    expect(seasonSpan({ von: 12, bis: 3, text: '' }, 'it')).toBe('dicembre\u00a0– marzo');
    expect(seasonSpan({ von: 7, bis: 9, text: '' }, 'en')).toBe('July to September');
    expect(seasonSpan({ von: 8, bis: 8, text: '' }, 'de')).toBe('August');
  });

  it('sagt Jänner, wie in Südtirol üblich', () => {
    expect(monthName(1, 'de')).toBe('Jänner');
  });
});

describe('obstacle', () => {
  const later = (hoechsterPunkt: number, more: Partial<Tour> = {}) => tour('a', 7, 9, { hoechsterPunkt, ...more });

  it('warnt im Winterhalbjahr vor Lawinen und im Talboden vor Schnee', () => {
    expect(obstacle(later(3769), null, 12)).toBe('lawinen');
    expect(obstacle(later(800), null, 1)).toBe('schnee');
  });

  it('warnt hoch oben auch in Übergangszeit und Sommer', () => {
    expect(obstacle(later(3769), null, 6)).toBe('lawinen');
    expect(obstacle(later(900), null, 4)).toBe('schnee');
    expect(obstacle(tour('a', 3, 6, { hoechsterPunkt: 900 }), null, 7)).toBe('zeit');
  });

  it('nennt bei Radtouren den Schnee, nie Lawinen', () => {
    expect([12, 4, 6].map((month) => obstacle(later(2070, { art: 'rad' }), null, month))).toEqual(['schnee', 'schnee', 'schnee']);
  });

  it('verweist Wintertouren in den Winter', () => {
    expect(obstacle(tour('a', 12, 3, { typ: 'winter', hoechsterPunkt: 2261 }), null, 7)).toBe('winter');
  });

  describe('bei Wintertouren', () => {
    const at = (hoechsterPunkt: number, danger: Danger, typ: Tour['typ'] = 'winter') => obstacle(tour('a', 12, 3, { typ, hoechsterPunkt }), danger, 12);

    it('zählt ab Stufe 3, was auf der Höhe der Tour gilt', () => {
      expect([at(2261, report(3, 2)), at(2000, report(3, 2))]).toEqual(['stufe', 'stufe']);
      expect([at(1932, report(3, 2)), at(1560, report(3, 2)), at(1560, report(3, null)), at(2261, report(2, 1))]).toEqual([null, null, null, null]);
      expect(at(1560, report(3, 3))).toBe('stufe');
    });

    it('zählt auch die untere Lage, durch die sie führt', () => {
      const wetSnow = report(2, 3);
      expect(at(2261, wetSnow)).toBe('stufe');
      expect(obstacle(tour('a', 12, 3, { typ: 'winter', tiefsterPunkt: 2046, hoechsterPunkt: 2261 }), wetSnow, 3)).toBe(null);
    });

    it('zählt in steilem Gelände schon Stufe 3 irgendwo im Gebiet', () => {
      const steep = (danger: Danger) => obstacle(tour('a', 12, 3, { typ: 'winter', hoechsterPunkt: 1932, steileHaenge: true }), danger, 12);
      expect([steep(report(3, 2)), steep(report(2, 1)), steep(null)]).toEqual(['stufe', null, 'offen']);
      // Fehlt der Bericht, weiß niemand, ob es dort sicher ist.
      expect(steep('unbekannt')).toBe('bericht');
    });

    it('wartet ab Mai auf keinen Bericht mehr: Steiles Gelände gibt es dann erst nach Rückfrage', () => {
      const steep = (month: number) => obstacle(tour('a', 12, 5, { typ: 'winter', steileHaenge: true }), null, month);
      expect([steep(4), steep(5)]).toEqual(['offen', 'bericht']);
    });

    it('fällt ab Stufe 4 auch der Weg im Tal aus', () => {
      expect([at(1560, report(4, 2)), at(1560, report(5, null))]).toEqual(['stufe', 'stufe']);
    });

    it('sagt abseits steiler Hänge ohne Bericht und bei anderen Touren nichts', () => {
      expect([at(2261, 'unbekannt'), at(2261, null), at(1289, report(4, 3), 'wanderung')]).toEqual([null, null, null]);
    });
  });
});

describe('Wörter', () => {
  it('hält Zahl und Einheit beim Umbrechen zusammen', () => {
    expect(facts(tour('a', 1, 12), 'de')).toEqual(['7,2\u00a0km', '2\u00a0h\u00a030\u00a0min', '1.340\u00a0m\u00a0↑']);
    expect(facts(tour('a', 1, 12), 'en')).toEqual(['7.2\u00a0km', '2\u00a0h\u00a030\u00a0min', '1,340\u00a0m\u00a0↑']);
  });

  it('stellt außerhalb der Saison die Jahreszeit voran', () => {
    const cevedale = tour('cevedale', 7, 9, { schwierigkeit: 'schwer' });
    expect(tag({ tour: cevedale, number: 1, fits: false, obstacle: 'lawinen' }, 'de')).toBe('Juli bis September · schwer');
    expect(tag({ tour: cevedale, number: 1, fits: true, obstacle: null }, 'it')).toBe('difficile');
  });

  it('sagt „heute nicht“, wenn nur die Lawinengefahr dagegen spricht', () => {
    const entry = { tour: tour('a', 12, 3, { typ: 'winter' }), number: 1, fits: false, obstacle: 'stufe' as const };
    expect([tag(entry, 'de'), tag(entry, 'it'), tag(entry, 'en')]).toEqual(['heute nicht · leicht', 'oggi no · facile', 'not today · easy']);
    expect(warning(entry)).toBe('gefahr');
  });

  it('sagt „erst nachfragen“, wenn der Lawinenbericht fehlt', () => {
    const entry = { tour: tour('a', 12, 3, { typ: 'winter', steileHaenge: true }), number: 1, fits: false, obstacle: 'bericht' as const };
    expect([tag(entry, 'de'), tag(entry, 'it'), tag(entry, 'en')]).toEqual(['erst nachfragen · leicht', 'prima chiedere · facile', 'ask first · easy']);
    expect(warning(entry)).toBe('vorsicht');
    expect([warning({ ...entry, obstacle: 'lawinen' }), warning({ ...entry, fits: true, obstacle: null })]).toEqual([undefined, undefined]);
    // Wird er noch geholt, fehlt er nicht.
    expect([tag({ ...entry, obstacle: 'offen' }, 'de'), warning({ ...entry, obstacle: 'offen' })]).toEqual(['leicht', undefined]);
  });

  it('nennt Art und Rundweg', () => {
    expect(tourKind(tour('a', 1, 12, { rundweg: true }), 'de')).toBe('Wanderung, Rundtour');
    expect(tourKind(tour('a', 1, 12), 'en')).toBe('Hike');
  });
});

/** Fast wie im Haus: ein Weg im Tal, zwei Wintertouren, eine Sommertour, dazu eine Radtour */
const talweg = tour('talweg', 1, 12, { tiefsterPunkt: 1138, hoechsterPunkt: 1289 });
const schmelz = tour('schmelz', 12, 3, { typ: 'winter', tiefsterPunkt: 1462, hoechsterPunkt: 1560 });
const lyfialm = tour('lyfialm', 12, 3, { typ: 'winter', tiefsterPunkt: 2046, hoechsterPunkt: 2261 });
const schlucht = tour('schlucht', 6, 10, { tiefsterPunkt: 2048, hoechsterPunkt: 2320 });
const rennrad = tour('rennrad', 5, 10, { art: 'rad', tiefsterPunkt: 640, hoechsterPunkt: 2070 });

describe('summary', () => {
  const at = (tours: Tour[], month: number, danger: Danger = null, lang: Lang = 'de') => summary(listTours(tours, 'wandern', month, danger), month, lang);

  it('zählt, was passt, und nennt, was heute wegen der Lawinengefahr ausfällt', () => {
    expect(at([talweg, schmelz, lyfialm, schlucht], 12, report(2, 1))).toEqual({ title: '3 Touren passen zur Jahreszeit', text: null });
    expect(at([talweg, schmelz, lyfialm, schlucht], 12, report(3, 2))).toEqual({ title: '2 Touren passen zur Jahreszeit', text: 'Eine weitere heute nicht, wegen der Lawinengefahr.' });
    expect(at([talweg, schmelz, lyfialm, schlucht], 12, report(4, 3))).toEqual({ title: 'Eine Tour passt zur Jahreszeit', text: '2 weitere heute nicht, wegen der Lawinengefahr.' });
    expect(at([talweg, schmelz, lyfialm], 12, report(4, 3), 'it').text).toBe('Altri 2 oggi sono sconsigliati per il pericolo di valanghe.');
    expect(at([talweg, lyfialm], 12, report(3, 2), 'en')).toEqual({ title: 'One route for this season', text: 'One more is not suitable today because of the avalanche danger.' });
  });

  it('kündigt mitten im Winter nicht den Winter an, wenn alles gesperrt ist', () => {
    expect(at([schmelz, lyfialm, schlucht], 12, report(4, 3)).title).toBe('Heute keine Tour, wegen der Lawinengefahr');
  });

  it('schickt vor steilen Touren zur Rezeption, wenn der Lawinenbericht fehlt', () => {
    const [steepA, steepB] = [{ ...lyfialm, steileHaenge: true }, { ...schmelz, id: 'stallwies', steileHaenge: true }];
    expect(at([steepA, schmelz, schlucht], 12, 'unbekannt')).toEqual({ title: 'Eine Tour passt zur Jahreszeit', text: 'Eine weitere erst nach Rückfrage, der Lawinenbericht fehlt gerade.' });
    const both = (lang: Lang) => at([steepA, schmelz, steepB, schlucht], 12, 'unbekannt', lang).text;
    expect(both('de')).toBe('2 weitere erst nach Rückfrage, der Lawinenbericht fehlt gerade.');
    expect(both('it')).toBe('Altri 2 solo dopo aver chiesto alla reception: ora manca il bollettino valanghe.');
    expect(both('en')).toBe('Please ask at reception about 2\u00a0more: there is no avalanche report right now.');
    expect(at([steepA, steepB, schlucht], 12, 'unbekannt')).toEqual({ title: 'Bitte erst nachfragen, der Lawinenbericht fehlt', text: 'Tipps für Ihren Ausflug bekommen Sie an der Rezeption.' });
    expect(at([schmelz, lyfialm], 12, 'unbekannt').text).toBe(null);
    expect(at([steepA, schmelz, steepB, schlucht], 12, null)).toEqual({ title: 'Eine Tour passt zur Jahreszeit', text: null });
    // Wird er noch geholt, passt vielleicht gleich eine; bis dahin ist nicht von einer anderen Jahreszeit die Rede.
    expect(at([steepA, steepB, schlucht], 12, null)).toEqual({ title: 'Der Lawinenbericht wird geladen', text: 'Tipps für Ihren Ausflug bekommen Sie an der Rezeption.' });
  });

  it('nennt sonst den Beginn der nächsten Saison', () => {
    expect(at([schlucht], 12)).toEqual({ title: 'Keine Tour passt zur Jahreszeit', text: 'Ab Juni geht es wieder los. Tipps für Ihren Ausflug bekommen Sie an der Rezeption.' });
    expect(at([], 12).title).toBe('Hier stehen noch keine Touren');
  });
});

describe('notice', () => {
  const NOW = new Date('2026-12-23T11:45:00+01:00');
  const say = (one: Tour, month: number, danger: Danger, lang: Lang = 'de') => notice(listTours([one], one.art, month, danger)[0]!, danger, NOW, lang);
  const closed = (one: Tour): Tour => ({ ...one, achtung: 'Weg Nr. 22 ist gesperrt.' });

  it('sperrt eine Wintertour, auf deren Höhe Stufe 3 gilt, und sagt, wie hoch sie führt', () => {
    expect(say(lyfialm, 12, report(3, 2))).toMatchObject({ tone: 'gefahr', level: 3, text: 'Heute nicht: Lawinengefahr Stufe\u00a03, erheblich, oberhalb der Waldgrenze. Die Tour führt bis auf 2.261\u00a0m.' });
    expect(say(lyfialm, 12, report(3, 2), 'it')?.text).toBe('Oggi no: pericolo valanghe di grado\u00a03, marcato, sopra il limite del bosco. L’itinerario sale fino a 2.261\u00a0m.');
    expect(say(lyfialm, 12, report(3, 2), 'en')?.text).toBe('Not today: avalanche danger level\u00a03, considerable, above the tree line. The route climbs to 2,261\u00a0m.');
  });

  it('nennt beide Höhen, wenn die Gefahr weiter unten größer ist', () => {
    expect(say(schmelz, 3, report(2, 3))).toMatchObject({ level: 3, text: 'Heute nicht: Lawinengefahr Stufe\u00a03, erheblich, unterhalb der Waldgrenze. Die Tour liegt zwischen 1.462 und 1.560\u00a0m.' });
  });

  it('begründet in steilem Gelände, warum die Tour ausfällt, obwohl auf ihrer Höhe weniger gilt', () => {
    const stallwies = tour('stallwies', 12, 3, { typ: 'winter', tiefsterPunkt: 1540, hoechsterPunkt: 1932, steileHaenge: true });
    expect(say(stallwies, 12, report(3, 2))).toMatchObject({ tone: 'gefahr', level: 3, text: 'Heute nicht: Lawinengefahr Stufe\u00a03, erheblich, oberhalb der Waldgrenze. Der Weg führt durch steiles Gelände.' });
    expect(say(stallwies, 12, report(4, 2))?.text).toMatch(/Lawinen können bis ins Tal reichen\.$/);
    expect(say(stallwies, 12, report(2, 1))).toMatchObject({ tone: 'ruhig', level: 1 });
    expect(say({ ...lyfialm, steileHaenge: true }, 12, report(3, 2))?.text).toMatch(/Die Tour führt bis auf 2\.261\u00a0m\.$/);
  });

  it('nennt keine Höhe, wenn die Stufe überall gilt', () => {
    const everywhere = (stufe: LawinenStufe['stufe']) => ({ ...report(1, null), hoechste: stufe, stufen: [{ stufe, von: null, bis: null }] });
    expect(say(schmelz, 12, everywhere(3))?.text).toBe('Heute nicht: Lawinengefahr Stufe\u00a03, erheblich, in allen Höhenlagen.');
    expect(say(schmelz, 12, everywhere(4))?.text).toMatch(/in allen Höhenlagen\. Lawinen können bis ins Tal reichen\.$/);
  });

  it('begründet ab Stufe 4 auch auf dem Talweg, warum er ausfällt', () => {
    expect(say(schmelz, 12, report(4, 2))).toMatchObject({ tone: 'gefahr', level: 4, text: 'Heute nicht: Lawinengefahr Stufe\u00a04, groß, oberhalb der Waldgrenze. Lawinen können bis ins Tal reichen.' });
  });

  it('bleibt auf dem Talweg ruhig, wenn Stufe 3 nur weiter oben gilt, und rät zu geräumten Wegen', () => {
    const hint = say(schmelz, 12, report(3, 2));
    expect(hint).toMatchObject({ tone: 'ruhig', level: 3, text: 'Lawinengefahr Stufe\u00a03, erheblich, oberhalb der Waldgrenze. Gehen Sie nur auf geräumten oder gespurten Wegen.' });
    expect(hint?.more[0]).toMatch(/^Fragen Sie an der Rezeption/);
  });

  it('nennt bei Stufe 1 und 2, was auf der Höhe der Tour gilt und wie lange', () => {
    expect(say(lyfialm, 12, report(2, 1))).toEqual({ tone: 'ruhig', level: 2, text: 'Lawinengefahr Stufe\u00a02, mäßig, oberhalb der Waldgrenze. Der Bericht gilt bis heute, 17:00\u00a0Uhr.', more: [] });
    expect(say(schmelz, 12, report(2, 1))?.level).toBe(1);
    expect(say(lyfialm, 12, report(2, 1), 'it')?.text).toMatch(/Il bollettino è valido fino alle\u00a017:00 di oggi\.$/);
    expect(say(lyfialm, 12, report(2, 1), 'en')?.text).toMatch(/The report is valid until 17:00 today\.$/);
  });

  it('verschweigt nicht, dass kein Bericht vorliegt', () => {
    expect(say(schmelz, 12, 'unbekannt')).toMatchObject({ tone: 'vorsicht', text: expect.stringContaining('keinen gültigen Lawinenbericht'), more: [] });
    expect(say(talweg, 12, 'unbekannt')).toBe(null);
  });

  it('begründet ohne Bericht, warum die Tour nicht empfohlen ist', () => {
    const steep = { ...lyfialm, steileHaenge: true };
    expect(say(steep, 12, 'unbekannt')).toMatchObject({ tone: 'vorsicht', text: expect.stringContaining('keinen gültigen Lawinenbericht'), more: ['Der Weg führt durch steiles Gelände.'] });
    expect([say(steep, 12, 'unbekannt', 'it')?.more, say(steep, 12, 'unbekannt', 'en')?.more]).toEqual([['L’itinerario attraversa terreno ripido.'], ['The route crosses steep terrain.']]);
    // Im Mai gibt es keinen mehr. Im Winter heißt null dagegen: Er wird noch geholt.
    const long = { ...steep, saison: { ...steep.saison, bis: 5 } };
    expect([say(long, 5, null), say(long, 4, null)]).toEqual([say(steep, 12, 'unbekannt'), null]);
  });

  it('spricht bei anderen Wanderungen erst ab Stufe 4 von Lawinen', () => {
    expect(say(talweg, 12, report(3, 3))).toBe(null);
    expect(say(talweg, 12, report(4, 2))).toMatchObject({ tone: 'gefahr', level: 4, text: expect.stringMatching(/^Lawinengefahr .* Lawinen können bis ins Tal reichen\.$/) });
  });

  it('spricht auf Radseiten nie davon', () => {
    const always = tour('radweg', 1, 12, { art: 'rad' });
    const hints = [1, 4, 6, 12].flatMap((month) => (['de', 'it', 'en'] as const).flatMap((lang) => [rennrad, always].flatMap((one) => ([null, 'unbekannt', report(5, 4)] as Danger[]).map((danger) => say(one, month, danger, lang)))));
    expect(JSON.stringify(hints)).not.toMatch(/lawine|valang|avalanche|gefahr/i);
    expect(say(rennrad, 12, report(5, 4))).toEqual({ tone: 'ruhig', text: 'Passt jetzt nicht, geeignet von Mai bis Oktober.', more: ['Auf der Strecke ist jetzt mit Schnee und Eis zu rechnen.'] });
  });

  it('nennt außerhalb der Saison die passende Zeit, rot nur bei Lebensgefahr', () => {
    expect(say(schlucht, 12, report(2, 1))).toMatchObject({ tone: 'gefahr', text: 'Passt jetzt nicht, geeignet von Juni bis Oktober.', more: [expect.stringMatching(/2\.320.*Lawinen/)] });
    expect(say(lyfialm, 7, null)).toEqual({ tone: 'ruhig', text: 'Das ist eine Wintertour, geeignet von Dezember bis März.', more: [] });
    expect(say(lyfialm, 7, null, 'it')?.text).toBe('È un itinerario invernale. Periodo consigliato: da dicembre a marzo.');
    expect(say(lyfialm, 7, null, 'en')?.text).toBe('This is a winter route. Best time: December to March.');
    expect(say(tour('waalweg', 3, 6), 7, null)).toEqual({ tone: 'ruhig', text: 'Passt jetzt nicht, geeignet von März bis Juni.', more: [] });
    expect(say(schlucht, 7, null)).toBe(null);
  });

  it('stellt eine Sperre unter den Namen, eine Gefahr aber davor', () => {
    expect(say(closed(talweg), 12, report(3, 2))).toEqual({ tone: 'ruhig', text: 'Weg Nr. 22 ist gesperrt.', more: [] });
    const hint = say(closed(talweg), 12, report(4, 2));
    expect(hint?.tone).toBe('gefahr');
    expect(hint?.more.at(-1)).toBe('Weg Nr. 22 ist gesperrt.');
  });
});
