<script lang="ts">
  import { language } from '../language.svelte';
  import type { LetzterBus } from '../types';

  /** Tafel „Letzter Bus zurück“: ab welchem Ort, an Werktagen und an Sonn- und Feiertagen */
  let { buses }: { buses: LetzterBus[] } = $props();

  const T = {
    de: { ab: 'Ab', werktags: 'Montag bis Samstag', sonntags: 'Sonn- und Feiertag' },
    it: { ab: 'Da', werktags: 'Da lunedì a sabato', sonntags: 'Domenica e festivi' },
    en: { ab: 'From', werktags: 'Monday to Saturday', sonntags: 'Sundays and public holidays' },
  };
  const t = $derived(T[language.current]);
</script>

<div class="tafel">
  <table>
    <thead>
      <tr><th scope="col">{t.ab}</th><th scope="col">{t.werktags}</th><th scope="col">{t.sonntags}</th></tr>
    </thead>
    <tbody>
      {#each buses as { ort, dazu, werktags, sonntags }}
        <tr>
          <th scope="row">{ort}{#if dazu} <small>{dazu}</small>{/if}</th>
          <td>{werktags}</td>
          <td>{sonntags}</td>
        </tr>
      {/each}
    </tbody>
  </table>
</div>

<style>
  .tafel {
    container-type: inline-size;
  }
  table {
    width: 100%;
    border-collapse: collapse;
    line-height: 1.25;
  }
  tr + tr,
  tbody {
    border-top: 1px solid var(--linie);
  }
  th,
  td {
    padding: 0.5rem 1.5rem 0.5rem 0;
    text-align: left;
    vertical-align: baseline;
  }
  thead th {
    font-size: var(--text-klein);
    font-weight: 400;
    color: var(--text-leise);
  }
  thead th:first-child {
    width: 56%;
  }
  tbody th {
    font-size: 1.75rem;
    font-weight: 600;
  }
  small {
    margin-left: 0.5rem;
    font-size: 1.375rem;
    font-weight: 400;
    color: var(--text-leise);
  }
  td {
    font-size: 2rem;
    font-weight: 600;
    font-variant-numeric: tabular-nums;
  }
  /* 10 Zoll und hochkant */
  @container (width < 70rem) {
    small {
      font-size: 1.25rem;
    }
  }
  /* Handy: Zusätze unter dem Ort */
  @container (width < 34rem) {
    th,
    td {
      padding-right: 0.75rem;
    }
    th:last-child,
    td:last-child {
      padding-right: 0;
    }
    thead th:first-child {
      width: auto;
    }
    tbody th {
      font-size: 1.0625rem;
    }
    small {
      display: block;
      margin-left: 0;
      font-size: 0.875rem;
    }
    td {
      font-size: 1.25rem;
    }
  }
  /* Große Schrift: der Ort über seinen beiden Zeiten, sonst liefe die rechte aus dem Bild */
  @container (width < 17.5rem) {
    tr {
      display: grid;
      grid-template-columns: 1fr 1fr;
    }
    th:first-child {
      grid-column: 1 / -1;
      padding-bottom: 0;
    }
  }
</style>
