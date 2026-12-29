<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import { isoDay } from '../../lib/format';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { safe, withoutData } from '../../lib/safe';
  import Safe from '../../lib/Safe.svelte';
  import Numbers from '../../lib/traffic/Numbers.svelte';
  import { byArea, emergencyFirst } from '../../lib/traffic/reports';
  import Reports from '../../lib/traffic/Reports.svelte';
  import { trafficViews } from '../../lib/traffic/views';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import type { Verkehrsmeldung } from '../../lib/types';
  import Stand from '../../lib/Stand.svelte';
  import { router } from '../router.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const LINKS = { de: 'Mehr dazu', it: 'Altre informazioni', en: 'More information' };

  const help = $derived(content.current!.verkehr);
  const numbers = $derived(emergencyFirst(help.nummern));
  const traffic = useLive<Verkehrsmeldung[]>(() => `/api/verkehr?sprache=${language.current}`, 300);
  const elsewhere = $derived(safe(undefined, () => (traffic.data ? byArea(traffic.data, isoDay(clock.now)).weitere.length : undefined)));
  const views = $derived(trafficViews(numbers[0]!, elsewhere, language.current));
  const view = $derived(id === 'panne' || id === 'weitere' ? views[id] : views.nah);
</script>

{#snippet reports(source: typeof traffic)}
  <Reports {source} areas={view === views.weitere ? ['weitere'] : ['martell', 'vinschgau', 'paesse']} links heading="h2" />
{/snippet}

{#snippet links(targets: (typeof view)[])}
  <LinkList items={targets.map((v) => ({ ...v, href: router.href('verkehr', v.id) }))} />
{/snippet}

<Title title={view.title} />
{#if view === views.panne}
  <div class="block"><Numbers {numbers} links heading="h2" /></div>
  <div class="fliesstext block">{@html help.panneHtml}</div>
  {@render links([views.nah, views.weitere])}
{:else}
  <Stand source={traffic} always />
  {@render links([views.panne])}
  <div class="block">
    <Safe name="Verkehrsmeldungen">
      {@render reports(traffic)}
      {#snippet failed()}{@render reports(withoutData(traffic))}{/snippet}
    </Safe>
  </div>
  {@render links([view === views.weitere ? views.nah : views.weitere])}
{/if}
<Section title={LINKS[language.current]}><ExternalLinks links={help.links} /></Section>

<style>
  .block {
    margin-top: 1.25rem;
  }
</style>
