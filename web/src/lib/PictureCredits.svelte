<script lang="ts">
  import { content } from './content.svelte';
  import { language } from './language.svelte';
  import { creditGroups, creditLine, licenceUrl } from './photos';
  import type { Bild } from './types';

  /**
   * Bildnachweis auf der Quellenseite. Auf Karten und in Listen ist für den Urheber kein Platz;
   * die freien Lizenzen verlangen ihn trotzdem, dazu Lizenz, Quelle und einen Hinweis auf
   * Änderungen. `links` nur auf dem Handy.
   */
  let { links = false }: { links?: boolean } = $props();

  const T = {
    de: { titel: 'Bilder', hinweis: 'Alle Bilder sind zugeschnitten und verkleinert, auf einzelnen sind Gesichter oder Autokennzeichen unkenntlich gemacht.', anzahl: 'Bilder', lizenz: 'Lizenz', quelle: 'Quelle' },
    it: { titel: 'Immagini', hinweis: 'Tutte le immagini sono state ritagliate e ridotte; in alcune, volti o targhe sono stati resi irriconoscibili.', anzahl: 'immagini', lizenz: 'Licenza', quelle: 'Fonte' },
    en: { titel: 'Pictures', hinweis: 'All pictures have been cropped and reduced in size; in some, faces or number plates have been blurred.', anzahl: 'pictures', lizenz: 'Licence', quelle: 'Source' },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
  const groups = $derived(creditGroups(Object.values(content.current?.bilder ?? {})));
</script>

{#snippet link(url: string | undefined, text: string)}
  {#if url}<a href={url} target="_blank" rel="noopener">{text}</a>{/if}
{/snippet}

{#snippet entry(image: Bild, count: number)}
  <li>
    <img src="{image.basis}-{image.breiten[0]}.webp" alt={image.alt} loading="lazy" decoding="async" style:object-position={image.fokus} />
    <div>
      <p>{creditLine(image, lang)}{count > 1 ? ` (${count}\u00a0${t.anzahl})` : ''}</p>
      {#if links}<p class="wege">{@render link(licenceUrl(image.lizenz, lang), t.lizenz)}{@render link(image.quelle, t.quelle)}</p>{/if}
    </div>
  </li>
{/snippet}

<section>
  <h2>{t.titel}</h2>
  <p>{t.hinweis}</p>
  <ul>
    {#each groups as group (group[0]!.id)}{@render entry(group[0]!, group.length)}{/each}
  </ul>
</section>

<style>
  section {
    padding: 1.5rem 0;
  }
  h2 {
    margin-bottom: 0.4rem;
    font-size: var(--text-abschnitt, 1.5rem);
  }
  ul {
    display: grid;
    grid-template-columns: repeat(auto-fill, minmax(min(100%, 19rem), 1fr));
    gap: 1rem 2rem;
    margin-top: 1.25rem;
  }
  li {
    display: grid;
    grid-template-columns: min(6.75rem, 40%) minmax(0, 1fr);
    align-items: center;
    gap: 1rem;
    line-height: 1.35;
  }
  img {
    width: 100%;
    aspect-ratio: 3 / 2;
    border-radius: var(--radius);
    object-fit: cover;
    background: var(--farbe-grund-tief);
  }
  .wege {
    display: flex;
    flex-wrap: wrap;
    gap: 0 1.25rem;
  }
  a {
    display: inline-flex;
    align-items: center;
    min-height: 2.75rem;
  }
</style>
