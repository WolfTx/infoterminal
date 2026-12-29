<script lang="ts">
  import { clock } from '../clock.svelte';
  import { isoDay } from '../format';
  import { language } from '../language.svelte';
  import { dayParts, dayTitle, type When } from './words';

  /** Der Tag groß wie auf einem Kalenderblatt, bei einem geöffneten Termin mit der Zeit darunter */
  let { day, time }: { day: string; time?: When } = $props();

  const today = $derived(isoDay(clock.now));
  const { name, number, month } = $derived(dayParts(day, today, language.current));
</script>

<div class="blatt">
  <h2 aria-label={dayTitle(day, today, language.current)}>
    <span class={{ heute: day === today }}>{name}</span>
    <span class="zahl">{number}</span>
    <span>{month}</span>
  </h2>
  {#if time}
    <p>
      {#if time.before}<small>{time.before}</small>{/if}
      <b class={{ uhr: time.clock }}>{time.main}</b>
      {#if time.after}<small>{time.after}</small>{/if}
    </p>
  {/if}
</div>

<style>
  h2 {
    display: grid;
    justify-items: start;
    font-family: var(--schrift-info);
    font-size: 1.625rem;
    font-weight: 500;
    line-height: 1.2;
  }
  .heute {
    color: var(--farbe-akzent);
    font-weight: 650;
  }
  .zahl {
    margin: 0.02em 0 0.04em -0.04em;
    font-size: 8.5rem;
    font-weight: 300;
    line-height: 0.95;
    letter-spacing: -0.05em;
    font-variant-numeric: tabular-nums;
  }
  p {
    display: grid;
    margin-top: 1.5rem;
    padding-top: 1.25rem;
    border-top: 1px solid var(--linie);
    line-height: 1.3;
    font-variant-numeric: tabular-nums;
  }
  small {
    font-size: 1.25rem;
    color: var(--text-leise);
  }
  b {
    font-size: 1.625rem;
    font-weight: 600;
  }
  .uhr {
    font-size: 3.25rem;
    font-weight: 450;
    line-height: 1.1;
    letter-spacing: -0.02em;
  }
  @container seite (width < 92rem) {
    h2 {
      font-size: 1.375rem;
    }
    .zahl {
      font-size: 6rem;
    }
    .uhr {
      font-size: 2.5rem;
    }
  }
</style>
