<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import PoweredBy from '../../lib/PoweredBy.svelte';
  import { safe } from '../../lib/safe';
  import { avalanchesFrom } from '../../lib/weather/avalanche';
  import type { BahnStatus, Veranstaltung, Verkehrsmeldung, Wetter } from '../../lib/types';
  import { config } from '../config.svelte';
  import { navigation } from '../navigation.svelte';
  import Languages from '../ui/Languages.svelte';
  import Tile from '../ui/Tile.svelte';
  import { eventLine, liftLine, tourLine, trafficLine, weatherLine } from './lines';

  const T = {
    de: {
      wetter: 'Bergwetter und Livebild',
      termine: 'Im Tal und in der Umgebung',
      orte: (n: number) => (n === 1 ? 'Ein Ausflugsziel' : `${n} Ausflugsziele`),
      fahrplan: 'Bus, Bahn und Seilbahnen',
      guestpass: 'Bus und Bahn inklusive',
      verkehr: 'Straßen, Notruf, Pannendienst',
      haus: 'WLAN, Frühstück, Ausstattung',
      partner: 'Massagen im Haus, Reiten am Hof',
      vorfuehrung: 'Vorführversion',
      fernsehen: 'Fernsehen mit Ton',
      impressum: 'Impressum',
      datenschutz: 'Datenschutz',
      quellen: 'Quellen',
    },
    it: {
      wetter: 'Meteo in montagna e webcam',
      termine: 'In valle e nei dintorni',
      orte: (n: number) => (n === 1 ? 'Una meta da scoprire' : `${n} mete da scoprire`),
      fahrplan: 'Autobus, treni e funivie',
      guestpass: 'Autobus e treni inclusi',
      verkehr: 'Strade, emergenze, soccorso',
      haus: 'Wi-Fi, colazione, dotazione',
      partner: 'Massaggi in hotel, cavalli al maso',
      vorfuehrung: 'Versione dimostrativa',
      fernsehen: 'Televisione con audio',
      impressum: 'Note legali',
      datenschutz: 'Privacy',
      quellen: 'Fonti',
    },
    en: {
      wetter: 'Mountain weather and live view',
      termine: 'In the valley and nearby',
      orte: (n: number) => (n === 1 ? 'One place to visit' : `${n} places to visit`),
      fahrplan: 'Departures and cable cars',
      guestpass: 'Buses and trains included',
      verkehr: 'Roads, emergency, breakdown',
      haus: 'Wi-Fi, breakfast, facilities',
      partner: 'Massages here, riding at the farm',
      vorfuehrung: 'Demo version',
      fernsehen: 'TV with sound',
      impressum: 'Legal notice',
      datenschutz: 'Privacy',
      quellen: 'Sources',
    },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const weather = useLive<Wetter>(() => `/api/wetter?sprache=${language.current}`, 600);
  const events = useLive<Veranstaltung[]>(() => `/api/veranstaltungen?sprache=${language.current}`, 120);
  const traffic = useLive<Verkehrsmeldung[]>(() => `/api/verkehr?sprache=${language.current}`, 300);
  const lifts = useLive<BahnStatus[]>(() => `/api/bahnen?sprache=${language.current}`, 900);

  // Ohne Kacheln käme niemand weiter. Deshalb ist jede Angabe aus Live-Daten einzeln abgesichert.
  const danger = $derived(avalanchesFrom(weather, clock.now));
  /** Morgens steht hier zuerst der Stand von gestern. Bis der neue da ist, gilt er als alt. */
  const roads = $derived(safe(undefined, () => traffic.live && trafficLine(traffic.live, traffic.stale || traffic.loading, clock.now, lang)));
  const tours = $derived(content.current?.touren ?? []);
  const places = $derived(content.current?.sehenswertes.length ?? 0);
</script>

<div class="kacheln">
  <Tile topic="wetter" line={safe(t.wetter, () => weatherLine(weather.data, danger, clock.now, lang))} />
  <!-- Ohne Stand fehlen die Termine der Region. Der nächste des Hauses ist dann nicht unbedingt der nächste. -->
  <Tile topic="veranstaltungen" line={safe(t.termine, () => (events.live?.stand ? eventLine(events.data ?? [], clock.now, lang) : undefined))} />
  <Tile topic="wandern" line={safe(undefined, () => tourLine(tours, 'wandern', danger, clock.now, lang))} />
  <Tile topic="radfahren" line={safe(undefined, () => tourLine(tours, 'rad', danger, clock.now, lang))} />
  <Tile topic="sehenswertes" line={places > 0 ? t.orte(places) : undefined} />
  <Tile topic="fahrplaene" line={safe(t.fahrplan, () => liftLine(lifts.data ?? [], lifts.stale || lifts.loading, lang))} />
  <Tile topic="guestpass" line={t.guestpass} />
  <Tile topic="verkehr" line={roads?.text ?? t.verkehr} alert={roads?.closed} />
  <Tile topic="haus" line={t.haus} />
  <Tile topic="kosmetik" title={'Alpenstudio\u00a0· Reiterhof'} line={t.partner} />
</div>

<footer>
  <div class="mehr">
    {#if config.current.fernsehen.aktiv}
      <button type="button" onclick={() => navigation.go('fernsehen')}>{t.fernsehen}</button>
    {/if}
    <button type="button" onclick={() => navigation.go('impressum')}>{t.impressum}</button>
    <button type="button" onclick={() => navigation.go('datenschutz')}>{t.datenschutz}</button>
    <button type="button" onclick={() => navigation.go('quellen')}>{t.quellen}</button>
  </div>
  <Languages onGround />
  <div class="macher"><PoweredBy ground="dunkel" before={config.current.demo ? `${t.vorfuehrung} · ` : ''} /></div>
</footer>

<style>
  .kacheln {
    flex: 1;
    min-height: 0;
    display: grid;
    grid-template-columns: repeat(5, minmax(0, 1fr));
    grid-auto-rows: minmax(0, 1fr);
    gap: 1rem 1.25rem;
    padding: 0.5rem var(--rand) 0;
  }
  footer {
    flex: none;
    display: grid;
    grid-template-columns: 1fr auto 1fr;
    align-items: center;
    /* So hoch wie das Logo von T-Wolf.it samt seinem Freiraum */
    height: 7.3rem;
    padding: 0 var(--rand);
    font-size: var(--text-klein);
  }
  .mehr {
    display: flex;
    margin-left: -1rem;
  }
  .mehr button {
    height: 3rem;
    min-width: 4rem;
    padding: 0 1rem;
    white-space: nowrap;
    text-decoration: underline;
    text-decoration-color: rgb(198 210 223 / 0.45);
    text-underline-offset: 0.3em;
  }
  .mehr button,
  .macher {
    color: var(--text-auf-boden-leise);
  }
  /* Den Freiraum rechts vom Logo gibt schon der Seitenrand. */
  .macher {
    --umbruch: nowrap;
    justify-self: end;
    margin-right: -2.3rem;
    text-align: right;
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .kacheln {
      gap: 0.75rem;
      padding-top: 0.25rem;
    }
    footer {
      font-size: 1rem;
    }
    .macher {
      margin-right: calc(-1 * var(--rand));
    }
    .mehr {
      margin-left: -0.625rem;
    }
    .mehr button {
      padding: 0 0.625rem;
    }
  }
  @container seite (orientation: portrait) {
    .kacheln {
      grid-template-columns: repeat(2, minmax(0, 1fr));
      gap: 1rem 1.25rem;
    }
    /* Nebeneinander reicht die Breite nicht. */
    footer {
      grid-template: 'sprachen macher' 7.3rem 'mehr mehr' 3rem / auto 1fr;
      height: auto;
    }
    footer > :global(.sprachen) {
      grid-area: sprachen;
      margin-left: -0.75rem;
    }
    .mehr {
      grid-area: mehr;
    }
  }
</style>
