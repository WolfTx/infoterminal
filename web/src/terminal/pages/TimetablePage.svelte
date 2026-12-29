<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import Entry from '../../lib/guestpass/Entry.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import { safe, withoutData } from '../../lib/safe';
  import Safe from '../../lib/Safe.svelte';
  import DepartureBoard from '../../lib/transit/DepartureBoard.svelte';
  import LastBuses from '../../lib/transit/LastBuses.svelte';
  import LiftInfo from '../../lib/transit/LiftInfo.svelte';
  import LiveSection from '../ui/LiveSection.svelte';
  import { transitViews } from '../../lib/transit/views';
  import type { Abfahrten, BahnStatus } from '../../lib/types';
  import { navigation } from '../navigation.svelte';
  import Card from '../ui/Card.svelte';
  import Detail from '../ui/Detail.svelte';
  import Page from '../ui/Page.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { auswahl: 'Haltestellen und Seilbahnen', weg: 'So kommen Sie hin', letzter: 'Letzter Bus zurück', plaene: 'Die ganzen Fahrpläne öffnen Sie auf dem Handy: einfach den Code scannen.' },
    it: { auswahl: 'Fermate e funivie', weg: 'Come arrivarci', letzter: 'Ultimo autobus di ritorno', plaene: 'Per aprire gli orari completi sul telefono basta inquadrare il codice.' },
    en: { auswahl: 'Stops and cable cars', weg: 'How to get there', letzter: 'Last bus back', plaene: 'Scan the code to open the full timetables on your phone.' },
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

<Page>
  {#if lift}
    <Detail title={lift.titel} photo={lift.bild} stand={lift.stand}>
      <Safe name="Seilbahn">
        <LiftInfo {lift} source={lifts} />
        {#snippet failed()}<LiftInfo {lift} source={withoutData(lifts)} />{/snippet}
      </Safe>
    </Detail>
  {:else if view.id === 'hinweise'}
    <ScrollArea>
      {#if plans.letzteBusse.length > 0}
        <h2>{t.letzter}</h2>
        <LastBuses buses={plans.letzteBusse} />
      {/if}
      <ul>
        {#each plans.hinweise as { titel, text }}<Entry title={titel}><p>{text}</p></Entry>{/each}
      </ul>
    </ScrollArea>
  {:else}
    <LiveSection title={stop.titel} source={departures}>
      <Safe name="Abfahrten">
        <DepartureBoard {stop} source={departures} />
        {#snippet failed()}<DepartureBoard {stop} source={withoutData(departures)} />{/snippet}
      </Safe>
    </LiveSection>
  {/if}

  {#snippet side()}
    {#if lift}
      {#if lift.kontakt}<Contact contact={lift.kontakt} />{/if}
    {:else if view.id === 'hinweise'}
      <p class="plaene">{t.plaene}</p>
    {:else}
      <h3>{t.weg}</h3>
      <p class="weg">{stop.weg}</p>
    {/if}
  {/snippet}

  {#snippet strip()}
    <Strip label={t.auswahl} current={view.id}>
      {#each views as { id, title, line, icon } (id)}
        <Card {icon} {title} {line} width="18.4rem" current={id === view.id} onclick={() => navigation.replace('fahrplaene', id)} />
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  h2 {
    font-size: 2.5rem;
  }
  ul {
    display: grid;
    grid-template-columns: 1fr 1fr;
    column-gap: 3rem;
    align-items: start;
    margin-top: 1rem;
  }
  .weg {
    margin-top: 0.5rem;
    font-size: 1.375rem;
    line-height: 1.4;
  }
  /* gleich über dem Code, von dem die Rede ist */
  .plaene {
    display: grid;
    align-content: end;
    height: 100%;
  }
  @container seite (width < 92rem) {
    h2 {
      font-size: 1.875rem;
    }
    ul {
      grid-template-columns: 1fr;
      font-size: 1.3125rem;
    }
  }
</style>
