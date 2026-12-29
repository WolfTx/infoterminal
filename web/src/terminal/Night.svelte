<script lang="ts">
  import { idle } from './idle.svelte';

  /** Außerhalb der Betriebszeit: schwarzer Schirm. Wer ihn berührt, bekommt trotzdem Auskunft. */
</script>

<button type="button" class="nacht" aria-label="Bildschirm wecken · Attivare lo schermo · Wake the screen" onclick={() => idle.wake()}></button>

<style>
  .nacht {
    position: fixed;
    inset: 0;
    z-index: 20;
    width: 100%;
    background: #000;
    cursor: none;
  }
</style>
