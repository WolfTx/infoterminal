<script lang="ts">
  import { onMount } from 'svelte';
  import { clock } from '../lib/clock.svelte';
  import { content } from '../lib/content.svelte';
  import { language } from '../lib/language.svelte';
  import { radiusIsNarrowed } from '../lib/radius.svelte';
  import { marks } from '../lib/marks.svelte';
  import { buildPath } from '../lib/route';
  import Safe from '../lib/Safe.svelte';
  import { LANGS } from '../lib/types';
  import { keepAwake } from './awake';
  import { config } from './config.svelte';
  import { deviceContent } from './device-content.svelte';
  import { device } from './device';
  import { heartbeat } from './heartbeat';
  import { idle } from './idle.svelte';
  import { navigation } from './navigation.svelte';
  import Night from './Night.svelte';
  import { keepOtherLanguages } from './other-languages';
  import { pages } from './pages';
  import Rest from './Rest.svelte';
  import { keepScale, NARROW, rootFontSize } from './scale';
  import { shell } from './shell.svelte';
  import { taps } from './taps';
  import StartGround from './start/StartGround.svelte';
  import StartSky from './start/StartSky.svelte';
  import { tv } from './tv.svelte';
  import Bar from './ui/Bar.svelte';
  import Closing from './ui/Closing.svelte';
  import Ground from './ui/Ground.svelte';
  import Header from './ui/Header.svelte';
  import { update } from './update.svelte';

  const T = {
    de: { fehlt: 'Die Inhalte lassen sich gerade nicht laden.', dann: 'Bitte fragen Sie an der Rezeption. Das Terminal versucht es weiter.' },
    it: { fehlt: 'Al momento i contenuti non si caricano.', dann: 'Si rivolga alla reception. Il terminale riprova.' },
    en: { fehlt: 'The information cannot be loaded right now.', dann: 'Please ask at reception. The terminal keeps trying.' },
  };
  const t = $derived(T[language.current]);

  const topic = $derived(navigation.route.topic);
  const Page = $derived(topic ? pages.get(topic) : undefined);
  const failed = $derived(content.failed || pages.failed);
  const level = $derived(topic === null ? 'start' : shell.strip ? 'auswahl' : 'leiste');

  /** Kartendaten schon im Leerlauf holen, damit die erste Karte sofort dasteht. Misslingt es, holt sie die Karte selbst. */
  async function prepareMap() {
    try {
      const { prepare } = await import('../lib/map/engine');
      await prepare();
    } catch (error) {
      console.warn('Karte nicht vorbereitet', error);
    }
  }

  let width = $state(0);
  let height = $state(0);

  onMount(() => clock.start());
  onMount(() => heartbeat(() => ({ pfad: buildPath(navigation.route), sprache: language.current, zustand: document.hidden ? 'verdeckt' : idle.mode })));
  onMount(() => update.start());
  onMount(() => taps.start());
  onMount(() => keepOtherLanguages(() => update.next !== null));
  $effect(() => {
    if (update.next && idle.unattended) update.proceed();
  });
  $effect(() => {
    if (topic) void pages.load(topic);
  });
  $effect(() => keepScale(device.inches, () => config.current.groesse));
  $effect(() => {
    const rem = rootFontSize({ width, height, inches: device.inches, factor: config.current.groesse });
    shell.narrow = width > height && width / rem < NARROW;
  });
  $effect(() => {
    marks.show = config.current.markierungen;
  });
  const night = $derived(idle.mode === 'nacht');
  $effect(() => (night ? undefined : keepAwake()));

  onMount(() => {
    void config.load();
    void content.loadAll(language.current);
    if (import.meta.env.PROD) void pages.loadAll().then(prepareMap);
    const timer = setInterval(() => {
      void config.load();
      void content.loadAll(language.current); // was schon da ist, wird nicht noch einmal geholt
      if (import.meta.env.PROD) void pages.loadAll();
    }, 60_000);
    return () => clearInterval(timer);
  });
  // Für den Betrieb ohne Netz: Die Hausseite holt das WLAN selbst, ist der Server dann weg, gilt dieser Stand.
  onMount(() => {
    const look = () => void deviceContent.load(LANGS);
    look();
    const timer = setInterval(look, 600_000);
    return () => clearInterval(timer);
  });

  $effect(() => {
    const { aktiv, streams, relais } = config.current.fernsehen;
    tv.setSources(aktiv && !night ? [streams[language.current], relais[language.current]] : []);
  });

  const rules = () => ({
    limit: shell.limit ?? config.current.zeitlimitSekunden,
    rest: config.current.ruhezustandMinuten * 60,
    hours: config.known ? config.current.betriebszeiten : undefined,
    pristine: navigation.isHome && language.current === 'de' && !radiusIsNarrowed(),
    fresh: device.kiosk && !idle.touched,
  });
  idle.resume(rules);
  onMount(() => idle.start(rules, () => navigation.reset()));
</script>

{#snippet missing()}
  <div class="fehlt">
    <h2>{t.fehlt}</h2>
    <p>{t.dann}</p>
  </div>
{/snippet}

<div class="seite" bind:clientWidth={width} bind:clientHeight={height}>
  {#if night}
    <!-- Nachts gibt es die Seite darunter nicht: Sie würde sonst weiter Abfahrten abfragen. -->
    <Night />
  {:else}
    <div class={['rahmen', { zweizeilig: shell.twoRows }]} style:--boden="var(--boden-{level})">
      <Header />
      <main>
        {#if topic === null}
          <StartSky />
        {:else if content.current && Page}
          {#key topic}
            <!-- Ein Fehler auf einer Seite darf nicht das ganze Terminal anhalten. -->
            <Safe name="Seite {topic}" failed={missing}>
              <Page id={navigation.route.id} />
            </Safe>
          {/key}
        {:else if failed}
          {@render missing()}
        {/if}
      </main>
      <Ground {level}>
        {#if topic === null}
          <StartGround />
        {:else}
          {#if shell.strip}
            <!-- Eigener Schutz je Seite: Nach einem Fehler bleibt er kurz leer, und die Auswahl der nächsten Seite soll sofort dastehen. -->
            {#key shell.strip}<Safe name="Auswahl">{@render shell.strip()}</Safe>{/key}
          {/if}
          <Bar />
        {/if}
      </Ground>
      {#if idle.remaining !== null}<Closing seconds={idle.remaining} />{/if}
    </div>
    {#if idle.mode === 'ruhe'}<Rest />{/if}
  {/if}
</div>

<style>
  /* Bis die App etwas zeichnet: Nach einem nächtlichen Neuladen blitzte sonst der helle Grund der Seite auf. */
  :global(#app:empty) {
    background: #000;
  }
  .seite {
    container: seite / size;
    height: 100%;
  }
  .rahmen {
    position: relative;
    display: flex;
    flex-direction: column;
    height: 100%;
    --kopf: 7.5rem;
    --kette: 2.25rem;
    --kette-start: 4.5rem;
    --leiste: 7.75rem;
    --boden-leiste: calc(var(--kette) + var(--leiste));
    --boden-auswahl: calc(var(--kette) + var(--leiste) + 11.5rem);
    /* Fußzeile der Startseite: so hoch wie das Logo von T-Wolf.it samt seinem Freiraum. Das wird nie schmaler als
       200 Pixel, in kleinen Fenstern wächst der Boden deshalb mit. */
    --fuss: max(7.3rem, 117px);
    --boden-start: calc(22.8rem + var(--fuss));
  }
  /* Kleines Gerät, quer (z. B. 10 Zoll) */
  @container seite (width < 92rem) and (orientation: landscape) {
    .rahmen {
      --rand: 1.75rem;
      --kopf: 5.5rem;
      --kette-start: 2.25rem;
      --leiste: 5.5rem;
      --boden-auswahl: calc(var(--kette) + var(--leiste) + 8.5rem);
      --boden-start: calc(16.45rem + var(--fuss));
    }
  }
  @container seite (orientation: portrait) {
    .rahmen {
      --boden-start: calc(37.7rem + var(--fuss));
    }
    .zweizeilig {
      --leiste: 13rem;
    }
  }
  main {
    flex: 1;
    min-height: 0;
  }
  .fehlt {
    display: grid;
    align-content: center;
    justify-items: center;
    gap: 1rem;
    height: 100%;
    text-align: center;
  }
  .fehlt h2 {
    font-size: var(--text-titel);
  }
  .fehlt p {
    font-size: var(--text-gross);
  }
</style>
