import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';

/** Lädt die Seite neu, wahlweise in einer anderen Fassung. */
async function start(entry = 'terminal-Aa11.js') {
  vi.spyOn(document, 'querySelector').mockReturnValue({ src: `http://haus/assets/${entry}` } as HTMLScriptElement);
  vi.resetModules();
  return import('../../src/lib/stored');
}

beforeEach(() => {
  for (const key of Object.keys(localStorage)) localStorage.removeItem(key);
});
afterEach(() => vi.restoreAllMocks());

describe('Gemerkter Stand', () => {
  it('überlebt einen Neustart, mit dem Zeitpunkt', async () => {
    vi.useFakeTimers({ now: 5000 });
    (await start()).remember('wetter', { grad: 3 });
    vi.useRealTimers();
    expect((await start()).recall('wetter')).toEqual({ value: { grad: 3 }, at: 5000 });
  });

  it('gilt nur für die Fassung, die ihn geschrieben hat, und verschwindet mit der nächsten', async () => {
    localStorage.setItem('stand:/api/wetter?sprache=de', '{"daten":{}}');
    (await start('terminal-Aa11.js')).remember('wetter', 1);
    localStorage.setItem('geraeteschluessel', 'abc');
    expect((await start('terminal-Bb22.js')).recall('wetter')).toBeUndefined();
    expect(Object.keys(localStorage), 'der Geräteschlüssel gehört keiner Fassung').toEqual(['geraeteschluessel']);
  });

  it('lässt sich vergessen', async () => {
    const { forget, recall, remember } = await start();
    remember('wetter', 1);
    forget('wetter');
    expect(recall('wetter')).toBeUndefined();
  });

  it('fehlt eben, wenn der Eintrag kaputt oder der Speicher voll oder gesperrt ist', async () => {
    const { recall, remember } = await start();
    remember('wetter', 1);
    const [key] = Object.keys(localStorage);
    localStorage.setItem(key!, '{"value":');
    expect(recall('wetter')).toBeUndefined();
    vi.stubGlobal('localStorage', {
      getItem: () => { throw new Error('gesperrt'); },
      setItem: () => { throw new Error('voll'); },
    });
    const locked = await start();
    locked.remember('wetter', 1);
    expect(locked.recall('wetter')).toBeUndefined();
    vi.unstubAllGlobals();
  });
});
