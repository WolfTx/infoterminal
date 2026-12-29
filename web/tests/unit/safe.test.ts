import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { safe, withoutData } from '../../src/lib/safe';
import { byArea } from '../../src/lib/traffic/reports';
import type { Verkehrsmeldung, Wetter } from '../../src/lib/types';
import { avalanches } from '../../src/lib/weather/avalanche';

const winter = new Date('2026-12-23T12:00:00+01:00');
const summer = new Date('2026-07-15T12:00:00+02:00');

describe('Eine Angabe aus Live-Daten', () => {
  beforeEach(() => void vi.spyOn(console, 'error').mockImplementation(() => undefined));
  afterEach(() => vi.restoreAllMocks());

  it.each([[{}], [[null]], ['gerade nicht']])('fällt weg, wenn die Antwort %j lautet', (answer) => {
    expect(safe(undefined, () => byArea(answer as unknown as Verkehrsmeldung[], '2026-12-23').weitere.length)).toBeUndefined();
    const danger = (now: Date) => safe(avalanches(null, now), () => avalanches(answer as unknown as Wetter, now));
    expect(danger(winter)).toBe('unbekannt');
    expect(danger(summer)).toBeNull();
  });

  it('gilt, sobald es sie gibt, auch wenn sie 0 oder leer ist', () => {
    expect(safe(5, () => 0)).toBe(0);
    expect(safe('üblich', () => '')).toBe('');
    expect(safe('üblich', () => undefined)).toBe('üblich');
  });

  it('fehlt einer Quelle ohne Daten, der Rest bleibt', () => {
    const source = { get data() { return [1]; }, get live() { return { daten: [1] }; }, stale: false, loading: false, refresh: () => undefined };
    expect(withoutData(source)).toMatchObject({ data: null, live: null, stale: true, loading: false, refresh: source.refresh });
  });
});
