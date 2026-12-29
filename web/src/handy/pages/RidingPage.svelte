<script lang="ts">
  import PartnerPage from './partner/PartnerPage.svelte';

  let { id }: { id: string | null } = $props();
</script>

<PartnerPage partner="reiterhof" {id} />
