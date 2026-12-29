<script lang="ts">
  import Contact from '../../../lib/Contact.svelte';
  import { content } from '../../../lib/content.svelte';
  import { language } from '../../../lib/language.svelte';
  import Logo from '../../../lib/partner/Logo.svelte';
  import Offers from '../../../lib/partner/Offers.svelte';
  import { OFFERS, type PartnerName } from '../../../lib/partner/partner';
  import PhotoRow from '../../ui/PhotoRow.svelte';
  import Times from '../../../lib/Times.svelte';
  import ExternalLinks from '../../ui/ExternalLinks.svelte';
  import Section from '../../ui/Section.svelte';
  import Title from '../../ui/Title.svelte';

  /** Alpenstudio und Reiterhof. Unter /angebote steht die Liste mit Dauer und Preis zuerst. */
  let { partner: name, id }: { partner: PartnerName; id: string | null } = $props();

  const T = {
    de: { zeiten: 'Zeiten', kontakt: 'Kontakt' },
    it: { zeiten: 'Orari', kontakt: 'Contatti' },
    en: { zeiten: 'Hours', kontakt: 'Contact' },
  };
  const t = $derived(T[language.current]);
  const partner = $derived(content.current!.partner[name]);
  const hasOffers = $derived(partner.angebote.length > 0);
  const offersTitle = $derived(OFFERS[language.current][name]);
</script>

{#snippet about()}
  <PhotoRow photos={partner.bilder} />
  <div class="kurz absatz"><Logo id={partner.logo} /><p>{partner.kurz}</p></div>
  <div class="fliesstext">{@html partner.textHtml}</div>
{/snippet}

{#if id === 'angebote' && hasOffers}
  <Title kicker={partner.titel} title={offersTitle} stand={partner.stand} />
  <div class="angebote absatz"><Offers {partner} /></div>
  <div class="absatz"><ExternalLinks links={partner.links} /></div>
  {@render about()}
{:else}
  <Title title={partner.titel} stand={partner.stand} />
  {@render about()}
  <div class="absatz"><ExternalLinks links={partner.links} /></div>
  {#if hasOffers}
    <Section title={offersTitle}><div class="angebote"><Offers {partner} /></div></Section>
  {/if}
{/if}
{#if partner.zeiten.length > 0}<Section title={t.zeiten}><Times times={partner.zeiten} /></Section>{/if}
{#if partner.kontakt}<Section title={t.kontakt}><Contact contact={partner.kontakt} links /></Section>{/if}

<style>
  .absatz {
    margin-top: 1.25rem;
  }
  .kurz {
    display: flex;
    flex-wrap: wrap;
    align-items: center;
    gap: 0.75rem 1rem;
    font-weight: 600;
    overflow-wrap: anywhere;
  }
  .kurz p {
    flex: 1 1 12rem; /* „Gesichtsbehandlungen“ am Stück, sonst unter dem Logo */
  }
  .fliesstext {
    margin-top: 0.75rem;
  }
  .angebote :global(caption) {
    font-size: 1.1875rem;
  }
</style>
