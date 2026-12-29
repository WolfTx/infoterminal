<script lang="ts">
  import Safe from '../../lib/Safe.svelte';
  import DeparturesGlance from './DeparturesGlance.svelte';
  import Showcase from './Showcase.svelte';
  import TodayGlance from './TodayGlance.svelte';
  import WeatherGlance from './WeatherGlance.svelte';

  /** Oberer Teil der Startseite: Was man im Vorbeigehen wissen will, ohne etwas anzutippen. */
</script>

<div class="himmel">
  <div class="bild"><Safe name="Bild"><Showcase /></Safe></div>
  <div class="wetter"><Safe name="Wetter"><WeatherGlance /></Safe></div>
  <div class="abfahrten"><Safe name="Abfahrten"><DeparturesGlance /></Safe></div>
  <div class="heute"><Safe name="Termine"><TodayGlance /></Safe></div>
</div>

<style>
  .himmel {
    /* Höhe zwischen Kopfzeile und Boden. In kleinen Fenstern bleibt davon weniger (--fuss), dann wird das Bild
       schmaler: Es ist immer 16:9 und soll nicht hinter die Bergkette reichen. */
    --platz: calc(100cqh - var(--kopf) - var(--boden-start));
    display: grid;
    grid-template-columns: min(47.5rem, (var(--platz) - 1.25rem) * 16 / 9) minmax(0, 1fr) minmax(0, 1fr);
    grid-template-rows: auto minmax(0, 1fr);
    grid-template-areas:
      'bild wetter abfahrten'
      'bild heute heute';
    column-gap: 2.5rem;
    row-gap: 1.1rem;
    height: 100%;
    padding: 1rem var(--rand) 0.25rem;
  }
  .bild {
    grid-area: bild;
  }
  .wetter {
    grid-area: wetter;
    min-width: 0;
  }
  /* Verspätete Busse brauchen mehr Platz, dürfen aber Termine und Hinweis des Hauses nicht unter die Bergkette schieben. Was nicht mehr hineinpasst, bleibt weg. */
  .abfahrten {
    grid-area: abfahrten;
    position: relative;
    min-width: 0;
    min-height: 15rem;
  }
  .abfahrten > :global(*) {
    max-height: 17.1rem;
  }
  .heute {
    grid-area: heute;
    min-width: 0;
    min-height: 0;
    padding-top: 1rem;
    border-top: 1px solid var(--linie);
  }
  .himmel :global(h2) {
    font-size: 1.5rem;
  }
  /* Tippflächen (Tap) legen sich über den ganzen Bereich. */
  .himmel :global(section) {
    position: relative;
  }

  /* Kleine Geräte quer: Von den Terminen steht die Zahl auf der Kachel, hier nur ein Hinweis des Hauses. */
  @container seite (width < 92rem) and (orientation: landscape) {
    .himmel {
      grid-template-columns: 28rem minmax(0, 1fr) minmax(0, 1fr);
      column-gap: 1.5rem;
      row-gap: 0.25rem;
      padding: 0.5rem var(--rand) 0;
    }
    .himmel :global(h2) {
      font-size: 1.25rem;
    }
    /* So passt „Verbindung unterbrochen“ meist in eine Zeile und lässt dem Hinweis des Hauses mehr Platz. */
    .himmel :global(.gestoert) {
      font-size: 1rem;
    }
    .abfahrten {
      min-height: 10.5rem;
    }
    /* Reicht ihm der nicht, sind die Abfahrten nur so hoch wie das Wetter, und ist dessen Stand alt, entfallen die nächsten Tage. */
    .himmel:has(:global(.knapp)) .abfahrten > :global(*) {
      position: absolute;
      inset: 0;
    }
    .himmel:has(:global(.knapp)) .wetter:has(:global(.gestoert)) :global(ol) {
      display: none;
    }
    .heute {
      padding: 0;
      border: 0;
    }
  }
  /* Hochkant: Fernsehbild über die ganze Breite, darunter alles Weitere */
  @container seite (orientation: portrait) {
    .himmel {
      grid-template-columns: 1fr 1fr;
      grid-template-rows: auto auto minmax(0, 1fr);
      grid-template-areas:
        'bild bild'
        'wetter abfahrten'
        'heute heute';
      row-gap: 1.75rem;
    }
    /* Auf breiten Tablets blieben sonst Wetter und Termine ohne Platz. Zusammen brauchen sie rund 31rem. */
    .bild {
      justify-self: center;
      width: min(100%, (var(--platz) - 31rem) * 16 / 9);
    }
  }
</style>
