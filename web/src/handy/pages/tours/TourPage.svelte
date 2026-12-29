<script lang="ts">
  import type { Snippet } from 'svelte';
  import { content } from '../../../lib/content.svelte';
  import Icon from '../../../lib/icons/Icon.svelte';
  import { language } from '../../../lib/language.svelte';
  import ElevationProfile from '../../../lib/map/ElevationProfile.svelte';
  import { tourMarkers, type Spot } from '../../../lib/map/model';
  import RouteMap from '../../../lib/map/RouteMap.svelte';
  import Photo from '../../../lib/Photo.svelte';
  import Access from '../../../lib/tours/Access.svelte';
  import Details from '../../../lib/tours/Details.svelte';
  import Figures from '../../../lib/tours/Figures.svelte';
  import { tourLines } from '../../../lib/tours/lines.svelte';
  import type { Notice } from '../../../lib/tours/notice';
  import TourNotice from '../../../lib/tours/TourNotice.svelte';
  import { offSeason, type ListedTour } from '../../../lib/tours/tours';
  import { tourKind, WORDS } from '../../../lib/tours/words';
  import ExternalLinks from '../../ui/ExternalLinks.svelte';
  import { router } from '../../router.svelte';
  import Title from '../../ui/Title.svelte';

  /** Eine Tour zum Mitnehmen: der Name, was man vor dem Losgehen wissen muss, dann der Rest. `report` führt zum Lawinenbericht. */
  let { entry, hint, report }: { entry: ListedTour; hint: Notice | null; report: Snippet } = $props();

  const T = {
    de: { gpx: 'GPX-Datei herunterladen', zweck: 'Die Strecke für Ihre Wander- oder Rad-App', karten: 'Startpunkt in Google Maps', komoot: 'Tour auf Komoot' },
    it: { gpx: 'Scarichi il file GPX', zweck: 'Il percorso per la Sua app da escursioni o da bici', karten: 'Punto di partenza su Google Maps', komoot: 'Itinerario su Komoot' },
    en: { gpx: 'Download GPX file', zweck: 'The route for your hiking or cycling app', karten: 'Starting point on Google Maps', komoot: 'Route on Komoot' },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const { tour } = $derived(entry);
  const line = $derived(tourLines.get(tour.id));
  const markers = $derived(tourMarkers(tour, line ?? undefined, content.current!.haus.kontakt, lang));
  let spot = $state<Spot | null>(null);

  const stop = $derived(tour.start.haltestelle?.halt);
  const links = $derived([
    { titel: t.karten, url: `https://www.google.com/maps/search/?api=1&query=${tour.start.lat},${tour.start.lon}` },
    ...(tour.komoot ? [{ titel: t.komoot, url: tour.komoot }] : []),
  ]);
</script>

<Title kicker={tourKind(tour, lang)} title={tour.titel} stand={tour.stand} />
<div class="hinweis">
  {#if hint}
    <TourNotice notice={hint}>
      {#each hint.more as paragraph (paragraph)}<p class="mehr">{paragraph}</p>{/each}
      {#if hint.level}{@render report()}{/if}
    </TourNotice>
  {:else}
    <p>{tour.kurz}</p>
  {/if}
</div>
<!-- Passt sie nicht zur Jahreszeit, steht die richtige schon im Hinweis. -->
{#if !offSeason(entry)}<p class="leise">{tour.saison.text}</p>{/if}
<div class="absatz"><Figures {tour} /></div>

<div class="karte">
  {#if line !== undefined}<RouteMap {lang} lines={line ? [{ id: tour.id, points: line.punkte, label: tour.titel }] : []} {markers} {spot} />{/if}
</div>
{#if line}
  <div class="profil"><ElevationProfile {lang} points={line.punkte} summit={tour.hoechsterPunkt} {markers} onhover={(place) => (spot = place)} /></div>
{:else if line === null}
  <p class="absatz">{WORDS[lang].ohneStrecke}</p>
{/if}

<a class="gpx" href="/touren/{tour.id}.{lang}.gpx" download="{tour.titel.replaceAll('\u00a0', ' ')}.gpx"><span class="symbol"><Icon name="download" stroke={2} /></span>{t.gpx}</a>
<p class="leise">{t.zweck}</p>
<div class="absatz"><ExternalLinks {links} /></div>

{#if content.image(tour.bild)}<div class="foto"><Photo id={tour.bild} sizes="(width < 46rem) 100vw, 46rem" credit /></div>{/if}
<div class="absatz">
  <Details {tour} links>
    <div class="start"><Access {tour} timetable={stop && router.href('fahrplaene', stop)} /></div>
  </Details>
</div>

<style>
  .hinweis {
    margin-top: 0.6rem;
  }
  .mehr {
    margin-top: 0.35rem;
  }
  .leise {
    margin-top: 0.35rem;
    font-size: 0.9375rem;
    color: var(--text-leise);
  }
  .absatz {
    margin-top: 1.25rem;
  }
  .karte,
  .foto {
    margin-top: 1.5rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .karte {
    height: 20rem;
  }
  /* Kann das Handy keine Karte zeichnen, steht hier ein Bild im Querformat. */
  .karte:has(:global(.standbild:not([hidden]))) {
    height: auto;
    aspect-ratio: 16 / 9;
  }
  .foto {
    height: 15rem;
  }
  .profil {
    height: 10rem;
    margin-top: 0.75rem;
  }
  .gpx {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.6em;
    min-height: 3.25rem;
    margin-top: 1.5rem;
    border-radius: var(--radius);
    background: var(--farbe-akzent);
    color: #fff;
    font-weight: 600;
    text-decoration: none;
  }
  .symbol {
    width: 1.35em;
    height: 1.35em;
  }
  .start {
    margin-bottom: 0.75rem;
  }
</style>
