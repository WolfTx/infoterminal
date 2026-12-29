<script lang="ts">
  import { content } from './content.svelte';
  import { language } from './language.svelte';
  import { creditLine } from './photos';

  /**
   * Bild aus inhalte/bilder.yaml. Füllt seinen Rahmen (object-fit: cover) und hält dabei den
   * Bildmittelpunkt aus der YAML-Datei. Fehlt das Bild, bleibt ein ruhiger Farbgrund. Lässt es sich
   * nicht laden (Handy ohne Netz), bleibt die unscharfe Vorschau statt des Zeichens für ein kaputtes Bild.
   */
  let {
    id,
    sizes = '50vw',
    credit = false,
    decorative = false,
    eager = false,
  }: { id: string | undefined; sizes?: string; credit?: boolean; decorative?: boolean; eager?: boolean } = $props();

  const image = $derived(content.image(id));
  let missing = $state<string>();
  const preview = $derived(image !== undefined && missing === image.basis);
  const line = $derived(credit && image ? creditLine(image, language.current) : undefined);
</script>

<figure>
  {#if image}
    <img
      src={preview ? image.vorschau : `${image.basis}-${image.breiten[Math.min(1, image.breiten.length - 1)]}.webp`}
      srcset={preview ? undefined : image.breiten.map((width) => `${image.basis}-${width}.webp ${width}w`).join(', ')}
      {sizes}
      width={image.breite}
      height={image.hoehe}
      alt={decorative ? '' : image.alt}
      loading={eager ? 'eager' : 'lazy'}
      decoding="async"
      style:object-position={image.fokus}
      style:background-image="url({image.vorschau})"
      onerror={() => (missing = image.basis)}
    />
    {#if line}<figcaption>{line}</figcaption>{/if}
  {/if}
</figure>

<style>
  figure {
    position: relative;
    width: 100%;
    height: 100%;
    overflow: hidden;
    background: var(--farbe-grund-tief);
  }
  img {
    width: 100%;
    height: 100%;
    object-fit: cover;
    background-size: cover;
    background-position: center;
  }
  figcaption {
    position: absolute;
    right: 0;
    bottom: 0;
    padding: 0.2rem 0.6rem;
    font-size: var(--text-klein, 0.875rem);
    color: #fff;
    background: rgb(0 0 0 / 0.55);
  }
</style>
