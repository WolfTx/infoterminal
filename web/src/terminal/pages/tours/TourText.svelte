<script lang="ts">
  import { language } from '../../../lib/language.svelte';
  import OpenMark from '../../../lib/OpenMark.svelte';
  import Details from '../../../lib/tours/Details.svelte';
  import Figures from '../../../lib/tours/Figures.svelte';
  import { offSeason, type ListedTour } from '../../../lib/tours/tours';
  import { tourKind } from '../../../lib/tours/words';
  import { shell } from '../../shell.svelte';
  import ScrollArea from '../../ui/ScrollArea.svelte';

  /** Beschreibung zum Blättern; `intro` steht als Erstes. Auf kleinen Geräten kommen davor noch die Eckdaten. */
  let { entry, intro = [] }: { entry: ListedTour; intro?: string[] | undefined } = $props();

  const { tour } = $derived(entry);
</script>

<ScrollArea>
  <div class="inhalt">
    <!-- Passt sie nicht zur Jahreszeit, steht die richtige schon unter dem Namen. -->
    <p class="vorzeile"><b>{tourKind(tour, language.current)}</b>{#if !offSeason(entry)}<span>{tour.saison.text}</span>{/if}</p>
    <OpenMark stand={tour.stand} />
    {#if shell.narrow}<div class="eckdaten"><Figures {tour} /></div>{/if}
    {#each intro as paragraph (paragraph)}<p class="absatz">{paragraph}</p>{/each}
    <div class="absatz"><Details {tour} /></div>
  </div>
</ScrollArea>

<style>
  .inhalt {
    --text-abschnitt: 1.75rem;
    padding-bottom: 1.5rem;
  }
  .vorzeile {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0 0.75em;
    font-size: 1.25rem;
    color: var(--text-leise);
  }
  b {
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  .eckdaten,
  .absatz {
    margin-top: 0.75rem;
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .inhalt {
      --text-abschnitt: 1.5rem;
      font-size: 1.3125rem;
    }
  }
</style>
