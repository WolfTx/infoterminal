<script lang="ts">
  import { language } from '../../lib/language.svelte';

  /** Nur in der Vorführung. In breiten Fenstern führt der Streifen auch zur Ansicht für den großen Bildschirm. */
  const T = {
    de: { text: 'Vorführung: Das Hotel ist erfunden. Das Tal, die Touren und die Live-Daten sind echt.', gross: 'Ansicht am großen Bildschirm' },
    it: { text: 'Dimostrazione: l’hotel è inventato. La valle, gli itinerari e i dati in tempo reale sono veri.', gross: 'La versione per il grande schermo' },
    en: { text: 'Demonstration: the hotel is made up. The valley, the tours and the live data are real.', gross: 'See it on the big screen' },
  };
  const t = $derived(T[language.current]);
</script>

<aside>
  <p>{t.text}</p>
  <a href="/terminal#/{language.current}/">{t.gross}</a>
</aside>

<style>
  aside {
    --fokus: var(--farbe-gold);
    padding: 0.5rem var(--rand-spalte);
    background: var(--farbe-boden);
    color: var(--text-auf-boden);
    font-size: var(--text-klein);
    line-height: 1.4;
  }
  /* Am Handy soll der Streifen schmal bleiben. Dort öffnet die Adresse ohne Pfad die große Ansicht. */
  a {
    display: none;
  }
  @media screen and (width >= 60rem) {
    aside {
      display: flex;
      align-items: center;
      justify-content: center;
      gap: 1.5rem;
      padding-inline: var(--rand);
      font-size: 1rem;
    }
    a {
      display: inline-flex;
      flex: none;
      align-items: center;
      min-height: 2.75rem;
      padding: 0 1.25rem;
      border-radius: var(--radius);
      background: var(--farbe-weiss);
      color: var(--farbe-akzent);
      font-weight: 600;
      text-decoration: none;
    }
  }
</style>
