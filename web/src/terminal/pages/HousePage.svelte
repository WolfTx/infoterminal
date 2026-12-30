<script lang="ts">
  import { HOUSE } from '../../lib/house';
  import { onMount } from 'svelte';
  import Contact from '../../lib/Contact.svelte';
  import { content } from '../../lib/content.svelte';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import Photo from '../../lib/Photo.svelte';
  import QrCode from '../../lib/QrCode.svelte';
  import { wifiPayload } from '../../lib/qr';
  import Times from '../../lib/Times.svelte';
  import { LANGS, type HausAbschnitt, type TerminalInhalt } from '../../lib/types';
  import { deviceContent } from '../device-content.svelte';
  import { navigation } from '../navigation.svelte';
  import Card from '../ui/Card.svelte';
  import Detail from '../ui/Detail.svelte';
  import Page from '../ui/Page.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { auswahl: 'Themen im Haus', zimmer: 'Zimmer & Ausstattung', willkommen: `Willkommen im ${HOUSE}`, netz: 'Netz', passwort: 'Passwort', ohne: 'nicht nötig', verbinden: 'Mit dem WLAN verbinden' },
    it: { auswahl: 'Temi dell’hotel', zimmer: 'Camere', willkommen: `Benvenuti al ${HOUSE}`, netz: 'Rete', passwort: 'Password', ohne: 'non serve', verbinden: 'Collegarsi al Wi-Fi' },
    en: { auswahl: 'Hotel topics', zimmer: 'Rooms & facilities', willkommen: `Welcome to the ${HOUSE}`, netz: 'Network', passwort: 'Password', ohne: 'not needed', verbinden: 'Connect to the Wi-Fi' },
  };
  const t = $derived(T[language.current]);

  // Trägt die Rezeption gerade ein neues WLAN ein, soll es hier nicht erst Minuten später stehen.
  onMount(() => void deviceContent.load(LANGS));

  const house = $derived(content.current!.haus);
  /**
   * Was es nur am Gerät gibt, etwa das WLAN mit Passwort, steht vorne, weil am häufigsten gefragt.
   * Es ersetzt den gleichnamigen Abschnitt, der für Netz und Passwort an die Rezeption verweist.
   */
  const sections = $derived<(TerminalInhalt & Partial<HausAbschnitt>)[]>([...deviceContent.list, ...house.abschnitte.filter((s) => !deviceContent.list.some((own) => own.id === s.id))]);
  const section = $derived(sections.find((s) => s.id === id));
  const wifi = $derived(section?.wlan);
  /** Wonach man sucht: Zeiten, beim WLAN Netz und Passwort */
  const facts = $derived(wifi ? [{ was: t.netz, wann: wifi.name }, { was: t.passwort, wann: wifi.art === 'WPA' ? wifi.passwort : t.ohne }] : (section?.zeiten ?? []));

  /** Aus der Übersicht führt der Weg tiefer hinein, zwischen den Themen nur hin und her. */
  const open = (target: string) => (section ? navigation.replace('haus', target) : navigation.go('haus', target));
</script>

<!-- Auf dem großen Bildschirm rechts, auf schmalen gleich unter dem Titel -->
{#snippet times(place: 'breit' | 'schmal')}
  {#if facts.length > 0}<div class={['angaben', place, { zugang: wifi }]}><Times times={facts} large /></div>{/if}
{/snippet}

<Page qr={!wifi}>
  <article>
    {#if wifi}
      <div class="bild code">
        <div class="quadrat"><QrCode text={wifiPayload(wifi.name, wifi.passwort, wifi.art)} label={t.verbinden} /></div>
        <p>{t.verbinden}</p>
      </div>
    {:else if section && !content.image(section.bild)}
      <!-- Ohne Foto trägt der Kernsatz die Seite, an derselben Stelle. -->
      <div class="kern">
        <div class="symbol"><Icon name={section.symbol} stroke={0.9} /></div>
        <p>{section.kurz}</p>
      </div>
    {:else}
      <div class="bild"><Photo id={section?.bild ?? 'haus-stube'} sizes="30vw" credit eager /></div>
    {/if}
    <Detail title={section?.titel ?? t.willkommen} stand={section?.stand}>
      {@render times('schmal')}
      <div class="fliesstext">{@html section?.textHtml ?? house.einleitungHtml}</div>
    </Detail>
  </article>

  {#snippet side()}
    {@render times('breit')}
    {#if section?.kontakt}<Contact contact={section.kontakt} />{/if}
    {#if !section}
      <Contact contact={{ telefon: house.kontakt.telefon, email: house.kontakt.email, web: house.kontakt.web, adresse: `${house.kontakt.strasse}, ${house.kontakt.plz} ${house.kontakt.ort}` }} />
    {/if}
  {/snippet}

  {#snippet strip()}
    <Strip label={t.auswahl} current={id} rows={2}>
      <Card compact icon="bed-double" title={t.zimmer} onclick={() => navigation.go('zimmer')} />
      {#each sections as item (item.id)}
        <Card compact icon={item.symbol} title={item.titel} current={item === section} onclick={() => open(item.id)} />
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  article {
    display: grid;
    grid-template: minmax(0, 1fr) / minmax(0, 0.68fr) minmax(0, 1fr);
    gap: 2.5rem;
    height: 100%;
    text-wrap: pretty;
  }
  .bild {
    border-radius: var(--radius);
    overflow: hidden;
  }
  .code {
    display: grid;
    place-content: center;
    padding-bottom: 1rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-weiss);
    font-family: var(--schrift-titel);
    font-size: 1.75rem;
    font-weight: 600;
    line-height: 1.15;
    text-align: center;
  }
  .quadrat {
    width: 30rem;
  }
  .kern {
    font-size: 2rem;
    font-weight: 500;
    line-height: 1.3;
  }
  /* Die Zeichnung selbst beginnt erst ein Zwölftel weiter innen. */
  .symbol {
    width: 12rem;
    height: 12rem;
    margin: 0 0 1rem -1rem;
    color: var(--farbe-akzent);
  }
  .fliesstext {
    margin-top: 1rem;
  }
  .angaben:not(:last-child) {
    margin-bottom: 1.25rem;
  }
  /* Null und O, kleines L und großes I sehen in einem Passwort verschieden aus. */
  .zugang :global(dd) {
    font-family: var(--schrift-genau);
    font-weight: 600;
  }
  .schmal {
    display: none;
  }
  @container seite (width < 92rem) {
    article {
      gap: 1.5rem;
    }
    .code {
      font-size: 1.375rem;
    }
    .quadrat {
      width: 20rem;
    }
    .kern {
      font-size: 1.625rem;
    }
    .symbol {
      width: 8rem;
      height: 8rem;
      margin: 0 0 0.5rem -0.67rem;
    }
    .angaben {
      margin-top: 0.75rem;
    }
    .schmal {
      display: block;
    }
    .breit {
      display: none;
    }
  }
  @container seite (orientation: portrait) {
    article {
      grid-template: auto minmax(0, 1fr) / minmax(0, 1fr);
    }
    .bild {
      height: 26rem;
    }
  }
</style>
