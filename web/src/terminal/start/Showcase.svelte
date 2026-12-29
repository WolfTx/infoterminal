<script lang="ts">
  import { useArrived } from '../../lib/arrived.svelte';
  import { clock } from '../../lib/clock.svelte';
  import { content } from '../../lib/content.svelte';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import { useLive } from '../../lib/live.svelte';
  import Photo from '../../lib/Photo.svelte';
  import { restPhotos } from '../../lib/photos';
  import type { Webcam } from '../../lib/types';
  import { isCurrent, pictureLabel } from '../../lib/webcam';
  import { config } from '../config.svelte';
  import { navigation } from '../navigation.svelte';
  import { tv } from '../tv.svelte';

  /** Bild links oben: Fernsehen ohne Ton, sonst die Webcam, sonst ein Foto aus dem Tal */
  const T = {
    de: { ton: 'Fernsehen mit Ton ansehen', cam: 'Webcam', laedt: 'Fernsehbild wird geladen' },
    it: { ton: 'Guardi la televisione con l’audio', cam: 'Webcam', laedt: 'Caricamento del canale TV' },
    en: { ton: 'Watch TV with sound', cam: 'Webcam', laedt: 'Loading TV picture' },
  };
  const t = $derived(T[language.current]);

  const webcam = useLive<Webcam>(() => '/api/webcam', 120);
  const arrived = useArrived(() => webcam.data);
  const picture = $derived(isCurrent(arrived.current, clock.now) ? arrived.current : null);
  const showTv = $derived(config.current.fernsehen.aktiv && config.current.startbild === 'fernsehen' && tv.status !== 'gestoert');
  const fallback = $derived(restPhotos(content.current?.bilder ?? {}, clock.now)[0]?.id);
</script>

{#if showTv}
  <button type="button" class="bild" onclick={() => navigation.go('fernsehen')}>
    <span class="fernsehen" {@attach tv.slot}></span>
    {#if tv.status === 'laedt'}<span class="laedt">{t.laedt}</span>{/if}
    <span class="schild"><span class="symbol"><Icon name="volume-2" /></span>{t.ton}</span>
  </button>
{:else}
  <button type="button" class="bild" onclick={() => navigation.go('wetter', picture ? 'webcam' : null)}>
    {#if picture}
      <img src={picture.gross.url} alt={picture.titel} />
      <span class="schild"><span class="symbol"><Icon name="camera" /></span>{t.cam}, {pictureLabel(picture, language.current)}</span>
    {:else}
      <Photo id={fallback} sizes="50vw" credit eager />
    {/if}
  </button>
{/if}

<style>
  .bild {
    position: relative;
    display: block;
    width: 100%;
    aspect-ratio: 16 / 9;
    border-radius: var(--radius);
    overflow: hidden;
    background: #0d1826;
  }
  .fernsehen,
  .fernsehen :global(video),
  img {
    display: block;
    width: 100%;
    height: 100%;
    object-fit: cover;
  }
  .laedt {
    position: absolute;
    inset: 0;
    display: grid;
    place-items: center;
    color: var(--text-auf-boden-leise);
  }
  .schild {
    position: absolute;
    left: 1rem;
    bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.6rem;
    padding: 0.6rem 1.1rem 0.6rem 0.8rem;
    border-radius: var(--radius);
    background: rgb(23 23 23 / 0.82);
    color: #fff;
    font-size: 1.3125rem;
    font-weight: 600;
    line-height: 1.2;
  }
  .symbol {
    width: 1.75rem;
    height: 1.75rem;
  }
  @container seite (width < 92rem) and (orientation: landscape) {
    .schild {
      left: 0.6rem;
      bottom: 0.6rem;
      padding: 0.4rem 0.8rem 0.4rem 0.6rem;
      font-size: 1.125rem;
    }
  }
</style>
