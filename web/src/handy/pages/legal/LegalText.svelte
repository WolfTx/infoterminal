<script lang="ts">
  import { withLinks } from '../../../lib/legal/links';
  import type { Stand } from '../../../lib/types';
  import Title from '../../ui/Title.svelte';

  /** Impressum und Datenschutz auf dem Handy */
  let { text }: { text: { titel: string; textHtml: string; stand: Stand } } = $props();
</script>

<Title title={text.titel} stand={text.stand} />
<div class="fliesstext">{@html withLinks(text.textHtml)}</div>

<style>
  .fliesstext {
    margin-top: 1rem;
    overflow-wrap: break-word;
  }
</style>
