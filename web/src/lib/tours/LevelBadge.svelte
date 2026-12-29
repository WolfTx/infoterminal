<script lang="ts">
  import type { LawinenStufe } from '../types';
  import { levelColor } from '../weather/avalanche';

  /** Lawinenstufe als farbiges Schild. Die Stufe steht daneben in Worten. */
  let { level }: { level: LawinenStufe['stufe'] } = $props();
</script>

<span class={{ hoechste: level === 5 }} style:--farbe={levelColor(level)} aria-hidden="true">{level}</span>

<style>
  span {
    flex: none;
    display: grid;
    place-items: center;
    width: 1.6em;
    height: 1.6em;
    border-radius: 0.25em;
    background: var(--farbe);
    color: var(--farbe-anthrazit);
    font-weight: 750;
    box-shadow: inset 0 0 0 1px rgb(23 23 23 / 0.25);
  }
  /* Auf dem rot-schwarzen Muster wäre die Zahl nicht zu lesen. */
  .hoechste {
    background: #171717;
    color: #fff;
    box-shadow: inset 0 0 0 0.2em #ff0000;
  }
</style>
