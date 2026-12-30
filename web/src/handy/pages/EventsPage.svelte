<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import type { Occurrence } from '../../lib/events';
  import { agenda, findOccurrence, isBusy, isDay, isLater, occurrenceId, ongoingIn, splitBegun, wasBusy, type Day } from '../../lib/events/agenda';
  import EventBody from '../../lib/events/EventBody.svelte';
  import EventLine from '../../lib/events/EventLine.svelte';
  import HouseMark from '../../lib/events/HouseMark.svelte';
  import { dayTitle, fullWhen, isShouting, nothingOn, nothingToday, place, SHARED, titleLang } from '../../lib/events/words';
  import { isoDay } from '../../lib/format';
  import { runningSeasons } from '../../lib/guestpass/seasons';
  import { WORDS as PASS } from '../../lib/guestpass/words';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { eventRadius } from '../../lib/radius.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import type { Veranstaltung } from '../../lib/types';
  import Stand from '../../lib/Stand.svelte';
  import { router } from '../router.svelte';
  import RadiusChoice from '../ui/RadiusChoice.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  /** `id` ist ein Tag (2026-12-25), „spaeter“ oder ein einzelner Termin (siehe occurrenceId). */
  let { id }: { id: string | null } = $props();

  const T = {
    de: { kalender: 'In den Kalender', vorbei: 'Dieser Termin steht nicht mehr im Programm.', tagVorbei: 'Dieser Tag ist vorbei, hier steht das Programm ab heute.', alle: (n: number) => `Alle ${n} Termine zeigen` },
    it: { kalender: 'Aggiunga al calendario', vorbei: 'Questo evento non è più in programma.', tagVorbei: 'Quel giorno è passato: ecco il programma a partire da oggi.', alle: (n: number) => `Mostri tutti i ${n} eventi` },
    en: { kalender: 'Add to calendar', vorbei: 'This event is no longer on the programme.', tagVorbei: 'That day has passed; here is the programme from today.', alle: (n: number) => `Show all ${n} events` },
  };
  const lang = $derived(language.current);
  const t = $derived({ ...SHARED[lang], ...T[lang] });

  const events = useLive<Veranstaltung[]>(() => `/api/veranstaltungen?sprache=${language.current}`, 900);
  const today = $derived(isoDay(clock.now));
  /** Ohne Stand fehlen die Termine der Region, zu sehen sind nur die des Hauses. */
  const complete = $derived(events.live?.stand != null);
  /** im gewählten Umkreis; ein geöffneter Termin bleibt offen, auch wenn er weiter weg ist */
  const listed = $derived(eventRadius.within(events.data ?? []));
  const plan = $derived(agenda(listed, clock.now, complete));
  const empty = $derived(eventRadius.narrowed ? t.leerNah(eventRadius.value) : t.leer);
  const open = $derived(id ? findOccurrence(events.data ?? [], id, clock.now) : null);
  const ahead = $derived(isLater(id, clock.now));
  const preview = $derived(ahead && plan.later.length > 0);
  /** Ab dem verlangten Tag; über „Zurück“ kommt man zum ganzen Programm. */
  const start = $derived(plan.calendar.findIndex((d) => d.day === id));
  const calendar = $derived(preview ? [] : plan.calendar.slice(Math.max(start, 0)));
  const days = $derived(calendar.filter(isBusy));
  const ongoing = $derived(ongoingIn(days));

  /** Tage ohne Eintrag. Ist es schon der erste, steht das vor dem Programm, der Rest danach. */
  const free = $derived(calendar.filter((d) => !isBusy(d)).map((d) => d.day));
  const first = $derived(free.find((day) => day === calendar[0]?.day));
  const rest = $derived(free.filter((day) => day !== first));

  /** Mit vierzig Kilometern Umkreis hat ein Tag oft fünfzig Termine. Wer alle sehen will, tippt darunter. */
  const FIRST = 8;
  let opened = $state<string[]>([]);

  /** Heute steht vorne, wohin man noch rechtzeitig kommt. */
  const inOrder = (day: Day) => {
    const { ahead: open, begun } = splitBegun(day, clock.now);
    return [...open, ...begun];
  };

  /** Geführtes mit dem Guest Pass steht nicht im Kalender der Region, oder nur ohne Anmeldung und Ausrüstung. */
  const extras = $derived(runningSeasons(content.current!.guestpass.saisonen, clock.now).length > 0);
</script>

{#snippet list(items: Occurrence[], on: string | null, key: string)}
  {const all = $derived(opened.includes(key) || items.length <= FIRST + 2)}
  <ul>
    {#each all ? items : items.slice(0, FIRST) as item}
      <li>
        <a href={router.href('veranstaltungen', occurrenceId(item, on && item.date.datum <= on ? on : item.date.datum))}>
          <EventLine {item} day={on} />
          <span class="pfeil"><Icon name="chevron-right" /></span>
        </a>
      </li>
    {/each}
  </ul>
  {#if !all}<button type="button" class="alle" onclick={() => opened.push(key)}>{t.alle(items.length)}</button>{/if}
{/snippet}

{#snippet offers()}
  {#if extras}<LinkList items={[{ href: router.href('guestpass', 'extras'), title: PASS[lang].angebote, icon: TOPIC_INFO.guestpass.icon }]} />{/if}
{/snippet}

{#if open}
  {const { item, day } = $derived(open)}
  {const event = $derived(item.event)}
  <div class={['titel', { laut: isShouting(event.titel) }]}><Title title={event.titel} lang={titleLang(event)} kicker={fullWhen(item, day, today, lang)} /></div>
  <p class="ort">
    {#if event.herkunft === 'haus'}<HouseMark />{/if}
    {#if event.lat !== null && event.lon !== null}
      <a href="https://www.google.com/maps/search/?api=1&query={event.lat},{event.lon}" target="_blank" rel="noopener"><span class="symbol"><Icon name="map-pin" /></span>{place(event)}</a>
    {:else}
      {place(event)}
    {/if}
  </p>
  <!-- Ohne download: Nur eine geöffnete Datei führt auf dem iPhone gleich in den Kalender. -->
  <a class="kalender" href="/api/kalender?id={event.id}&tag={day}&sprache={lang}">
    <span class="symbol"><Icon name="calendar-plus" /></span>{t.kalender}
  </a>
  <EventBody {item} />
  {#if event.web}
    <div class="mehr"><ExternalLinks links={[{ titel: t.mehr, url: event.web }]} /></div>
  {/if}
  {#if event.veranstalter}<Section title={t.veranstalter}><Contact contact={event.veranstalter} links /></Section>{/if}
  {#if event.herkunft === 'region'}{@render offers()}{/if}
  <div class="stand"><Stand source={events} always /></div>
{:else}
  <Title title={TOPIC_INFO.veranstaltungen.title[lang]} />
  {#if (events.data ?? []).some(({ entfernung }) => entfernung !== null)}<div class="umkreis"><RadiusChoice radius={eventRadius} /></div>{/if}
  {#if plan.days.length > 0}
    {#if id !== null && complete && !ahead && start < 0}<p class="satz">{isDay(id) ? t.tagVorbei : t.vorbei}</p>{/if}
    {#if !complete}
      <p class="satz">{t.nurHaus}</p>
    {:else if first && days.length === 0}
      <p class="satz">{start > 0 ? nothingOn(free, lang) : empty} {t.rezeption}</p>
    {:else if first}
      <p class="satz">{first === today ? nothingToday(wasBusy(listed, clock.now), lang) : nothingOn([first], lang)}</p>
    {/if}
    {#each days as entry, i (entry.day)}
      {const { day, program } = $derived(entry)}
      {#if program.length > 0}<Section title={dayTitle(day, today, lang)}>{@render list(inOrder(entry), day, day)}</Section>{/if}
      {#if i === 0 && ongoing.length > 0}<Section title={t.laufend}>{@render list(ongoing, day, 'laufend')}</Section>{/if}
    {/each}
    {#if days.length > 0 && rest.length > 0}<p class="frei">{nothingOn(rest, lang)}</p>{/if}
    {#if !preview}{@render offers()}{/if}
    {#if plan.later.length > 0}<Section title={t.spaeter}>{@render list(plan.later, null, 'spaeter')}</Section>{/if}
    {#if preview}{@render offers()}{/if}
    <div class="stand"><Stand source={events} always /></div>
  {:else if !events.loading}
    <p class="satz">{complete ? empty : t.weg} {t.rezeption}</p>
    {@render offers()}
  {/if}
{/if}

<style>
  li a {
    display: grid;
    grid-template-columns: minmax(0, 1fr) 1.25rem;
    align-items: center;
    gap: 0.75rem;
    padding: 0.8rem 0;
    border-top: 1px solid var(--linie);
    color: var(--text);
    text-decoration: none;
  }
  li:last-child a {
    border-bottom: 1px solid var(--linie);
  }
  .pfeil {
    width: 1.25rem;
    height: 1.25rem;
    color: var(--text-leise);
  }
  /* Auf schmalen Handys kleiner, damit „Schneeschuhwanderung“ in eine Zeile passt */
  .titel {
    --text-titel: clamp(1.5rem, 7.5vw, 1.75rem);
    hyphens: auto;
    overflow-wrap: anywhere;
  }
  .laut {
    --text-titel: 1.5rem;
  }
  .ort {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0 1rem;
    min-height: 2.75rem;
  }
  .ort a {
    display: inline-flex;
    align-items: center;
    gap: 0.5em;
    min-height: 2.75rem;
  }
  .symbol {
    flex: none;
    width: 1.35em;
    height: 1.35em;
  }
  .kalender {
    display: inline-flex;
    align-items: center;
    gap: 0.6em;
    min-height: 3rem;
    margin: 0.75rem 0 0.25rem;
    padding: 0.6rem 1.25rem 0.6rem 1rem;
    border-radius: var(--radius);
    background: var(--farbe-akzent);
    color: #fff;
    font-weight: 600;
    text-decoration: none;
  }
  .umkreis {
    margin-top: 1.25rem;
  }
  .alle {
    width: 100%;
    min-height: 3rem;
    margin-top: 0.75rem;
    border: 1px solid var(--farbe-akzent);
    border-radius: var(--radius);
    color: var(--farbe-akzent);
    font-weight: 600;
    text-align: center;
  }
  .satz {
    margin-top: 1rem;
  }
  .frei {
    margin-top: 2rem;
  }
  .mehr {
    margin-top: 1.5rem;
  }
  .stand {
    margin-top: 2rem;
  }
</style>
