<script lang="ts">
  import { clock } from '../clock.svelte';
  import { language } from '../language.svelte';
  import type { Webcam } from '../types';
  import { pictureTitle, takenAt } from '../webcam';
  import { choose, positionOf, type Frame } from './frames';
  import PictureFilm from './PictureFilm.svelte';
  import WebcamCaption from './WebcamCaption.svelte';

  /** Webcam des Hauses: das gewählte Bild, dazu der Tag als Filmstreifen */
  let { webcam, frames, chosen = $bindable() }: { webcam: Webcam; frames: Frame[]; chosen: Frame | null } = $props();

  const T = {
    de: { verlauf: 'Bilder von heute', beispiele: 'Beispielbilder', bild: (n: number, von: number) => `Bild ${n} von ${von}` },
    it: { verlauf: 'Immagini di oggi', beispiele: 'Immagini di esempio', bild: (n: number, von: number) => `Immagine ${n} di ${von}` },
    en: { verlauf: 'Today’s pictures', beispiele: 'Sample pictures', bild: (n: number, von: number) => `Picture ${n} of ${von}` },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
  const shown = $derived(positionOf(frames, chosen));
  const frame = $derived(frames[shown]!);
  const film = $derived(
    frames.map(({ time, url }, i) => ({
      key: time ?? url,
      url: i === 0 ? webcam.klein.url : url,
      label: time ? takenAt(time, clock.now, lang) : undefined,
      aria: t.bild(i + 1, frames.length),
    })),
  );
</script>

<PictureFilm
  url={frame.url} alt={pictureTitle(webcam, lang)} format={webcam.gross.breite / webcam.gross.hoehe} stacked={webcam.beispiel}
  {film} filmLabel={webcam.beispiel ? t.beispiele : t.verlauf} {shown} onchoose={(position) => (chosen = choose(frames, position))}
>
  {#snippet caption()}<WebcamCaption {webcam} {frame} />{/snippet}
</PictureFilm>
