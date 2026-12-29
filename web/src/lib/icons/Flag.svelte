<script lang="ts">
  import type { Lang } from '../types';

  /** Flaggen wie im Check-in, einheitlich 3:2. Rein schmückend, der Name steht daneben. */
  let { lang }: { lang: Lang } = $props();
  const id = $props.id();
</script>

<svg viewBox="0 0 45 30" aria-hidden="true" focusable="false">
  {#if lang === 'de'}
    <path fill="#000" d="M0 0h45v10H0z" /><path fill="#d00" d="M0 10h45v10H0z" /><path fill="#ffce00" d="M0 20h45v10H0z" />
  {:else if lang === 'it'}
    <path fill="#009246" d="M0 0h15v30H0z" /><path fill="#fff" d="M15 0h15v30H15z" /><path fill="#ce2b37" d="M30 0h15v30H30z" />
  {:else}
    <clipPath id="{id}-kreuz"><path d="M30 15h30v15zv15H0zH0V0zV0h30z" /></clipPath>
    <g transform="translate(-7.5)">
      <path fill="#012169" d="M0 0h60v30H0z" />
      <path stroke="#fff" stroke-width="6" d="m0 0 60 30M60 0 0 30" />
      <path stroke="#c8102e" stroke-width="4" d="m0 0 60 30M60 0 0 30" clip-path="url(#{id}-kreuz)" />
      <path stroke="#fff" stroke-width="10" d="M30 0v30M0 15h60" />
      <path stroke="#c8102e" stroke-width="6" d="M30 0v30M0 15h60" />
    </g>
  {/if}
</svg>

<style>
  svg {
    width: 100%;
    height: auto;
    aspect-ratio: 3 / 2;
    border-radius: 0.2rem;
    box-shadow: 0 0 0 1px rgb(0 0 0 / 0.18);
  }
</style>
