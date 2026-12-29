<script lang="ts">
  import type { Partner } from '../types';

  /**
   * Angebote nach Gruppen, mit Dauer und Preis, soweit bekannt. Wie viele Spalten nebeneinander passen,
   * ergibt der Platz. Ohne Schlüssel in den Schleifen: Dieselbe Behandlung darf mit zwei Dauern dastehen.
   */
  let { partner }: { partner: Partner } = $props();
</script>

<div class="angebote">
  {#each partner.angebote as { titel, punkte }}
    <table>
      <caption>{titel}</caption>
      <tbody>
        {#each punkte as { name, dauer, preis }}
          <tr>
            <th scope="row">{name}</th>
            <td>{dauer}</td>
            <td class="preis">{preis}</td>
          </tr>
        {/each}
      </tbody>
    </table>
  {/each}
</div>
{#if partner.preisstand}<p>{partner.preisstand}</p>{/if}

<style>
  .angebote {
    columns: 24rem;
    column-gap: 2rem;
  }
  table {
    width: 100%;
    margin-bottom: 1.1em;
    border-collapse: collapse;
    line-height: 1.3;
    break-inside: avoid;
    /* „Rückenintensivmassage“ ist auf kleinen Handys breiter als der Platz neben Dauer und Preis. */
    hyphens: auto;
    overflow-wrap: anywhere;
  }
  table:last-child {
    margin-bottom: 0;
  }
  caption {
    padding-bottom: 0.2em;
    font-family: var(--schrift-titel);
    font-size: 1.3em;
    font-weight: 600;
    font-variant-numeric: lining-nums;
    text-align: left;
  }
  tr {
    border-top: 1px solid var(--linie);
  }
  th,
  td {
    padding: 0.34em 0;
    font-weight: 400;
    text-align: left;
    vertical-align: baseline;
  }
  th {
    text-wrap: balance;
  }
  td {
    width: 1px;
    padding-left: 0.75em;
    color: var(--text-leise);
    font-variant-numeric: tabular-nums;
    text-align: right;
    white-space: nowrap;
  }
  td:empty {
    padding: 0;
  }
  .preis {
    color: var(--text);
    font-weight: 650;
  }
  p {
    margin-top: 1em;
    color: var(--text-leise);
  }
</style>
