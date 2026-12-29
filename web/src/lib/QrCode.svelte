<script lang="ts">
  import { qrShape } from './qr';

  /** QR-Code auf eigenem hellem Grund mit vier Modulen Ruhezone. Dunkel auf Hell, sonst scheitern ältere Kameras. */
  let { text, label }: { text: string; label: string } = $props();

  const shape = $derived(qrShape(text));
</script>

<svg viewBox="-4 -4 {shape.size + 8} {shape.size + 8}" role="img" aria-label={label} shape-rendering="crispEdges">
  <rect x="-4" y="-4" width={shape.size + 8} height={shape.size + 8} fill="#fff" />
  <path d={shape.path} fill="#171717" />
</svg>

<style>
  svg {
    width: 100%;
    height: auto;
    aspect-ratio: 1;
  }
</style>
