<script lang="ts">
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import type { Topic } from '../../lib/route';
  import { TOPIC_INFO } from '../../lib/topics';
  import { navigation } from '../navigation.svelte';

  /** Kachel der Startseite: Thema und eine Zeile, die gerade stimmt */
  let { topic, title, line, alert = false }: { topic: Topic; title?: string; line?: string | undefined; alert?: boolean } = $props();

  const info = $derived(TOPIC_INFO[topic]);
</script>

<button type="button" class="kachel {info.group}" onclick={() => navigation.go(topic)}>
  <span class="symbol"><Icon name={info.icon} stroke={1.5} /></span>
  <span class="worte">
    <span class="titel">{title ?? info.title[language.current]}</span>
    <span class={['zeile', { alert }]}>{line ?? ''}</span>
  </span>
</button>

<style>
  .kachel {
    display: grid;
    grid-template-rows: 1fr auto;
    gap: 0.35rem;
    min-width: 0;
    padding: 0.7rem 1.2rem 0.6rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-grund);
    color: var(--text);
    overflow: hidden;
    transition:
      transform 120ms,
      background-color 120ms;
  }
  .kachel:active {
    transform: scale(0.975);
    background: var(--farbe-weiss);
  }
  .draussen {
    --akzent: var(--gruppe-draussen);
  }
  .unterwegs {
    --akzent: var(--gruppe-unterwegs);
  }
  .haus {
    --akzent: var(--gruppe-haus);
  }
  .symbol {
    width: 3.25rem;
    height: 3.25rem;
    color: var(--akzent);
  }
  .worte {
    display: grid;
    min-width: 0;
  }
  .titel {
    font-size: 1.5625rem;
    font-weight: 650;
    line-height: 1.2;
    letter-spacing: -0.02em;
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .zeile {
    min-height: 1.4em;
    font-size: 1.1875rem;
    line-height: 1.4;
    color: var(--text-leise);
    white-space: nowrap;
    overflow: hidden;
    text-overflow: ellipsis;
  }
  .alert {
    color: var(--stufe-sperre);
    font-weight: 600;
  }
  /* Kleine Geräte quer: Symbol neben dem Titel. Er hat immer Platz für zwei Zeilen, so steht in allen Kacheln alles gleich hoch. */
  @container seite (width < 92rem) and (orientation: landscape) {
    .kachel {
      grid-template: 2.75rem 2.5rem / auto minmax(0, 1fr);
      align-content: center;
      align-items: center;
      gap: 0.25rem 0.5rem;
      padding: 0 0.625rem;
    }
    .symbol {
      width: 1.875rem;
      height: 1.875rem;
    }
    .worte {
      display: contents;
    }
    .titel {
      font-size: 1.1875rem;
      line-height: 1.15;
      white-space: normal;
      text-wrap: balance;
    }
    .zeile {
      grid-column: 1 / -1;
      align-self: start;
      display: -webkit-box;
      -webkit-box-orient: vertical;
      -webkit-line-clamp: 2;
      line-clamp: 2;
      font-size: 1rem;
      line-height: 1.25;
      white-space: normal;
      text-wrap: balance;
    }
  }
  @container seite (orientation: portrait) {
    .kachel {
      grid-template-rows: none;
      grid-template-columns: auto minmax(0, 1fr);
      align-items: center;
      gap: 1.25rem;
    }
  }
</style>
