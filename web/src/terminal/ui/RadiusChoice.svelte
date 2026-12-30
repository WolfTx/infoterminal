<script lang="ts">
  import { language } from '../../lib/language.svelte';
  import { RADIUS_WORDS, type eventRadius } from '../../lib/radius.svelte';

  /** Umkreis in der Bodenleiste: vier Stufen in einer Schaltfläche, darüber, was die Zahlen heißen */
  let { radius, onchoose }: { radius: typeof eventRadius; onchoose?: () => void } = $props();

  const t = $derived(RADIUS_WORDS[language.current]);
  function choose(km: number) {
    radius.value = km;
    onchoose?.();
  }
</script>

<div class="umkreis" role="group" aria-label={t.lang}>
  <span class="was" aria-hidden="true">{t.knapp}</span>
  {#each radius.steps as km (km)}
    <button type="button" aria-label={t.stufe(km)} aria-pressed={km === radius.value} onclick={() => choose(km)}>{km}</button>
  {/each}
</div>

<style>
  .umkreis {
    position: relative;
    flex: none;
    display: flex;
    height: 4.75rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-grund);
    color: var(--text);
    overflow: hidden;
  }
  .was {
    position: absolute;
    inset: 0.45rem 0 auto;
    font-size: var(--text-klein);
    line-height: 1.2;
    text-align: center;
    color: var(--text-leise);
    pointer-events: none;
  }
  button {
    width: 4.9rem;
    padding-top: 1.5rem;
    font-size: 1.5rem;
    font-weight: 600;
    line-height: 1.2;
    text-align: center;
    font-variant-numeric: tabular-nums;
  }
  button + button {
    border-left: 1px solid var(--linie);
    border-image: linear-gradient(transparent 45%, var(--linie) 45% 88%, transparent 88%) 0 0 0 1;
  }
  button:active {
    background: var(--farbe-weiss);
  }
  /* Der Strich allein trägt die Auswahl, auch für den, der die Farben nicht unterscheidet. */
  button[aria-pressed='true'] {
    background: linear-gradient(var(--farbe-weiss), var(--farbe-weiss)) 0 100% / 100% 3rem no-repeat;
    box-shadow: inset 0 -0.35rem 0 var(--farbe-akzent);
    color: var(--farbe-akzent);
    font-weight: 700;
  }
  @container seite (width < 92rem) {
    .umkreis {
      height: 3.75rem;
    }
    .was {
      inset-block-start: 0.25rem;
      font-size: 1rem;
    }
    button {
      width: 3.6rem;
      padding-top: 1.15rem;
      font-size: 1.25rem;
    }
    button[aria-pressed='true'] {
      background-size: 100% 2.3rem;
    }
  }
</style>
