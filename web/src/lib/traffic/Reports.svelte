<script lang="ts">
  import { clock } from '../clock.svelte';
  import { isoDay } from '../format';
  import { linkParts } from '../host';
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import type { useLive } from '../live.svelte';
  import type { Verkehrsmeldung } from '../types';
  import { byArea, until, type Area } from './reports';

  /** Verkehrsmeldungen der gewünschten Gebiete im Wortlaut des Landes; links: Webadressen darin antippbar (nur am Handy) */
  let { source, areas, links = false, heading = 'h3' }: { source: ReturnType<typeof useLive<Verkehrsmeldung[]>>; areas: Area[]; links?: boolean; heading?: 'h2' | 'h3' } = $props();

  const T = {
    de: {
      gebiet: { martell: 'Martelltal', vinschgau: 'Vinschgau', paesse: 'Pässe', weitere: 'Übriges Südtirol und\u00A0A22' },
      schwere: { 3: 'Gesperrt', 2: 'Behinderung', 1: 'Hinweis' }, radweg: 'Radweg', radwegZu: 'Radweg gesperrt',
      martellFrei: 'Für das Martelltal gibt es keine Meldung.', keine: 'Keine Meldung.', sprache: '',
      weg: 'Die Verkehrsmeldungen lassen sich gerade nicht abrufen. Sie finden sie auch auf verkehr.provinz.bz.it.',
    },
    it: {
      gebiet: { martell: 'Val Martello', vinschgau: 'Val Venosta', paesse: 'Passi', weitere: 'Resto dell’Alto Adige e\u00A0A22' },
      schwere: { 3: 'Chiusura', 2: 'Disagi', 1: 'Avviso' }, radweg: 'Ciclabile', radwegZu: 'Ciclabile chiusa',
      martellFrei: 'Nessuna segnalazione per la Val Martello.', keine: 'Nessuna segnalazione.', sprache: '',
      weg: 'Al momento le segnalazioni sul traffico non sono disponibili. Le trova anche su traffico.provincia.bz.it.',
    },
    en: {
      gebiet: { martell: 'Martell Valley', vinschgau: 'Vinschgau', paesse: 'Mountain passes', weitere: 'Rest of South Tyrol and\u00A0A22' },
      schwere: { 3: 'Closed', 2: 'Disruption', 1: 'Notice' }, radweg: 'Cycle path', radwegZu: 'Cycle path closed',
      martellFrei: 'No reports for the Martell Valley.', keine: 'No reports.', sprache: 'The province publishes these reports in German and Italian only.',
      weg: 'Traffic reports are not available right now. You can also find them at verkehr.provinz.bz.it.',
    },
  };
  const t = $derived(T[language.current]);
  const ICON = { 3: 'ban', 2: 'triangle-alert', 1: 'info' };

  const today = $derived(isoDay(clock.now));
  const grouped = $derived(byArea(source.data ?? [], today));
</script>

{#if source.data}
  {#if t.sprache && areas.some((area) => grouped[area].length > 0)}<p class="sprache">{t.sprache}</p>{/if}
  {#each areas as area (area)}
    {const reports = $derived(grouped[area])}
    <section>
      {#if area === 'martell' && reports.length === 0}
        <p class="frei">{t.martellFrei}</p>
      {:else}
        {#if areas.length > 1}<svelte:element this={heading} class="gebiet">{t.gebiet[area]}</svelte:element>{/if}
        {#if reports.length === 0}<p>{t.keine}</p>{/if}
      {/if}
      <ul>
        {#each reports as report (report.id)}
          <li>
            {#if report.art === 'radweg'}
              <!-- Nie in Rot: Das Rot gehört den gesperrten Straßen. -->
              <span class="schwere stufe-1"><span class="symbol"><Icon name="bike" /></span>{report.schwere === 3 ? t.radwegZu : t.radweg}</span>
            {:else}
              <span class={['schwere', `stufe-${report.schwere}`]}><span class="symbol"><Icon name={ICON[report.schwere]} /></span>{t.schwere[report.schwere]}</span>
            {/if}
            <div class="worte" lang={language.current === 'it' ? 'it' : 'de'}>
              <strong>{report.strasse}</strong>
              <p>
                {#each linkParts(report.text) as { text, url }}{#if links && url}<a href={url} target="_blank" rel="noopener">{text}</a>{:else}{text}{/if}{/each}
              </p>
            </div>
            <span class="bis">{report.bis ? until(report.bis, today, language.current) : ''}</span>
          </li>
        {/each}
      </ul>
    </section>
  {/each}
{:else if !source.loading}
  <p class="frei">{t.weg}</p>
{/if}

<style>
  section {
    container-type: inline-size;
    padding-top: 0.5rem;
  }
  section + section {
    margin-top: 1.75rem;
  }
  .gebiet {
    margin-bottom: 0.75rem;
  }
  .frei {
    font-size: var(--text-gross);
    line-height: 1.35;
  }
  li {
    display: grid;
    grid-template-columns: 12rem minmax(0, 1fr) auto;
    column-gap: 2rem;
    padding: 1rem 0;
    border-top: 1px solid var(--linie);
    line-height: 1.4;
  }
  li:last-child {
    border-bottom: 1px solid var(--linie);
  }
  .schwere {
    display: flex;
    gap: 0.5em;
    font-weight: 600;
  }
  .symbol {
    flex: none;
    width: 1.4em;
    height: 1.4em;
  }
  .stufe-3 {
    color: var(--stufe-sperre);
  }
  .stufe-2 {
    color: var(--stufe-behinderung);
  }
  .stufe-1 {
    color: var(--stufe-hinweis);
  }
  .worte p {
    white-space: pre-line;
    overflow-wrap: anywhere;
  }
  .bis {
    text-align: right;
    color: var(--text-leise);
  }
  .sprache {
    margin-bottom: 0.5rem;
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
  /* 10 Zoll und hochkant: Dauer unter die Schwere, damit der Text breit bleibt */
  @container (width < 70rem) {
    li {
      grid-template: 'schwere worte' auto 'bis worte' 1fr / 13rem minmax(0, 1fr);
      column-gap: 1.5rem;
    }
    .worte {
      grid-area: worte;
    }
    .bis {
      grid-area: bis;
      text-align: left;
    }
  }
  /* Handy: Schwere und Dauer in einer Zeile, darunter der Text. Wo die Dauer nicht mehr daneben passt, rutscht sie ganz darunter. */
  @container (width < 34rem) {
    li {
      display: flex;
      flex-wrap: wrap;
      justify-content: space-between;
      gap: 0.35rem 0.75rem;
    }
    .worte {
      order: 1;
      width: 100%;
    }
    .bis {
      flex: none;
      max-width: 100%;
      font-size: 0.9375rem;
      line-height: 1.6;
    }
  }
</style>
