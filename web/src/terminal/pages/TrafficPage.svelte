<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import { isoDay } from '../../lib/format';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { safe, withoutData } from '../../lib/safe';
  import Safe from '../../lib/Safe.svelte';
  import Numbers from '../../lib/traffic/Numbers.svelte';
  import { byArea, emergencyFirst } from '../../lib/traffic/reports';
  import Reports from '../../lib/traffic/Reports.svelte';
  import { trafficViews } from '../../lib/traffic/views';
  import LiveSection from '../ui/LiveSection.svelte';
  import type { Verkehrsmeldung } from '../../lib/types';
  import { navigation } from '../navigation.svelte';
  import Card from '../ui/Card.svelte';
  import Page from '../ui/Page.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const LABEL = { de: 'Verkehr und Panne', it: 'Traffico e soccorso', en: 'Traffic and breakdown help' };

  const help = $derived(content.current!.verkehr);
  const numbers = $derived(emergencyFirst(help.nummern));
  const emergency = $derived(numbers[0]!);
  const traffic = useLive<Verkehrsmeldung[]>(() => `/api/verkehr?sprache=${language.current}`, 300);
  const elsewhere = $derived(safe(undefined, () => (traffic.data ? byArea(traffic.data, isoDay(clock.now)).weitere.length : undefined)));
  const views = $derived(trafficViews(emergency, elsewhere, language.current));
  const view = $derived(id === 'panne' || id === 'weitere' ? views[id] : views.nah);
</script>

{#snippet reports(source: typeof traffic)}
  <Reports {source} areas={view === views.weitere ? ['weitere'] : ['martell', 'vinschgau', 'paesse']} />
{/snippet}

<Page>
  {#if view === views.panne}
    <ScrollArea>
      <h2>{view.title}</h2>
      <div class="hilfe">
        <div>
          <div class="schmal"><Numbers numbers={[emergency]} /></div>
          <Numbers numbers={numbers.slice(1)} />
        </div>
        <div class="fliesstext">{@html help.panneHtml}</div>
      </div>
    </ScrollArea>
  {:else}
    <LiveSection title={view.title} source={traffic}>
      <Safe name="Verkehrsmeldungen">
        {@render reports(traffic)}
        {#snippet failed()}{@render reports(withoutData(traffic))}{/snippet}
      </Safe>
    </LiveSection>
  {/if}

  {#snippet side()}
    <!-- Bei der Panne gehört dazu, was man sagen soll. Auf schmalen Geräten steht der Notruf dort oben in der Liste. -->
    <div class={{ breit: view === views.panne }}>
      <p class="notruf"><span class="symbol"><Icon name="siren" /></span>{emergency.titel}<b>{emergency.nummer}</b></p>
      {#if view === views.panne}<p class="ansage">{emergency.text}</p>{/if}
    </div>
  {/snippet}

  {#snippet strip()}
    <Strip label={LABEL[language.current]} current={view.id}>
      {#each Object.values(views) as item (item.id)}
        <Card icon={item.icon} title={item.title} line={item.line} width="min(30rem, 30vw)" current={item === view} onclick={() => navigation.replace('verkehr', item.id)} />
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  h2 {
    font-size: 2.5rem;
  }
  .hilfe {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 1rem 3rem;
    margin-top: 1rem;
    padding-bottom: 1.5rem;
  }
  /* beginnt auf derselben Höhe wie die Liste der Nummern daneben */
  .fliesstext {
    padding-top: 1.1rem;
    border-top: 1px solid var(--linie);
  }
  .notruf {
    display: flex;
    align-items: center;
    gap: 0.75rem;
    font-size: var(--text-gross);
    font-weight: 600;
    color: var(--stufe-sperre);
  }
  .symbol {
    width: 1.25em;
    height: 1.25em;
  }
  b {
    font-size: 6rem;
    font-weight: 600;
    line-height: 1.25;
  }
  .ansage {
    font-size: 1.1875rem;
    line-height: 1.45;
    text-wrap: pretty;
  }
  .schmal {
    display: none;
  }
  @container seite (width < 92rem) {
    h2 {
      font-size: 1.875rem;
    }
    .hilfe {
      grid-template-columns: 1fr;
    }
    .schmal {
      display: block;
    }
    .breit {
      display: none;
    }
  }
</style>
