import { flushSync } from 'svelte';
import { afterEach, beforeEach, describe, expect, it, vi } from 'vitest';
import { discardRecalled, loadOtherLanguages, useLive } from '../../src/lib/live.svelte';
import { recall, remember } from '../../src/lib/stored';
import { idle, type Mode } from '../../src/terminal/idle.svelte';
import { keepOtherLanguages } from '../../src/terminal/other-languages';
import { FakeServer } from './fake-server';

const SECOND = 1000;
const MINUTE = 60 * SECOND;
const HOUR = 60 * MINUTE;

let server: FakeServer;
/** Die Quellen gelten für die ganze Seite, darum hat jeder Test seine eigene Haltestelle. */
let stop = 0;
const address = (lang = 'de', halt = `h${stop}`) => `/api/abfahrten?halt=${halt}&sprache=${lang}`;

const state = (daten: unknown, veraltet = false) => ({ stand: new Date().toISOString(), veraltet, quellen: [], daten });

beforeEach(() => {
  stop += 1;
  server = new FakeServer();
});

async function pass(ms: number): Promise<void> {
  await server.pass(ms);
  flushSync();
}
async function answer(daten: unknown, veraltet = false): Promise<void> {
  await server.answer(state(daten, veraltet));
  flushSync();
}
async function fail(): Promise<void> {
  await server.fail();
  flushSync();
}

const shown: (() => void)[] = [];
afterEach(() => {
  for (const close of shown.splice(0)) close();
  vi.useRealTimers();
});

/** Zeigt einen Baustein mit einer Quelle, bis close() ihn wegnimmt. */
function show(url: () => string = address, seconds = 60) {
  let source!: ReturnType<typeof useLive<unknown>>;
  const close = $effect.root(() => {
    source = useLive<unknown>(() => url(), seconds);
  });
  shown.push(close);
  flushSync();
  return {
    close,
    get data() {
      return source.data;
    },
    /** lädt: noch nichts sagen. da: Daten von jetzt. weg: „lässt sich nicht abrufen“, „Verbindung unterbrochen“ */
    get says() {
      return source.loading ? 'lädt' : source.stale ? 'weg' : 'da';
    },
  };
}

describe('Abruf', () => {
  it('sagt nichts, solange geladen wird, und einen Ausfall erst, wenn es einer ist', async () => {
    const page = show();
    expect(page.says).toBe('lädt');
    await fail();
    expect(page.says).toBe('weg');
    await pass(30 * SECOND);
    expect(page.says, 'während des nächsten Versuchs').toBe('weg');
    await answer('Bus');
    expect([page.says, page.data]).toEqual(['da', 'Bus']);
  });

  it('kommt im gewünschten Takt, nach einem Ausfall jede halbe Minute', async () => {
    show(address, 600);
    await answer(1);
    await pass(599 * SECOND);
    expect(server.asked).toHaveLength(1);
    await pass(SECOND);
    expect(server.asked).toHaveLength(2);
    await fail();
    await pass(30 * SECOND);
    expect(server.asked).toHaveLength(3);
    await answer(2);
    await pass(599 * SECOND);
    expect(server.asked).toHaveLength(3);
  });

  it('fragt jede Minute, solange der Server nur einen alten Stand hat', async () => {
    const page = show(address, 600);
    await answer('Bus', true);
    expect([page.says, page.data]).toEqual(['weg', 'Bus']);
    await pass(MINUTE);
    await answer('Bus');
    expect(page.says).toBe('da');
    expect(server.asked).toHaveLength(2);
  });

  it('gibt nach 20 Sekunden auf, sonst hielte ein hängender Server alle Verbindungen besetzt', async () => {
    const page = show();
    await pass(19 * SECOND);
    expect([page.says, server.waiting.length]).toEqual(['lädt', 1]);
    await pass(SECOND);
    expect([page.says, server.waiting.length]).toEqual(['weg', 0]);
  });

  it('teilen sich mehrere Bausteine; es gilt der kürzeste Wunsch von denen, die noch da sind', async () => {
    const often = show(address, 60);
    const seldom = show(address, 600);
    await answer('Bus');
    expect([often.data, seldom.data, server.asked.length]).toEqual(['Bus', 'Bus', 1]);
    await pass(MINUTE);
    expect(server.asked).toHaveLength(2);
    await answer('Bus');
    often.close();
    await pass(9 * MINUTE);
    expect(server.asked).toHaveLength(2);
    await pass(MINUTE);
    expect(server.asked).toHaveLength(3);
  });

  it('ruht, solange niemand zuschaut', async () => {
    show().close();
    await answer('Bus');
    await pass(HOUR);
    expect(server.asked).toHaveLength(1);
  });
});

describe('Verlassen und Zurückkehren', () => {
  it('ist kein Ausfall: Die Antwort kommt trotzdem an und steht beim nächsten Mal da', async () => {
    show().close();
    await pass(SECOND);
    await answer('Bus');
    const page = show();
    expect([page.says, page.data, server.asked.length]).toEqual(['da', 'Bus', 1]);
  });

  it('bleibt bei einem Abruf, wie schnell man auch hin und her tippt', async () => {
    for (let i = 0; i < 5; i += 1) {
      const page = show();
      expect(page.says).toBe('lädt');
      page.close();
    }
    const page = show();
    await answer('Bus');
    expect([page.says, page.data, server.asked.length]).toEqual(['da', 'Bus', 1]);
  });

  it('holt erst wieder, wenn es fällig ist', async () => {
    show(address, 600).close();
    await answer('Bus');
    await pass(9 * MINUTE);
    show(address, 600).close();
    expect(server.asked).toHaveLength(1);
    await pass(MINUTE);
    show(address, 600);
    expect(server.asked).toHaveLength(2);
  });

  it('zeigt einen Stand von vorhin, zieht daraus aber keine Schlüsse mehr', async () => {
    show().close();
    await answer('Bus um 12:08');
    await pass(2 * HOUR);
    const page = show();
    expect([page.says, page.data]).toEqual(['lädt', 'Bus um 12:08']);
    await answer('Bus um 14:08');
    expect([page.says, page.data]).toEqual(['da', 'Bus um 14:08']);
  });

  it('vergisst einen Ausfall von vorhin, einen gerade eben nicht', async () => {
    const first = show();
    await fail();
    first.close();
    await pass(10 * SECOND);
    const second = show();
    expect(second.says).toBe('weg');
    expect(server.asked, 'versucht es aber sofort').toHaveLength(2);
    await fail();
    second.close();
    await pass(5 * MINUTE);
    expect(show().says).toBe('lädt');
  });
});

describe('Aufwachen', () => {
  /** Das Gerät schläft: Die Uhr geht weiter, Zeitgeber stehen. */
  const sleep = (ms: number) => vi.setSystemTime(Date.now() + ms);
  const wake = () => {
    document.dispatchEvent(new Event('visibilitychange'));
    flushSync();
  };

  it('holt sofort neu und lässt so lange stehen, was da war', async () => {
    const page = show(address, 600);
    await answer('Wetter von gestern');
    sleep(8 * HOUR);
    wake();
    expect([page.says, page.data, server.asked.length]).toEqual(['lädt', 'Wetter von gestern', 2]);
    await answer('Wetter von heute');
    expect([page.says, page.data]).toEqual(['da', 'Wetter von heute']);
  });

  it('merkt es spätestens nach einer Minute auch ohne Zeichen vom Browser', async () => {
    show(address, 600);
    await answer('Bus');
    sleep(8 * HOUR);
    await pass(MINUTE);
    expect(server.asked).toHaveLength(2);
  });

  it('hält einen Abruf, den der Schlaf zerrissen hat, nicht für einen Ausfall', async () => {
    const page = show();
    sleep(HOUR);
    await fail();
    expect([page.says, server.asked.length]).toEqual(['lädt', 2]);
    await answer('Bus');
    expect(page.says).toBe('da');
  });

  it('versucht es sofort wieder, wenn das Netz zurück ist', async () => {
    const page = show();
    await fail();
    dispatchEvent(new Event('online'));
    await answer('Bus');
    expect([page.says, page.data]).toEqual(['da', 'Bus']);
  });

  it('verträgt eine zurückgestellte Uhr', async () => {
    show(address, 600);
    await answer('Bus');
    sleep(-HOUR);
    await pass(MINUTE);
    expect(server.asked).toHaveLength(2);
  });
});

describe('Sprachwechsel', () => {
  it('lässt das Bisherige stehen, bis das Neue da ist', async () => {
    let lang = $state('de');
    const page = show(() => address(lang));
    await answer('nach Schlanders');
    lang = 'it';
    flushSync();
    expect([page.says, page.data]).toEqual(['da', 'nach Schlanders']);
    await answer('per Silandro');
    expect([page.says, page.data]).toEqual(['da', 'per Silandro']);
    lang = 'de';
    flushSync();
    expect(page.data, 'kennt die Seite schon').toBe('nach Schlanders');
  });

  it('zeigt nie die Abfahrten einer anderen Haltestelle', async () => {
    let halt = $state(`goldrain${stop}`);
    let lang = $state('de');
    const page = show(() => address(lang, halt));
    await answer('ab Goldrain');
    halt = `latsch${stop}`;
    flushSync();
    expect([page.says, page.data]).toEqual(['lädt', null]);
    lang = 'it';
    flushSync();
    expect([page.says, page.data]).toEqual(['lädt', null]);
    await answer('da Laces');
    expect(page.data).toBe('da Laces');
  });

  it('nimmt ohne Server den letzten Stand der neuen Sprache, und ohne einen sagt er es', async () => {
    remember(address('it'), state('per Silandro'));
    let lang = $state('de');
    const page = show(() => address(lang));
    await answer('nach Schlanders');
    lang = 'it';
    flushSync();
    await fail();
    expect([page.says, page.data]).toEqual(['weg', 'per Silandro']);
    lang = 'en';
    flushSync();
    await fail();
    expect([page.says, page.data]).toEqual(['weg', null]);
  });

  it('kehrt nach langer Pause nicht zur alten Sprache zurück', async () => {
    let lang = $state('de');
    const page = show(() => address(lang), 600);
    await answer('nach Schlanders');
    lang = 'it';
    flushSync();
    await answer('per Silandro');
    vi.setSystemTime(Date.now() + 8 * HOUR);
    document.dispatchEvent(new Event('visibilitychange'));
    flushSync();
    expect([page.says, page.data]).toEqual(['lädt', 'per Silandro']);
  });
});

describe('Vorrat für die anderen Sprachen', () => {
  const always = () => true;

  it('holt eines nach dem anderen und macht den Wechsel sofort', async () => {
    let lang = $state('de');
    const page = show(() => address(lang));
    await answer('nach Schlanders');
    void loadOtherLanguages(always);
    expect(server.waiting.map((request) => request.url)).toEqual([address('it')]);
    await answer('per Silandro');
    expect(server.waiting.map((request) => request.url)).toEqual([address('en')]);
    await answer('to Schlanders');
    lang = 'it';
    flushSync();
    expect([page.says, page.data]).toEqual(['da', 'per Silandro']);
  });

  it('holt nur, was älter als eine Viertelstunde ist', async () => {
    show();
    await answer(1);
    const round = async () => {
      const before = server.asked.filter((url) => url !== address('de')).length;
      void loadOtherLanguages(always);
      await answer(1);
      await answer(1);
      return server.asked.filter((url) => url !== address('de')).length - before;
    };
    expect(await round()).toBe(2);
    await pass(14 * MINUTE);
    expect(await round()).toBe(0);
    await pass(2 * MINUTE);
    expect(await round()).toBe(2);
  });

  it('hört beim ersten Fehlschlag auf und wenn jemand kommt', async () => {
    show();
    await answer('Bus');
    void loadOtherLanguages(always);
    await fail();
    expect(server.asked).toHaveLength(2);
    let quiet = true;
    void loadOtherLanguages(() => quiet);
    expect(server.asked, 'was gescheitert ist, ist wieder dran').toHaveLength(3);
    quiet = false;
    await answer('Bus');
    expect(server.asked).toHaveLength(3);
  });

  it.each<[string, Mode, boolean, boolean, boolean]>([
    ['nach dem Start, solange noch niemand etwas berührt hat', 'aktiv', false, false, true],
    ['nicht, solange jemand davorstehen kann', 'aktiv', true, false, false],
    ['im Ruhezustand', 'ruhe', true, false, true],
    ['nicht in der Nacht', 'nacht', true, false, false],
    ['nicht, wenn eine neue Fassung wartet', 'ruhe', true, true, false],
  ])('entsteht am Terminal %s', async (_when, mode, touched, updating, expected) => {
    Object.assign(idle, { mode, touched });
    show();
    await answer('Bus');
    shown.push(keepOtherLanguages(() => updating));
    await pass(9 * SECOND);
    expect(server.asked).toEqual([address('de')]);
    await pass(SECOND);
    expect(server.asked.includes(address('it'))).toBe(expected);
    Object.assign(idle, { mode: 'aktiv', touched: false });
  });
});

describe('Nach einem Neustart', () => {
  it('steht ohne Netz der letzte Stand da', async () => {
    remember(address(), state('Bus um 12:08'));
    await pass(HOUR);
    const page = show();
    expect([page.says, page.data]).toEqual(['lädt', 'Bus um 12:08']);
    await fail();
    expect([page.says, page.data]).toEqual(['weg', 'Bus um 12:08']);
  });

  it('gilt ein frischer Stand sofort, geholt wird trotzdem', async () => {
    remember(address(), state('Bus'));
    await pass(20 * SECOND);
    const page = show();
    expect([page.says, page.data, server.asked.length]).toEqual(['da', 'Bus', 1]);
  });

  it('kommt ein zurückgenommener Hinweis nicht wieder', async () => {
    remember(address(), state('Heute Grillabend'));
    show();
    await answer(null);
    expect(recall<{ daten: unknown }>(address())?.value.daten).toBeNull();
  });

  it('verdrängt eine leere Antwort bei einem Ausfall den letzten Stand nicht', async () => {
    remember(address(), state('Bus'));
    show();
    await answer(null, true);
    expect(recall<{ daten: unknown }>(address())?.value.daten).toBe('Bus');
  });

  it('kommt eine Seite, die am gemerkten Stand scheitert, beim nächsten Versuch ohne ihn aus', async () => {
    remember(address(), state('unlesbar'));
    show().close();
    discardRecalled();
    expect(recall(address())).toBeUndefined();
    const page = show();
    expect([page.says, page.data]).toEqual(['lädt', null]);
    await answer('Bus');
    discardRecalled();
    expect(page.data, 'was der Server bestätigt hat, bleibt').toBe('Bus');
  });
});
