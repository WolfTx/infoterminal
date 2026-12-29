<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import Entry from '../../lib/guestpass/Entry.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import Photo from '../../lib/Photo.svelte';
  import { safe, withoutData } from '../../lib/safe';
  import Safe from '../../lib/Safe.svelte';
  import DepartureBoard from '../../lib/transit/DepartureBoard.svelte';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import LastBuses from '../../lib/transit/LastBuses.svelte';
  import LiftInfo from '../../lib/transit/LiftInfo.svelte';
  import { transitViews } from '../../lib/transit/views';
  import type { Abfahrten, BahnStatus } from '../../lib/types';
  import Stand from '../../lib/Stand.svelte';
  import { router } from '../router.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { abfahrten: 'Nächste Abfahrten', weg: 'So kommen Sie hin', letzter: 'Letzter Bus zurück', hinweise: 'Gut zu wissen', andere: 'Haltestellen und Seilbahnen', auskunft: 'Fahrpläne und Auskunft' },
    it: { abfahrten: 'Prossime partenze', weg: 'Come arrivarci', letzter: 'Ultimo autobus di ritorno', hinweise: 'Buono a sapersi', andere: 'Fermate e funivie', auskunft: 'Orari completi' },
    en: { abfahrten: 'Next departures', weg: 'How to get there', letzter: 'Last bus back', hinweise: 'Good to know', andere: 'Stops and cable cars', auskunft: 'Full timetables' },
  };
  const t = $derived(T[language.current]);

  const plans = $derived(content.current!.fahrplaene);
  const lifts = useLive<BahnStatus[]>(() => `/api/bahnen?sprache=${language.current}`, 900);
  const views = $derived(safe(transitViews(plans, null, language.current, clock.now), () => transitViews(plans, lifts.data, language.current, clock.now)));
  /** Ohne Auswahl die Haltestelle am Hotel; sie steht in den Inhalten vorne. */
  const view = $derived(views.find((v) => v.id === id) ?? views[0]!);
  const lift = $derived(plans.bahnen.find((b) => b.id === view.id));
  const stop = $derived(plans.haltestellen.find((h) => h.id === view.id) ?? plans.haltestellen[0]!);
  const departures = useLive<Abfahrten>(() => `/api/abfahrten?halt=${stop.id}&sprache=${language.current}`, 60);
</script>

{#if lift}
  <Title title={lift.titel} stand={lift.stand} />
  {#if lift.bild}<div class="foto"><Photo id={lift.bild} sizes="(width < 46rem) 100vw, 46rem" credit eager /></div>{/if}
  <Safe name="Seilbahn">
    <LiftInfo {lift} source={lifts} heading="h2" />
    {#snippet failed()}<LiftInfo {lift} source={withoutData(lifts)} heading="h2" />{/snippet}
  </Safe>
  {#if lift.kontakt}<div class="kontakt"><Contact contact={lift.kontakt} links /></div>{/if}
{:else if view.id === 'hinweise'}
  <Title title={view.title} />
  {#if plans.letzteBusse.length > 0}<Section title={t.letzter}><LastBuses buses={plans.letzteBusse} /></Section>{/if}
  <Section title={t.hinweise}>
    <ul>
      {#each plans.hinweise as { titel, text }}<Entry title={titel}><p>{text}</p></Entry>{/each}
    </ul>
  </Section>
{:else}
  <Title kicker={t.abfahrten} title={stop.titel} />
  <Stand source={departures} always />
  <div class="tafel">
    <Safe name="Abfahrten">
      <DepartureBoard {stop} source={departures} />
      {#snippet failed()}<DepartureBoard {stop} source={withoutData(departures)} />{/snippet}
    </Safe>
  </div>
  <Section title={t.weg}><p>{stop.weg}</p></Section>
{/if}
<Section title={t.andere}>
  <LinkList items={views.filter((v) => v.id !== view.id).map((v) => ({ ...v, href: router.href('fahrplaene', v.id) }))} />
</Section>
<Section title={t.auskunft}><ExternalLinks links={plans.links} /></Section>

<style>
  .foto {
    height: 14rem;
    margin-top: 1rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .tafel {
    margin-top: 1rem;
  }
  .kontakt {
    margin-top: 1.5rem;
  }
</style>
