<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import LegalPage from './legal/LegalPage.svelte';

  const {}: { id: string | null } = $props();

  const privacy = $derived(content.current!.recht.datenschutz);
</script>

<LegalPage topic="datenschutz" stand={privacy.stand} html={privacy.textHtml} />
