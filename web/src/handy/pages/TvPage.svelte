<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import Title from '../ui/Title.svelte';

  const {}: { id: string | null } = $props();

  const channel = $derived(content.current!.fernsehen);
</script>

<Title title={channel.titel} stand={channel.stand} />
<div class="fliesstext">{@html channel.textHtml}</div>
<div class="links"><ExternalLinks links={channel.links} /></div>

<style>
  .fliesstext {
    margin-top: 1rem;
  }
  .links {
    margin-top: 1.75rem;
  }
</style>
