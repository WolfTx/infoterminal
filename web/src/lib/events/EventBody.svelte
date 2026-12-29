<script lang="ts">
  import { clock } from '../clock.svelte';
  import type { Occurrence } from '../events';
  import { capital } from '../format';
  import { language } from '../language.svelte';
  import { facts, foreignText, otherDates } from './words';

  /** Alles zu einer Veranstaltung außer Titel, Zeit, Ort und Veranstalter */
  let { item }: { item: Occurrence } = $props();

  const T = {
    de: {
      weitere: 'Weitere Termine', webseite: 'Einzelheiten stehen auf der Webseite.',
      veranstalter: 'Einzelheiten erfahren Sie beim Veranstalter.', rezeption: 'Mehr dazu erfahren Sie an der Rezeption.',
    },
    it: {
      weitere: 'Altre date', webseite: 'I dettagli sono sul sito web.',
      veranstalter: 'Per i dettagli si rivolga all’organizzatore.', rezeption: 'Per saperne di più chieda alla reception.',
    },
    en: {
      weitere: 'More dates', webseite: 'You will find the details on the website.',
      veranstalter: 'Please ask the organiser for details.', rezeption: 'Reception will be happy to tell you more.',
    },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);

  const event = $derived(item.event);
  const described = $derived(event.kurz !== null || event.absaetze.length > 0);
  const note = $derived(described && foreignText(event, lang));
  const known = $derived(facts(item, lang));
  const others = $derived(otherDates(item, lang, clock.now));
</script>

{#if note}<p class="leise">{capital(note)}</p>{/if}
{#if event.kurz}<p class="kurz" lang={event.textSprache}>{event.kurz}</p>{/if}
{#if known.length > 0}
  <dl>
    {#each known as fact (fact.label)}
      <div>
        <dt>{fact.label}</dt>
        <dd lang={fact.lang}>{fact.value}</dd>
      </div>
    {/each}
  </dl>
{/if}
{#if event.absaetze.length > 0}
  <div class="fliesstext" lang={event.textSprache}>
    {#each event.absaetze as paragraph}<p class={{ punkt: paragraph.startsWith('– ') }}>{paragraph}</p>{/each}
  </div>
{:else if !described}
  <p class="leise">{event.web ? t.webseite : event.veranstalter ? t.veranstalter : t.rezeption}</p>
{/if}
{#if others}<p class="weitere"><span class="leise">{t.weitere}:</span> {others}</p>{/if}

<style>
  p,
  dl,
  .fliesstext {
    margin-top: 1rem;
    overflow-wrap: anywhere;
  }
  .leise {
    color: var(--text-leise);
  }
  .kurz {
    font-weight: 550;
  }
  dl {
    border-bottom: 1px solid var(--linie);
    line-height: 1.35;
  }
  dl div {
    padding: 0.6em 0;
    border-top: 1px solid var(--linie);
  }
  dt {
    font-size: max(0.875em, var(--text-klein));
    color: var(--text-leise);
  }
  dd {
    font-weight: 600;
  }
  .weitere {
    font-variant-numeric: tabular-nums;
  }
  .punkt {
    padding-left: 1.1em;
    text-indent: -1.1em;
  }
  .punkt + .punkt {
    margin-top: 0.3em;
  }
</style>
