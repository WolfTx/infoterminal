<script lang="ts">
  import { LANGS, type Inhalte, type Lang, type TourLinie } from '../types';
  import ElevationProfile from './ElevationProfile.svelte';
  import { houseMarker, tourMarkers, type MapLine, type MapMarker, type ProfileSpot } from './model';
  import RouteMap from './RouteMap.svelte';

  let { contents, lines, view, terminal, initialLang }: { contents: Record<Lang, Inhalte>; lines: TourLinie[]; view: string; terminal: boolean; initialLang: Lang } = $props();

  // svelte-ignore state_referenced_locally
  let lang = $state(initialLang);
  let selected = $state<string | null>(null);
  let shown = $state(true);
  let spot = $state<ProfileSpot | null>(null);

  const house = $derived(contents[lang].haus.kontakt);
  const title = (id: string) => contents[lang].touren.find((tour) => tour.id === id)?.titel ?? id;

  const overview = $derived<MapLine[]>(lines.map(({ id, punkte }, i) => ({ id, points: punkte, number: i + 1, label: title(id), selected: id === selected })));
  const places = $derived<MapMarker[]>(contents[lang].sehenswertes.map(({ id, titel, lat, lon }, i) => ({ id, kind: 'ort', label: titel, lat, lon, number: i + 1, selected: id === selected })));
  const tour = $derived(contents[lang].touren.find(({ id }) => id === lines[0]?.id));
  const single = $derived<MapLine[]>(lines[0] ? [{ id: lines[0].id, points: lines[0].punkte }] : []);
  const markers = $derived(tour ? tourMarkers(tour, lines[0], house, lang) : [houseMarker(house)]);
</script>

<main class={[view, { terminal }]}>
  {#if view === 'standbild'}
    <!-- 1600 Pixel breit, gezeichnet wie auf einem Handy mit dreifacher Dichte: So bleibt das Bild auch dort lesbar. -->
    <RouteMap {lang} lines={single} {markers} terminal interactive={false} scale={3} padding={5} />
  {:else}
    <nav>
      {#each LANGS as l (l)}<button type="button" onclick={() => (lang = l)}>{l}</button>{/each}
      <button type="button" onclick={() => (shown = !shown)}>Karte an/aus</button>
      <output>{selected ?? ''}</output>
    </nav>
    <div class="feld">
      {#if shown}
        {#if view === 'tour'}
          <RouteMap {lang} lines={single} {markers} {terminal} {spot} />
        {:else if view === 'orte'}
          <RouteMap {lang} lines={[]} markers={[...places, houseMarker(house)]} {terminal} onselect={(id) => (selected = id)} />
        {:else}
          <RouteMap {lang} lines={overview} markers={[houseMarker(house)]} {terminal} onselect={(id) => (selected = id)} />
        {/if}
      {/if}
    </div>
    {#if view === 'tour' && lines[0]}
      <div class="unten"><ElevationProfile {lang} points={lines[0].punkte} summit={tour?.hoechsterPunkt} {markers} {terminal} onhover={(place) => (spot = place)} /></div>
    {/if}
  {/if}
</main>

<style>
  main {
    display: grid;
    grid-template-rows: auto minmax(0, 1fr) auto;
    height: 100vh;
    font-size: 1rem;
  }
  /* etwa so breit wie später auf der Tourseite */
  .terminal .feld,
  .unten {
    width: 100%;
    max-width: 76rem;
  }
  .unten {
    height: 13rem;
    padding: 0.75rem 1rem 0;
  }
  main:not(.terminal) .unten {
    height: 11rem;
  }
  .standbild {
    grid-template-rows: minmax(0, 1fr);
  }
  /* Die Quelle nennt die Seite, die das Bild zeigt. Darin wäre sie am Handy zu klein und stünde doppelt da. */
  .standbild :global(.quelle) {
    display: none;
  }
  nav {
    display: flex;
    gap: 1rem;
    padding: 0.5rem 1rem;
  }
  nav button {
    padding: 0.5rem 1rem;
    border: 1px solid var(--linie);
  }
  main:not(.terminal) {
    grid-template-rows: auto 22rem auto;
    align-content: start;
    height: 140vh;
  }
</style>
