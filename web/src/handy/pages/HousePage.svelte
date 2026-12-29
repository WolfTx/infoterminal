<script lang="ts">
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import { language } from '../../lib/language.svelte';
  import Photo from '../../lib/Photo.svelte';
  import Times from '../../lib/Times.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import { router } from '../router.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const ROOMS = { de: 'Zimmer & Ausstattung', it: 'Camere e dotazione', en: 'Rooms & facilities' };
  const house = $derived(content.current!.haus);
  const section = $derived(house.abschnitte.find((s) => s.id === id));
</script>

{#if section}
  <Title title={section.titel} stand={section.stand} />
  {#if content.image(section.bild)}
    <div class="foto"><Photo id={section.bild} sizes="(width < 46rem) 100vw, 46rem" credit eager /></div>
  {:else}
    <p class="kern absatz">{section.kurz}</p>
  {/if}
  {#if section.zeiten?.length}<div class="absatz"><Times times={section.zeiten} large /></div>{/if}
  <div class="fliesstext absatz">{@html section.textHtml}</div>
  {#if section.kontakt}<div class="kontakt"><Contact contact={section.kontakt} links /></div>{/if}
{:else}
  <Title title={TOPIC_INFO.haus.title[language.current]} />
  <div class="fliesstext absatz">{@html house.einleitungHtml}</div>
  <LinkList
    items={[
      { href: router.href('zimmer'), title: ROOMS[language.current], icon: 'bed-double' },
      ...house.abschnitte.map((s) => ({ href: router.href('haus', s.id), title: s.titel, line: s.kurz, icon: s.symbol })),
    ]}
  />
{/if}

<style>
  .foto {
    height: 14rem;
    margin-top: 1rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .absatz {
    margin-top: 1rem;
  }
  .kern {
    font-weight: 600;
  }
  .kontakt {
    margin-top: 1.5rem;
  }
</style>
