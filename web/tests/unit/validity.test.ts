import { describe, expect, it } from 'vitest';
import { onDay, validNotice } from '../../src/lib/validity';

const plans = {
  hinweise: ['Immer', { text: 'Sperre', gueltig: { bis: '2027-02-13' } }, { text: 'Ab März', gueltig: { von: '2027-03-01' } }],
  links: [{ titel: 'Fahrplan', url: 'https://example.org', gueltig: { bis: '2027-03-20' } }],
  zeiten: [{ von: '2026-11-01', bis: '2027-03-31', text: 'täglich' }],
};

describe('Einträge mit Ablaufdatum', () => {
  it('zeigt Hinweise nur an den Tagen, für die sie gelten', () => {
    expect(onDay(plans, '2027-02-13').hinweise).toEqual(['Immer', 'Sperre']);
    expect(onDay(plans, '2027-02-14').hinweise).toEqual(['Immer']);
    expect(onDay(plans, '2027-03-01').hinweise).toEqual(['Immer', 'Ab März']);
  });

  it('nimmt abgelaufene Links weg und lässt alles andere stehen', () => {
    expect(onDay(plans, '2027-03-20').links).toHaveLength(1);
    expect(onDay(plans, '2027-03-21').links).toHaveLength(0);
    expect(onDay(plans, '2027-06-01').zeiten).toEqual(plans.zeiten);
  });
});

it('zeigt den Hinweis des Hauses nur, solange er gilt', () => {
  const notice = { text: 'Heute Grillabend', textSprache: 'de', bis: '2026-12-24T00:00:00+01:00' } as const;
  expect(validNotice(notice, new Date('2026-12-23T23:59:00+01:00'))).toBe(notice);
  expect(validNotice(notice, new Date('2026-12-24T00:00:00+01:00'))).toBeNull();
  expect(validNotice({ ...notice, bis: null }, new Date('2030-01-01'))?.text).toBe('Heute Grillabend');
  expect(validNotice(null, new Date())).toBeNull();
});
