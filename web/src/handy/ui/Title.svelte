<script lang="ts">
  import { language } from '../../lib/language.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import type { Stand } from '../../lib/types';
  import { router } from '../router.svelte';
  import { windowTitle } from '../window-title';

  /** Überschrift der Seite mit einer Zeile davor und dem Hinweis auf offene Angaben. Sie steht auch im Titel des Fensters. */
  let {
    title,
    lang,
    kicker,
    stand,
  }: { title: string; /** falls der Titel nur in einer Sprache vorliegt */ lang?: string | undefined; kicker?: string | undefined; stand?: Stand | undefined } = $props();

  /**
   * Nach einem Seitenwechsel beginnen Vorleseprogramm und Tastatur bei der neuen Überschrift, sonst
   * erführe ein Gast, der nichts sieht, nichts davon. Kommt sie erst später, weil noch etwas lädt,
   * und hat er inzwischen etwas anderes angesteuert, bleibt er dort.
   */
  function takeFocus(heading: HTMLElement) {
    if (router.moved && document.activeElement === document.body) heading.focus({ preventScroll: true });
  }
</script>

<svelte:head><title>{windowTitle(title, router.route.topic, language.current)}</title></svelte:head>

{#if kicker}<p>{kicker}</p>{/if}
<h1 {lang} tabindex="-1" {@attach takeFocus}>{title}</h1>
<OpenMark {stand} />

<style>
  p {
    margin-top: 0.5rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  h1 {
    margin-top: 0.15rem;
    font-size: var(--text-titel);
    hyphens: auto;
    outline: none;
  }
</style>
