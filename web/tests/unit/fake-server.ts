import { vi } from 'vitest';

interface Call {
  url: string;
  init: RequestInit;
  answer: (value: unknown) => void;
  fail: () => void;
}

/** Vertritt den eigenen Server. Er antwortet erst, wenn der Test es sagt, und die Uhr stellt auch der Test. */
export class FakeServer {
  /** alle Abrufe und davon die, die noch warten */
  readonly calls: Call[] = [];
  waiting: Call[] = [];

  constructor() {
    vi.useFakeTimers({ now: new Date('2026-12-23T11:45:00+01:00') });
    vi.stubGlobal('fetch', (url: string, init: RequestInit) => this.#receive(url, init));
  }

  get asked(): string[] {
    return this.calls.map((call) => call.url);
  }

  /** Dieselbe Antwort auf alles, was wartet */
  async answer(value: unknown): Promise<void> {
    for (const call of this.waiting.splice(0)) call.answer(value);
    await this.pass();
  }

  async fail(): Promise<void> {
    for (const call of this.waiting.splice(0)) call.fail();
    await this.pass();
  }

  /** Lässt Zeit vergehen, ohne Angabe nur so viel, dass Antworten ankommen. */
  async pass(ms = 0): Promise<void> {
    await vi.advanceTimersByTimeAsync(ms);
  }

  #receive(url: string, init: RequestInit): Promise<unknown> {
    return new Promise((resolve, reject) => {
      const call: Call = {
        url,
        init,
        answer: (value) => resolve({ ok: true, json: async () => value }),
        fail: () => reject(new TypeError('Failed to fetch')),
      };
      this.calls.push(call);
      this.waiting.push(call);
      init.signal?.addEventListener('abort', () => {
        this.waiting = this.waiting.filter((other) => other !== call);
        reject(init.signal!.reason);
      });
    });
  }
}
