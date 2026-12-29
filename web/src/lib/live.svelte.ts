import { untrack } from 'svelte';
import { fetchJson } from './fetch-json';
import { forget, recall, remember } from './stored';
import { LANGS, type Lang, type Live } from './types';

const MINUTE = 60_000;
/** So lange sagt ein gelungener Abruf etwas über jetzt. Ein älterer Stand muss erst bestätigt werden. */
const CURRENT = 30 * MINUTE;
/** Pause, wenn der eigene Server nicht antwortet */
const RETRY = 30_000;
/** So alt darf werden, was in den anderen Sprachen bereitliegt. */
const SPARE = 15 * MINUTE;

/**
 * Live-Daten vom eigenen Server.
 *
 * Mehrere Bausteine dürfen dieselbe Adresse benutzen; sie teilen sich einen Abruf. Schaut niemand
 * mehr zu, kommt ein laufender Abruf trotzdem an: Eine Seite zu verlassen ist kein Ausfall, und wer
 * gleich zurückkehrt, findet den neuen Stand vor.
 */
class Source<T> {
  readonly url: string;
  /** letzter Stand; am Anfang der gemerkte, damit nach einem Neustart ohne Netz sofort etwas dasteht */
  value = $state.raw<Live<T> | null>(null);
  /** loading: Was jetzt gilt, ist noch offen. failed: Der eigene Server antwortet nicht. */
  status = $state<'loading' | 'ready' | 'failed'>('loading');

  /** Abstände, in denen die Bausteine, die zuschauen, neue Daten wollen */
  readonly #intervals: number[] = [];
  /** Zeitpunkt des letzten Abrufs und wie lange sein Ergebnis etwas über jetzt sagt */
  #last = -Infinity;
  #holds = 0;
  /** value liegt vom letzten Mal im Speicher des Geräts, noch kein Abruf hat ihn bestätigt. */
  #recalled = false;
  #running: Promise<void> | undefined;
  #timer: ReturnType<typeof setTimeout> | undefined;

  constructor(url: string) {
    this.url = url;
    const kept = recall<Live<T>>(url);
    if (!kept?.value) return;
    this.#take(kept.value, kept.at);
    this.#recalled = true;
  }

  get watched(): boolean {
    return this.#intervals.length > 0;
  }

  /** Quelle oder eigener Server ausgefallen; value ist der Stand davor. */
  get stale(): boolean {
    return this.status === 'failed' || (this.status === 'ready' && this.value?.veraltet === true);
  }

  /** Reicht das Vorhandene, falls jemand in dieser Sprache weiterliest? */
  get spare(): boolean {
    return this.watched || (this.status !== 'failed' && this.#age < SPARE);
  }

  /** Wurde die Uhr seither zurückgestellt, ist das Alter unbekannt; dann gilt der Abruf als zu alt. */
  get #age(): number {
    const age = Date.now() - this.#last;
    return age < 0 ? Infinity : age;
  }

  /** Ein Baustein schaut zu, bis er die zurückgegebene Funktion aufruft. */
  watch(interval: number): () => void {
    this.#intervals.push(interval);
    if (this.#intervals.length === 1) this.resume();
    else this.#plan();
    return () => {
      this.#intervals.splice(this.#intervals.indexOf(interval), 1);
      this.#plan();
    };
  }

  /** Nach einer Pause, in der niemand zuschaute oder das Gerät schlief. Auch ein Ausfall von vorhin sagt dann nichts mehr. */
  resume(): void {
    if (this.#age > this.#holds) this.status = 'loading';
    if (this.#recalled || this.status === 'failed') void this.refresh();
    else this.#plan();
  }

  /** Läuft schon ein Abruf, gilt der. */
  refresh(): Promise<void> {
    this.#running ??= this.#fetch().then(() => {
      this.#running = undefined;
      this.#plan();
    });
    return this.#running;
  }

  /** Verwirft einen gemerkten Stand, den noch kein Abruf bestätigt hat. */
  discard(): void {
    if (!this.#recalled) return;
    this.#recalled = false;
    this.#last = -Infinity;
    this.value = null;
    if (this.status === 'ready') this.status = 'loading';
    forget(this.url);
  }

  async #fetch(): Promise<void> {
    const began = Date.now();
    try {
      const value = await fetchJson<Live<T>>(this.url, { cache: 'no-store' });
      this.#take(value, Date.now());
      this.#recalled = false;
      if (value.daten !== null || !value.veraltet) remember(this.url, value);
    } catch {
      // So lange dauert kein Abruf: Das Gerät hat dabei geschlafen, und das ist kein Ausfall.
      if (Date.now() - began > MINUTE) return this.#fetch();
      this.status = 'failed';
      this.#last = Date.now();
      this.#holds = RETRY;
    }
  }

  #take(value: Live<T>, at: number): void {
    this.#holds = value.veraltet ? MINUTE : CURRENT;
    this.#last = at;
    this.value = value;
    this.status = 'ready';
  }

  /** Stellt den nächsten Abruf, solange jemand zuschaut. */
  #plan(): void {
    clearTimeout(this.#timer);
    if (!this.watched) return;
    const left = Math.min(this.#holds, ...this.#intervals) - this.#age;
    // Spätestens nach einer Minute nachsehen: Schläft das Gerät, bleiben Zeitgeber stehen.
    if (left > 0) this.#timer = setTimeout(() => this.#plan(), Math.min(left, MINUTE));
    else void this.refresh();
  }
}

const sources = new Map<string, Source<unknown>>();

function sourceOf<T>(url: string): Source<T> {
  let source = sources.get(url);
  if (!source) sources.set(url, (source = new Source(url)));
  return source as Source<T>;
}

/** Dieselbe Anfrage in einer anderen Sprache */
const inLanguage = (url: string, lang: Lang) => url.replace(/\bsprache=\w+/, `sprache=${lang}`);

function wake(): void {
  for (const source of sources.values()) if (source.watched) source.resume();
}
addEventListener('online', wake);
document.addEventListener('visibilitychange', () => document.visibilityState === 'visible' && wake());

/**
 * Verbindet einen Baustein mit einer Live-Quelle, solange er angezeigt wird. Die Adresse ist eine
 * Funktion, damit ein Sprachwechsel die Quelle mitnimmt.
 */
export function useLive<T>(url: () => string, seconds: number) {
  let shown = $state.raw<Source<T>>();

  $effect(() => {
    const source = sourceOf<T>(url());
    return untrack(() => {
      const release = source.watch(seconds * 1000);
      // Wechselt nur die Sprache, bleibt das Bisherige stehen, bis das Neue da ist. Bei jeder anderen
      // Anfrage nicht: Abfahrten von Goldrain dürfen nicht unter „Latsch“ stehen.
      const keep = shown !== undefined && inLanguage(shown.url, 'de') === inLanguage(source.url, 'de');
      $effect(() => {
        if (!keep || source.status !== 'loading') shown = source;
      });
      return release;
    });
  });

  return {
    /** Daten oder null, solange es noch keine gibt */
    get data(): T | null {
      return shown?.value?.daten ?? null;
    },
    get live(): Live<T> | null {
      return shown?.value ?? null;
    },
    /** Quelle oder eigener Server ausgefallen; angezeigt wird der letzte Stand */
    get stale(): boolean {
      return shown?.stale ?? false;
    },
    /** Was jetzt gilt, ist noch offen. Daten eines älteren Stands können schon dastehen. */
    get loading(): boolean {
      return shown === undefined || shown.status === 'loading';
    },
  };
}

/**
 * Holt, was gerade zu sehen ist, auch in den anderen Sprachen: eines nach dem anderen und nur, was nicht
 * schon bereitliegt. So ist ein Sprachwechsel sofort da, und fällt das Netz aus, hat jede Sprache ihren
 * letzten Stand. Hört auf, sobald etwas scheitert oder goOn nein sagt.
 */
export async function loadOtherLanguages(goOn: () => boolean): Promise<void> {
  const urls = [...sources.values()].filter((source) => source.watched).map((source) => source.url);
  for (const lang of LANGS) {
    for (const url of urls) {
      const source = sourceOf(inLanguage(url, lang));
      if (source.spare) continue;
      if (!goOn()) return;
      await source.refresh();
      if (source.status === 'failed') return;
    }
  }
}

/**
 * Für den Fall, dass eine Seite scheitert: Schuld kann ein gemerkter Stand sein, mit dem sie nichts
 * anfangen kann. Ohne ihn gelingt der nächste Versuch.
 */
export function discardRecalled(): void {
  for (const source of sources.values()) source.discard();
}
