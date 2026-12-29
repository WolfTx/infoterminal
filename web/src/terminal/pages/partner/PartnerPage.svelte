<script lang="ts">
  import Contact from '../../../lib/Contact.svelte';
  import { content } from '../../../lib/content.svelte';
  import { language } from '../../../lib/language.svelte';
  import OpenMark from '../../../lib/OpenMark.svelte';
  import Logo from '../../../lib/partner/Logo.svelte';
  import Offers from '../../../lib/partner/Offers.svelte';
  import { OFFERS, type PartnerName } from '../../../lib/partner/partner';
  import Gallery from '../../ui/Gallery.svelte';
  import Times from '../../../lib/Times.svelte';
  import { TOPIC_INFO } from '../../../lib/topics';
  import { navigation } from '../../navigation.svelte';
  import { shell } from '../../shell.svelte';
  import Card from '../../ui/Card.svelte';
  import Page from '../../ui/Page.svelte';
  import ScrollArea from '../../ui/ScrollArea.svelte';
  import Strip from '../../ui/Strip.svelte';

  /** Alpenstudio und Reiterhof: Vorstellung, und unter /angebote die Liste mit Dauer und Preis */
  let { partner: name, id }: { partner: PartnerName; id: string | null } = $props();

  const LABEL = { de: 'Alpenstudio und Reiterhof', it: 'Alpenstudio e Reiterhof', en: 'Alpenstudio and Reiterhof' };

  const partners = $derived(content.current!.partner);
  const partner = $derived(partners[name]);
  /** Name und Anschrift stehen schon daneben, und von der Webseite reicht hier die Domain: Der lange Pfad ist nichts zum Abtippen. */
  const contact = $derived(partner.kontakt && { ...partner.kontakt, name: undefined, adresse: undefined, web: partner.kontakt.web && new URL(partner.kontakt.web).origin });
  const photos = $derived(partner.bilder.filter((photo) => content.image(photo)));
  const upright = $derived(photos.length > 0 && content.image(photos[0])!.hoehe > content.image(photos[0])!.breite);
  const offers = $derived(id === 'angebote' && partner.angebote.length > 0);
</script>

<Page>
  {#if offers}
    <ScrollArea>
      <div class={{ angebote: true, viele: partner.angebote.flatMap((group) => group.punkte).length > 12 }}><Offers {partner} /></div>
    </ScrollArea>
  {:else}
    <article class={{ 'mit-bild': photos.length > 0, hochformat: upright }}>
      {#if photos.length > 0}<Gallery {photos} />{/if}
      <ScrollArea>
        <div class="text">
          <header><Logo id={partner.logo} /><h2>{partner.kurz}</h2></header>
          <OpenMark stand={partner.stand} />
          <div class="fliesstext">{@html partner.textHtml}</div>
        </div>
      </ScrollArea>
    </article>
  {/if}

  {#snippet side()}
    <div class="neben">
      <Times times={partner.zeiten} />
      {#if contact}<Contact {contact} />{/if}
    </div>
  {/snippet}

  {#snippet strip()}
    <Strip label={LABEL[language.current]} current={`${name}/${offers}`}>
      {#each ['kosmetik', 'reiterhof'] as const as key (key)}
        {const item = $derived(partners[key])}
        <div class="vorstellung"><Card width="100%" title={item.titel} line={shell.narrow ? undefined : item.kurz} photo={item.bilder.find((photo) => content.image(photo))} icon={TOPIC_INFO[key].icon} current={key === name && !offers} onclick={() => navigation.replace(key)} /></div>
        {#if item.angebote.length > 0}
          <div class="liste"><Card width="100%" title={OFFERS[language.current][key]} icon={TOPIC_INFO[key].icon} current={key === name && offers} onclick={() => navigation.replace(key, 'angebote')} /></div>
        {/if}
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  article {
    height: 100%;
  }
  .mit-bild {
    display: grid;
    grid-template: minmax(0, 1fr) / minmax(0, 42fr) minmax(0, 40fr);
    gap: 2.5rem;
  }
  .hochformat {
    grid-template-columns: minmax(0, 27fr) minmax(0, 55fr);
  }
  .text {
    max-width: 52rem;
    padding: 0.25rem 0 1.5rem;
    text-wrap: pretty;
  }
  header {
    display: flex;
    align-items: center;
    gap: 1.5rem;
  }
  h2 {
    font-size: 2.25rem;
    overflow-wrap: anywhere;
  }
  .fliesstext {
    margin-top: 1.25rem;
  }
  .angebote {
    padding-top: 0.25rem;
    font-size: 1.5rem;
  }
  .viele {
    font-size: 1.1875rem;
  }
  .neben {
    display: grid;
    grid-template-columns: minmax(0, 1fr);
    gap: 1.25rem;
    font-size: 1.3125rem;
  }
  /* Die vier Karten füllen die Breite. Der Satz unter dem Namen braucht davon das meiste. */
  .vorstellung,
  .liste {
    flex: 1 0 auto;
    width: 35rem;
  }
  .liste {
    width: 20rem;
  }
  @container seite (width < 92rem) {
    .mit-bild {
      grid-template-columns: minmax(0, 1fr) minmax(0, 1fr);
      gap: 1.5rem;
    }
    .hochformat {
      grid-template-columns: minmax(0, 2fr) minmax(0, 3fr);
    }
    .text {
      font-size: 1.3125rem;
    }
    h2 {
      font-size: 1.875rem;
    }
    .vorstellung,
    .liste {
      width: 17rem;
    }
  }
  @container seite (orientation: portrait) {
    .mit-bild {
      grid-template: 40rem minmax(0, 1fr) / minmax(0, 1fr);
    }
    .vorstellung {
      width: 35rem;
    }
  }
</style>
