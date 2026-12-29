<script lang="ts">
  import { HOUSE } from '../lib/house';
  import { onMount } from 'svelte';
  import { clock } from '../lib/clock.svelte';
  import { content } from '../lib/content.svelte';
  import Icon from '../lib/icons/Icon.svelte';
  import { language } from '../lib/language.svelte';
  import { telHref } from '../lib/phone';
  import PoweredBy from '../lib/PoweredBy.svelte';
  import { parentRoute, type Route } from '../lib/route';
  import Safe from '../lib/Safe.svelte';
  import Skyline from '../lib/Skyline.svelte';
  import { TOPIC_INFO } from '../lib/topics';
  import { LANGS, type Lang } from '../lib/types';
  import { pages } from './pages';
  import { phoneLinks } from './phone-links';
  import { router } from './router.svelte';
  import { settings } from './settings.svelte';
  import Start from './Start.svelte';
  import DemoNote from './ui/DemoNote.svelte';
  import Title from './ui/Title.svelte';

  const T = {
    de: { alle: 'Alle Themen', zurueck: 'Zurück', sprache: 'Sprache', fehlt: 'Die Seite lässt sich gerade nicht laden.', nochmal: 'Noch einmal versuchen', impressum: 'Impressum', datenschutz: 'Datenschutz', quellen: 'Quellen' },
    it: { alle: 'Tutti i temi', zurueck: 'Indietro', sprache: 'Lingua', fehlt: 'Al momento la pagina non si carica.', nochmal: 'Riprovi', impressum: 'Note legali', datenschutz: 'Privacy', quellen: 'Fonti' },
    en: { alle: 'All topics', zurueck: 'Back', sprache: 'Language', fehlt: 'The page cannot be loaded right now.', nochmal: 'Try again', impressum: 'Legal notice', datenschutz: 'Privacy', quellen: 'Sources' },
  };
  const NAMES: Record<Lang, string> = { de: 'Deutsch', it: 'Italiano', en: 'English' };
  const t = $derived(T[language.current]);
  const route = $derived(router.route);
  const above = $derived(parentRoute(route).topic);
  const Page = $derived(route.topic ? pages.get(route.topic) : undefined);
  const house = $derived(content.current?.haus.kontakt);

  /** Pause, bis ein gescheiterter Abruf von selbst wiederholt wird */
  const PAUSE = 15_000;
  const complete = $derived(content.has(route.lang) && (route.topic === null || Page !== undefined));
  /** Die Seite, für die zuletzt alles geholt wurde. Fehlt dort noch etwas, ist es gescheitert. */
  let tried = $state.raw<Route>();
  const failed = $derived(tried === route && !complete);

  async function load() {
    const wanted = route;
    await Promise.all([content.load(wanted.lang), wanted.topic && pages.load(wanted.topic)]);
    tried = wanted;
  }

  /** Nach einer Aktualisierung gibt es alte Programmteile nicht mehr, dann hilft nur Neuladen. Ohne Netz stünde danach gar nichts mehr da. */
  async function reload() {
    const answer = await fetch('/index.html', { method: 'HEAD', cache: 'no-store' }).catch(() => undefined);
    if (answer?.ok) location.reload();
  }

  async function again() {
    await load();
    if (!complete) await reload();
  }

  onMount(() => clock.start());
  onMount(() => void settings.load());
  $effect(() => void load());
  // Die Sprache wechselt erst, wenn die Inhalte da sind. Sonst stünden zwei Sprachen nebeneinander.
  $effect(() => {
    if (content.has(route.lang)) language.current = route.lang;
  });
  // Kommt das Netz zurück, geht es von selbst weiter.
  $effect(() => {
    if (!failed) return;
    const timer = setInterval(load, PAUSE);
    addEventListener('online', load);
    return () => {
      clearInterval(timer);
      removeEventListener('online', load);
    };
  });
</script>

{#snippet missing(retry: () => void)}
  <div class="fehlt" role="alert">
    <p>{t.fehlt}</p>
    <button type="button" onclick={retry}>{t.nochmal}</button>
  </div>
{/snippet}

{#snippet heading()}
  {#if route.topic}<Title title={TOPIC_INFO[route.topic].title[language.current]} />{/if}
{/snippet}

{#if settings.demo}<DemoNote />{/if}
<header>
  <a class="logo" href={router.href(null)}><img src="/logo/haus.svg" alt={HOUSE} width="120" height="60" /></a>
  <nav class="sprachen" aria-label={t.sprache}>
    {#each LANGS as lang (lang)}
      <a href={router.href(route.topic, route.id, lang)} {lang} hreflang={lang} aria-label={NAMES[lang]} aria-current={lang === (failed ? language.current : route.lang) ? 'true' : undefined}>{lang.toUpperCase()}</a>
    {/each}
  </nav>
</header>

<main {@attach phoneLinks}>
  {#if route.topic}
    <a class="zurueck" href={router.href(above)}><Icon name="arrow-left" />{route.id ? t.zurueck : above ? TOPIC_INFO[above].title[language.current] : t.alle}</a>
  {/if}
  {#if failed}
    {#if !Page}{@render heading()}{/if}
    {@render missing(again)}
  {/if}
  {#if !route.topic}
    <Start />
  {:else if content.current && Page}
    {#key `${route.topic}/${route.id}`}
      <Safe name="Seite {route.topic}">
        <Page id={route.id} />
        {#snippet failed()}{@render heading()}{@render missing(reload)}{/snippet}
      </Safe>
    {/key}
  {/if}
</main>

<footer>
  <div class="kette"><Skyline /></div>
  <div class="boden">
    {#if house}
      <address>
        <strong>{house.name}</strong><br />
        {house.strasse}, {house.plz} {house.ort}<br />
        <a href={telHref(house.telefon)}>{house.telefon}</a><br />
        <a href="mailto:{house.email}">{house.email}</a><br />
        <a href={house.web} target="_blank" rel="noopener">{house.web.replace(/^https?:\/\/(www\.)?/, '')}</a>
      </address>
    {/if}
    <p class="recht">
      <a href={router.href('impressum')}>{t.impressum}</a>
      <a href={router.href('datenschutz')}>{t.datenschutz}</a>
      <a href={router.href('quellen')}>{t.quellen}</a>
    </p>
    <div class="macher"><PoweredBy ground="dunkel" href="https://t-wolf.it" /></div>
  </div>
</footer>

<style>
  /* Bei großer Schrift passen Logo und Sprachen nicht nebeneinander. */
  header {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    justify-content: space-between;
    padding: 0.75rem var(--rand-spalte) 0.25rem;
  }
  .logo img {
    width: 7.5rem;
    height: auto;
  }
  .sprachen {
    display: flex;
    gap: 0.25rem;
  }
  .sprachen a {
    display: grid;
    place-items: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    border-radius: var(--radius);
    color: var(--text);
    font-weight: 600;
    text-decoration: none;
  }
  .sprachen a[aria-current] {
    background: var(--farbe-weiss);
    box-shadow: inset 0 0 0 0.125rem var(--farbe-akzent);
  }
  main {
    flex: 1;
    width: 100%;
    max-width: var(--seitenbreite);
    margin: 0 auto;
    padding: 0 var(--rand) 2.5rem;
  }
  .zurueck {
    display: inline-flex;
    align-items: center;
    gap: 0.4rem;
    min-height: 2.75rem;
    color: var(--text-leise);
    font-weight: 550;
    text-decoration: none;
  }
  .zurueck :global(svg) {
    width: 1.25rem;
    height: 1.25rem;
  }
  .fehlt {
    margin: 1rem 0 1.5rem;
    padding: 1rem 1.25rem 1.25rem;
    border-radius: var(--radius);
    background: var(--farbe-weiss);
  }
  .fehlt button {
    min-height: 2.75rem;
    margin-top: 0.75rem;
    padding: 0.5rem 1.25rem;
    border-radius: var(--radius);
    background: var(--farbe-akzent);
    color: #fff;
    font-weight: 600;
  }
  .kette {
    height: 2.75rem;
    margin-bottom: -1px;
  }
  .boden {
    --fokus: var(--farbe-gold);
    padding: 1.25rem var(--rand-spalte) calc(1.5rem + env(safe-area-inset-bottom));
    background: var(--farbe-boden);
    color: var(--text-auf-boden);
  }
  .boden a {
    color: inherit;
  }
  address {
    font-style: normal;
  }
  address a,
  .recht a {
    display: inline-flex;
    align-items: center;
    min-width: 2.75rem;
    min-height: 2.75rem;
    overflow-wrap: anywhere;
  }
  .recht {
    display: flex;
    flex-wrap: wrap;
    gap: 0 1.5rem;
    margin-top: 0.75rem;
  }
  /* Rechts und unten hat das Logo schon seinen eigenen Freiraum. */
  .macher {
    margin: 0 calc(-1 * var(--rand)) -1.5rem 0;
    font-size: var(--text-klein);
    color: var(--text-auf-boden-leise);
  }
  @media print {
    header nav,
    .zurueck,
    footer {
      display: none;
    }
  }
</style>
