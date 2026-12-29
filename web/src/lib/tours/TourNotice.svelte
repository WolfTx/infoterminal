<script lang="ts">
  import type { Snippet } from 'svelte';
  import Icon from '../icons/Icon.svelte';
  import LevelBadge from './LevelBadge.svelte';
  import { TONE_ICONS, type Notice } from './notice';

  /** Der eine Hinweis unter dem Namen der Tour; was er sagt, entscheidet notice(). `children` steht darunter. */
  let { notice, children }: { notice: Notice; children?: Snippet } = $props();
</script>

<div class={['hinweis', notice.tone]}>
  {#if notice.level}
    <LevelBadge level={notice.level} />
  {:else}
    <span class="symbol"><Icon name={TONE_ICONS[notice.tone]} stroke={2} /></span>
  {/if}
  <div class="worte">
    <p class="satz">{notice.text}</p>
    {@render children?.()}
  </div>
</div>

<style>
  .hinweis {
    --farbe: var(--stufe-hinweis);
    display: flex;
    gap: 0.6em;
    line-height: 1.35;
  }
  .vorsicht {
    --farbe: var(--stufe-behinderung);
  }
  .gefahr {
    --farbe: var(--stufe-sperre);
  }
  .symbol {
    flex: none;
    width: 1.6em;
    height: 1.6em;
    color: var(--farbe);
  }
  /* Eine Zeile sitzt auf der Mitte des Schilds. */
  .worte {
    min-width: 0;
    padding-block: 0.125em;
    text-wrap: pretty;
  }
  .gefahr .satz,
  .vorsicht .satz {
    font-weight: 600;
    color: var(--farbe);
  }
</style>
