<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import PoweredBy from '../../lib/PoweredBy.svelte';
  import LegalPage from './legal/LegalPage.svelte';

  const {}: { id: string | null } = $props();

  const imprint = $derived(content.current!.recht.impressum);
</script>

<LegalPage topic="impressum" stand={imprint.stand} html={imprint.textHtml}>
  <PoweredBy ground="hell" />
</LegalPage>
