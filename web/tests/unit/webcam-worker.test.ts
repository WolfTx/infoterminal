import { beforeEach, expect, it, vi } from 'vitest';

const PICTURE = 'http://terminal.test/api/webcam/bild/20261223T104500Z-0a1b2c-gross.jpg';

const stored = new Map<string, Response>();
/** Stellt dem Service Worker des Terminals die Anfrage der Seite. */
let ask: (url: string) => Promise<Response>;

beforeEach(async () => {
  stored.clear();
  const listeners: Record<string, (event: unknown) => void> = {};
  const cache = {
    match: async (url: string) => stored.get(url)?.clone(),
    put: async (url: string, response: Response) => void stored.set(url, response),
    keys: async () => [...stored.keys()],
    delete: async (url: string) => stored.delete(url),
  };
  vi.stubGlobal('DATEIEN', {});
  vi.stubGlobal('location', { origin: 'http://terminal.test' });
  vi.stubGlobal('caches', { open: async () => cache });
  vi.stubGlobal('self', { addEventListener: (name: string, listener: (event: unknown) => void) => (listeners[name] = listener) });
  vi.resetModules();
  await import('../../src/sw/terminal');
  ask = (url) => new Promise((resolve, reject) => listeners.fetch!({ request: new Request(url), respondWith: (answer: Promise<Response>) => answer.then(resolve, reject) }));
});

it('gibt ein Bild der Webcam nach einer Minute auf, sonst belegte es seine Verbindung für immer', async () => {
  const limit = new AbortController();
  const timeout = vi.spyOn(AbortSignal, 'timeout').mockReturnValue(limit.signal);
  vi.stubGlobal('fetch', (_: Request, { signal }: RequestInit) => new Promise((_, reject) => signal!.addEventListener('abort', () => reject(signal!.reason))));
  const picture = ask(PICTURE);
  await vi.waitFor(() => expect(timeout).toHaveBeenCalledWith(60_000));
  limit.abort();
  await expect(picture).rejects.toThrow();
  expect(stored.size).toBe(0);
});

it('holt ein Bild der Webcam einmal und versucht ein fehlendes wieder', async () => {
  let status = 404;
  const fetched = vi.fn(async () => new Response('Bild', { status }));
  vi.stubGlobal('fetch', fetched);
  expect((await ask(PICTURE)).status).toBe(404);
  status = 200;
  for (let i = 0; i < 3; i += 1) expect(await (await ask(PICTURE)).text()).toBe('Bild');
  expect(fetched).toHaveBeenCalledTimes(2);
});

it('hebt auch die Bilder der fremden Webcams auf und wirft die ältesten weg', async () => {
  const address = (minute: number) => `http://terminal.test/api/webcams/bild/meran-20261223T1${String(minute).padStart(3, '0')}Z-klein.jpg`;
  vi.stubGlobal('fetch', vi.fn(async () => new Response('Bild')));
  for (let i = 0; i < 123; i += 1) await ask(address(i));
  expect(stored.size).toBe(120);
  expect([stored.has(address(2)), stored.has(address(3))]).toEqual([false, true]);
});
