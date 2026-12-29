<script lang="ts">
  import Flag from '../../lib/icons/Flag.svelte';
  import { language } from '../../lib/language.svelte';
  import { LANGS, type Lang } from '../../lib/types';
  import { navigation } from '../navigation.svelte';

  /** Oben rechts wie im Check-in; in der Bodenleiste noch einmal, erreichbar im Sitzen. */
  let { onGround = false }: { onGround?: boolean } = $props();

  const NAMES: Record<Lang, string> = { de: 'Deutsch', it: 'Italiano', en: 'English' };
</script>

<div class={['sprachen', { boden: onGround }]} role="group" aria-label="Sprache · Lingua · Language">
  {#each LANGS as lang (lang)}
    <button type="button" aria-pressed={language.current === lang} aria-label={NAMES[lang]} {lang} onclick={() => navigation.setLanguage(lang)}>
      <span class="flagge"><Flag {lang} /></span>
      <span class="kuerzel">{lang.toUpperCase()}</span>
    </button>
  {/each}
</div>

<style>
  .sprachen {
    display: flex;
    gap: 0.5rem;
  }
  button {
    display: grid;
    justify-items: center;
    gap: 0.35rem;
    min-width: 5rem;
    padding: 0.7rem 0.75rem 0.45rem;
    border-radius: var(--radius);
    border: 0.1875rem solid transparent;
    transition: background-color 150ms;
  }
  button:active {
    background: var(--farbe-grund-tief);
  }
  button[aria-pressed='true'] {
    border-color: var(--farbe-akzent);
    background: var(--farbe-weiss);
  }
  .flagge {
    width: 3.25rem;
  }
  .kuerzel {
    font-size: var(--text-klein);
    font-weight: 600;
    line-height: 1.2;
    letter-spacing: 0.02em;
  }
  .boden button {
    grid-auto-flow: column;
    align-items: center;
    gap: 0.6rem;
    min-height: 4rem;
    padding: 0.5rem 0.9rem;
  }
  .boden .flagge {
    width: 2.5rem;
  }
  .boden button:active {
    background: var(--farbe-boden-hell);
  }
  .boden button[aria-pressed='true'] {
    border-color: var(--farbe-grund);
    background: var(--farbe-boden-hell);
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    button {
      min-width: 4.25rem;
      padding: 0.45rem 0.5rem 0.3rem;
      gap: 0.2rem;
    }
    .flagge {
      width: 2.625rem;
    }
    .kuerzel {
      font-size: 1rem;
    }
    .boden button {
      min-height: 3.5rem;
      padding: 0.4rem 0.6rem;
    }
  }
</style>
