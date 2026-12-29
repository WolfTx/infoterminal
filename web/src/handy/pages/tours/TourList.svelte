<script lang="ts">
  import { content } from '../../../lib/content.svelte';
  import Icon from '../../../lib/icons/Icon.svelte';
  import { language } from '../../../lib/language.svelte';
  import Photo from '../../../lib/Photo.svelte';
  import type { Topic } from '../../../lib/route';
  import { TOPIC_INFO } from '../../../lib/topics';
  import NumberBadge from '../../../lib/NumberBadge.svelte';
  import { TONE_ICONS } from '../../../lib/tours/notice';
  import type { ListedTour } from '../../../lib/tours/tours';
  import { facts, tag, warning } from '../../../lib/tours/words';
  import { router } from '../../router.svelte';

  /** Touren zum Antippen, mit derselben Nummer wie auf der Karte */
  let { entries, topic }: { entries: ListedTour[]; topic: Topic } = $props();
</script>

<ul>
  {#each entries as entry (entry.tour.id)}
    {const tour = $derived(entry.tour)}
    {const warn = $derived(warning(entry))}
    <li>
      <a href={router.href(topic, tour.id)}>
        <span class="bild">
          {#if content.image(tour.bild)}
            <Photo id={tour.bild} sizes="6rem" decorative />
          {:else}
            <Icon name={TOPIC_INFO[topic].icon} stroke={1.5} />
          {/if}
          <NumberBadge number={entry.number} quiet={!entry.fits} />
        </span>
        <span class="worte">
          <span class={['kurzwort', warn]}>{#if warn}<Icon name={TONE_ICONS[warn]} stroke={2.25} />{/if}{tag(entry, language.current)}</span>
          <span class="titel">{tour.titel}</span>
          <span class="zeile">
            {#each facts(tour, language.current) as fact (fact)}<span>{fact}</span>{/each}
          </span>
        </span>
        <span class="pfeil"><Icon name="chevron-right" /></span>
      </a>
    </li>
  {/each}
</ul>

<style>
  a {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.5rem 0.875rem;
    padding: 0.7rem 0;
    border-top: 1px solid var(--linie);
    color: var(--text);
    text-decoration: none;
  }
  li:last-child a {
    border-bottom: 1px solid var(--linie);
  }
  .bild {
    flex: none;
    position: relative;
    display: grid;
    place-items: center;
    width: 6rem;
    height: 5rem;
    border-radius: 0.375rem;
    background: var(--farbe-grund-tief);
    color: var(--farbe-gruen);
    font-size: 0.875rem;
    overflow: hidden;
  }
  .bild > :global(svg) {
    width: 2.25rem;
    height: 2.25rem;
  }
  .worte {
    flex: 1 1 7rem; /* bei großer Schrift unter dem Bild, daneben wäre zu wenig Platz */
    min-width: 0;
    display: grid;
    line-height: 1.35;
    overflow-wrap: anywhere;
  }
  .kurzwort {
    font-size: 0.875rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  .gefahr,
  .vorsicht {
    display: flex;
    align-items: center;
    gap: 0.35em;
    color: var(--stufe-sperre);
  }
  .vorsicht {
    color: var(--stufe-behinderung);
  }
  .kurzwort > :global(svg) {
    flex: none;
    width: 1.25em;
    height: 1.25em;
  }
  .titel {
    font-size: 1.125rem;
    font-weight: 600;
  }
  /* Punkte zwischen den Angaben; beginnt eine Zeile mit einem, wird er abgeschnitten. */
  .zeile {
    display: flex;
    flex-wrap: wrap;
    margin-left: -0.8em;
    clip-path: inset(0 0 0 0.8em);
    font-size: 0.9375rem;
    color: var(--text-leise);
  }
  .zeile > span::before {
    content: '·';
    display: inline-block;
    width: 0.8em;
    text-align: center;
  }
  .pfeil {
    flex: none;
    width: 1rem;
    height: 1rem;
    margin-left: -0.375rem;
    color: var(--text-leise);
  }
  /* Auf schmalen Handys braucht der Text den Platz. */
  @media (width < 24rem) {
    .bild {
      width: 4.5rem;
      height: 4.5rem;
    }
  }
</style>
