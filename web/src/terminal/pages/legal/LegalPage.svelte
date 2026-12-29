<script lang="ts">
  import type { Snippet } from 'svelte';
  import { language } from '../../../lib/language.svelte';
  import OpenMark from '../../../lib/OpenMark.svelte';
  import { TOPIC_INFO } from '../../../lib/topics';
  import type { Stand } from '../../../lib/types';
  import { navigation } from '../../navigation.svelte';
  import Card from '../../ui/Card.svelte';
  import Page from '../../ui/Page.svelte';
  import ScrollArea from '../../ui/ScrollArea.svelte';
  import Strip from '../../ui/Strip.svelte';

  /** Gemeinsamer Rahmen für Impressum, Datenschutz und Quellen. Der Titel steht schon in der Kopfzeile. */
  let { topic, stand, html, children }: { topic: (typeof TOPICS)[number]; stand?: Stand; html?: string; children?: Snippet } = $props();

  const TOPICS = ['impressum', 'datenschutz', 'quellen'] as const;
  const LABEL = { de: 'Rechtliches', it: 'Informazioni legali', en: 'Legal information' };
</script>

<Page>
  <ScrollArea>
    <OpenMark {stand} />
    {#if html}<div class="fliesstext">{@html html}</div>{/if}
    {@render children?.()}
  </ScrollArea>

  {#snippet strip()}
    <Strip label={LABEL[language.current]} current={topic}>
      {#each TOPICS as item (item)}
        <Card icon={TOPIC_INFO[item].icon} title={TOPIC_INFO[item].title[language.current]} width="min(26rem, 29vw)" current={item === topic} onclick={() => navigation.replace(item)} />
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  .fliesstext {
    max-width: 56rem;
    padding: 0.5rem 0 1.5rem;
  }
</style>
