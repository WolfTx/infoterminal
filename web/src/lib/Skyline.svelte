<script lang="ts">
  import skyline from './skyline.json';

  /**
   * Silhouette der Ortlergruppe, Blick nach Süden: links das Hasenöhrl, rechts der Ortler.
   * Bei 120 rem Breite und 5,9 rem Höhe ist sie nicht überhöht. `from` und `to` sind Höhen in
   * Metern, `start` und `end` der Ausschnitt in der Breite; die Daten reichen bis 1,33.
   */
  let { from = 2300, to = 3950, start = 0, end = 1 }: { from?: number; to?: number; start?: number; end?: number } = $props();

  const [back, front] = $derived(
    skyline.ebenen.map((layer) => {
      const points = layer.punkte.map(([x, height]) => `${(x! * 1000).toFixed(1)},${(100 - ((height! - from) / (to - from)) * 100).toFixed(1)}`);
      return `M0,101 L${points.join(' ')} V101 Z`;
    }),
  );
</script>

<svg viewBox="{start * 1000} 0 {(end - start) * 1000} 100" preserveAspectRatio="none" aria-hidden="true">
  <path class="hinten" d={back} />
  <path class="vorne" d={front} />
</svg>

<style>
  svg {
    width: 100%;
    height: 100%;
    overflow: hidden;
  }
  .hinten {
    fill: var(--farbe-boden-dunst);
  }
  .vorne {
    fill: var(--farbe-boden);
  }
</style>
