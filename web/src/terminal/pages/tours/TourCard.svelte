<script lang="ts">
  import { content } from '../../../lib/content.svelte';
  import { language } from '../../../lib/language.svelte';
  import { TOPIC_INFO } from '../../../lib/topics';
  import { TOPIC, type ListedTour } from '../../../lib/tours/tours';
  import { facts, tag, warning } from '../../../lib/tours/words';
  import { shell } from '../../shell.svelte';
  import Card from '../../ui/Card.svelte';

  /** Auswahlkarte mit derselben Nummer wie auf der Landkarte */
  let { entry, current, onclick }: { entry: ListedTour; current: boolean; onclick: () => void } = $props();

  const { tour } = $derived(entry);
</script>

<Card
  title={tour.titel}
  tag={tag(entry, language.current)}
  warn={warning(entry)}
  line={facts(tour, language.current)
    .slice(0, shell.narrow ? 2 : 3)
    .join(' · ')}
  photo={content.image(tour.bild) && tour.bild}
  icon={TOPIC_INFO[TOPIC[tour.art]].icon}
  number={entry.number}
  width={shell.narrow ? '28rem' : '32rem'}
  quiet={!entry.fits}
  {current}
  {onclick}
/>
