<script lang="ts">
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import type { Bergwetter } from '../types';

  /** Wind und Sonnenzeiten in den Bergen */
  let { day }: { day: Bergwetter } = $props();

  const T = {
    de: { wind: 'Wind', sonne: (auf: string, unter: string) => `Sonnenaufgang ${auf}, Untergang ${unter}` },
    it: { wind: 'Vento', sonne: (auf: string, unter: string) => `Alba ${auf}, tramonto ${unter}` },
    en: { wind: 'Wind', sonne: (auf: string, unter: string) => `Sunrise ${auf}, sunset ${unter}` },
  };
  const t = $derived(T[language.current]);
</script>

{#if day.wind}<p><i><Icon name="wind" /></i>{t.wind}: {day.wind}</p>{/if}
{#if day.sonnenaufgang && day.sonnenuntergang}<p><i><Icon name="sunrise" /></i>{t.sonne(day.sonnenaufgang, day.sonnenuntergang)}</p>{/if}

<style>
  p {
    display: flex;
    gap: 0.6em;
    padding: 0.2em 0;
    line-height: 1.35;
  }
  i {
    flex: none;
    width: 1.35em;
    height: 1.35em;
    color: var(--farbe-akzent);
  }
</style>
