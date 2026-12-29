<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import Entry from '../../lib/guestpass/Entry.svelte';
  import { runningSeasons } from '../../lib/guestpass/seasons';
  import { passViews } from '../../lib/guestpass/views';
  import { WORDS } from '../../lib/guestpass/words';
  import { language } from '../../lib/language.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import Photo from '../../lib/Photo.svelte';
  import { host } from '../../lib/host';
  import { navigation } from '../navigation.svelte';
  import Card from '../ui/Card.svelte';
  import Page from '../ui/Page.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const CHOICE = { de: 'Themen zum Guest Pass', it: 'Temi del Guest Pass', en: 'Guest Pass topics' };
  /** Drei Karten passen auch auf schmalen Bildschirmen ohne Blättern nebeneinander. */
  const WIDTH = 'min(26rem, 29vw)';
  const t = $derived(WORDS[language.current]);

  const pass = $derived(content.current!.guestpass);
  const views = $derived(passViews(pass, language.current, clock.now));
  const view = $derived(views.some((v) => v.id === id) ? id : null);
</script>

<Page>
  <ScrollArea>
    {#if view === 'extras'}
      {#each runningSeasons(pass.saisonen, clock.now) as season (season.titel)}
        <h2>{t.extras}: {season.titel}</h2>
        <ul>
          {#each season.extras as extra (extra.titel)}
            <Entry title={extra.titel} lines={[extra.wann, extra.ort]}>
              <p>{extra.text}</p>
              {#if extra.kontakt}<div class="kontakt"><Contact contact={extra.kontakt} /></div>{/if}
            </Entry>
          {/each}
        </ul>
      {/each}
    {:else if view === 'fragen'}
      <h2>{t.haeufig}</h2>
      <ul>
        {#each pass.fragen as { frage, antwort } (frage)}<Entry title={frage}><p>{antwort}</p></Entry>{/each}
      </ul>
      {#if pass.links.length > 0}
        <h3>{t.links}</h3>
        {#each pass.links as link (link.url)}<p>{link.titel}: {host(link.url)}</p>{/each}
      {/if}
    {:else}
      <h2>{pass.kurz}</h2>
      <OpenMark stand={pass.stand} />
      <div class="einleitung fliesstext">{@html pass.einleitungHtml}</div>
      <ul>
        {#each pass.gueltigkeit as fact (fact.titel)}<Entry title={fact.titel} icon={fact.symbol} stand={fact.stand}><p>{fact.text}</p></Entry>{/each}
      </ul>
    {/if}
  </ScrollArea>

  {#snippet side()}
    {#if pass.bild}<div class="foto"><Photo id={pass.bild} sizes="28rem" credit /></div>{/if}
  {/snippet}

  {#snippet strip()}
    <Strip label={CHOICE[language.current]} current={view}>
      {#each views as { id, title, line, icon } (id)}
        <Card {icon} {title} {line} width={WIDTH} current={id === view} onclick={() => navigation.replace('guestpass', id)} />
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  h2 {
    font-size: 2.5rem;
  }
  ul {
    --titelspalte: 24rem minmax(0, 1fr);
    margin: 1.25rem 0 1.5rem;
  }
  h3 {
    margin-bottom: 0.4rem;
  }
  /* Über die ganze Breite wären die Zeilen zu lang. */
  .einleitung {
    columns: 2;
    column-gap: 3rem;
    margin-top: 1rem;
  }
  .einleitung > :global(p) {
    break-inside: avoid;
  }
  .kontakt {
    margin-top: 0.6rem;
    font-size: 1.25rem;
  }
  .kontakt :global(ul) {
    display: flex;
    flex-wrap: wrap;
    gap: 0.2rem 1.75rem;
  }
  .foto {
    aspect-ratio: 4 / 3;
    border-radius: var(--radius);
    overflow: hidden;
  }
  @container seite (width < 92rem) {
    ul {
      --titelspalte: 12em minmax(0, 1fr);
    }
    .einleitung {
      columns: 1;
    }
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    h2 {
      font-size: 1.875rem;
    }
    ul,
    .einleitung {
      font-size: 1.3125rem;
    }
  }
</style>
