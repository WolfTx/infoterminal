<script lang="ts">
  import type { Fact } from './rooms';

  /** Kennzahlen nebeneinander: „2–4 Personen“, „22 m² Größe“ */
  let { facts }: { facts: Fact[] } = $props();
</script>

{#if facts.length > 0}
  <dl>
    {#each facts as { value, label } (label)}
      <div>
        <dt>{label}</dt>
        <dd>{value}</dd>
      </div>
    {/each}
  </dl>
{/if}

<style>
  dl {
    display: flex;
    flex-wrap: wrap;
    gap: 0.5rem 2.25rem;
    margin: 1.25rem 0 0;
  }
  div {
    display: flex;
    flex-direction: column-reverse;
  }
  dt {
    font-size: 0.8em;
    color: var(--text-leise);
  }
  dd {
    font-size: 1.75em;
    font-weight: 400;
    line-height: 1.15;
    letter-spacing: -0.01em;
    font-variant-numeric: tabular-nums;
  }
</style>
