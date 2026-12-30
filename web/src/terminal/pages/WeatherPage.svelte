<script lang="ts">
  import { HOUSE } from '../../lib/house';
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import { capital, degrees, isoDay, number } from '../../lib/format';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import { cameraRadius } from '../../lib/radius.svelte';
  import { safe } from '../../lib/safe';
  import type { OffeneWebcam, Webcam, Wetter } from '../../lib/types';
  import { avalanchesFrom, levelWord } from '../../lib/weather/avalanche';
  import AvalancheDanger from '../../lib/weather/AvalancheDanger.svelte';
  import AvalancheFacts from '../../lib/weather/AvalancheFacts.svelte';
  import AvalancheReport from '../../lib/weather/AvalancheReport.svelte';
  import { current, inSentence, stillValid } from '../../lib/weather/current';
  import DayList from '../../lib/weather/DayList.svelte';
  import { choose, framesOf, positionOf, type Frame } from '../../lib/weather/frames';
  import HourChart from '../../lib/weather/HourChart.svelte';
  import MountainFacts from '../../lib/weather/MountainFacts.svelte';
  import NoReport from '../../lib/weather/NoReport.svelte';
  import Now from '../../lib/weather/Now.svelte';
  import Panorama from '../../lib/weather/Panorama.svelte';
  import StateReport from '../../lib/weather/StateReport.svelte';
  import PictureFilm from '../../lib/weather/PictureFilm.svelte';
  import WebcamCaption from '../../lib/weather/WebcamCaption.svelte';
  import { isCurrent, pictureLabel, pictureTitle, PLACE_SOURCE, placesFrom, standpoint, takenAt, type Place } from '../../lib/webcam';
  import { navigation } from '../navigation.svelte';
  import { shell } from '../shell.svelte';
  import Card from '../ui/Card.svelte';
  import Page from '../ui/Page.svelte';
  import RadiusChoice from '../ui/RadiusChoice.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Stand from '../../lib/Stand.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: {
      auswahl: 'Wetter und Webcam', dienst: 'Landeswetterdienst Südtirol', heute: 'Heute', morgen: 'Morgen', berge: 'Berge', lawinen: 'Lawinen', webcam: 'Webcam',
      nullgrad: (hoehe: string) => `Nullgrad\u00adgrenze ${hoehe}\u00a0m`,
      stufe: (zahl: number, wort: string) => `Stufe ${zahl}, ${wort}`,
      gefahr: 'Lawinengefahr', bericht: 'Ganzer Bericht', lawinenbericht: 'Lawinenbericht', ohneBericht: 'kein gültiger Bericht', frueher: 'Früher', spaeter: 'Später', voriges: 'Voriges Bild', naechstes: 'Nächstes Bild',
      kameras: 'Webcams', orte: (n: number) => (n === 1 ? 'Ein Ort in der Umgebung' : `${n} Orte in der Umgebung`), vorigerOrt: 'Voriger Ort', naechsterOrt: 'Nächster Ort', beispiel: 'Beispielbild', bild: 'Bild',
      keinWetter: 'Das Wetter lässt sich gerade nicht abrufen.', keinBild: 'Im Moment gibt es kein Bild.', rezeption: 'Bitte fragen Sie an der Rezeption.',
    },
    it: {
      auswahl: 'Meteo e webcam', dienst: 'Servizio meteorologico Alto Adige', heute: 'Oggi', morgen: 'Domani', berge: 'Montagna', lawinen: 'Valanghe', webcam: 'Webcam',
      nullgrad: (hoehe: string) => `Zero termico ${hoehe}\u00a0m`,
      stufe: (zahl: number, wort: string) => `Grado ${zahl}, ${wort}`,
      gefahr: 'Pericolo valanghe', bericht: 'Bollettino completo', lawinenbericht: 'Bollettino valanghe', ohneBericht: 'nessun bollettino valido', frueher: 'Prima', spaeter: 'Dopo', voriges: 'Precedente', naechstes: 'Successiva',
      kameras: 'Webcam', orte: (n: number) => (n === 1 ? 'Un luogo nei dintorni' : `${n} luoghi nei dintorni`), vorigerOrt: 'Luogo precedente', naechsterOrt: 'Luogo successivo', beispiel: 'Esempio', bild: 'Immagine',
      keinWetter: 'Al momento il meteo non è disponibile.', keinBild: 'Al momento non c’è nessuna immagine.', rezeption: 'Si rivolga alla reception.',
    },
    en: {
      auswahl: 'Weather and webcam', dienst: 'South Tyrol weather service', heute: 'Today', morgen: 'Tomorrow', berge: 'Mountains', lawinen: 'Avalanches', webcam: 'Webcam',
      nullgrad: (hoehe: string) => `Freezing level ${hoehe}\u00a0m`,
      stufe: (zahl: number, wort: string) => `Level ${zahl}, ${wort}`,
      gefahr: 'Avalanche danger', bericht: 'Full report', lawinenbericht: 'Avalanche report', ohneBericht: 'no valid report', frueher: 'Earlier', spaeter: 'Later', voriges: 'Previous', naechstes: 'Next',
      kameras: 'Webcams', orte: (n: number) => (n === 1 ? 'One place nearby' : `${n} places nearby`), vorigerOrt: 'Previous place', naechsterOrt: 'Next place', beispiel: 'Sample picture', bild: 'Picture',
      keinWetter: 'Weather information is not available right now.', keinBild: 'There is no picture at the moment.', rezeption: 'Please ask at reception.',
    },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const source = useLive<Wetter>(() => `/api/wetter?sprache=${lang}`, 600);
  const camera = useLive<Webcam>(() => '/api/webcam', 120);
  const others = useLive<OffeneWebcam[]>(() => '/api/webcams', 300);
  const weather = $derived(safe(null, () => source.data && stillValid(source.data, clock.now)));
  const now = $derived(weather && current(weather));
  const danger = $derived(avalanchesFrom(source, clock.now));
  const report = $derived(danger === 'unbekannt' ? null : danger);

  /** Eigene Adresse der Hauskamera, wenn unter „webcam“ zuerst ein anderer Ort steht */
  const OWN = 'hauskamera';
  const cameras = $derived(content.current!.wetter.kameras);
  const isPlace = $derived(id === 'webcam' || id === OWN || cameras.some((one) => one.id === id));
  const view = $derived(isPlace ? 'webcam' : id === 'berge' || (id === 'lawinen' && danger) ? id : 'heute');

  let chosenDay = $state(0);
  const mountainDays = $derived(weather?.berge ?? []);
  const mountainDay = $derived(mountainDays[chosenDay] ?? mountainDays[0]);
  /** Auf der Karte: in der Ansicht „Berge“ dieselbe Zahl wie im Bild, sonst die von heute */
  const freezing = $derived((view === 'berge' ? mountainDay : mountainDays[0])?.nullgrad);
  const dayName = (day: string) => (day === isoDay(clock.now) ? t.heute : t.morgen);

  const about = $derived(content.current!.wetter.webcam);
  const frames = $derived(safe([], () => (camera.data ? framesOf(camera.data) : [])));
  const webcam = $derived(frames.length > 0 ? camera.data : null);
  let chosen = $state.raw<Frame | null>(null);
  const shown = $derived(positionOf(frames, chosen));
  const show = (position: number) => (chosen = choose(frames, position));

  /**
   * Alle Orte zur Wahl; null steht für die Kamera des Hauses. Sie kommt zuerst. Solange nur Beispielbilder
   * ihren Platz halten, kommt sie zuletzt: Dann beginnt die Auswahl mit einem Bild von jetzt.
   */
  const anywhere = $derived(safe([], () => placesFrom(cameras, others.data, clock.now)));
  const places = $derived.by((): (Place | null)[] => {
    const found = cameraRadius.within(anywhere);
    return !webcam ? found : webcam.beispiel ? [...found, null] : [null, ...found];
  });
  const position = $derived(Math.max(0, places.findIndex((one) => (id === OWN ? one === null : one?.id === id))));
  const place = $derived(places[position]);
  const visit = (next: number) => {
    const at = (next + places.length) % places.length;
    chosen = null;
    navigation.replace('wetter', at === 0 ? 'webcam' : (places[at]?.id ?? OWN));
  };
  /** Liegt der gezeigte Ort nicht mehr im Umkreis, beginnt die Auswahl von vorn. */
  const narrowed = () => {
    if (cameras.some((one) => one.id === id) && !places.some((one) => one?.id === id)) visit(0);
  };
  const ownDay = $derived(place === null && frames.length > 1 && !webcam?.beispiel);
  const film = $derived(
    places.map((one) => ({
      key: one?.id ?? OWN,
      url: one ? one.picture.klein.url : webcam!.klein.url,
      label: one ? one.name : webcam!.beispiel ? t.beispiel : HOUSE,
    })),
  );

  const CARD = 'min(28rem, calc((100cqw - 2 * var(--rand) - 2.7rem) / 4))';
</script>

{#snippet missing(sentence: string)}
  <h2>{sentence}</h2>
  <p class="satz">{t.rezeption}</p>
{/snippet}

{#snippet today()}
  <div class="heute">
    <div class="jetzt"><Now weather={weather!} /></div>
    <div class="stand"><Stand {source} always /></div>
    <div class="verlauf">{#if weather!.stunden.length > 1}<HourChart hours={weather!.stunden.slice(0, shell.narrow ? 8 : 10)} mountains={mountainDays} />{/if}</div>
    <div class="tage">{#if weather!.tage.length}<DayList days={weather!.tage.slice(0, 5)} />{/if}</div>
  </div>
{/snippet}

{#snippet days()}
  {#each mountainDays as day, i (day.datum)}
    <button type="button" class="knopf" aria-pressed={day === mountainDay} onclick={() => (chosenDay = i)}>{dayName(day.datum)}</button>
  {/each}
{/snippet}

{#snippet pictures()}
  {#if webcam?.beispiel}
    <button type="button" class="knopf" data-schnell disabled={shown === 0} onclick={() => show(shown - 1)}><Icon name="chevron-left" />{t.voriges}</button>
    <button type="button" class="knopf" data-schnell disabled={shown >= frames.length - 1} onclick={() => show(shown + 1)}>{t.naechstes}<Icon name="chevron-right" /></button>
  {:else}
    <button type="button" class="knopf" data-schnell disabled={shown >= frames.length - 1} onclick={() => show(shown + 1)}><Icon name="chevron-left" />{t.frueher}</button>
    <button type="button" class="knopf" data-schnell disabled={shown === 0} onclick={() => show(shown - 1)}>{t.spaeter}<Icon name="chevron-right" /></button>
  {/if}
{/snippet}

{#snippet around()}
  {#if ownDay}
    {@render pictures()}
  {:else}
    <button type="button" class={['knopf', { rund: shell.narrow }]} data-schnell aria-label={t.vorigerOrt} disabled={places.length < 2} onclick={() => visit(position - 1)}>
      <Icon name="chevron-left" />{#if !shell.narrow}{t.vorigerOrt}{/if}
    </button>
  {/if}
  <button type="button" class={['knopf', { rund: shell.narrow }]} data-schnell aria-label={t.naechsterOrt} disabled={places.length < 2} onclick={() => visit(position + 1)}>
    {#if !shell.narrow}{t.naechsterOrt}{/if}<Icon name="chevron-right" />
  </button>
  {#if !ownDay || cameraRadius.narrowed}<RadiusChoice radius={cameraRadius} onchoose={narrowed} />{/if}
{/snippet}

<Page
  tools={view === 'berge' && mountainDays.length > 1 ? days : view !== 'webcam' ? undefined : anywhere.length > 0 ? around : frames.length > 1 ? pictures : undefined}
  crowded={view === 'webcam' && anywhere.length > 0}
>
  {#if view === 'webcam'}
    {#if place}
      <PictureFilm
        url={place.picture.gross.url} preview={place.picture.klein.url} alt="{place.name}. {place.text}" format={place.picture.gross.breite / place.picture.gross.hoehe}
        {film} filmLabel={t.kameras} shown={position} onchoose={visit}
      >
        {#snippet caption()}
          <b>{takenAt(place.picture.aufgenommen, clock.now, lang)}</b>
          {#if shell.narrow}<span>{place.name}</span>{/if}
          <span>{PLACE_SOURCE}</span>
        {/snippet}
      </PictureFilm>
    {:else if webcam}
      <PictureFilm
        url={frames[shown]!.url} alt={pictureTitle(webcam, lang)} format={webcam.gross.breite / webcam.gross.hoehe} stacked={webcam.beispiel}
        {film} filmLabel={t.kameras} shown={position} onchoose={visit}
      >
        {#snippet caption()}<WebcamCaption {webcam} frame={frames[shown]!} titled={shell.narrow} />{/snippet}
      </PictureFilm>
    {:else if !camera.loading && !others.loading}
      <h2>{about.titel} <OpenMark stand={about.stand} /></h2>
      <p class="satz">{t.keinBild}</p>
    {/if}
  {:else if view === 'lawinen' && !report}
    <h2>{t.gefahr}</h2>
    <div class="satz"><NoReport /></div>
  {:else if !weather}
    {#if !source.loading}{@render missing(t.keinWetter)}{/if}
  {:else if view === 'berge'}
    {#if !mountainDay}
      {@render missing(t.keinWetter)}
    {:else if shell.narrow}
      <ScrollArea>
        <h2>{mountainDay.titel}</h2>
        <div class="ansicht"><Panorama day={mountainDay} days={mountainDays} /></div>
        <p>{mountainDay.text}</p>
      </ScrollArea>
    {:else}
      <div class="berge">
        <div class="text">
          <ScrollArea>
            <h2>{mountainDay.titel}</h2>
            <p>{mountainDay.text}</p>
          </ScrollArea>
        </div>
        <div class="ansicht"><Panorama day={mountainDay} days={mountainDays} /></div>
      </div>
    {/if}
  {:else if view === 'lawinen'}
    <div class="lawinen">
      <div class="gefahr">
        <h2>{t.gefahr}</h2>
        <AvalancheDanger report={report!} />
      </div>
      <ScrollArea><AvalancheReport report={report!} /></ScrollArea>
    </div>
  {:else if !now}
    {@render missing(t.keinWetter)}
  {:else if shell.narrow}
    <ScrollArea>{@render today()}</ScrollArea>
  {:else}
    {@render today()}
  {/if}

  {#snippet side()}
    {#if view === 'webcam'}
      {#if place}
        <h2>{place.name}</h2>
        <p class="absatz">{place.text}</p>
        <p class="bericht">{standpoint(place, lang)}</p>
        <p class="bericht">{t.bild}: <b>{PLACE_SOURCE}</b></p>
        <Stand source={others} />
      {:else if webcam}
        <h2>{webcam.beispiel ? about.titel : webcam.titel}</h2>
        <p class="absatz">{about.text} <OpenMark stand={about.stand} /></p>
        {#if !webcam.beispiel}<Stand source={camera} />{/if}
      {/if}
    {:else if view === 'berge' && mountainDay}
      <div class="fakten">
        <MountainFacts day={mountainDay} />
        <Stand {source} always by={t.dienst} />
      </div>
    {:else if view === 'lawinen'}
      {#if report}<div class="fakten"><AvalancheFacts {report} /></div>{/if}
      <p class="bericht">{report ? t.bericht : t.lawinenbericht}: <b>{new URL(content.current!.wetter.lawinen.link.url).hostname}</b></p>
      <Stand {source} />
    {:else if view === 'heute' && weather?.land}
      {#if shell.narrow}
        <StateReport report={weather.land} outlook />
      {:else}
        <div class="land"><ScrollArea><StateReport report={weather.land} /></ScrollArea></div>
      {/if}
    {/if}
  {/snippet}

  {#snippet strip()}
    <Strip label={t.auswahl} current={view}>
      <Card
        icon="cloud-sun" title={t.heute} width={CARD} current={view === 'heute'} onclick={() => navigation.replace('wetter')}
        line={now ? [now.temperature !== null && degrees(now.temperature), inSentence(now.description)].filter(Boolean).join(', ') : undefined}
      />
      <Card
        icon="mountain-snow" title={t.berge} width={CARD} current={view === 'berge'} onclick={() => navigation.replace('wetter', 'berge')}
        line={freezing != null ? t.nullgrad(number(freezing, lang)) : undefined}
      />
      {#if danger}
        <Card
          icon="triangle-alert" title={t.lawinen} width={CARD} current={view === 'lawinen'} onclick={() => navigation.replace('wetter', 'lawinen')}
          line={report ? t.stufe(report.hoechste, levelWord(report.hoechste, lang)) : t.ohneBericht}
        />
      {/if}
      <Card
        icon="camera" title={places.length > 1 ? t.kameras : t.webcam} width={CARD} current={view === 'webcam'}
        line={places.length > 1 ? t.orte(places.filter((one) => one || !webcam?.beispiel).length) : isCurrent(webcam, clock.now) ? capital(pictureLabel(webcam, lang)) : undefined}
        onclick={() => {
          chosen = null;
          navigation.replace('wetter', 'webcam');
        }}
      />
    </Strip>
  {/snippet}
</Page>

<style>
  h2 {
    font-size: 2.5rem;
  }
  .satz {
    margin-top: 1rem;
    font-size: var(--text-gross);
  }
  .heute {
    --kurve: 6.5em;
    display: grid;
    grid-template: 'jetzt verlauf' auto 'stand verlauf' 1fr 'tage tage' auto / 25rem minmax(0, 1fr);
    gap: 1rem 3.5rem;
    height: 100%;
  }
  .jetzt {
    grid-area: jetzt;
  }
  .stand {
    grid-area: stand;
  }
  .verlauf {
    grid-area: verlauf;
  }
  .tage {
    grid-area: tage;
  }
  .land {
    height: 100%;
    font-size: 1.3125rem;
  }
  .berge {
    height: 100%;
    position: relative;
  }
  .text {
    height: 12.25rem;
  }
  .text p {
    margin-top: 0.35rem;
  }
  .berge .ansicht {
    /* Spalte mit dem QR-Code samt Abstand, siehe ui/Page.svelte */
    --verdeckt: calc(var(--rand) + 30.5rem);
    position: absolute;
    z-index: -1;
    left: calc(-1 * var(--rand));
    bottom: -1.25rem;
    width: 100cqw;
    height: 25rem;
  }
  .berge::after {
    content: '';
    position: absolute;
    z-index: -1;
    left: calc(-1 * var(--rand));
    top: calc(100% + 1.2rem);
    width: 100cqw;
    /* bis hinter den Boden, hochkant auch hinter die rechte Spalte */
    height: 20rem;
    background: var(--farbe-boden-dunst);
  }
  .lawinen {
    display: grid;
    grid-template-columns: 38rem minmax(0, 1fr);
    gap: 3.5rem;
    height: 100%;
  }
  .gefahr {
    font-size: var(--text-gross);
  }
  .gefahr h2 {
    margin-bottom: 1.25rem;
  }
  .fakten,
  .bericht {
    font-size: 1.25rem;
  }
  .bericht,
  .absatz {
    margin-top: 0.75rem;
    text-wrap: pretty;
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    h2 {
      font-size: 2rem;
    }
    .heute {
      --kurve: 4.5em;
      grid-template: 'jetzt verlauf' 'tage tage' 'stand stand' / 17rem minmax(0, 1fr);
      gap: 1.25rem 1.5rem;
      height: auto;
      font-size: 1.1875rem;
    }
    .lawinen {
      grid-template-columns: 25rem minmax(0, 1fr);
      gap: 2rem;
      font-size: 1.3125rem;
    }
    .gefahr {
      font-size: 1.25rem;
    }
    .ansicht {
      --text-klein: 1rem;
      --rand: 0.6rem;
      height: 17rem;
      margin: 0.5rem 0 1.25rem;
      border-radius: var(--radius);
      overflow: hidden;
    }
  }
  @container seite (orientation: portrait) {
    .heute {
      --kurve: 9em;
      grid-template: 'jetzt' 'verlauf' 'tage' 'stand' / minmax(0, 1fr);
      align-content: space-evenly;
    }
    /* Temperatur, Himmel und Herkunft links untereinander, die Messwerte rechts daneben */
    .jetzt {
      display: grid;
      grid: auto auto auto / auto-flow minmax(0, 1fr);
    }
    .lawinen {
      grid-template: auto minmax(0, 1fr) / minmax(0, 1fr);
    }
    .gefahr {
      max-width: 46rem;
      font-size: 1.9rem;
    }
    .text {
      height: 24rem;
    }
    .berge .ansicht {
      --verdeckt: 0rem;
      height: 50rem;
    }
    .fakten {
      --text-leise: var(--text);
    }
  }
</style>
