<script lang="ts">
  /** Nummer einer Tour über ihrem Foto, gestaltet wie auf der Landkarte */
  let { number, quiet }: { number: number; quiet: boolean } = $props();
</script>

<span class={{ leise: quiet }} aria-hidden="true">{number}</span>

<style>
  span {
    position: absolute;
    left: 0.45em;
    top: 0.45em;
    display: grid;
    place-items: center;
    width: 1.9em;
    height: 1.9em;
    border: 0.14em solid #fff;
    border-radius: 50%;
    background: var(--farbe-akzent);
    color: #fff;
    font-weight: 700;
    line-height: 1;
    box-shadow: 0 0.06em 0.3em rgb(23 23 23 / 0.35);
    pointer-events: none;
  }
  .leise {
    border-color: currentColor;
    background: #fff;
    color: var(--farbe-akzent);
  }
</style>
