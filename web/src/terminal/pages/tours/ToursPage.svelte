<script lang="ts">
  import { clock } from '../../../lib/clock.svelte';
  import { content } from '../../../lib/content.svelte';
  import Icon from '../../../lib/icons/Icon.svelte';
  import { language } from '../../../lib/language.svelte';
  import { useLive } from '../../../lib/live.svelte';
  import ElevationProfile from '../../../lib/map/ElevationProfile.svelte';
  import { houseMarker, tourMarkers, type Spot } from '../../../lib/map/model';
  import RouteMap from '../../../lib/map/RouteMap.svelte';
  import Access from '../../../lib/tours/Access.svelte';
  import AvalancheNote from '../../../lib/tours/AvalancheNote.svelte';
  import Figures from '../../../lib/tours/Figures.svelte';
  import { overviewLines, tourLines } from '../../../lib/tours/lines.svelte';
  import { notice } from '../../../lib/tours/notice';
  import { monthOf } from '../../../lib/season';
  import TourNotice from '../../../lib/tours/TourNotice.svelte';
  import { listTours, offSeason, TOPIC } from '../../../lib/tours/tours';
  import { WORDS } from '../../../lib/tours/words';
  import type { TourArt, Wetter } from '../../../lib/types';
  import { avalanchesFrom } from '../../../lib/weather/avalanche';
  import { navigation } from '../../navigation.svelte';
  import { shell } from '../../shell.svelte';
  import Page from '../../ui/Page.svelte';
  import Stand from '../../../lib/Stand.svelte';
  import Strip from '../../ui/Strip.svelte';
  import Overview from './Overview.svelte';
  import TourCard from './TourCard.svelte';
  import TourText from './TourText.svelte';

  /** Wandern und Radfahren: Übersicht aller Touren und die einzelne Tour. Beide teilen sich eine Karte. */
  let { art, id }: { art: TourArt; id: string | null } = $props();

  const T = {
    de: { auswahl: 'Touren', lawinen: 'Lawinenbericht' },
    it: { auswahl: 'Itinerari', lawinen: 'Bollettino valanghe' },
    en: { auswahl: 'Routes', lawinen: 'Avalanche report' },
  };
  const t = $derived(T[language.current]);
  const words = $derived(WORDS[language.current]);
  const topic = $derived(TOPIC[art]);

  const weather = useLive<Wetter>(() => `/api/wetter?sprache=${language.current}`, 900);
  const danger = $derived(avalanchesFrom(weather, clock.now));
  const month = $derived(monthOf(clock.now));
  const list = $derived(listTours(content.current!.touren, art, month, danger));
  const current = $derived(list.find(({ tour }) => tour.id === id));
  const hint = $derived(current && notice(current, danger, clock.now, language.current));
  /** Beim Radfahren spielt die Lawinengefahr keine Rolle. */
  const report = $derived(art === 'wandern' ? danger : null);

  $effect(() => void tourLines.load(list.map(({ tour }) => tour.id)));
  const loaded = $derived(list.every(({ tour }) => tourLines.get(tour.id) !== undefined));
  const line = $derived(current && tourLines.get(current.tour.id));

  const lines = $derived(current ? (line ? [{ id: current.tour.id, points: line.punkte, label: current.tour.titel }] : []) : overviewLines(list));
  const house = $derived(content.current!.haus.kontakt);
  const markers = $derived(current ? tourMarkers(current.tour, line ?? undefined, house, language.current) : [houseMarker(house)]);
  let spot = $state<Spot | null>(null);

  function show(tour: string): void {
    if (current) navigation.replace(topic, tour);
    else navigation.go(topic, tour);
  }
</script>

<!-- Auf kleinen Geräten braucht die Tour den Platz der Auswahl. „Zurück“ führt wieder hin. -->
<Page strip={list.length === 0 || (shell.narrow && current) ? undefined : strip} tools={report && report !== 'unbekannt' ? tools : undefined}>
  <div class={current ? 'tour' : 'uebersicht'}>
    {#if current}
      <header>
        <h2>{current.tour.titel}</h2>
        {#if hint}<TourNotice notice={hint} />{:else}<p>{current.tour.kurz}</p>{/if}
      </header>
    {:else if shell.narrow}
      {@render overview()}
    {/if}
    <div class="karte">
      {#if loaded}
        <RouteMap terminal lang={language.current} {lines} {markers} {spot} onselect={current ? undefined : show} />
      {/if}
    </div>
    {#if current}
      <div class="profil">
        {#if line}
          <ElevationProfile terminal lang={language.current} points={line.punkte} summit={current.tour.hoechsterPunkt} {markers} onhover={(place) => (spot = place)} />
        {:else if line === null}
          <p>{words.ohneStrecke}</p>
        {/if}
      </div>
      <div class="text"><TourText entry={current} intro={hint?.more} /></div>
    {/if}
  </div>

  {#snippet side()}
    {#if current}
      {#if !shell.narrow}<div class="eckdaten"><Figures tour={current.tour} /></div>{/if}
      <div class="start"><Access tour={current.tour} /></div>
    {:else}
      {@render overview()}
    {/if}
  {/snippet}
</Page>

{#snippet overview()}
  <Overview {list} {month}>
    {#if report}<AvalancheNote {report}><Stand source={weather} /></AvalancheNote>{/if}
  </Overview>
{/snippet}

{#snippet strip()}
  <!-- Steht mit dem Lawinenbericht eine andere Tour vorn, beginnt die Reihe wieder dort: Der Browser bliebe bei der bisher ersten. -->
  {#key list[0]?.tour.id}
    <Strip label={t.auswahl} current={id}>
      {#each list as entry, i (entry.tour.id)}
        {#if i > 0 && offSeason(entry) && !offSeason(list[i - 1]!)}<p class="trenner">{words.spaeter}</p>{/if}
        <TourCard {entry} current={entry === current} onclick={() => show(entry.tour.id)} />
      {/each}
    </Strip>
  {/key}
{/snippet}

{#snippet tools()}
  <button type="button" class="knopf" onclick={() => navigation.go('wetter', 'lawinen')}><Icon name="mountain-snow" />{t.lawinen}</button>
{/snippet}

<style>
  .uebersicht {
    display: flex;
    flex-direction: column;
    gap: 1rem;
    height: 100%;
  }
  .karte {
    flex: 1;
    min-height: 0;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .tour {
    display: grid;
    grid-template: 'kopf kopf' auto 'karte text' minmax(0, 1fr) 'profil text' 9.5rem / minmax(0, 1.35fr) minmax(0, 1fr);
    column-gap: 2.5rem;
    height: 100%;
  }
  header {
    --zeilen: 1;
    grid-area: kopf;
    margin-bottom: 0.9rem;
    font-size: 1.375rem;
    line-height: 1.35;
  }
  h2 {
    margin-bottom: 0.2rem;
    font-size: 2.5rem;
  }
  /* Mit Schild oder ohne, jede Tour bekommt gleich viel Platz: So steht die Karte beim Blättern still. */
  h2 + :global(*) {
    min-height: calc(var(--zeilen) * 1.35em + 0.25em);
  }
  header > p {
    padding-block: 0.125em;
    color: var(--text-leise);
    text-wrap: pretty;
  }
  .tour .karte {
    grid-area: karte;
  }
  .profil {
    grid-area: profil;
    padding-top: 0.75rem;
  }
  .text {
    grid-area: text;
    min-height: 0;
  }
  .eckdaten {
    margin-bottom: 0.75rem;
    padding-bottom: 0.75rem;
    border-bottom: 1px solid var(--linie);
    font-size: 1.3125rem;
  }
  .start {
    font-size: 1.1875rem;
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    /* Nebeneinander, weil eine flache, breite Karte nicht das ganze Tal zeigt */
    .uebersicht {
      flex-direction: row;
      gap: 1.5rem;
    }
    .uebersicht > :global(.lage) {
      width: 18rem;
    }
    .tour {
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      grid-template-rows: auto minmax(0, 1fr) 8rem;
      column-gap: 1.5rem;
    }
    header {
      margin-bottom: 0.75rem;
      font-size: 1.1875rem;
    }
    h2 {
      font-size: 1.875rem;
    }
  }
  @container seite (orientation: portrait) {
    .tour {
      grid-template: 'kopf' auto 'karte' 26rem 'profil' 10rem 'text' minmax(0, 1fr) / 100%;
    }
    header {
      --zeilen: 2;
    }
    .text {
      margin-top: 1.25rem;
    }
  }
  .trenner {
    flex: none;
    align-self: center;
    width: 6.75rem; /* so schmal wie sein Text: Bei zwei passenden Touren steht die dritte Karte noch ganz da */
    padding: 0 0.5rem;
    font-size: 1.1875rem;
    line-height: 1.3;
    color: var(--text-auf-boden-leise);
  }
</style>
