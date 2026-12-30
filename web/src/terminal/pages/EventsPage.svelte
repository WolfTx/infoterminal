<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import type { Occurrence } from '../../lib/events';
  import { agenda, findOccurrence, isBusy, isLater, LATER, occurrenceId, splitBegun, wasBusy } from '../../lib/events/agenda';
  import DaySheet from '../../lib/events/DaySheet.svelte';
  import EventBody from '../../lib/events/EventBody.svelte';
  import EventLine from '../../lib/events/EventLine.svelte';
  import HouseMark from '../../lib/events/HouseMark.svelte';
  import { topmost } from '../../lib/events/topmost';
  import { dayParts, isShouting, nothingOn, nothingToday, place, SHARED, sheetTime, titleLang, when } from '../../lib/events/words';
  import { capital, isoDay } from '../../lib/format';
  import { runningSeasons } from '../../lib/guestpass/seasons';
  import { WORDS as PASS } from '../../lib/guestpass/words';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { host } from '../../lib/host';
  import { eventRadius } from '../../lib/radius.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import type { Veranstaltung } from '../../lib/types';
  import { navigation } from '../navigation.svelte';
  import { shell } from '../shell.svelte';
  import Card from '../ui/Card.svelte';
  import Page from '../ui/Page.svelte';
  import RadiusChoice from '../ui/RadiusChoice.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Stand from '../../lib/Stand.svelte';
  import Strip from '../ui/Strip.svelte';

  /** `id` ist ein Tag (2026-12-25), „spaeter“ oder ein einzelner Termin (siehe occurrenceId). */
  let { id }: { id: string | null } = $props();

  const T = {
    de: {
      tage: 'Die nächsten Tage', termine: 'Weitere Termine zur Auswahl', anzahl: (n: number) => (n === 1 ? '1 Termin' : `${n} Termine`),
      weitere: (n: number) => (n === 1 ? '1 weiterer' : `${n} weitere`), einzeln: 'Einzelheiten', angebote: 'Angebote', nichts: 'nichts eingetragen', nichtsMehr: 'nichts mehr eingetragen',
    },
    it: {
      tage: 'I prossimi giorni', termine: 'Altri eventi da scegliere', anzahl: (n: number) => (n === 1 ? '1 evento' : `${n} eventi`),
      weitere: (n: number) => (n === 1 ? 'un altro' : `altri ${n}`), einzeln: 'Dettagli', angebote: 'Proposte', nichts: 'niente in calendario', nichtsMehr: 'nient’altro in calendario',
    },
    en: {
      tage: 'The next few days', termine: 'Other events to choose from', anzahl: (n: number) => (n === 1 ? '1 event' : `${n} events`),
      weitere: (n: number) => `${n} more`, einzeln: 'Details', angebote: 'Offers', nichts: 'nothing listed', nichtsMehr: 'nothing more listed',
    },
  };
  const lang = $derived(language.current);
  const t = $derived({ ...SHARED[lang], ...T[lang] });

  const events = useLive<Veranstaltung[]>(() => `/api/veranstaltungen?sprache=${language.current}`, 120);
  const today = $derived(isoDay(clock.now));
  /** Ohne Stand fehlen die Termine der Region, zu sehen sind nur die des Hauses. */
  const complete = $derived(events.live?.stand != null);
  /** im gewählten Umkreis; ein geöffneter Termin bleibt offen, auch wenn er weiter weg ist */
  const listed = $derived(eventRadius.within(events.data ?? []));
  const plan = $derived(agenda(listed, clock.now, complete));
  const open = $derived(id ? findOccurrence(events.data ?? [], id, clock.now) : null);
  const day = $derived(plan.calendar.find((d) => d.day === id) ?? plan.calendar.find(isBusy));
  const later = $derived(plan.later.length > 0 && (isLater(id, clock.now) || !day));

  const over = $derived(wasBusy(listed, clock.now));
  const empty = $derived(eventRadius.narrowed ? t.leerNah(eventRadius.value) : t.leer);
  /** Satz über der Liste: warum sie nicht mit heute beginnt oder nicht vollständig ist */
  const note = $derived.by(() => {
    if (!complete) return t.nurHaus;
    if (!plan.calendar.some(isBusy)) return eventRadius.narrowed ? empty : `${empty} ${t.rezeption}`;
    return id === null && day?.day !== today ? nothingToday(over, lang) : '';
  });

  /** Auswahl neben einem geöffneten Termin: was am selben Tag los ist. Liegt er weiter weg, die Vorschau. */
  const sameDay = $derived(plan.calendar.find((d) => d.day === open?.day));
  const neighbours = $derived(sameDay ? [...sameDay.program, ...sameDay.ongoing] : plan.later);
  const show = (item: Occurrence, on: string) => navigation.go('veranstaltungen', occurrenceId(item, on));

  /** Geführtes mit dem Guest Pass steht nicht im Kalender der Region, oder nur ohne Anmeldung und Ausrüstung. */
  const offers = $derived(open?.item.event.herkunft !== 'haus' && runningSeasons(content.current!.guestpass.saisonen, clock.now).length > 0);
  /** Auf kleinen Geräten ist neben Umkreis und Blättern kein Platz mehr, und die Liste selbst ist in Reichweite. */
  const details = $derived(!open && (later || (day !== undefined && isBusy(day))) && !shell.narrow);

  /** die gezeigte Liste, solange kein Termin geöffnet ist */
  let program = $state<HTMLElement>();
  /** „Einzelheiten“ in der Leiste öffnet, was gerade oben steht, auch nach dem Blättern. */
  function openTopmost() {
    const rows = [...program!.querySelectorAll<HTMLElement>('li button')];
    const top = (element: HTMLElement) => element.getBoundingClientRect().top;
    rows[topmost(rows.map(top), top(program!))]?.click();
  }

  /** Eine Karte mehr, als ohne Angebote auf den Boden passt: Dann sind alle etwas schmaler. */
  const CARD = $derived(offers ? '9.55rem' : '10.6rem');
</script>

{#snippet list(items: Occurrence[], on: string | null)}
  <ul>
    {#each items as item}
      <li>
        <button type="button" onclick={() => show(item, on ?? item.date.datum)}>
          <EventLine {item} day={on} />
          <span class="pfeil"><Icon name="chevron-right" /></span>
        </button>
      </li>
    {/each}
  </ul>
{/snippet}

{#snippet strip()}
  <!-- Ist der Termin an seinem Tag der einzige, führen die Tage weiter. -->
  {#if open && neighbours.length > 1}
    <Strip label={t.termine} current={occurrenceId(open.item, open.day)}>
      {#each neighbours as item}
        {const time = $derived(when(item, sameDay?.day ?? null, lang, clock.now))}
        {const key = $derived(occurrenceId(item, sameDay?.day))}
        <Card
          tag={capital([time.before, time.main].filter(Boolean).join(' '))}
          title={item.event.titel}
          lang={titleLang(item.event)}
          current={key === occurrenceId(open.item, open.day)}
          onclick={() => navigation.replace('veranstaltungen', key)}
        />
      {/each}
    </Strip>
  {:else}
    {const chosen = $derived(open ? (sameDay?.day ?? LATER) : later ? LATER : day?.day)}
    <Strip label={t.tage} current={chosen ?? null}>
      {#each plan.calendar as d (d.day)}
        {const { name, short } = $derived(dayParts(d.day, today, lang))}
        <Card
          tag={name}
          title={short}
          line={isBusy(d) ? t.anzahl(d.program.length || d.ongoing.length) : d.day === today && over ? t.nichtsMehr : t.nichts}
          width={CARD}
          current={d.day === chosen}
          disabled={!isBusy(d)}
          onclick={() => navigation.replace('veranstaltungen', d.day)}
        />
      {/each}
      {#if plan.later.length > 0}
        <Card title={t.spaeter} line={t.weitere(plan.later.length)} width={CARD} current={chosen === LATER} onclick={() => navigation.replace('veranstaltungen', LATER)} />
      {/if}
      {#if offers}<Card tag={'Guest\u00a0Pass'} title={t.angebote} width={CARD} onclick={() => navigation.go('guestpass', 'extras')} />{/if}
    </Strip>
  {/if}
{/snippet}

{#snippet tools()}
  {#if details}<button type="button" class="knopf" onclick={openTopmost}><Icon name="info" />{t.einzeln}</button>{/if}
  {#if !open}
    <RadiusChoice radius={eventRadius} onchoose={() => navigation.restart()} />
  {:else if offers}
    <button type="button" class="knopf" onclick={() => navigation.go('guestpass', 'extras')}>
      <Icon name={TOPIC_INFO.guestpass.icon} /><span class="angebote">{PASS[lang].angebote}</span>
    </button>
  {/if}
{/snippet}

{#snippet side()}
  <!-- Ganze Adressen sind zu lang zum Abschreiben; aufs Handy kommen sie über den QR-Code. -->
  {const organiser = $derived(open?.item.event.veranstalter)}
  {const web = $derived(open?.item.event.web)}
  {#if organiser}
    <div class="kontakt">
      <p class="leise">{t.veranstalter}</p>
      <Contact contact={{ ...organiser, web: organiser.web && host(organiser.web) }} />
    </div>
  {/if}
  {#if web}
    <div class="kontakt">
      <p class="leise">{t.mehr}</p>
      <Contact contact={{ web: host(web) }} />
    </div>
  {/if}
{/snippet}

<Page strip={events.loading || day || later ? strip : undefined} tools={!open || offers ? tools : undefined} crowded={details} {side}>
  {#if open}
    {const { item, day: on } = $derived(open)}
    <article>
      <DaySheet day={on} time={sheetTime(item, on, lang)} />
      <ScrollArea>
        <h2 class={{ laut: isShouting(item.event.titel) }} lang={titleLang(item.event)}>{item.event.titel}</h2>
        <p class="ort">
          {#if item.event.herkunft === 'haus'}<HouseMark />{/if}
          {place(item.event)}
        </p>
        <div class="text"><EventBody {item} /></div>
        <Stand source={events} always />
      </ScrollArea>
    </article>
  {:else if later}
    <article bind:this={program}>
      <h2>{t.spaeter}</h2>
      <ScrollArea>
        {#if note}<p class="leise">{note}</p>{/if}
        {@render list(plan.later, null)}
        <Stand source={events} always />
      </ScrollArea>
    </article>
  {:else if day}
    <article bind:this={program}>
      <DaySheet day={day.day} />
      <ScrollArea>
        {#if !isBusy(day)}
          <h2>{day.day === today ? nothingToday(over, lang) : nothingOn([day.day], lang)}</h2>
          <p class="frei">{t.rezeption}</p>
        {:else if note}
          <p class="leise">{note}</p>
        {/if}
        <!-- Am Nachmittag stünde sonst eine Seite lang oben, was am Vormittag begonnen hat. -->
        {const { ahead, begun } = $derived(splitBegun(day, clock.now))}
        {#if ahead.length > 0}{@render list(ahead, day.day)}{/if}
        {#if begun.length > 0}
          {#if ahead.length > 0}<h3>{t.begonnen}</h3>{/if}
          {@render list(begun, day.day)}
        {/if}
        {#if day.ongoing.length > 0}
          <h3>{t.laufend}</h3>
          {@render list(day.ongoing, day.day)}
        {/if}
        <Stand source={events} always />
      </ScrollArea>
    </article>
  {:else if !events.loading}
    <div class="leer">
      <h2>{complete ? empty : t.weg}</h2>
      {#if !eventRadius.narrowed}<p>{t.rezeption}</p>{/if}
    </div>
  {/if}
</Page>

<style>
  article {
    display: grid;
    grid-template-columns: 14rem minmax(0, 1fr);
    gap: 2.5rem;
    height: 100%;
  }
  h2 {
    font-size: 2.5rem;
    overflow-wrap: anywhere;
  }
  h2.laut {
    font-size: 2.125rem;
  }
  h3 {
    margin-top: 1.5rem;
    font-size: 1.5rem;
  }
  ul {
    --spalte: 10.5rem;
    --luecke: 1.5rem;
    --neben: 1.25rem;
    --datum: 1.5rem;
    --uhr: 2.625rem;
    --uhr-gewicht: 450;
    --titel: 1.75rem;
    margin-bottom: 1rem;
  }
  li + li {
    border-top: 1px solid var(--linie);
  }
  li button {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 2rem;
    align-items: center;
    gap: 1.5rem;
    width: 100%;
    padding: 1rem 0;
  }
  .pfeil {
    width: 2rem;
    height: 2rem;
    color: var(--text-leise);
  }
  .leise {
    color: var(--text-leise);
  }
  .kontakt + .kontakt {
    margin-top: 1.25rem;
  }
  .ort {
    display: flex;
    flex-wrap: wrap;
    gap: 0 1rem;
    margin-top: 0.25rem;
    font-size: 1.625rem;
    font-weight: 500;
  }
  .text {
    max-width: 52rem;
    margin-bottom: 1.5rem;
  }
  .frei {
    margin: 0.75rem 0 1.5rem;
  }
  .leer {
    display: grid;
    align-content: center;
    gap: 1rem;
    height: 100%;
  }
  @container seite (width < 92rem) {
    article {
      grid-template-columns: 8.5rem minmax(0, 1fr);
      gap: 1.5rem;
    }
  }
  /* Auf 10 Zoll zweizeilig, sonst drückte die Schaltfläche neben dem Blättern „Zurück“ und „Start“ zusammen. */
  @container seite (width < 80rem) and (orientation: landscape) {
    .angebote {
      line-height: 1.15;
      text-align: left;
      white-space: pre;
    }
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    h2,
    h2.laut {
      font-size: 1.875rem;
    }
    ul {
      --spalte: 7.25rem;
      --luecke: 1rem;
      --neben: 1.0625rem;
      --datum: 1.125rem;
      --uhr: 2rem;
      --titel: 1.375rem;
    }
    li button {
      gap: 0.75rem;
      padding: 0.75rem 0;
    }
    .ort {
      font-size: 1.375rem;
    }
  }
</style>
