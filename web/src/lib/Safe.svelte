<script lang="ts">
  import { onDestroy, type Snippet } from 'svelte';
  import { discardRecalled } from './live.svelte';

  /**
   * Hält Fehler in einem Baustein oder einer Seite fest, z. B. nach einer unerwarteten Antwort einer
   * Quelle: Dort steht dann `failed` oder nichts, alles andere läuft weiter. Nach kurzer Pause versucht
   * er es noch einmal, ohne den gemerkten Stand, falls es an dem lag.
   */
  let { name, failed, children }: { name: string; failed?: Snippet; children: Snippet } = $props();

  const PAUSE = 10_000;
  let timer: ReturnType<typeof setTimeout> | undefined;
  onDestroy(() => clearTimeout(timer));

  function failure(error: unknown, reset: () => void) {
    console.error(`${name} fehlgeschlagen`, error);
    discardRecalled();
    timer = setTimeout(reset, PAUSE);
  }
</script>

<svelte:boundary onerror={failure} {failed}>
  {@render children()}
</svelte:boundary>
