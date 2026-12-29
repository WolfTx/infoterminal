<script lang="ts">
  import Icon from '../../lib/icons/Icon.svelte';
  import NumberBadge from '../../lib/NumberBadge.svelte';
  import Photo from '../../lib/Photo.svelte';
  import { TONE_ICONS } from '../../lib/tours/notice';

  /** Auswahlkarte auf dem Boden: Foto oder Symbol, Titel, eine Zeile dazu */
  let {
    title,
    lang,
    line,
    photo,
    icon,
    tag,
    warn,
    number,
    quiet = false,
    current = false,
    compact = false,
    disabled = false,
    width,
    onclick,
  }: {
    title: string;
    /** Sprache des Titels, falls er nur in einer vorliegt */
    lang?: string | undefined;
    line?: string | undefined;
    photo?: string | undefined;
    icon?: string | undefined;
    /** kurzes Wort über dem Titel, z. B. „leicht“ oder „heute“ */
    tag?: string | undefined;
    /** Warnzeichen vor `tag`: rot bei Gefahr, orange, wenn niemand sie kennt */
    warn?: 'gefahr' | 'vorsicht' | undefined;
    /** dieselbe Nummer wie auf der Landkarte; `quiet`, wenn sie dort zurücktritt */
    number?: number | undefined;
    quiet?: boolean;
    current?: boolean;
    /** flache Karte für zweireihige Auswahl: Symbol und Titel in einer Zeile */
    compact?: boolean;
    /** Hier gibt es nichts zu öffnen; die Karte tritt zurück und lässt sich nicht antippen. */
    disabled?: boolean;
    width?: string;
    onclick: () => void;
  } = $props();
</script>

<button type="button" class={['karte', { 'mit-foto': photo, flach: compact, nummeriert: number !== undefined }]} aria-current={current} style:width={width ?? (compact ? undefined : '26rem')} {disabled} {onclick}>
  {#if photo}
    <span class="foto"><Photo id={photo} sizes="20vw" decorative /></span>
  {:else if icon}
    <span class="symbol"><Icon name={icon} stroke={1.5} /></span>
  {/if}
  <span class="worte">
    {#if tag}<span class={['kurzwort', warn]}>{#if warn}<Icon name={TONE_ICONS[warn]} stroke={2.25} />{/if}{tag}</span>{/if}
    <span class="titel" {lang}>{title}</span>
    {#if line}<span class="zeile">{line}</span>{/if}
  </span>
  {#if number !== undefined}<span class="nummer"><NumberBadge {number} {quiet} /></span>{/if}
</button>

<style>
  .karte {
    position: relative;
    flex: none;
    display: flex;
    align-items: center;
    gap: 1.1rem;
    height: 100%;
    padding: 0.9rem 1.25rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-grund);
    color: var(--text);
    overflow: hidden;
    transition:
      transform 120ms,
      background-color 120ms;
  }
  .karte:active {
    transform: scale(0.98);
    background: var(--farbe-weiss);
  }
  .karte[aria-current='true'] {
    background: var(--farbe-weiss);
  }
  /* Der Strich der gewählten Karte läuft auch über das Foto. */
  .karte[aria-current='true']::after {
    content: '';
    position: absolute;
    inset: 0;
    border-radius: inherit;
    box-shadow: inset 0 -0.5rem 0 var(--farbe-akzent);
    pointer-events: none;
  }
  .karte:disabled {
    background: none;
    box-shadow: inset 0 0 0 0.125rem var(--farbe-boden-hell);
    color: var(--text-auf-boden-leise);
  }
  .karte:disabled :is(.kurzwort, .zeile) {
    color: inherit;
  }
  .mit-foto {
    padding: 0 1.1rem 0 0;
  }
  .foto {
    flex: none;
    width: 38%;
    height: 100%;
  }
  .flach {
    gap: 0.75rem;
    padding: 0.3rem 1.25rem 0.3rem 1rem;
  }
  .symbol {
    flex: none;
    width: 3.25rem;
    height: 3.25rem;
    color: var(--farbe-akzent);
  }
  .nummer {
    position: absolute;
    left: 0;
    top: 0;
    font-size: 1.375rem;
  }
  .worte {
    display: grid;
    gap: 0.2rem;
    min-width: 0;
    line-height: 1.2;
  }
  .kurzwort {
    font-size: var(--text-klein);
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  .gefahr,
  .vorsicht {
    display: flex;
    align-items: center;
    gap: 0.35em;
    color: var(--stufe-sperre);
  }
  .vorsicht {
    color: var(--stufe-behinderung);
  }
  .kurzwort > :global(svg) {
    flex: none;
    width: 1.25em;
    height: 1.25em;
  }
  .titel {
    font-size: 1.4375rem;
    font-weight: 650;
    letter-spacing: -0.01em;
  }
  .titel,
  .zeile {
    display: -webkit-box;
    -webkit-box-orient: vertical;
    -webkit-line-clamp: 3;
    line-clamp: 3;
    overflow: hidden;
  }
  .flach .symbol {
    width: 2.25rem;
    height: 2.25rem;
  }
  .flach .titel {
    font-size: 1.3125rem;
    white-space: nowrap;
  }
  .flach[aria-current='true']::after {
    box-shadow: inset 0 -0.35rem 0 var(--farbe-akzent);
  }
  .zeile {
    font-size: 1.1875rem;
    color: var(--text-leise);
    line-height: 1.3;
  }
  @container seite (width < 92rem) {
    .flach {
      gap: 0.5rem;
      padding: 0.2rem 0.9rem 0.2rem 0.7rem;
    }
    .flach .symbol {
      width: 1.75rem;
      height: 1.75rem;
    }
    .flach .titel {
      font-size: 1.125rem;
    }
    /* Zwei Zeilen füllen die Karte fast aus; sie rücken so weit hoch, dass der Strich darunter Platz hat. */
    .flach .worte {
      gap: 0;
      margin-bottom: 0.3rem;
    }
    .flach[aria-current='true']::after {
      box-shadow: inset 0 -0.25rem 0 var(--farbe-akzent);
    }
  }
  /* Auf kleinen Geräten sind die Karten niedriger. Lange Titel sollen trotzdem ganz dastehen, und das Symbol rückt unter die Nummer. */
  @container seite (width < 92rem) and (orientation: landscape) {
    .karte:not(.flach) .titel {
      font-size: 1.25rem;
    }
    /* Mit „nichts eingetragen“ stehen vier Zeilen da; ohne Abstände bleibt darunter Platz für den Strich. */
    .karte:disabled .worte {
      gap: 0;
    }
    .nummer {
      font-size: 1.25rem;
    }
    .nummeriert .symbol {
      align-self: end;
    }
  }
</style>
