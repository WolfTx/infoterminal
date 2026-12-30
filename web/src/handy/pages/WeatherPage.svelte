<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import { isoDay } from '../../lib/format';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import { cameraRadius } from '../../lib/radius.svelte';
  import { safe } from '../../lib/safe';
  import Safe from '../../lib/Safe.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import RadiusChoice from '../ui/RadiusChoice.svelte';
  import type { OffeneWebcam, Webcam, Wetter } from '../../lib/types';
  import AvalancheDanger from '../../lib/weather/AvalancheDanger.svelte';
  import AvalancheFacts from '../../lib/weather/AvalancheFacts.svelte';
  import AvalancheReport from '../../lib/weather/AvalancheReport.svelte';
  import { avalanchesFrom } from '../../lib/weather/avalanche';
  import { current, stillValid } from '../../lib/weather/current';
  import DayList from '../../lib/weather/DayList.svelte';
  import { framesOf, type Frame } from '../../lib/weather/frames';
  import HourChart from '../../lib/weather/HourChart.svelte';
  import MountainFacts from '../../lib/weather/MountainFacts.svelte';
  import NoReport from '../../lib/weather/NoReport.svelte';
  import Now from '../../lib/weather/Now.svelte';
  import Panorama from '../../lib/weather/Panorama.svelte';
  import StateReport from '../../lib/weather/StateReport.svelte';
  import PictureFilm from '../../lib/weather/PictureFilm.svelte';
  import WebcamView from '../../lib/weather/WebcamView.svelte';
  import { PLACE_SOURCE, placesFrom, placeUrl, standpoint, takenAt, type Place } from '../../lib/webcam';
  import Stand from '../../lib/Stand.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { heute: 'Heute', morgen: 'Morgen', berge: 'Wetter in den Bergen', lawinen: 'Lawinengefahr', land: 'Wetter in Südtirol', links: 'Mehr dazu', orte: 'Webcams in der Umgebung', bild: 'Bild', keinWetter: 'Das Wetter lässt sich gerade nicht abrufen. Die Seiten der Wetterdienste finden Sie weiter unten.', keinBild: 'Im Moment gibt es kein Bild.' },
    it: { heute: 'Oggi', morgen: 'Domani', berge: 'Meteo in montagna', lawinen: 'Pericolo valanghe', land: 'Meteo in Alto Adige', links: 'Per saperne di più', orte: 'Webcam nei dintorni', bild: 'Immagine', keinWetter: 'Al momento il meteo non è disponibile. Più in basso trova i siti dei servizi meteo.', keinBild: 'Al momento non c’è nessuna immagine.' },
    en: { heute: 'Today', morgen: 'Tomorrow', berge: 'Mountain weather', lawinen: 'Avalanche danger', land: 'Weather in South Tyrol', links: 'More information', orte: 'Webcams nearby', bild: 'Picture', keinWetter: 'Weather information is not available right now. You will find links to the weather services further down.', keinBild: 'There is no picture at the moment.' },
  };
  const t = $derived(T[language.current]);
  const texts = $derived(content.current!.wetter);

  const source = useLive<Wetter>(() => `/api/wetter?sprache=${language.current}`, 900);
  const camera = useLive<Webcam>(() => '/api/webcam', 300);
  const others = useLive<OffeneWebcam[]>(() => '/api/webcams', 300);
  const weather = $derived(safe(null, () => source.data && stillValid(source.data, clock.now)));
  const danger = $derived(avalanchesFrom(source, clock.now));

  /** Der über die Adresse verlangte Abschnitt steht oben, die übrigen folgen. Beispielbilder kommen nach den Bildern von jetzt. */
  const parts = $derived(['heute', ...(camera.data?.beispiel ? ['orte', 'webcam'] : ['webcam', 'orte']), 'berge', 'lawinen']);
  /** Die Adresse kann auch einen Ort nennen; „webcam“ meint alle Webcams, „hauskamera“ nur die des Hauses. */
  const wanted = $derived(texts.kameras.some((one) => one.id === id) ? ['orte'] : id === 'webcam' ? ['webcam', 'orte'] : id === 'hauskamera' ? ['webcam'] : [id]);
  const order = $derived([...parts.filter((part) => wanted.includes(part)), ...parts.filter((part) => !wanted.includes(part))]);

  let chosenDay = $state(0);
  const mountainDay = $derived(weather?.berge[chosenDay] ?? weather?.berge[0]);
  let chosen = $state.raw<Frame | null>(null);
  const frames = $derived(safe([], () => (camera.data ? framesOf(camera.data) : [])));

  const anywhere = $derived(safe([], () => placesFrom(texts.kameras, others.data, clock.now)));
  const places = $derived(cameraRadius.within(anywhere));
  /** Ohne Wahl gilt der Ort aus der Adresse, sonst der erste. */
  let picked = $state<string>();
  const position = $derived(Math.max(0, places.findIndex((one) => one.id === (picked ?? id))));
  const place = $derived(places[position]);
</script>

{#snippet today()}
  <Section title={t.heute}>
    {#if weather && current(weather)}
      <Now {weather} />
      {#if weather.stunden.length > 1}<div class="verlauf"><HourChart hours={weather.stunden.slice(0, 8)} mountains={weather.berge} /></div>{/if}
      {#if weather.tage.length}<DayList days={weather.tage.slice(0, 5)} />{/if}
      <div class="stand"><Stand {source} always /></div>
    {:else if !source.loading}
      <p>{t.keinWetter}</p>
    {/if}
  </Section>
{/snippet}

{#snippet webcam()}
  {#if camera.data && frames.length > 0}
    <Section title={camera.data.beispiel ? texts.webcam.titel : camera.data.titel}>
      <WebcamView webcam={camera.data} {frames} bind:chosen />
      {#if !camera.data.beispiel}<Stand source={camera} />{/if}
    </Section>
  {:else if !camera.loading && !others.loading && anywhere.length === 0}
    <Section title={texts.webcam.titel}>
      <OpenMark stand={texts.webcam.stand} />
      <p>{t.keinBild}</p>
    </Section>
  {/if}
{/snippet}

{#snippet elsewhere()}
  {#if anywhere.length > 0}
    <Section title={t.orte}>
      <div class="umkreis"><RadiusChoice radius={cameraRadius} /></div>
      {#if place}{@render spot(place)}{:else}<p>{t.keinBild}</p>{/if}
    </Section>
  {/if}
{/snippet}

{#snippet spot(place: Place)}
  <PictureFilm
    url={place.picture.mittel.url} preview={place.picture.klein.url} alt={place.text} href={placeUrl(place)} format={place.picture.mittel.breite / place.picture.mittel.hoehe}
    film={places.map((one) => ({ key: one.id, url: one.picture.klein.url, label: one.name }))} filmLabel={t.orte} shown={position}
    onchoose={(next) => (picked = places[next]?.id)}
  >
    {#snippet caption()}<b>{takenAt(place.picture.aufgenommen, clock.now, language.current)}</b>{/snippet}
      </PictureFilm>
      <h3 class="ort">{place.name}</h3>
      <p>{place.text}</p>
      <p>{standpoint(place, language.current)}</p>
      <p class="herkunft">{t.bild}: <a href={placeUrl(place)} target="_blank" rel="noopener">{PLACE_SOURCE}</a></p>
      <Stand source={others} />
{/snippet}

{#snippet mountains()}
  {#if weather && mountainDay}
    <Section title={t.berge}>
      {#if weather.berge.length > 1}
        <div class="wahl">
          {#each weather.berge as day, i (day.datum)}
            <button type="button" aria-pressed={day === mountainDay} onclick={() => (chosenDay = i)}>{day.datum === isoDay(clock.now) ? t.heute : t.morgen}</button>
          {/each}
        </div>
      {/if}
      <div class="ansicht"><Panorama day={mountainDay} days={weather.berge} /></div>
      <h3>{mountainDay.titel}</h3>
      <p>{mountainDay.text}</p>
      <div class="fakten"><MountainFacts day={mountainDay} /></div>
    </Section>
  {/if}
{/snippet}

{#snippet avalanches()}
  {#if danger}
    <Section title={t.lawinen}>
      {#if danger === 'unbekannt'}
        <NoReport />
      {:else}
        <AvalancheDanger report={danger} />
        <div class="absatz"><AvalancheFacts report={danger} /></div>
        <div class="absatz"><AvalancheReport report={danger} /></div>
      {/if}
      <div class="absatz"><ExternalLinks links={[texts.lawinen.link]} /></div>
    </Section>
  {/if}
{/snippet}

<Title title={TOPIC_INFO.wetter.title[language.current]} />
{#each order as part (part)}
  <Safe name="Wetter, {part}">
    {#if part === 'heute'}{@render today()}
    {:else if part === 'webcam'}{@render webcam()}
    {:else if part === 'orte'}{@render elsewhere()}
    {:else if part === 'berge'}{@render mountains()}
    {:else}{@render avalanches()}{/if}
  </Safe>
{/each}
<Safe name="Wetter, Land">
  {#if weather?.land}
    <Section title={t.land}><StateReport report={weather.land} outlook /></Section>
  {/if}
</Safe>
<Section title={t.links}><ExternalLinks links={texts.links} /></Section>

<style>
  .umkreis {
    margin-bottom: 1.25rem;
  }
  .verlauf {
    margin: 1.75rem 0;
  }
  .wahl {
    display: grid;
    grid-template-columns: 1fr 1fr;
    gap: 0.5rem;
  }
  button {
    min-height: 2.75rem;
    border: 1px solid var(--linie);
    border-radius: var(--radius);
    font-weight: 600;
    text-align: center;
  }
  button[aria-pressed='true'] {
    border-color: var(--farbe-akzent);
    background: var(--farbe-weiss);
    box-shadow: inset 0 -0.2rem 0 var(--farbe-akzent);
  }
  .ansicht {
    height: 19rem;
    margin: 0.75rem calc(-1 * var(--anschnitt)) 1.25rem;
  }
  h3 {
    margin-bottom: 0.35rem;
  }
  .ort {
    margin-top: 1rem;
  }
  .herkunft a {
    display: inline-flex;
    align-items: center;
    min-height: 2.75rem;
  }
  .absatz {
    margin-top: 1.25rem;
  }
  .stand,
  .fakten {
    margin-top: 0.6rem;
  }
</style>
