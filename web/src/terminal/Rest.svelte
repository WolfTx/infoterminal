<script lang="ts">
  import { HOUSE } from '../lib/house';
  import { fade } from 'svelte/transition';
  import { useArrived } from '../lib/arrived.svelte';
  import { clock } from '../lib/clock.svelte';
  import { content } from '../lib/content.svelte';
  import { agenda, nextUp } from '../lib/events/agenda';
  import { when } from '../lib/events/words';
  import { addDays, dayToDate, degrees, isoDay, longDate, time } from '../lib/format';
  import WeatherIcon from '../lib/icons/WeatherIcon.svelte';
  import { useLive } from '../lib/live.svelte';
  import Photo from '../lib/Photo.svelte';
  import { safe } from '../lib/safe';
  import Safe from '../lib/Safe.svelte';
  import { creditLine, restPhotos } from '../lib/photos';
  import Skyline from '../lib/Skyline.svelte';
  import type { Hinweis, Veranstaltung, Webcam, Wetter, WetterJetzt } from '../lib/types';
  import { validNotice } from '../lib/validity';
  import { current as currentWeather, isNight, measuredAt, stillValid } from '../lib/weather/current';
  import { isCurrent, pictureLabel } from '../lib/webcam';
  import { config } from './config.svelte';
  import { drop, shrink } from './fit';
  import { idle } from './idle.svelte';
  import { tv } from './tv.svelte';

  /**
   * Ruhezustand: entweder das Fernsehprogramm ohne Ton mit einer Spalte für Wetter und Termine daneben oder
   * wechselnde Bilder samt Webcam über den ganzen Schirm; auf Wunsch beides abwechselnd. Darunter
   * immer der Boden mit Uhr und Einladung. Die erste Berührung weckt nur; dafür liegt eine
   * Schaltfläche über allem.
   */
  /** So lange steht ein Bild, und so lange ein Termin daneben. */
  const SECONDS = 14;
  /** Überblenden in Millisekunden */
  const FADE = 1400;
  /** Einstellung „wechsel“: nach so vielen Bildlängen (rund fünf Minuten) wechseln Fernsehen und Bilder. */
  const TURN = 21;
  /** So viele Termine des Tages laufen durch. */
  const EVENTS = 5;
  const HOUR = 3_600_000;

  interface Message {
    head: string;
    text: string;
  }

  const weather = useLive<Wetter>(() => '/api/wetter?sprache=de', 600);
  const events = useLive<Veranstaltung[]>(() => '/api/veranstaltungen?sprache=de', 120);
  const webcam = useLive<Webcam>(() => '/api/webcam', 120);
  const notice = useLive<Hinweis | null>(() => '/api/hinweis?sprache=de', 60);

  let index = $state(0);
  $effect(() => {
    const timer = setInterval(() => (index += 1), SECONDS * 1000);
    return () => clearInterval(timer);
  });

  const wantsTv = $derived.by(() => {
    if (!config.current.fernsehen.aktiv || tv.status === 'gestoert') return false;
    const kind = config.current.ruhezustand;
    return kind === 'fernsehen' || (kind === 'wechsel' && Math.floor(index / TURN) % 2 === 0);
  });

  const photos = $derived(restPhotos(content.current?.bilder ?? {}, clock.now).map((image) => image.id));
  const arrived = useArrived(() => webcam.data);
  /** Beispielbilder bleiben weg: Sie sind Ausschnitte derselben Fotos, die hier ohnehin laufen. */
  const liveCam = $derived(isCurrent(arrived.current, clock.now) && !arrived.current.beispiel ? arrived.current : null);
  const slides = $derived.by(() => {
    const list: { key: string; kind: 'foto' | 'webcam'; id: string }[] = photos.map((id) => ({ key: id, kind: 'foto', id }));
    if (liveCam) list.splice(1, 0, { key: `webcam-${liveCam.aufgenommen}`, kind: 'webcam', id: liveCam.gross.url });
    return list;
  });
  const slide = $derived(slides.length > 0 ? slides[index % slides.length] : undefined);

  const today = $derived(isoDay(clock.now));
  /** Was am nächsten Tag mit Programm ansteht, der Reihe nach */
  const program = $derived(
    safe<Message[]>([], () => {
      const found = agenda(events.data ?? [], clock.now).days[0];
      if (!found) return [];
      const day = found.day === today ? 'Heute' : found.day === addDays(today, 1) ? 'Morgen' : longDate(dayToDate(found.day), 'de');
      return nextUp(found, clock.now)
        .slice(0, EVENTS)
        .map((item) => {
          const { before, main, clock: timed } = when(item, found.day, 'de', clock.now);
          return { head: timed ? `${day}, ${[before, main].filter(Boolean).join(' ')}` : day, text: item.event.titel };
        });
    }),
  );
  const note = $derived.by((): Message | null => {
    const text = validNotice(notice.data, clock.now)?.text;
    return text ? { head: 'Hinweis des Hauses', text } : null;
  });
  /** Im Streifen ist nur für eines Platz: Hinweis und Termine im Wechsel. */
  const messages = $derived(note ? [note, ...program] : program);

  /** Woher die Temperatur stammt; die Uhrzeit steht dabei, wenn der Wert nicht mehr ganz frisch ist. */
  function origin(station: WetterJetzt): string {
    const old = clock.now.getTime() - new Date(station.gemessen).getTime() > HOUR;
    return old ? `${measuredAt(station, 'de')}, ${time(station.gemessen, 'de')}` : measuredAt(station, 'de');
  }

  /**
   * Die weckende Berührung darf nichts darunter auslösen. Der Klick folgt auf pointerup, deshalb
   * verschwindet die Schaltfläche erst danach.
   */
  const wake = () => setTimeout(() => idle.wake(), 0);
</script>

{#snippet sky()}
  {const valid = $derived(weather.data && stillValid(weather.data, clock.now))}
  {const now = $derived(valid && currentWeather(valid))}
  {#if valid && now && now.temperature !== null}
    <div class="wetter">
      <p>
        {#if now.code}<span class="symbol"><WeatherIcon code={now.code} night={isNight(clock.now, valid.berge)} /></span>{/if}
        {degrees(now.temperature)}
      </p>
      {#if now.station}<small>{origin(now.station)}</small>{/if}
    </div>
  {/if}
{/snippet}

{#snippet message({ head, text }: Message)}
  <b>{head}</b><span>{text}</span>
{/snippet}

<!-- Eine Meldung nach der anderen. Der Hinweis steht immer ganz da, Termine höchstens mit ein paar Zeilen. -->
{#snippet turns(list: Message[])}
  {const current = $derived(list.length > 0 ? list[index % list.length] : undefined)}
  {#if current}
    {#key current.head + current.text}
      <p class={['meldung', { termin: current !== note }]} in:fade={{ duration: 500 }}>{@render message(current)}</p>
    {/key}
  {/if}
{/snippet}

<div class={['ruhe', { mitfernsehen: wantsTv }]} transition:fade={{ duration: 300 }}>
  {#if wantsTv}
    <div class="fernsehen" {@attach tv.slot}></div>
    <div class="spalte">
      <img src="/logo/haus.svg" alt={HOUSE} />
      <Safe name="Ruhezustand: Wetter">{@render sky()}</Safe>
      <Safe name="Ruhezustand: Hinweis">
        {#if note}<p class="meldung hinweis" {@attach shrink(note.text)}>{@render message(note)}</p>{/if}
      </Safe>
      <Safe name="Ruhezustand: Termine">
        {const next = $derived(program[index % program.length])}
        <div class="uebrig" {@attach drop(['p'], `${next?.head} ${next?.text}`)}>{@render turns(program)}</div>
      </Safe>
    </div>
  {:else}
    {#if slide}
      {#key slide.key}
        <!-- Das alte Bild bleibt stehen, bis das neue es ganz verdeckt. Sonst schiene beim Wechsel der dunkle Grund durch. -->
        <div class="bild" in:fade={{ duration: FADE }} out:fade={{ delay: FADE, duration: 100 }}>
          {#if slide.kind === 'webcam' && liveCam}
            <img src={slide.id} alt="" />
            <p class="aufnahme">Webcam, {pictureLabel(liveCam, 'de')}</p>
          {:else}
            {const image = $derived(content.image(slide.id))}
            <!-- 150vh: Hochkant füllt ein Bild im Format 3 : 2 die Höhe und ragt seitlich hinaus. -->
            <div class="fahrt"><Photo id={slide.id} sizes="max(100vw, 150vh)" decorative eager /></div>
            {#if image && creditLine(image, 'de')}<p class="urheber">{creditLine(image, 'de')}</p>{/if}
          {/if}
        </div>
      {/key}
    {/if}
    <img class="logo" src="/logo/haus.svg" alt={HOUSE} />
  {/if}

  <div class="boden">
    <div class="kette"><Skyline /></div>
    <div class="streifen">
      <time datetime={clock.now.toISOString()}>{time(clock.now, 'de')}</time>
      {#if wantsTv}
        <p class="datum">{longDate(clock.now, 'de')}</p>
      {:else}
        <Safe name="Ruhezustand: Wetter">{@render sky()}</Safe>
        <Safe name="Ruhezustand: Hinweis und Termine">
          {#if messages.length > 0}
            <div class="wechsel">
              <!-- Unsichtbar hält der Hinweis die Höhe, sonst spränge der Boden mit jeder Meldung. -->
              {#if note}<p class="meldung platz" aria-hidden="true">{@render message(note)}</p>{/if}
              {@render turns(messages)}
            </div>
          {/if}
        </Safe>
      {/if}
      <p class="einladung">
        <strong>Berühren Sie den Bildschirm</strong>
        <span lang="it">Tocchi lo schermo</span> · <span lang="en">Touch the screen</span>
      </p>
    </div>
  </div>
  <button type="button" class="wecken" aria-label="Bildschirm wecken · Attivare lo schermo · Wake the screen" onclick={wake}></button>
</div>

<style>
  .ruhe {
    position: fixed;
    inset: 0;
    z-index: 20;
    display: flex;
    flex-direction: column;
    justify-content: flex-end;
    overflow: hidden;
    background: #0d1826;
  }
  .bild,
  .fahrt {
    position: absolute;
    inset: 0;
  }
  .bild img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  /* Das Logo gibt es nur farbig, deshalb liegt es über den Bildern auf Grund. */
  .logo {
    position: absolute;
    left: 0;
    top: 0;
    width: 22rem;
    padding: 2rem var(--rand);
    border-radius: 0 0 var(--radius-gross) 0;
    background: var(--farbe-grund);
  }
  .aufnahme {
    position: absolute;
    right: var(--rand);
    top: 1.75rem;
    padding: 0.4rem 1rem;
    border-radius: var(--radius);
    background: rgb(23 23 23 / 0.82);
    color: #fff;
    font-size: 1.375rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
  }
  /* Der untere Rand gehört dem Boden, deshalb oben. */
  .urheber {
    position: absolute;
    right: var(--rand);
    top: 1.75rem;
    padding: 0.2rem 0.7rem;
    border-radius: var(--radius);
    background: rgb(0 0 0 / 0.45);
    color: #fff;
    font-size: var(--text-klein);
  }
  .fahrt {
    animation: naeher 18s ease-out both;
  }
  @keyframes naeher {
    from {
      transform: scale(1);
    }
    to {
      transform: scale(1.05);
    }
  }

  /* Fernsehbild unbeschnitten links oben, daneben eine Spalte Himmel. In flachen Fenstern wird das Bild
     kleiner, damit für den Boden (Bergkette und Streifen) immer Platz bleibt. Braucht ein langer Hinweis in
     der Spalte mehr Höhe als das Bild, bekommt sie, was der Boden übrig hat. */
  .mitfernsehen {
    --spalte: 21rem;
    --oben: calc(100vh - 11.5rem);
    display: grid;
    grid-template-columns: min(100% - var(--spalte), var(--oben) * 16 / 9) minmax(0, 1fr);
    grid-template-rows: fit-content(var(--oben)) minmax(0, 1fr);
    background: var(--farbe-grund);
  }
  .fernsehen {
    align-self: start;
    aspect-ratio: 16 / 9;
    background: #0d1826;
  }
  .fernsehen :global(video) {
    width: 100%;
    height: 100%;
    object-fit: contain;
  }
  .spalte {
    --abstand: 2.5rem;
    display: flex;
    flex-direction: column;
    gap: var(--abstand);
    min-height: 0;
    padding: 2rem 2rem 0.5rem;
  }
  .spalte > * {
    flex: none;
  }
  .spalte img {
    width: 100%;
  }
  .spalte .wetter {
    font-size: 5rem;
  }
  .spalte .symbol {
    width: 6.5rem;
    height: 6.5rem;
  }
  /* Unten etwas Luft: So viel darf beim Messen (fit.ts) überstehen, ohne dass Buchstaben angeschnitten sind. */
  .spalte .meldung {
    padding-bottom: 0.25rem;
    font-size: 1.5rem;
  }
  .spalte .hinweis {
    flex: 0 1 auto;
    overflow: hidden;
  }
  .spalte .hinweis:global(.klein),
  .spalte .hinweis:global(.klein) b {
    font-size: 1.25rem;
  }
  /* Was der Hinweis übrig lässt. Der Abstand gehört zum Termin, damit er mit ihm wegfällt. */
  .uebrig {
    flex: 1 1 0;
    margin-top: calc(-1 * var(--abstand));
    overflow: hidden;
  }
  .uebrig .termin {
    padding-top: var(--abstand);
  }
  .spalte .termin span {
    -webkit-line-clamp: 5;
    line-clamp: 5;
  }
  .mitfernsehen .boden {
    grid-column: 1 / -1;
    display: flex;
    flex-direction: column;
    /* Die Bergkette ragt in die Spalte, aber nicht ins Fernsehbild */
    margin-top: 0;
  }

  .boden {
    position: relative;
  }
  .kette {
    height: 3.25rem;
    margin-bottom: -1px;
  }
  .ruhe:not(.mitfernsehen) .kette :global(.hinten) {
    opacity: 0;
  }
  .streifen {
    flex: 1;
    display: flex;
    align-items: center;
    gap: 2.75rem;
    min-height: 8.25rem;
    padding: 0 var(--rand);
    background: var(--farbe-boden);
    color: var(--text-auf-boden);
  }
  time {
    font-size: 5.25rem;
    font-weight: 450;
    line-height: 1;
    letter-spacing: -0.03em;
    font-variant-numeric: tabular-nums;
  }
  .datum {
    flex: 1;
    font-family: var(--schrift-titel);
    font-size: 2.5rem;
    font-weight: 600;
    font-variant-numeric: lining-nums;
  }
  .wetter {
    font-size: 3.5rem;
  }
  .wetter p {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-weight: 350;
    line-height: 1;
    letter-spacing: -0.03em;
  }
  .wetter small {
    display: block;
    margin-top: 0.25rem;
    font-size: var(--text-klein);
    line-height: 1.3;
    color: var(--text-leise);
  }
  .symbol {
    width: 4.75rem;
    height: 4.75rem;
  }
  .meldung {
    min-width: 0;
    font-size: 1.625rem;
    line-height: 1.3;
  }
  .meldung b {
    display: block;
    margin-bottom: 0.15rem;
    font-size: 1.375rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  .termin span {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 2;
    line-clamp: 2;
    overflow: hidden;
  }
  .streifen .meldung b,
  .streifen small {
    color: var(--text-auf-boden-leise);
  }
  .wechsel {
    flex: 1;
    display: grid;
    align-items: center;
    min-width: 0;
  }
  .wechsel .meldung {
    grid-area: 1 / 1;
  }
  .platz {
    visibility: hidden;
    padding: 1.25rem 0;
  }
  .einladung {
    margin-left: auto;
    text-align: right;
    font-size: 1.375rem;
    color: var(--text-auf-boden-leise);
    white-space: nowrap;
  }
  .einladung strong {
    display: block;
    font-family: var(--schrift-titel);
    font-size: 2.25rem;
    font-weight: 600;
    line-height: 1.25;
    color: var(--farbe-grund);
  }
  .wecken {
    position: absolute;
    inset: 0;
    width: 100%;
  }
  @container seite (width < 92rem) {
    .mitfernsehen {
      --spalte: 15rem;
      --oben: calc(100vh - 9.5rem);
    }
    .spalte {
      --abstand: 1.25rem;
      padding: 1rem 1rem 0.25rem;
    }
    .spalte .wetter {
      font-size: 3.25rem;
    }
    .spalte .symbol {
      width: 4.25rem;
      height: 4.25rem;
    }
    .spalte .meldung {
      font-size: 1.125rem;
    }
    .spalte .hinweis:global(.klein),
    .spalte .hinweis:global(.klein) b,
    .wetter small {
      font-size: 1rem;
    }
    .spalte .termin span {
      -webkit-line-clamp: 6;
      line-clamp: 6;
    }
    .streifen .termin span {
      -webkit-line-clamp: 3;
      line-clamp: 3;
    }
    .platz {
      padding: 0.75rem 0;
    }
    .logo {
      width: 17rem;
      padding: 1.75rem;
    }
    .kette {
      height: 2.25rem;
    }
    .streifen {
      gap: 1.5rem;
      min-height: 7.25rem;
      padding: 0 1.75rem;
    }
    time {
      font-size: 3.75rem;
    }
    .datum {
      font-size: 1.75rem;
    }
    .wetter {
      font-size: 2.5rem;
    }
    .symbol {
      width: 3.25rem;
      height: 3.25rem;
    }
    .einladung strong {
      font-size: 1.625rem;
    }
    .einladung,
    .meldung,
    .meldung b {
      font-size: 1.1875rem;
    }
  }
  /* Neben Uhr und Einladung fehlt hier der Platz für den Ort der Messung. */
  @container seite (width < 92rem) and (orientation: landscape) {
    .streifen small {
      display: none;
    }
  }
  @container seite (orientation: portrait) {
    .mitfernsehen {
      grid-template-columns: minmax(0, 1fr);
      grid-template-rows: auto minmax(0, 1fr) auto;
    }
    .spalte {
      --abstand: 3rem;
      padding: 3rem;
    }
    .spalte img {
      width: 24rem;
    }
    .spalte .wetter {
      font-size: 7rem;
    }
    .spalte .symbol {
      width: 9rem;
      height: 9rem;
    }
    .spalte .meldung,
    .spalte .meldung b {
      font-size: 2.25rem;
    }
    .wetter small {
      font-size: var(--text-klein);
    }
    .spalte small {
      font-size: var(--text-normal);
    }
    /* Zwischen Wetter und Einladung bliebe für die Meldungen nur ein schmaler Rest. Sie bekommen eine eigene
       Zeile, immer so hoch wie zwei Zeilen Text. */
    .streifen {
      flex-wrap: wrap;
      padding-block: 1.25rem;
    }
    .wechsel {
      order: 1;
      flex-basis: 100%;
      align-items: start;
      min-height: 7rem;
    }
    .streifen .meldung {
      font-size: 1.875rem;
    }
    .streifen .meldung b {
      font-size: 1.5rem;
    }
    .streifen .termin span {
      -webkit-line-clamp: 2;
      line-clamp: 2;
    }
    .platz {
      padding: 0;
    }
    .logo {
      width: 22rem;
    }
    .datum {
      display: none;
    }
  }
</style>
