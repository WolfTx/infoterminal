<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import { isoDay, number } from '../../lib/format';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import RouteMap from '../../lib/map/RouteMap.svelte';
  import Photo from '../../lib/Photo.svelte';
  import { distance, ICON, later, listPlaces, overviewMarkers, visitInfo, wayMarkers } from '../../lib/places/places';
  import Times from '../../lib/Times.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import NumberBadge from '../../lib/NumberBadge.svelte';
  import { notice } from '../../lib/tours/notice';
  import TourNotice from '../../lib/tours/TourNotice.svelte';
  import { TOPIC } from '../../lib/tours/tours';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import { router } from '../router.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { tour: 'Zur Tour', lage: 'Lage', route: 'Route in Google Maps', kontakt: 'Kontakt' },
    it: { tour: 'All’itinerario', lage: 'Posizione', route: 'Indicazioni stradali su Google Maps', kontakt: 'Contatti' },
    en: { tour: 'To the route', lage: 'Location', route: 'Directions on Google Maps', kontakt: 'Contact' },
  };
  const t = $derived(T[language.current]);

  const today = $derived(isoDay(clock.now));
  const list = $derived(listPlaces(content.current!.sehenswertes, content.current!.touren, today));
  const house = $derived(content.current!.haus.kontakt);
  const current = $derived(list.find((entry) => entry.place.id === id));
  const place = $derived(current?.place);
  const way = $derived(current?.way);
  const hint = $derived(way && notice(way, null, clock.now, language.current));
</script>

{#if place}
  <Title kicker="{place.ort}{place.hoehe ? `, ${number(place.hoehe, language.current)}\u00a0m` : ''}" title={place.titel} stand={place.stand} />
  {#if hint}
    <div class="hinweis">
      <TourNotice notice={hint}>{#each hint.more as paragraph (paragraph)}<p>{paragraph}</p>{/each}</TourNotice>
    </div>
  {/if}
  {#if content.image(place.bild)}<div class="foto"><Photo id={place.bild} sizes="(width < 46rem) 100vw, 46rem" credit eager /></div>{/if}
  <div class="absatz"><Times times={visitInfo(place, ['anreise', 'oeffnung', 'eintritt', 'hinweise'], language.current)} /></div>
  <div class="fliesstext absatz">{@html place.textHtml}</div>
  {#if way}
    {const topic = $derived(TOPIC[way.tour.art])}
    <LinkList items={[{ href: router.href(topic, way.tour.id), title: t.tour, line: way.tour.titel, icon: TOPIC_INFO[topic].icon }]} />
  {/if}
  <Section title={t.lage}>
    <div class="karte"><RouteMap lang={language.current} lines={[]} markers={wayMarkers(place, house)} /></div>
    <div class="absatz"><ExternalLinks links={[{ titel: t.route, url: `https://www.google.com/maps/dir/?api=1&destination=${place.lat},${place.lon}` }]} /></div>
  </Section>
  {#if place.kontakt}<Section title={t.kontakt}><Contact contact={place.kontakt} links /></Section>{/if}
{:else}
  <Title title={TOPIC_INFO.sehenswertes.title[language.current]} />
  <div class="karte absatz"><RouteMap lang={language.current} lines={[]} markers={overviewMarkers(list, house)} onselect={(target) => router.go('sehenswertes', target)} /></div>
  <ul>
    {#each list as entry (entry.place.id)}
      {const item = $derived(entry.place)}
      <li>
        <a href={router.href('sehenswertes', item.id)}>
          <span class="kachel">
            {#if content.image(item.bild)}<Photo id={item.bild} sizes="6rem" decorative />{:else}<Icon name={ICON[item.art]} stroke={1.5} />{/if}
            <NumberBadge number={entry.number} quiet={!entry.fits} />
          </span>
          <span class="worte">
            <!-- „Wieder ab April“ rutscht als Ganzes in die nächste Zeile. -->
            <span class="kurzwort">{[distance(item, language.current), later(entry, language.current)?.replaceAll(' ', '\u00a0')].filter(Boolean).join(' · ')}</span>
            <span class="titel">{item.titel}</span>
            <span class="zeile">{item.kurz}</span>
          </span>
          <span class="pfeil"><Icon name="chevron-right" /></span>
        </a>
      </li>
    {/each}
  </ul>
{/if}

<style>
  .hinweis {
    margin-top: 0.6rem;
  }
  .foto {
    height: 15rem;
    margin-top: 1rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .absatz {
    margin-top: 1rem;
  }
  .karte {
    height: 18rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
  ul {
    margin-top: 1.25rem;
  }
  li a {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.875rem;
    padding: 0.7rem 0;
    border-top: 1px solid var(--linie);
    color: var(--text);
    text-decoration: none;
  }
  li:last-child a {
    border-bottom: 1px solid var(--linie);
  }
  .kachel {
    flex: none;
    position: relative;
    display: grid;
    place-items: center;
    width: 6rem;
    height: 5rem;
    border-radius: 0.375rem;
    background: var(--farbe-grund-tief);
    color: var(--farbe-gruen);
    font-size: 0.875rem;
    overflow: hidden;
  }
  /* unter der Nummer hervorgerückt */
  .kachel > :global(svg) {
    width: 2rem;
    height: 2rem;
    margin: 0.9rem 0 0 1.2rem;
  }
  .worte {
    flex: 1 1 7rem; /* bei großer Schrift unter dem Bild, daneben wäre zu wenig Platz */
    min-width: 0;
    display: grid;
    line-height: 1.35;
    overflow-wrap: anywhere;
  }
  .kurzwort {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  .titel {
    font-size: 1.125rem;
    font-weight: 600;
  }
  .zeile {
    font-size: 0.9375rem;
    color: var(--text-leise);
  }
  .pfeil {
    flex: none;
    width: 1rem;
    height: 1rem;
    margin-left: -0.375rem;
    color: var(--text-leise);
  }
  /* Auf schmalen Handys braucht der Text den Platz. */
  @media (width < 24rem) {
    .kachel {
      width: 4.5rem;
      height: 4.5rem;
    }
  }
</style>
