<script lang="ts">
  import { language } from '../../lib/language.svelte';
  import type { Topic } from '../../lib/route';
  import { TOPIC_INFO } from '../../lib/topics';
  import { navigation } from '../navigation.svelte';

  /**
   * Unsichtbare Schaltfläche über einem Bereich des Himmels. Bedient wird unten; wer trotzdem
   * auf das Wetter tippt, soll dort ankommen. Der Bereich darunter braucht `position: relative`.
   */
  let { topic, id = null }: { topic: Topic; id?: string | null } = $props();
</script>

<button type="button" tabindex="-1" aria-label={TOPIC_INFO[topic].title[language.current]} onclick={() => navigation.go(topic, id)}></button>

<style>
  button {
    position: absolute;
    inset: -0.25rem -0.75rem;
    border-radius: var(--radius);
  }
  button:active {
    background: rgb(24 44 68 / 0.08);
  }
</style>
