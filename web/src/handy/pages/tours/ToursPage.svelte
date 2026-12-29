<script lang="ts">
  import { clock } from '../../../lib/clock.svelte';
  import { content } from '../../../lib/content.svelte';
  import { language } from '../../../lib/language.svelte';
  import { useLive } from '../../../lib/live.svelte';
  import { houseMarker } from '../../../lib/map/model';
  import RouteMap from '../../../lib/map/RouteMap.svelte';
  import { TOPIC_INFO } from '../../../lib/topics';
  import AvalancheNote from '../../../lib/tours/AvalancheNote.svelte';
  import { overviewLines, tourLines } from '../../../lib/tours/lines.svelte';
  import { monthOf } from '../../../lib/season';
  import { notice } from '../../../lib/tours/notice';
  import { listTours, offSeason, TOPIC } from '../../../lib/tours/tours';
  import { summary, WORDS } from '../../../lib/tours/words';
  import type { TourArt, Wetter } from '../../../lib/types';
  import { avalanchesFrom } from '../../../lib/weather/avalanche';
  import Stand from '../../../lib/Stand.svelte';
  import { router } from '../../router.svelte';
  import ExternalLinks from '../../ui/ExternalLinks.svelte';
  import Section from '../../ui/Section.svelte';
  import Title from '../../ui/Title.svelte';
  import TourList from './TourList.svelte';
  import TourPage from './TourPage.svelte';

  /** Wandern und Radfahren: alle Touren auf Karte und Liste, mit `id` die einzelne Tour */
  let { art, id }: { art: TourArt; id: string | null } = $props();

  const T = {
    de: { lawinen: 'Zum Lawinenbericht', mehr: 'Mehr Touren der Ferienregion auf Komoot' },
    it: { lawinen: 'Bollettino valanghe', mehr: 'Altri itinerari dell’area vacanze su Komoot' },
    en: { lawinen: 'Go to the avalanche report', mehr: 'More routes in the holiday region on Komoot' },
  };
  /** Profil des Tourismusvereins Latsch-Martell mit Wander- und Radtouren */
  const KOMOOT = 'https://www.komoot.com/user/latsch';
  const lang = $derived(language.current);
  const topic = $derived(TOPIC[art]);

  const weather = useLive<Wetter>(() => `/api/wetter?sprache=${lang}`, 900);
  const danger = $derived(avalanchesFrom(weather, clock.now));
  const month = $derived(monthOf(clock.now));
  const tours = $derived(listTours(content.current!.touren, art, month, danger));
  const current = $derived(tours.find(({ tour }) => tour.id === id));
  const { title, text } = $derived(summary(tours, month, lang));
  const now = $derived(tours.filter((entry) => !offSeason(entry)));
  const later = $derived(tours.filter(offSeason));

  $effect(() => void tourLines.load(current ? [current.tour.id] : tours.map(({ tour }) => tour.id)));
  const loaded = $derived(tours.every(({ tour }) => tourLines.get(tour.id) !== undefined));
</script>

{#snippet report()}<a class="bericht" href={router.href('wetter', 'lawinen')}>{T[lang].lawinen}</a>{/snippet}

{#if current}
  <TourPage entry={current} hint={notice(current, danger, clock.now, lang)} {report} />
{:else}
  <Title title={TOPIC_INFO[topic].title[lang]} />
  {#if art === 'wandern' && danger}
    <div class="lawinen">
      <AvalancheNote report={danger}><Stand source={weather} /></AvalancheNote>
      {#if danger !== 'unbekannt'}{@render report()}{/if}
    </div>
  {/if}
  {#if tours.length > 0}
    <div class="karte">
      {#if loaded}<RouteMap {lang} lines={overviewLines(tours)} markers={[houseMarker(content.current!.haus.kontakt)]} onselect={(tour) => router.go(topic, tour)} />{/if}
    </div>
  {/if}
  <Section {title}>
    {#if text}<p class="satz">{text}</p>{/if}
    {#if now.length > 0}<TourList entries={now} {topic} />{/if}
  </Section>
  {#if later.length > 0}<Section title={WORDS[lang].spaeter}><TourList entries={later} {topic} /></Section>{/if}
  <div class="mehr"><ExternalLinks links={[{ titel: T[lang].mehr, url: KOMOOT }]} /></div>
{/if}

<style>
  .lawinen {
    margin-top: 1.25rem;
    font-size: 1rem;
  }
  .bericht {
    display: inline-flex;
    align-items: center;
    min-height: 2.75rem;
  }
  .satz:not(:last-child) {
    margin-bottom: 1rem;
  }
  .mehr {
    margin-top: 2rem;
  }
  .karte {
    height: 20rem;
    margin-top: 1.25rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
</style>
