<script lang="ts">
  import { clock } from '../clock.svelte';
  import { language } from '../language.svelte';
  import type { Webcam } from '../types';
  import { pictureTitle, takenAt } from '../webcam';
  import type { Frame } from './frames';

  /**
   * Beschriftung im Bild der Hauskamera. Mit `titled` steht dort auch, was man sieht; gedacht für Seiten, auf
   * denen daneben kein Titel Platz hat. Beim Beispielbild steht es immer dort, weil der Titel den Urheber
   * nennt, dafür keine Uhrzeit.
   */
  let { webcam, frame, titled = false }: { webcam: Webcam; frame: Frame; titled?: boolean } = $props();

  const T = {
    de: { beispiel: 'Beispielbild, die Kamera des Hauses folgt', fremd: 'Fremde Kamera' },
    it: { beispiel: 'Immagine di esempio, la webcam dell’hotel è in arrivo', fremd: 'Webcam di terzi' },
    en: { beispiel: 'Sample picture, the hotel’s own camera will follow', fremd: 'Third-party camera' },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
</script>

{#if frame.time}<b>{takenAt(frame.time, clock.now, lang)}</b>{:else}<strong>{t.beispiel}</strong>{/if}
{#if titled || webcam.beispiel}<span>{pictureTitle(webcam, lang)}</span>{/if}
{#if webcam.fremdeQuelle}<span>{t.fremd}{webcam.titel === webcam.fremdeQuelle ? '' : `: ${webcam.fremdeQuelle}`}</span>{/if}
