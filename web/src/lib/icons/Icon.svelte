<script lang="ts">
  import { symbol } from './registry';

  /** Symbol nach Kennung (Lucide). Schmückt nur; der Text daneben trägt die Aussage. */
  let { name, stroke = 1.75 }: { name: string; stroke?: number } = $props();
  const Component = $derived(symbol(name));
</script>

<Component size="100%" strokeWidth={stroke} aria-hidden="true" focusable="false" />
