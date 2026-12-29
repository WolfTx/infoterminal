import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { LANGS } from '../../src/lib/types';
import { FakeServer } from './fake-server';

/** Was das Terminal von sich aus immer wieder mit dem eigenen Server abmacht */
const SECOND = 1000;
const MINUTE = 60 * SECOND;
const KEY = 'ab'.repeat(32);

let server: FakeServer;
/** Lädt einen Baustein so, als hätte das Terminal gerade neu gestartet. */
async function start<T>(load: () => Promise<T>): Promise<T> {
  vi.resetModules();
  return load();
}

beforeEach(() => {
  for (const key of Object.keys(localStorage)) localStorage.removeItem(key);
  localStorage.setItem('geraeteschluessel', KEY);
  server = new FakeServer();
});
afterEach(() => vi.useRealTimers());

describe('Einstellungen', () => {
  const load = () => start(() => import('../../src/terminal/config.svelte'));

  it('gelten nach einem Neustart ohne Server weiter', async () => {
    const { config } = await load();
    expect(config.current.zeitlimitSekunden).toBe(90);
    void config.load();
    await server.answer({ zeitlimitSekunden: 45, basisAdresse: 'https://haus.it' });
    const { config: later } = await load();
    void later.load();
    await server.fail();
    expect(later.current).toMatchObject({ zeitlimitSekunden: 45, basisAdresse: 'https://haus.it', ruhezustandMinuten: 3 });
  });

  it('behalten die letzte Adresse, wenn der Server gerade keine weiß', async () => {
    const { config } = await load();
    void config.load();
    await server.answer({ basisAdresse: 'http://192.168.1.20:8085' });
    void config.load();
    await server.answer({ basisAdresse: '' });
    expect(config.current.basisAdresse).toBe('http://192.168.1.20:8085');
  });

  it('besetzen keine Verbindung, wenn der Server hängt', async () => {
    const { config } = await load();
    const loaded = config.load();
    await server.pass(20 * SECOND);
    await loaded;
    expect(server.waiting).toEqual([]);
  });
});

describe('Lebenszeichen', () => {
  const load = () => start(() => import('../../src/terminal/heartbeat'));
  const pulse = { pfad: '/de/wetter', sprache: 'de', zustand: 'aktiv' };

  it('geht gleich und dann jede Minute hinaus, bis es endet', async () => {
    const { heartbeat } = await load();
    const stop = heartbeat(() => pulse);
    await server.answer({ ok: true });
    await server.pass(2 * MINUTE);
    expect(server.asked).toEqual(Array(3).fill('/api/lebenszeichen'));
    const { method, headers, body } = server.calls[2]!.init;
    expect({ method, headers, body: JSON.parse(body as string) }).toEqual({
      method: 'POST',
      headers: { 'X-Geraeteschluessel': KEY, 'Content-Type': 'application/json' },
      body: pulse,
    });
    stop();
    await server.pass(5 * MINUTE);
    expect(server.asked).toHaveLength(3);
  });

  it('geht auch weiter, wenn der Server ausfällt oder hängt, und staut sich dabei nicht', async () => {
    const { heartbeat } = await load();
    const stop = heartbeat(() => pulse);
    await server.fail();
    await server.pass(5 * MINUTE);
    expect([server.asked.length, server.waiting.length]).toEqual([6, 1]);
    stop();
  });

  it('gibt es nur auf dem Gerät mit Schlüssel', async () => {
    localStorage.removeItem('geraeteschluessel');
    const { heartbeat } = await load();
    heartbeat(() => pulse);
    await server.pass(MINUTE);
    expect(server.asked).toEqual([]);
  });
});

describe('Geräteinhalte', () => {
  const load = () => start(() => import('../../src/terminal/device-content.svelte'));
  const wifi = (word: string) => [{ id: 'wlan', abschnitte: [{ titel: word }] }];

  it('kommen in jeder Sprache und nur gegen den Geräteschlüssel', async () => {
    const { deviceContent } = await load();
    void deviceContent.load(LANGS);
    expect(server.asked).toEqual(LANGS.map((lang) => `/api/terminal-inhalte?sprache=${lang}`));
    expect(server.calls.every(({ init }) => (init.headers as Record<string, string>)['X-Geraeteschluessel'] === KEY)).toBe(true);
    await server.answer(wifi('Passwort'));
    expect(deviceContent.list).toEqual(wifi('Passwort'));
  });

  it('bleiben stehen, wenn der Server ausfällt oder hängt, und liegen nie im Speicher des Geräts', async () => {
    const { deviceContent } = await load();
    void deviceContent.load(LANGS);
    await server.answer(wifi('Passwort'));
    void deviceContent.load(LANGS);
    await server.fail();
    void deviceContent.load(LANGS);
    await server.pass(20 * SECOND);
    expect(server.waiting).toEqual([]);
    expect(deviceContent.list).toEqual(wifi('Passwort'));
    expect(JSON.stringify(localStorage)).not.toContain('Passwort');
  });
});
