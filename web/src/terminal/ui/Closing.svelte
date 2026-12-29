<script lang="ts">
  import { language } from '../../lib/language.svelte';
  import { navigation } from '../navigation.svelte';

  /**
   * Kurz vor dem Rücksprung: Wer noch liest, soll wissen, warum die Seite gleich weg ist. Liegt
   * über allem, auch über dem Fernsehen im ganzen Bildschirm, und auf der Bergkette: Dort verdeckt
   * er weder den Text noch Schaltflächen. App gibt die Höhen vor. Die Startseite schließt nicht, sie
   * wechselt nur zu Deutsch.
   */
  let { seconds }: { seconds: number } = $props();

  const T = {
    de: (s: number) => `Diese Seite schließt in ${s === 1 ? 'einer Sekunde' : `${s} Sekunden`}. Zum Weiterlesen kurz berühren.`,
    it: (s: number) => `Questa pagina si chiude tra ${s === 1 ? 'un secondo' : `${s} secondi`}. Per continuare a leggere tocchi lo schermo.`,
    en: (s: number) => `This page closes in ${s === 1 ? 'one second' : `${s} seconds`}. Touch the screen to keep reading.`,
  };
  const START = {
    it: (s: number) => `Tra ${s === 1 ? 'un secondo' : `${s} secondi`} lo schermo torna in tedesco. Per restare in italiano basta toccarlo.`,
    en: (s: number) => `The screen returns to German in ${s === 1 ? 'one second' : `${s} seconds`}. Touch it to stay in English.`,
  };
  const lang = $derived(language.current);
  const start = $derived(navigation.isHome);
</script>

<p role="status" class={{ start }}>{(start && lang !== 'de' ? START[lang] : T[lang])(seconds)}</p>

<style>
  p {
    position: absolute;
    z-index: 15;
    left: 50%;
    bottom: calc(var(--boden) - var(--kette));
    transform: translateX(-50%);
    width: max-content;
    max-width: calc(100% - 2 * var(--rand));
    padding: 0.9rem 1.75rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-anthrazit);
    color: #fff;
    font-weight: 550;
    text-align: center;
    pointer-events: none;
  }
  .start {
    bottom: calc(var(--boden) - var(--kette-start) + 0.25rem);
  }
  @container seite (width < 92rem) {
    p {
      font-size: 1.25rem;
    }
  }
</style>
