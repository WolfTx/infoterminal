<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import LegalText from './legal/LegalText.svelte';

  const {}: { id: string | null } = $props();
</script>

<LegalText text={content.current!.recht.datenschutz} />
