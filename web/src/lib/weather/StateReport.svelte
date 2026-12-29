<script lang="ts">
  import { clock } from '../clock.svelte';
  import { isoDay, time } from '../format';
  import { language } from '../language.svelte';
  import type { Wetter } from '../types';

  /** Bericht des Landeswetterdienstes in Worten; mit `outlook` auch die Aussichten */
  let { report, outlook = false }: { report: NonNullable<Wetter['land']>; outlook?: boolean } = $props();

  const T = {
    de: { heute: 'heute', gestern: 'gestern', quelle: (tag: string, zeit: string) => `Landeswetterdienst Südtirol, ${tag} um ${zeit}\u00a0Uhr` },
    it: { heute: 'oggi', gestern: 'ieri', quelle: (tag: string, zeit: string) => `Servizio meteorologico Alto Adige, ${tag} alle ${zeit}` },
    en: { heute: 'today', gestern: 'yesterday', quelle: (tag: string, zeit: string) => `South Tyrol weather service, ${tag} at ${zeit}` },
  };
  const t = $derived(T[language.current]);
  /** Der neue Bericht kommt am Vormittag. Bis dahin steht hier, was der gestrige über heute sagt. */
  const day = $derived(isoDay(report.ausgegeben) < isoDay(clock.now) ? t.gestern : t.heute);
</script>

<h3>{report.titel}</h3>
<p>{report.text}</p>
{#if report.temperaturen}<p>{report.temperaturen}</p>{/if}
{#if outlook && report.tendenz}
  {#if report.tendenzTitel}<h4>{report.tendenzTitel}</h4>{/if}
  {#each report.tendenz.split('\n') as paragraph, i (i)}<p>{paragraph}</p>{/each}
{/if}
<p class="quelle">{t.quelle(day, time(report.ausgegeben, language.current))}</p>

<style>
  h3 {
    font-size: var(--text-gross);
  }
  h4 {
    margin-top: 1.4em;
    font-weight: 600;
  }
  p {
    margin-top: 0.6em;
    line-height: 1.45;
  }
  .quelle {
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
</style>
