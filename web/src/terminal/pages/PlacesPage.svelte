<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import { isoDay, number } from '../../lib/format';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import RouteMap from '../../lib/map/RouteMap.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import Photo from '../../lib/Photo.svelte';
  import { distance, ICON, later, listPlaces, overviewMarkers, visitInfo, wayMarkers } from '../../lib/places/places';
  import Times from '../../lib/Times.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import { notice } from '../../lib/tours/notice';
  import TourNotice from '../../lib/tours/TourNotice.svelte';
  import { TOPIC } from '../../lib/tours/tours';
  import { navigation } from '../navigation.svelte';
  import { shell } from '../shell.svelte';
  import Card from '../ui/Card.svelte';
  import Page from '../ui/Page.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: {
      auswahl: 'Sehenswertes',
      titel: 'Ziele rund ums Martelltal',
      tippen: 'Tippen Sie auf eine Nummer, um zu sehen, was es dort gibt und wie Sie hinkommen.',
      pause: 'Ziele mit weißer Nummer haben zu dieser Jahreszeit geschlossen oder passen nicht dazu.',
      tour: 'Zur Tour',
    },
    it: {
      auswahl: 'Da vedere',
      titel: 'Mete in Val\u00a0Martello e dintorni',
      tippen: 'Tocchi un numero per sapere che cosa c’è da vedere e come arrivarci.',
      pause: 'Le mete con il numero bianco in questa stagione sono chiuse o non adatte.',
      tour: 'All’itinerario',
    },
    en: {
      auswahl: 'Places to see',
      titel: 'Places in and around the Martell Valley',
      tippen: 'Tap a number to find out what there is to see and how to get there.',
      pause: 'Places with a white number are closed or not suitable at this time of year.',
      tour: 'To the route',
    },
  };
  const t = $derived(T[language.current]);

  const today = $derived(isoDay(clock.now));
  const list = $derived(listPlaces(content.current!.sehenswertes, content.current!.touren, today));
  const house = $derived(content.current!.haus.kontakt);
  const current = $derived(list.find((entry) => entry.place.id === id));
  const place = $derived(current?.place);
  const way = $derived(current?.way);
  const hint = $derived(way && notice(way, null, clock.now, language.current));

  /** Aus der Übersicht führt der Weg tiefer hinein, zwischen den Orten nur hin und her: „Zurück“ zeigt immer die Karte. */
  const open = (target: string) => (place ? navigation.replace('sehenswertes', target) : navigation.go('sehenswertes', target));
</script>

<Page tools={way ? tools : undefined}>
  {#if place}
    <article>
      <div class="bild">
        {#if content.image(place.bild)}
          <Photo id={place.bild} sizes="45vw" credit eager />
        {:else}
          <RouteMap terminal interactive={false} lang={language.current} lines={[]} markers={wayMarkers(place, house)} />
        {/if}
      </div>
      <ScrollArea>
        <div class="text">
          <p class="vorzeile">{place.ort}{place.hoehe ? `, ${number(place.hoehe, language.current)}\u00a0m` : ''}</p>
          <h2>{place.titel}</h2>
          <OpenMark stand={place.stand} />
          {#if hint}
            <div class="hinweis">
              <TourNotice notice={hint}>{#each hint.more as paragraph (paragraph)}<p>{paragraph}</p>{/each}</TourNotice>
            </div>
          {/if}
          <!-- Wie man hinkommt, zählt vor der Geschichte. -->
          <div class="anreise"><Times times={visitInfo(place, ['anreise', 'hinweise'], language.current)} /></div>
          <div class="fliesstext">{@html place.textHtml}</div>
        </div>
      </ScrollArea>
    </article>
  {:else}
    <div class="bild"><RouteMap terminal lang={language.current} lines={[]} markers={overviewMarkers(list, house)} onselect={open} /></div>
  {/if}

  {#snippet side()}
    {#if place}
      <!-- Von den Kontaktdaten nur die Nummer: Mehr passt nicht über den QR-Code, und dort steht alles. -->
      <div class="neben"><Times times={visitInfo(place, ['oeffnung', 'eintritt', 'telefon'], language.current)} /></div>
    {:else}
      <h2>{t.titel}</h2>
      <p class="tippen">{t.tippen}</p>
      {#if list.some(({ fits }) => !fits)}<p class="tippen">{t.pause}</p>{/if}
    {/if}
  {/snippet}

  {#snippet strip()}
    <Strip label={t.auswahl} current={id}>
      {#each list as entry (entry.place.id)}
        {const item = $derived(entry.place)}
        <!-- Auf kleinen Geräten sind die Karten niedriger: Neben „Wieder ab April“ ist dort nur für zwei Zeilen Titel Platz. -->
        <Card
          width={shell.narrow ? '26rem' : '24rem'}
          tag={later(entry, language.current)}
          title={item.titel}
          line={distance(item, language.current)}
          photo={content.image(item.bild) && item.bild}
          icon={ICON[item.art]}
          number={entry.number}
          quiet={!entry.fits}
          current={entry === current}
          onclick={() => open(item.id)}
        />
      {/each}
    </Strip>
  {/snippet}
</Page>

{#snippet tools()}
  {#if way}
    {const topic = $derived(TOPIC[way.tour.art])}
    <button type="button" class="knopf" onclick={() => navigation.go(topic, way.tour.id)}><Icon name={TOPIC_INFO[topic].icon} />{t.tour}</button>
  {/if}
{/snippet}

<style>
  article {
    display: grid;
    grid-template: minmax(0, 1fr) / minmax(0, 42fr) minmax(0, 40fr);
    gap: 2.5rem;
    height: 100%;
  }
  .bild {
    height: 100%;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .text {
    padding: 0.25rem 0 1.5rem;
    text-wrap: pretty;
  }
  .vorzeile {
    margin-bottom: 0.25rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  h2 {
    font-size: 2.5rem;
  }
  .hinweis {
    margin-top: 0.6rem;
  }
  .anreise,
  .fliesstext {
    margin-top: 1.25rem;
  }
  .neben {
    font-size: 1.1875rem;
    text-wrap: pretty;
  }
  .tippen {
    margin-top: 0.75rem;
    text-wrap: pretty;
  }
  @container seite (width < 92rem) {
    article {
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      gap: 1.5rem;
    }
    .text {
      font-size: 1.3125rem;
    }
    h2 {
      font-size: 1.875rem;
    }
  }
  @container seite (orientation: portrait) {
    article {
      grid-template: minmax(0, 1fr) minmax(0, 1fr) / minmax(0, 1fr);
    }
  }
</style>
