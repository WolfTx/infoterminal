<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { agenda, nextUp, occurrenceId } from '../../lib/events/agenda';
  import { titleLang, when } from '../../lib/events/words';
  import { addDays, capital, dayToDate, isoDay, longDate } from '../../lib/format';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { safe } from '../../lib/safe';
  import type { Hinweis, Veranstaltung } from '../../lib/types';
  import Stand from '../../lib/Stand.svelte';
  import { validNotice } from '../../lib/validity';
  import { drop, shrink } from '../fit';
  import Tap from './Tap.svelte';

  const T = {
    de: { heute: 'Heute im Tal und in der Umgebung', morgen: 'Morgen im Tal und in der Umgebung', hinweis: 'Hinweis des Hauses', deutsch: '', haus: 'bei uns im Haus', nurHaus: 'nur Termine des Hauses', nichts: 'In den nächsten Tagen ist nichts eingetragen.', weg: 'Die Veranstaltungen lassen sich gerade nicht abrufen.', mehr: (n: number) => (n === 1 ? 'und ein weiterer Termin' : `und ${n} weitere Termine`) },
    it: { heute: 'Oggi in valle e nei dintorni', morgen: 'Domani in valle e nei dintorni', hinweis: 'Avviso dell’hotel', deutsch: 'solo in tedesco', haus: 'qui in hotel', nurHaus: 'solo gli eventi dell’hotel', nichts: 'Per i prossimi giorni non c’è nulla in calendario.', weg: 'Al momento il calendario degli eventi non è disponibile.', mehr: (n: number) => (n === 1 ? 'e un altro evento' : `e altri ${n} eventi`) },
    en: { heute: 'Today in the valley and nearby', morgen: 'Tomorrow in the valley and nearby', hinweis: 'A note from the hotel', deutsch: 'in German only', haus: 'here at the hotel', nurHaus: 'hotel events only', nichts: 'Nothing is listed for the next few days.', weg: 'The events calendar is not available right now.', mehr: (n: number) => (n === 1 ? 'and one more event' : `and ${n} more events`) },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const events = useLive<Veranstaltung[]>(() => `/api/veranstaltungen?sprache=${language.current}`, 120);
  const notice = useLive<Hinweis | null>(() => `/api/hinweis?sprache=${language.current}`, 60);

  /** Ohne Stand fehlen die Termine der Region, zu sehen sind nur die des Hauses. */
  const complete = $derived(events.live?.stand != null);
  /** Tage mit Programm, der nächste zuerst; null, solange es keine Angaben gibt. Passt eine Antwort nicht, soll der Hinweis des Hauses trotzdem stehen bleiben. */
  const days = $derived(safe(null, () => events.data && agenda(events.data, clock.now).days));
  const next = $derived(days?.[0]);
  const items = $derived(next ? nextUp(next, clock.now) : []);
  const heading = $derived.by(() => {
    const today = isoDay(clock.now);
    if (!next || next.day === today) return t.heute;
    return next.day === addDays(today, 1) ? t.morgen : capital(longDate(dayToDate(next.day), lang));
  });
  const note = $derived(validNotice(notice.data, clock.now));
  /** Zwei Zeilen haben Platz: neben einem Hinweis eine Spalte, sonst zwei */
  const shown = $derived(items.slice(0, note ? 2 : 4));
  /** Gezählt wird wie auf der Kachel und auf der Karte des Tages: Was über Wochen läuft, zählt nur, wenn es sonst nichts gibt. */
  const more = $derived(next ? Math.max(0, (next.program.length || next.ongoing.length) - shown.length) : 0);
</script>

<div class={['zeile', { 'mit-hinweis': note }]}>
  <section aria-label={heading}>
    <div class="kopf">
      <!-- Neben einem Hinweis ist nur für eines der beiden Platz. Wie viele Termine es sind, steht auch auf der Kachel. -->
      <h2>{heading}{#if next && !complete}<small>{t.nurHaus}</small>{:else if more > 0 && !(note && events.stale)}<small>{t.mehr(more)}</small>{/if}</h2>
      <Stand source={events} />
    </div>
    <Tap topic="veranstaltungen" />
    {#if next}
      <ul>
        {#each shown as item}
          {const { event } = $derived(item)}
          {const start = $derived(when(item, next.day, lang, clock.now))}
          {const [where, area] = $derived(event.herkunft === 'haus' ? [t.haus] : event.ort ? [event.ort, event.gemeinde] : [event.gemeinde])}
          <li>
            <span class={['wann', { uhr: start.clock }]}>{[start.before, start.main].filter(Boolean).join(' ')}</span>
            <!-- Hat der Ort neben einem langen Titel keinen Platz, fällt zuerst die Gemeinde weg, dann auch er. Sonst stünde „…“ hinter dem vollständigen Titel. -->
            <span class="was" {@attach drop(['small span', 'small'], [event.titel, where, area].join())}><b lang={titleLang(event)}>{event.titel}</b> <small>{where}{#if area}<span>, {area}</span>{/if}</small></span>
            <Tap topic="veranstaltungen" id={occurrenceId(item, next.day)} />
          </li>
        {/each}
      </ul>
    {:else if !events.loading}
      <p class="leer">{days && complete ? t.nichts : t.weg}</p>
    {/if}
  </section>
  {#if note}
    <!-- Die Verwaltung nimmt höchstens 220 Zeichen an und zeigt in der Vorschau, ob der Text hier ganz zu lesen ist. -->
    <section class="hinweis" aria-label={t.hinweis} {@attach shrink(note.text)}>
      <h2>{t.hinweis}{#if t.deutsch && note.textSprache === 'de'}<small>{t.deutsch}</small>{/if}</h2>
      <p lang={note.textSprache}>{note.text}</p>
    </section>
  {/if}
</div>

<style>
  .zeile {
    display: grid;
    height: 100%;
  }
  .mit-hinweis {
    grid-template-columns: 1fr 1fr;
    column-gap: 2.5rem;
  }
  section {
    min-width: 0;
  }
  .kopf {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    justify-content: space-between;
    column-gap: 1rem;
    line-height: 1.2;
  }
  h2 small {
    margin-left: 1rem;
    font-family: var(--schrift-info);
    font-weight: 400;
  }
  ul {
    display: grid;
    grid-template-columns: repeat(2, max-content minmax(0, 1fr));
    column-gap: 1rem;
    margin-top: 0.4rem;
  }
  .mit-hinweis ul {
    grid-template-columns: max-content minmax(0, 1fr);
  }
  li {
    position: relative;
    grid-column: span 2;
    display: grid;
    grid-template-columns: subgrid;
    align-items: baseline;
    padding: 0.25rem 0;
    font-size: 1.375rem;
    line-height: 1.2;
  }
  ul > li:nth-child(even) {
    margin-left: 1.5rem;
  }
  .mit-hinweis li:nth-child(even) {
    margin-left: 0;
  }
  .wann {
    min-width: 3.9rem;
    font-size: var(--text-klein);
    font-weight: 600;
  }
  .uhr {
    font-size: inherit;
    font-weight: 650;
    font-variant-numeric: tabular-nums;
  }
  .was:global(.klein) {
    font-size: 1.1875rem;
  }
  /* Der Ort steht unter dem Titel; braucht dieser schon zwei Zeilen, dahinter. */
  .was {
    min-width: 0;
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
  }
  .was small:not([hidden]) {
    display: inline-block;
    min-width: 60%;
  }
  /* Ist schon die Gemeinde weggefallen, darf der Ort auch gleich hinter dem Titel stehen. */
  .was small:has(:global([hidden])) {
    min-width: 0;
  }
  /* Eine einzige Reihe hat Platz für eine Zeile mehr. */
  ul:not(:has(> li:nth-child(3))) .was {
    -webkit-line-clamp: 3;
    line-clamp: 3;
  }
  .mit-hinweis ul:has(> li:nth-child(2)) .was {
    -webkit-line-clamp: 2;
    line-clamp: 2;
  }
  .was b {
    font-weight: 550;
  }
  small {
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
  .hinweis {
    align-self: start;
    max-height: 100%;
    padding: 0.7rem 1.1rem 0.8rem 1.4rem;
    border-radius: var(--radius);
    background: linear-gradient(var(--farbe-akzent)) 0 0 / 0.35rem 100% no-repeat border-box var(--farbe-weiss);
    overflow: hidden;
  }
  .hinweis p {
    margin-top: 0.15rem;
    font-size: 1.375rem;
    line-height: 1.32;
    display: -webkit-box;
    -webkit-line-clamp: 4;
    line-clamp: 4;
    -webkit-box-orient: vertical;
    overflow: hidden;
  }
  .hinweis:global(.klein) p {
    font-size: 1.125rem;
    line-height: 1.28;
    -webkit-line-clamp: 5;
    line-clamp: 5;
  }
  /* Lieber ragt der leere Rand in die Bergkette, als dass die letzte Zeile an der Kante klebt. */
  .hinweis:global(.knapp) {
    max-height: none;
  }
  .leer {
    margin-top: 0.75rem;
    color: var(--text-leise);
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .zeile {
      display: block;
    }
    section:not(.hinweis) {
      display: none;
    }
    /* Überschrift und Text in einem Zug, zusammen höchstens drei Zeilen */
    .hinweis {
      display: -webkit-box;
      -webkit-box-orient: vertical;
      -webkit-line-clamp: 3;
      line-clamp: 3;
      padding: 0.35rem 0.9rem 0 1.1rem;
      /* Unten Rand statt Innenabstand: Darin stünde sonst der Anfang der vierten Zeile. */
      border-bottom: 0.4rem solid transparent;
      font-size: 1.0625rem;
      line-height: 1.32;
    }
    .hinweis:global(.klein) {
      font-size: 1rem;
      line-height: 1.25;
      -webkit-line-clamp: 4;
      line-clamp: 4;
    }
    .hinweis h2,
    .hinweis p,
    .hinweis:global(.klein) p {
      display: inline;
      font: inherit;
    }
    .hinweis h2 {
      margin-right: 0.4em;
      font-weight: 650;
    }
    .hinweis small {
      font-size: 1rem;
    }
  }
</style>
