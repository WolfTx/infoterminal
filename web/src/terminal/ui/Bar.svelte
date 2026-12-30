<script lang="ts">
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import Safe from '../../lib/Safe.svelte';
  import { navigation } from '../navigation.svelte';
  import { shell } from '../shell.svelte';
  import Languages from './Languages.svelte';

  /** Leiste am unteren Rand jeder Themenseite. Zurück und Start stehen immer an derselben Stelle. */
  const T = {
    de: { zurueck: 'Zurück', start: 'Start', hoch: 'Nach oben blättern', runter: 'Weiterlesen' },
    it: { zurueck: 'Indietro', start: 'Inizio', hoch: 'Scorrere verso l’alto', runter: 'Continua' },
    en: { zurueck: 'Back', start: 'Home', hoch: 'Scroll up', runter: 'Read on' },
  };
  const t = $derived(T[language.current]);
  const pager = $derived(shell.pager);
</script>

<nav class={{ voll: shell.twoRows }}>
  <button type="button" class="knopf" onclick={() => navigation.back()}><Icon name="arrow-left" />{t.zurueck}</button>
  <button type="button" class="knopf" onclick={() => navigation.home()}><Icon name="house" />{t.start}</button>
  <div class="mitte">
    {#if shell.tools}
      <!-- wie die Auswahl in App.svelte -->
      {#key shell.tools}<Safe name="Schaltflächen">{@render shell.tools()}</Safe>{/key}
    {/if}
    {#if shell.paging}
      <button type="button" class="knopf rund" aria-label={t.hoch} disabled={!pager?.canBack} onclick={() => pager?.back()}><Icon name="chevron-up" /></button>
      <button type="button" class="knopf lesen" disabled={!pager?.canForward} onclick={() => pager?.forward()}><Icon name="chevron-down" />{t.runter}</button>
    {/if}
  </div>
  <Languages onGround />
</nav>

<style>
  nav {
    flex: none;
    display: flex;
    align-items: center;
    gap: 1rem;
    height: var(--leiste);
    padding: 0 var(--rand);
  }
  .mitte {
    flex: 1;
    display: flex;
    justify-content: center;
    gap: 1rem;
  }
  .knopf,
  .mitte :global(.knopf) {
    display: flex;
    align-items: center;
    justify-content: center;
    gap: 0.75rem;
    min-width: 4.75rem;
    height: 4.75rem;
    padding: 0 1.75rem 0 1.35rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-grund);
    color: var(--text);
    font-size: 1.5rem;
    font-weight: 600;
    white-space: nowrap;
    transition:
      transform 120ms,
      opacity 200ms;
  }
  .knopf:active:not(:disabled),
  .mitte :global(.knopf:active:not(:disabled)) {
    transform: scale(0.97);
    background: var(--farbe-weiss);
  }
  .mitte :global(.knopf[aria-pressed='true']) {
    background: var(--farbe-weiss);
    box-shadow: inset 0 -0.35rem 0 var(--farbe-akzent);
  }
  .knopf:disabled,
  .mitte :global(.knopf:disabled) {
    opacity: 0.4;
  }
  .knopf :global(svg),
  .mitte :global(.knopf svg) {
    width: 2.25rem;
    height: 2.25rem;
    flex: none;
  }
  .rund,
  .mitte :global(.rund) {
    padding: 0;
  }
  .lesen {
    min-width: 15rem;
  }
  @container seite (width < 92rem) {
    nav {
      gap: 0.75rem;
    }
    .knopf,
    .mitte :global(.knopf) {
      height: 3.75rem;
      min-width: 3.75rem;
      padding: 0 1.1rem 0 0.9rem;
      font-size: 1.25rem;
      gap: 0.5rem;
    }
    .rund,
    .mitte :global(.rund) {
      padding: 0;
    }
    .lesen {
      min-width: 10rem;
    }
    .mitte {
      gap: 0.75rem;
    }
  }
  /* Hochkant ist für Werkzeuge der Seite und Blättern neben Zurück und Start kein Platz. Die Leiste
     wird dann zweizeilig (Höhe in App.svelte), Zurück und Start bleiben, wo sie sind. */
  @container seite (orientation: portrait) {
    .voll {
      flex-wrap: wrap;
      align-content: center;
    }
    .voll .mitte {
      flex-basis: 100%;
      order: -1;
    }
    .voll :global(.sprachen) {
      margin-left: auto;
    }
  }
</style>
