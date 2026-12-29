<script lang="ts">
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import Photo from '../../lib/Photo.svelte';

  /**
   * Große Bilder zum Durchblättern: mit dem Finger, mit den Pfeilen oder über die Vorschaubilder.
   * Die Schaltflächen liegen am unteren Bildrand, dort erreicht man sie auch im Sitzen.
   */
  let { photos }: { photos: string[] } = $props();

  const T = {
    de: { bilder: 'Bilder', zurueck: 'Voriges Bild', vor: 'Nächstes Bild', bild: (n: number, von: number) => `Bild ${n} von ${von}` },
    it: { bilder: 'Immagini', zurueck: 'Immagine precedente', vor: 'Immagine successiva', bild: (n: number, von: number) => `Immagine ${n} di ${von}` },
    en: { bilder: 'Pictures', zurueck: 'Previous picture', vor: 'Next picture', bild: (n: number, von: number) => `Picture ${n} of ${von}` },
  };
  const t = $derived(T[language.current]);

  let track = $state<HTMLElement>();
  let thumbs = $state<HTMLElement>();
  let current = $state(0);

  /** Das gewählte Bild gilt sofort, nicht erst am Ziel: So zählt auch bei schnellem Tippen jeder Tipp. */
  function show(index: number) {
    current = index;
    track?.scrollTo({ left: index * track.clientWidth });
  }

  /** Bei vielen Bildern passen nicht alle Vorschaubilder in die Reihe: Das gewählte bleibt in der Mitte. */
  $effect(() => {
    const thumb = thumbs?.children[current] as HTMLElement | undefined;
    if (thumb) thumbs?.scrollTo({ left: thumb.offsetLeft - (thumbs.clientWidth - thumb.offsetWidth) / 2 });
  });
</script>

<div class="galerie" role="group" aria-label={t.bilder}>
  <div class="spur" bind:this={track} onscrollend={({ currentTarget }) => (current = Math.round(currentTarget.scrollLeft / currentTarget.clientWidth))}>
    {#each photos as id, i}
      <div class="bild"><Photo {id} sizes="60vw" credit eager={i === 0} /></div>
    {/each}
  </div>
  {#if photos.length > 1}
    <div class="wahl">
      <button type="button" class="pfeil" data-schnell aria-label={t.zurueck} disabled={current === 0} onclick={() => show(current - 1)}><Icon name="chevron-left" /></button>
      <div class="vorschau" bind:this={thumbs}>
        {#each photos as id, i}
          <button type="button" aria-label={t.bild(i + 1, photos.length)} aria-current={i === current} onclick={() => show(i)}><Photo {id} sizes="10vw" decorative /></button>
        {/each}
      </div>
      <button type="button" class="pfeil" data-schnell aria-label={t.vor} disabled={current === photos.length - 1} onclick={() => show(current + 1)}><Icon name="chevron-right" /></button>
    </div>
  {/if}
</div>

<style>
  .galerie {
    display: grid;
    grid-template: minmax(0, 1fr) auto / minmax(0, 1fr);
    height: 100%;
    min-width: 0;
  }
  .spur {
    display: flex;
    overflow-x: auto;
    overscroll-behavior: contain;
    scrollbar-width: none;
    scroll-snap-type: x mandatory;
    touch-action: pan-x;
    border-radius: var(--radius);
  }
  .bild {
    flex: 0 0 100%;
    scroll-snap-align: start;
  }
  .wahl {
    --luecke: 0.75rem;
    display: flex;
    gap: var(--luecke);
    height: 5rem;
    margin-top: 0.75rem;
  }
  button {
    border-radius: var(--radius);
    overflow: hidden;
  }
  .pfeil {
    flex: none;
    display: grid;
    place-items: center;
    width: 5rem;
    background: var(--farbe-boden);
    color: var(--farbe-grund);
    transition: opacity 200ms;
  }
  .pfeil :global(svg) {
    width: 2.5rem;
    height: 2.5rem;
  }
  .pfeil:disabled {
    opacity: 0.3;
  }
  /* Der Rand ringsum lässt dem Rahmen des gewählten Bildes Platz. */
  .vorschau {
    position: relative;
    display: flex;
    gap: var(--luecke);
    min-width: 0;
    margin: -0.375rem;
    padding: 0.375rem;
    overflow-x: auto;
    overscroll-behavior: contain;
    scrollbar-width: none;
    touch-action: pan-x;
  }
  .vorschau button {
    flex: 0 1 7.5rem;
    min-width: 4.5rem;
  }
  .vorschau [aria-current='true'] {
    outline: 0.25rem solid var(--farbe-akzent);
    outline-offset: 0.125rem;
  }
  @container seite (width < 92rem) {
    .wahl {
      --luecke: 0.6rem;
      height: 3.5rem;
      margin-top: 0.6rem;
    }
    .pfeil {
      width: 3.5rem;
    }
    .vorschau button {
      flex-basis: 5.25rem;
      min-width: 3.5rem;
    }
  }
  @media (prefers-reduced-motion: no-preference) {
    .spur,
    .vorschau {
      scroll-behavior: smooth;
    }
  }
</style>
