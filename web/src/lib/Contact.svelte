<script lang="ts">
  import Icon from './icons/Icon.svelte';
  import { telHref } from './phone';
  import type { Kontakt } from './types';

  /** Kontaktdaten. Am Handy als Verweise zum Anrufen und Schreiben, am Terminal nur zum Lesen. */
  let { contact, links = false }: { contact: Kontakt; links?: boolean } = $props();

  const web = $derived(contact.web?.replace(/^https?:\/\/(www\.)?/, '').replace(/\/$/, ''));
</script>

<!-- Nach einem Schrägstrich darf eine lange Webadresse umbrechen, sonst reißt sie mitten im Wort. -->
{#snippet breakable(text: string)}{#each text.split(/(?<=\/)/) as part}{part}<wbr />{/each}{/snippet}

{#snippet line(icon: string, text: string, href: string)}
  <li class={{ antippen: links }}>
    <span class="symbol"><Icon name={icon} /></span>
    {#if links}<a {href} target={href.startsWith('http') ? '_blank' : undefined} rel="noopener">{@render breakable(text)}</a>{:else}<span>{@render breakable(text)}</span>{/if}
  </li>
{/snippet}

<ul class={{ dicht: links }}>
  {#if contact.name}<li class="name">{contact.name}</li>{/if}
  {#if contact.telefon}{@render line('phone', contact.telefon, telHref(contact.telefon))}{/if}
  {#if contact.email}{@render line('mail', contact.email, `mailto:${contact.email}`)}{/if}
  {#if contact.web && web}{@render line('globe', web, contact.web)}{/if}
  {#if contact.adresse}{@render line('map-pin', contact.adresse, `https://www.google.com/maps/search/?api=1&query=${encodeURIComponent(contact.adresse)}`)}{/if}
</ul>

<style>
  ul {
    display: grid;
    gap: 0.45em;
    line-height: 1.35;
  }
  li {
    display: flex;
    gap: 0.6em;
    overflow-wrap: anywhere;
  }
  .name {
    font-weight: 650;
  }
  /* Am Handy ist jede Zeile hoch genug für den Daumen; der Abstand steckt in der Zeile. */
  .dicht {
    gap: 0;
  }
  .antippen {
    align-items: center;
  }
  .antippen a {
    padding-block: 0.75rem;
  }
  .symbol {
    flex: none;
    width: 1.35em;
    height: 1.35em;
    color: var(--text-leise);
  }
</style>
