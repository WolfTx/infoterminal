import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { decide, withinHours, type IdleRules, type Mode } from '../../src/terminal/idle.svelte';
import { phoneWidth } from '../../src/terminal/phone-view';
import { rootFontSize, type Screen } from '../../src/terminal/scale';

const noon = new Date('2026-12-23T12:00:00+01:00');
const night = new Date('2026-12-23T23:30:00+01:00');
const rules: IdleRules = { limit: 90, rest: 180, hours: { von: '06:30', bis: '22:30' }, pristine: false, fresh: false };

describe('Ruhezustand', () => {
  it('kündigt den Rücksprung in den letzten 20 Sekunden an und springt dann zurück', () => {
    expect(decide('aktiv', 60, noon, rules)).toEqual({ mode: 'aktiv', reset: false, remaining: null });
    expect(decide('aktiv', 75, noon, rules)).toEqual({ mode: 'aktiv', reset: false, remaining: 15 });
    expect(decide('aktiv', 90, noon, rules)).toEqual({ mode: 'aktiv', reset: true, remaining: null });
  });

  it('meldet auf der Startseite in Grundstellung nichts', () => {
    expect(decide('aktiv', 80, noon, { ...rules, pristine: true }).remaining).toBeNull();
    expect(decide('aktiv', 100, noon, { ...rules, pristine: true }).reset).toBe(false);
  });

  it('geht tagsüber in Ruhe, nachts wird der Schirm dunkel', () => {
    expect(decide('aktiv', 180, noon, rules).mode).toBe('ruhe');
    expect(decide('aktiv', 180, night, rules).mode).toBe('nacht');
    expect(decide('ruhe', 999, night, rules).mode).toBe('nacht');
    expect(decide('nacht', 999, noon, rules).mode).toBe('ruhe');
    // Nach einer neuen Fassung sind die Betriebszeiten erst einen Augenblick später bekannt.
    expect(decide('nacht', 0, night, { ...rules, hours: undefined }).mode).toBe('nacht');
  });

  it('bleibt im Kiosk nach dem nächtlichen Neustart dunkel, von Hand gestartet wird er erst nach drei Minuten dunkel', () => {
    const kiosk = { ...rules, pristine: true, fresh: true };
    expect(decide('aktiv', 0, night, kiosk)).toEqual({ mode: 'nacht', reset: false, remaining: null });
    expect(decide('aktiv', 0, noon, kiosk).mode).toBe('aktiv');
    expect(decide('aktiv', 0, night, { ...kiosk, hours: null }).mode, 'immer an').toBe('aktiv');
    expect(decide('aktiv', 0, night, { ...kiosk, hours: undefined }).mode, 'Betriebszeiten noch nicht bekannt').toBe('aktiv');
    expect(decide('aktiv', 179, night, { ...kiosk, fresh: false }).mode).toBe('aktiv');
    expect(decide('aktiv', 180, night, { ...kiosk, fresh: false }).mode).toBe('nacht');
  });

  it('wartet beim Fernsehen auf das längere Zeitlimit der Seite', () => {
    const tv = { ...rules, limit: 600 };
    expect(decide('aktiv', 300, noon, tv)).toEqual({ mode: 'aktiv', reset: false, remaining: null });
    expect(decide('aktiv', 600, noon, tv).mode).toBe('ruhe');
  });

  it('kennt Betriebszeiten über Mitternacht', () => {
    const late = { von: '06:30', bis: '00:30' };
    expect(withinHours(new Date('2026-12-23T00:10:00+01:00'), late)).toBe(true);
    expect(withinHours(new Date('2026-12-23T03:00:00+01:00'), late)).toBe(false);
    expect(withinHours(new Date('2026-12-23T06:30:00+01:00'), late)).toBe(true);
    expect(withinHours(night, null)).toBe(true);
  });
});

describe('Neuladen', () => {
  const running: (() => void)[] = [];
  beforeEach(() => {
    const stored = new Map<string, string>();
    vi.stubGlobal('sessionStorage', { getItem: (key: string) => stored.get(key) ?? null, setItem: (key: string, value: string) => stored.set(key, value), removeItem: (key: string) => stored.delete(key), get length() { return stored.size; } });
    vi.stubGlobal('location', { reload: vi.fn() });
    vi.useFakeTimers({ now: noon });
  });
  afterEach(() => {
    for (const stop of running.splice(0)) stop();
    vi.useRealTimers();
    vi.unstubAllGlobals();
  });

  /** Lädt die Seite neu wie der Browser: Alles beginnt von vorn, nur der sessionStorage bleibt. Eine neue Fassung kennt die Betriebszeiten erst nicht. */
  async function reload(before: Mode, { wakes = false, kiosk = false } = {}) {
    const load = async (hours: IdleRules['hours']) => {
      vi.resetModules();
      const { idle } = await import('../../src/terminal/idle.svelte');
      const own = () => ({ ...rules, hours, fresh: kiosk && !idle.touched });
      idle.resume(own);
      running.push(idle.start(own, () => undefined));
      return idle;
    };
    const old = await load(rules.hours);
    old.mode = before;
    old.reload();
    expect(location.reload).toHaveBeenCalledOnce();
    if (wakes) old.wake();
    const idle = await load(undefined);
    expect(sessionStorage.length, 'Der Merker gilt nur einmal').toBe(0);
    return idle;
  }

  it('lässt es nachts schwarz und tagsüber im Ruhezustand', async () => {
    expect((await reload('ruhe')).mode).toBe('ruhe');
    vi.mocked(location.reload).mockClear();
    expect((await reload('aktiv')).mode).toBe('aktiv');
    vi.mocked(location.reload).mockClear();
    vi.setSystemTime(night);
    expect((await reload('nacht')).mode).toBe('nacht');
  });

  it('hält sich an die Betriebszeiten von vorher, bis der Server wieder antwortet', async () => {
    vi.setSystemTime(night);
    const idle = await reload('nacht');
    vi.advanceTimersByTime(60_000);
    expect(idle.mode).toBe('nacht');
    vi.advanceTimersByTime(8 * 3_600_000);
    expect(idle.mode, 'am Morgen, noch immer ohne Server').toBe('ruhe');
  });

  it('schläfert die Seite nicht wieder ein, wenn sie währenddessen jemand weckt, auch nicht den Kiosk bei Nacht', async () => {
    expect((await reload('ruhe', { wakes: true })).mode).toBe('aktiv');
    vi.mocked(location.reload).mockClear();
    vi.setSystemTime(night);
    const idle = await reload('nacht', { wakes: true, kiosk: true });
    vi.advanceTimersByTime(5000);
    expect(idle.mode).toBe('aktiv');
  });
});

describe('Maßstab', () => {
  it('füllt 65 Zoll in Full HD und 4K gleich', () => {
    expect(rootFontSize({ width: 1920, height: 1080, inches: 65, factor: 'auto' })).toBe(16);
    expect(rootFontSize({ width: 3840, height: 2160, inches: 65, factor: 'auto' })).toBe(32);
    expect(rootFontSize({ width: 1080, height: 1920, inches: 65, factor: 'auto' })).toBe(16);
  });

  /** Fläche in rem, die der Seite bleibt */
  const area = (width: number, height: number, inches: number, factor: Screen['factor'] = 'auto') => {
    const rem = rootFontSize({ width, height, inches, factor });
    return [Math.round(width / rem), Math.round(height / rem)];
  };

  it('macht auf kleinen Geräten alles größer, solange die Aufteilung dafür noch passt', () => {
    expect(area(1920, 1080, 43)).toEqual([120, 68]);
    expect(area(1920, 1080, 20)).toEqual([89, 50]);
    expect(area(1920, 1080, 15.6)).toEqual([83, 47]);
    expect(area(1280, 1024, 19)).toEqual([75, 60]);
    expect(area(1280, 800, 10.1)).toEqual([75, 47]);
  });

  it('bleibt bei der großen Aufteilung, bis die kleine passt', () => {
    expect(area(1920, 1080, 24)).toEqual([120, 68]);
    expect(area(2560, 1080, 29)).toEqual([160, 68]);
  });

  it('lässt hochkant alles mitschrumpfen', () => {
    expect(area(1080, 1920, 65)).toEqual([68, 120]);
    expect(area(1080, 1920, 15.6)).toEqual([68, 120]);
  });

  it('bekommt am Handy so viel Platz wie auf einem Fernseher, der Browser verkleinert dann alles', () => {
    expect(phoneWidth({ width: 390, height: 844 }, true)).toBe(1080);
    expect(phoneWidth({ width: 390, height: 844 }, false)).toBe(2337); // iPhones nennen auch quer die Maße von hochkant
    expect(phoneWidth({ width: 844, height: 390 }, false)).toBe(2337);
    expect(phoneWidth({ width: 768, height: 1024 }, true)).toBeNull();
    expect(phoneWidth({ width: 1366, height: 768 }, false)).toBeNull();
    expect(phoneWidth({ width: 0, height: 0 }, true)).toBeNull();
  });

  it('nimmt eine feste Vorgabe, aber nur soweit die Seiten dafür gemacht sind', () => {
    expect(area(1920, 1080, 65, 0.8)).toEqual([150, 84]);
    expect(area(1920, 1080, 65, 1.1)).toEqual([92, 52]);
    expect(area(1920, 1080, 65, 1.4)).toEqual([86, 48]);
    expect(area(1920, 1080, 65, 9)).toEqual([83, 47]);
  });
});
