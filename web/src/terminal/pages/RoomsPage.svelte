<script lang="ts">
  import { HOUSE } from '../../lib/house';
  import { content } from '../../lib/content.svelte';
  import { language } from '../../lib/language.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import Amenities from '../../lib/rooms/Amenities.svelte';
  import Facts from '../../lib/rooms/Facts.svelte';
  import Gallery from '../ui/Gallery.svelte';
  import { amenitiesOf, byNumber, roomFacts, roomLabel, sharedAmenities } from '../../lib/rooms/rooms';
  import { navigation } from '../navigation.svelte';
  import Card from '../ui/Card.svelte';
  import Page from '../ui/Page.svelte';
  import ScrollArea from '../ui/ScrollArea.svelte';
  import Strip from '../ui/Strip.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { auswahl: 'Zimmer, Appartements und Ferienhaus', titel: `Wohnen im ${HOUSE}`, alle: 'In jedem Zimmer und Appartement' },
    it: { auswahl: 'Camere, appartamenti e casa vacanze', titel: `Soggiornare al ${HOUSE}`, alle: 'In ogni camera e appartamento' },
    en: { auswahl: 'Rooms, apartments and holiday home', titel: `Staying at the ${HOUSE}`, alle: 'In every room and apartment' },
  };
  const t = $derived(T[language.current]);

  const source = $derived(content.current!.zimmer);
  const rooms = $derived(byNumber(source.zimmer));
  const room = $derived(rooms.find((r) => r.nummer === id));
  const photos = $derived((room?.bilder ?? source.bilder).filter((photo) => content.image(photo)));
  const amenities = $derived(room ? amenitiesOf(room, source.ausstattung) : sharedAmenities(rooms.filter((r) => r.art !== 'ferienhaus'), source.ausstattung));

  /** Aus der Übersicht führt der Weg tiefer hinein, zwischen den Zimmern nur hin und her. */
  const open = (number: string) => (room ? navigation.replace('zimmer', number) : navigation.go('zimmer', number));
</script>

<!-- Mehr als acht Zeilen passen nur in kleinerer Schrift über den QR-Code. -->
{#snippet equipment()}<div class={['liste', { viele: amenities.length > 8 }]}><Amenities items={amenities} /></div>{/snippet}

<Page>
  <article class={{ 'ohne-bild': photos.length === 0 }}>
    {#if photos.length > 0}
      {#key id}<Gallery {photos} />{/key}
    {/if}
    <ScrollArea>
      <div class="text">
        {#if room}
          <div class="kern">
            <p class="vorzeile">{roomLabel(room, language.current)}</p>
            <h2>{room.name}</h2>
            <OpenMark stand={room.stand} />
            <Facts facts={roomFacts(room, language.current)} />
            <p class="kurz">{room.kurz}</p>
          </div>
          <!-- Neben dem Namen ist ohne Bild Platz; auf schmalen Geräten stünde die Ausstattung sonst ganz unten. -->
          {#if photos.length === 0}<div class="schmal">{@render equipment()}</div>{/if}
          {#if room.textHtml || room.cin}
            <div class="mehr">
              {#if room.textHtml}<div class="fliesstext">{@html room.textHtml}</div>{/if}
              {#if room.cin}<p class="cin">CIN {room.cin}</p>{/if}
            </div>
          {/if}
        {:else}
          <h2>{t.titel}</h2>
          <div class="fliesstext">{@html source.einleitungHtml}</div>
        {/if}
      </div>
    </ScrollArea>
  </article>

  {#snippet side()}
    {#if !room}<h3>{t.alle}</h3>{/if}
    <div class={{ breit: photos.length === 0 }}>{@render equipment()}</div>
  {/snippet}

  {#snippet strip()}
    <Strip label={t.auswahl} current={id} rows={2} columns={Math.ceil(rooms.length / 2)}>
      {#each rooms as item (item.nummer)}
        <Card compact tag={roomLabel(item, language.current)} title={item.name} current={item === room} onclick={() => open(item.nummer)} />
      {/each}
    </Strip>
  {/snippet}
</Page>

<style>
  article {
    display: grid;
    grid-template: minmax(0, 1fr) / minmax(0, 54fr) minmax(0, 28fr);
    gap: 2.5rem;
    height: 100%;
  }
  .text {
    padding: 0.25rem 0 1.5rem;
    text-wrap: pretty;
  }
  .vorzeile {
    margin-bottom: 0.25rem;
    font-weight: 600;
    color: var(--farbe-akzent);
  }
  h2 {
    font-size: 2.5rem;
  }
  h3 {
    margin-bottom: 1rem;
    font-size: 1.75rem;
  }
  .kurz {
    margin-top: 1.25rem;
  }
  .fliesstext,
  .cin {
    margin-top: 1rem;
  }
  .cin {
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
  .liste {
    font-size: 1.3125rem;
  }
  .viele {
    font-size: 1.1875rem;
  }
  /* Ohne Bild trägt der Text die Seite: links groß, was man zuerst wissen will, daneben der Rest. */
  .ohne-bild {
    grid-template: minmax(0, 1fr) / minmax(0, 1fr);
  }
  .ohne-bild .text {
    display: grid;
    grid-template-columns: repeat(2, minmax(0, 1fr));
    gap: 2.5rem;
  }
  .ohne-bild .kern {
    font-size: 2rem;
  }
  .ohne-bild h2 {
    font-size: 4.5rem;
  }
  .schmal {
    display: none;
  }
  @container seite (width < 92rem) {
    article {
      grid-template-columns: minmax(0, 5fr) minmax(0, 4fr);
      gap: 1.5rem;
    }
    .text {
      font-size: 1.3125rem;
    }
    h2 {
      font-size: 1.875rem;
    }
    .ohne-bild .text {
      gap: 0.5rem 1.5rem;
    }
    .ohne-bild .mehr {
      grid-column: 1 / -1;
    }
    .schmal {
      display: block;
    }
    .breit {
      display: none;
    }
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .ohne-bild .kern {
      font-size: 1.5rem;
    }
    .ohne-bild h2 {
      font-size: 3rem;
    }
  }
  @container seite (orientation: portrait) {
    article {
      grid-template: minmax(0, 3fr) minmax(0, 2fr) / minmax(0, 1fr);
    }
    .ohne-bild .liste {
      font-size: 1.5rem;
    }
  }
</style>
