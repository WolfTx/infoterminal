<script lang="ts">
  import { clock } from './clock.svelte';
  import { isoDay, shortDate, time } from './format';
  import { language } from './language.svelte';
  import { safe } from './safe';
  import type { Live } from './types';

  /**
   * „Stand 14:05, Verbindung unterbrochen“. Erscheint nur, wenn die Daten nicht frisch sind,
   * oder immer mit always, z. B. auf Themenseiten. by nennt dazu den Dienst, von dem sie stammen.
   */
  let { source, always = false, by }: { source: { live: Live<unknown> | null; stale: boolean }; always?: boolean; by?: string } = $props();

  const T = {
    de: { heute: 'Stand', frueher: 'Stand', weg: 'Verbindung\u00a0unterbrochen' },
    it: { heute: 'Dati delle', frueher: 'Dati del', weg: 'collegamento\u00a0interrotto' },
    en: { heute: 'As of', frueher: 'As of', weg: 'connection\u00a0lost' },
  };
  const t = $derived(T[language.current]);
  // Er steht meist neben den Bausteinen, die er betrifft, außerhalb ihres Schutzes. Ohne eigenen nähme er die ganze Seite mit.
  const when = $derived(
    safe('', () => {
      const stand = source.live?.stand;
      if (!stand) return '';
      const at = time(stand, language.current);
      return isoDay(stand) === isoDay(clock.now) ? `${t.heute} ${at}` : `${t.frueher} ${shortDate(stand, language.current)}, ${at}`;
    }),
  );
</script>

{#if when && (source.stale || always)}
  <p><span class={{ gestoert: source.stale }}>{when}{source.stale ? `, ${t.weg}` : ''}</span>{by ? `, ${by}` : ''}</p>
{/if}

<style>
  p {
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
  .gestoert {
    font-weight: 600;
    color: var(--stufe-behinderung);
  }
</style>
