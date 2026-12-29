<script lang="ts">
  import { clock } from '../../lib/clock.svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import Entry from '../../lib/guestpass/Entry.svelte';
  import { runningSeasons } from '../../lib/guestpass/seasons';
  import { passViews } from '../../lib/guestpass/views';
  import { WORDS } from '../../lib/guestpass/words';
  import { language } from '../../lib/language.svelte';
  import Photo from '../../lib/Photo.svelte';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import { router } from '../router.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const t = $derived(WORDS[language.current]);
  const pass = $derived(content.current!.guestpass);
  const views = $derived(passViews(pass, language.current, clock.now));
  const view = $derived(views.some((v) => v.id === id) ? id : null);
  const others = $derived(views.filter((v) => v.id !== view).map((v) => ({ ...v, href: router.href('guestpass', v.id) })));
</script>

{#if view === 'extras'}
  <Title kicker={pass.titel} title={t.extras} />
  {#each runningSeasons(pass.saisonen, clock.now) as season (season.titel)}
    <Section title={season.titel}>
      <ul>
        {#each season.extras as extra (extra.titel)}
          <Entry title={extra.titel} lines={[extra.wann, extra.ort]}>
            <p>{extra.text}</p>
            {#if extra.kontakt}<div class="kontakt"><Contact contact={extra.kontakt} links /></div>{/if}
          </Entry>
        {/each}
      </ul>
    </Section>
  {/each}
  <LinkList items={others} />
{:else if view === 'fragen'}
  <Title kicker={pass.titel} title={t.haeufig} />
  <ul>
    {#each pass.fragen as { frage, antwort } (frage)}<Entry title={frage} heading="h2"><p>{antwort}</p></Entry>{/each}
  </ul>
  <LinkList items={others} />
{:else}
  <Title title={pass.titel} stand={pass.stand} />
  <p class="kurz">{pass.kurz}</p>
  {#if pass.bild}<div class="foto"><Photo id={pass.bild} sizes="(width < 46rem) 100vw, 46rem" credit eager /></div>{/if}
  <div class="fliesstext">{@html pass.einleitungHtml}</div>
  <LinkList items={others} />
  <Section title={t.gilt}>
    <ul>
      {#each pass.gueltigkeit as fact (fact.titel)}<Entry title={fact.titel} icon={fact.symbol} stand={fact.stand}><p>{fact.text}</p></Entry>{/each}
    </ul>
  </Section>
{/if}
{#if pass.links.length > 0}<Section title={t.links}><ExternalLinks links={pass.links} /></Section>{/if}

<style>
  .foto {
    height: 14rem;
    margin-top: 1rem;
    border-radius: var(--radius);
    overflow: hidden;
  }
  .kurz {
    margin-top: 0.5rem;
    font-size: var(--text-gross);
    font-weight: 600;
    line-height: 1.35;
    text-wrap: balance;
  }
  .fliesstext,
  ul {
    margin-top: 1rem;
  }
  .kontakt {
    margin-top: 0.5rem;
  }
</style>
