<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import { language } from '../../lib/language.svelte';
  import Amenities from '../../lib/rooms/Amenities.svelte';
  import Facts from '../../lib/rooms/Facts.svelte';
  import PhotoRow from '../ui/PhotoRow.svelte';
  import { amenitiesOf, byNumber, KINDS, roomFacts, roomLabel, roomLine, sharedAmenities } from '../../lib/rooms/rooms';
  import ExternalLinks from '../ui/ExternalLinks.svelte';
  import { router } from '../router.svelte';
  import LinkList from '../ui/LinkList.svelte';
  import Section from '../ui/Section.svelte';
  import Title from '../ui/Title.svelte';

  let { id }: { id: string | null } = $props();

  const T = {
    de: { titel: 'Zimmer & Appartements', zimmer: 'Zimmer', appartement: 'Appartements', ferienhaus: 'Ferienhaus', alle: 'In jedem Zimmer und Appartement', ausstattung: 'Ausstattung', web: 'Mehr auf der Webseite des Hotels' },
    it: { titel: 'Camere e appartamenti', zimmer: 'Camere', appartement: 'Appartamenti', ferienhaus: 'Casa vacanze', alle: 'In ogni camera e appartamento', ausstattung: 'Dotazioni', web: 'Altre informazioni sul sito dell’hotel' },
    en: { titel: 'Rooms & apartments', zimmer: 'Rooms', appartement: 'Apartments', ferienhaus: 'Holiday home', alle: 'In every room and apartment', ausstattung: 'Facilities', web: 'More on the hotel website (in\u00a0German)' },
  };
  const t = $derived(T[language.current]);

  const source = $derived(content.current!.zimmer);
  const rooms = $derived(byNumber(source.zimmer));
  const room = $derived(rooms.find((r) => r.nummer === id));
</script>

{#if room}
  <Title kicker={roomLabel(room, language.current)} title={room.name} stand={room.stand} />
  <PhotoRow photos={room.bilder} />
  <Facts facts={roomFacts(room, language.current)} />
  <p class="absatz">{room.kurz}</p>
  {#if room.textHtml}<div class="fliesstext absatz">{@html room.textHtml}</div>{/if}
  <Section title={t.ausstattung}><Amenities items={amenitiesOf(room, source.ausstattung)} /></Section>
  {#if room.web}<div class="absatz"><ExternalLinks links={[{ titel: t.web, url: room.web }]} /></div>{/if}
  {#if room.cin}<p class="cin">CIN {room.cin}</p>{/if}
{:else}
  <Title title={t.titel} />
  <PhotoRow photos={source.bilder} />
  <div class="fliesstext absatz">{@html source.einleitungHtml}</div>
  {#each KINDS as kind (kind)}
    {const group = $derived(rooms.filter((r) => r.art === kind))}
    {#if group.length > 0}
      <Section title={t[kind]}>
        <LinkList items={group.map((r) => ({ href: router.href('zimmer', r.nummer), title: `${r.nummer} ${r.name}`, line: roomLine(r, language.current) || r.kurz }))} />
      </Section>
    {/if}
  {/each}
  <Section title={t.alle}><Amenities items={sharedAmenities(rooms.filter((r) => r.art !== 'ferienhaus'), source.ausstattung)} /></Section>
{/if}

<style>
  .absatz {
    margin-top: 1rem;
  }
  .cin {
    margin-top: 1rem;
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
</style>
