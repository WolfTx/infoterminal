<script lang="ts">
  import { language } from './language.svelte';
  import { marks } from './marks.svelte';
  import type { Stand } from './types';

  let { stand }: { stand: Stand | undefined } = $props();

  const T = { de: 'Vom Hotel zu bestätigen', it: 'In attesa di conferma dall’hotel', en: 'To be confirmed by the hotel' };
</script>

{#if marks.show && stand === 'offen'}
  <span class="marke">{T[language.current]}</span>
{/if}

<style>
  .marke {
    display: inline-block;
    margin-block: 0.3em 0.1em;
    padding: 0.15em 0.6em;
    border: 0.0625rem dashed var(--farbe-akzent);
    border-radius: 0.3em;
    background: var(--farbe-weiss);
    color: var(--farbe-akzent);
    font-family: var(--schrift-info);
    font-size: max(0.75em, var(--text-klein, 0.8125rem));
    font-weight: 600;
    line-height: 1.4;
    vertical-align: middle;
  }
</style>
