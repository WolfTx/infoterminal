<script lang="ts">
  import ToursPage from './tours/ToursPage.svelte';

  let { id }: { id: string | null } = $props();
</script>

<ToursPage art="wandern" {id} />
