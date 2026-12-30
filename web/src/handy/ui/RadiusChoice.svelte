<script lang="ts">
  import { language } from '../../lib/language.svelte';
  import { RADIUS_WORDS, type eventRadius } from '../../lib/radius.svelte';

  /** Umkreis um das Haus: vier Stufen nebeneinander, jede breit genug für den Daumen */
  let { radius }: { radius: typeof eventRadius } = $props();

  const t = $derived(RADIUS_WORDS[language.current]);
</script>

<div role="group" aria-label={t.lang}>
  <p aria-hidden="true">{t.lang}</p>
  {#each radius.steps as km (km)}
    <button type="button" aria-label={t.stufe(km)} aria-pressed={km === radius.value} onclick={() => (radius.value = km)}>{km}&nbsp;km</button>
  {/each}
</div>

<style>
  div {
    display: grid;
    grid-template-columns: repeat(4, minmax(0, 1fr));
    gap: 0.4rem;
  }
  p {
    grid-column: 1 / -1;
    font-size: 0.9375rem;
    color: var(--text-leise);
  }
  button {
    min-height: 2.75rem;
    border: 1px solid var(--linie);
    border-radius: var(--radius);
    font-weight: 600;
    text-align: center;
  }
  button[aria-pressed='true'] {
    border-color: var(--farbe-akzent);
    background: var(--farbe-weiss);
    box-shadow: inset 0 -0.2rem 0 var(--farbe-akzent);
  }
</style>
