<script lang="ts" module>
  /** Ein Vorschaubild im Filmstreifen */
  export interface Thumb {
    key: string;
    url: string;
    /** steht im Bild; ohne Beschriftung braucht es `aria` */
    label?: string | undefined;
    aria?: string | undefined;
  }
</script>

<script lang="ts">
  import type { Snippet } from 'svelte';
  import { language } from '../language.svelte';

  /**
   * Ein Bild groß und unbeschnitten, dazu eine Auswahl als Filmstreifen: der Tag einer Webcam oder
   * mehrere Orte. `caption` liegt unten im Bild. Bis das große da ist, steht `preview` an seiner Stelle.
   */
  let {
    url,
    alt,
    format,
    preview,
    href,
    caption,
    stacked = false,
    film,
    filmLabel,
    shown,
    onchoose,
  }: {
    url: string;
    alt: string;
    /** Breite durch Höhe */
    format: number;
    preview?: string | undefined;
    /** Ein Tipp auf das Bild führt dorthin; nur am Handy */
    href?: string | undefined;
    caption: Snippet;
    /** Zeilen der Beschriftung untereinander statt nebeneinander */
    stacked?: boolean;
    film: Thumb[];
    filmLabel: string;
    shown: number;
    onchoose: (position: number) => void;
  } = $props();

  const MISSING = { de: 'Das Bild lässt sich gerade nicht laden.', it: 'Al momento non è possibile caricare l’immagine.', en: 'The picture cannot be loaded right now.' };

  let broken = $state<string>();
  let strip = $state<HTMLElement>();

  // Das gewählte Bild in die Mitte des Films rücken. Nur den Film rollen: scrollIntoView zöge am
  // Handy die ganze Seite mit.
  $effect(() => {
    const thumb = strip?.children[shown] as HTMLElement | undefined;
    if (!strip || !thumb) return;
    const { offsetLeft: left, offsetTop: top, offsetWidth: width, offsetHeight: height } = thumb;
    strip.scrollTo({ left: left - (strip.clientWidth - width) / 2, top: top - (strip.clientHeight - height) / 2, behavior: 'smooth' });
  });
</script>

{#snippet picture()}
  {#key url}<img src={url} {alt} onerror={() => (broken = url)} />{/key}
{/snippet}

<div class="rahmen">
  <div class={['webcam', { 'mit-film': film.length > 1, lang: film.length > 4 }]} style:--format={format}>
    <figure style:background-image={preview && broken !== url ? `url("${preview}")` : undefined}>
      {#if broken === url}
        <p>{MISSING[language.current]}</p>
      {:else}
        {#if href}<a {href} target="_blank" rel="noopener">{@render picture()}</a>{:else}{@render picture()}{/if}
        <figcaption class={{ untereinander: stacked }}>{@render caption()}</figcaption>
      {/if}
    </figure>
    {#if film.length > 1}
      <div class="film" role="group" aria-label={filmLabel} bind:this={strip}>
        {#each film as thumb, i (thumb.key)}
          <button type="button" aria-label={thumb.label ? undefined : thumb.aria} aria-current={i === shown} onclick={() => onchoose(i)}>
            <img src={thumb.url} alt="" loading="lazy" />
            {#if thumb.label}<span>{thumb.label}</span>{/if}
          </button>
        {/each}
      </div>
    {/if}
  </div>
</div>

<style>
  /* Grundform (Handy, Terminal hochkant): Bild über die ganze Breite, Film darunter */
  .webcam {
    --luecke: 0.6rem;
  }
  figure,
  button {
    position: relative;
    aspect-ratio: var(--format);
    border-radius: var(--radius);
    overflow: hidden;
    background: var(--farbe-grund-tief) center / cover;
  }
  img {
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  p {
    display: grid;
    place-items: center;
    height: 100%;
    padding: 1rem;
    text-align: center;
  }
  figcaption,
  button span {
    position: absolute;
    left: 0;
    bottom: 0;
    padding: 0.35em 0.75em;
    border-top-right-radius: var(--radius);
    background: rgb(23 23 23 / 0.8);
    color: #fff;
    font-variant-numeric: tabular-nums;
    line-height: 1.3;
  }
  figcaption {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0 0.75em;
  }
  .untereinander {
    display: grid;
    text-wrap: balance;
  }
  figcaption :global(b) {
    font-size: 1.35em;
    font-weight: 600;
  }
  figcaption :global(strong) {
    font-weight: 600;
  }
  figcaption :global(:is(span, a)) {
    color: inherit;
    font-size: max(0.85em, var(--text-klein));
  }
  .film {
    position: relative;
    display: flex;
    gap: var(--luecke);
    margin-top: var(--luecke);
    overflow-x: auto;
    overscroll-behavior: contain;
    scrollbar-width: none;
  }
  button {
    flex: none;
    width: 38%;
  }
  /* Lange Ortsnamen brauchen auf kleinen Handys fast die ganze Breite. */
  button span {
    padding-inline: 0.5em;
    font-size: var(--text-klein);
  }
  button[aria-current='true']::after {
    content: '';
    position: absolute;
    inset: 0;
    border: 0.25rem solid var(--farbe-akzent);
    border-radius: inherit;
  }
  @container seite (orientation: landscape) {
    .rahmen {
      container-type: size;
      height: 100%;
    }
    /*
     * Vier Vorschaubilder übereinander; das große Bild nimmt, was daneben und in der Höhe bleibt. Gibt es mehr,
     * ist das letzte angeschnitten: So sieht jeder, dass der Film weitergeht.
     */
    .webcam {
      --sichtbar: 4;
      --klein: calc((100cqh - (round(up, var(--sichtbar), 1) - 1) * var(--luecke)) / var(--sichtbar));
      display: flex;
      gap: 1.25rem;
      height: 100%;
    }
    figure {
      flex: none;
      align-self: start;
      width: min(100cqw, 100cqh * var(--format));
    }
    .mit-film figure {
      width: min(100cqw - var(--klein) * var(--format) - 1.25rem, 100cqh * var(--format));
    }
    .lang {
      --sichtbar: 4.5;
    }
    .film {
      flex-direction: column;
      margin: 0;
      overflow: hidden auto;
    }
    button {
      width: auto;
      height: var(--klein);
    }
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .lang {
      --sichtbar: 3.5;
    }
  }
  /* Hochkant stehen vier nebeneinander. Was unten nicht mehr hineinpasst, holt der Finger herauf. */
  @container seite (orientation: portrait) {
    .rahmen,
    .webcam {
      display: flex;
      flex-direction: column;
      height: 100%;
    }
    figure {
      flex: none;
    }
    .film {
      display: grid;
      grid-template-columns: repeat(4, minmax(0, 1fr));
      grid-auto-rows: max-content;
      flex: 0 1 auto;
      min-height: 0;
      overflow: hidden auto;
    }
    button {
      width: auto;
    }
  }
</style>
