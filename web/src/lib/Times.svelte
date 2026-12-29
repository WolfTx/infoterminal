<script lang="ts">
  import { isShort } from './times';
  import type { Zeitangabe } from './types';

  /** Zeiten als Paare, z. B. „Frühstücksbuffet: 7:30 bis 10:00 Uhr“; mit `large` groß, wo man genau danach sucht */
  let { times, large = false }: { times: Zeitangabe[]; large?: boolean } = $props();
</script>

<dl>
  {#each times as { was, wann }}
    <div>
      <dt>{was}</dt>
      <dd class={{ gross: large && isShort(wann) }}>{wann}</dd>
    </div>
  {/each}
</dl>

<style>
  div {
    padding: 0.6em 0;
    border-top: 1px solid var(--linie);
  }
  div:last-child {
    border-bottom: 1px solid var(--linie);
  }
  dt {
    font-size: max(0.875em, var(--text-klein));
    color: var(--text-leise);
    line-height: 1.35;
  }
  dd {
    font-weight: 600;
    line-height: 1.35;
  }
  .gross {
    font-size: 1.667em;
    font-weight: 500;
    line-height: 1.2;
    text-wrap: balance;
  }
</style>
