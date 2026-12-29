<script lang="ts">
  import type { Snippet } from 'svelte';
  import { clock } from '../clock.svelte';
  import { language } from '../language.svelte';
  import { byElevation, elevation, levelWord, validUntil, type Danger } from '../weather/avalanche';
  import NoReport from '../weather/NoReport.svelte';
  import LevelBadge from './LevelBadge.svelte';

  /** Lawinengefahr in Kürze: Gebiet und Gültigkeit, darunter die Stufen mit Wort und Höhenlage */
  let { report, children }: { report: NonNullable<Danger>; children?: Snippet } = $props();

  const T = {
    de: { titel: 'Lawinengefahr', stufe: 'Stufe', gilt: 'gilt bis' },
    it: { titel: 'Pericolo valanghe', stufe: 'Grado', gilt: 'valido fino' },
    en: { titel: 'Avalanche danger', stufe: 'Level', gilt: 'valid until' },
  };
  const lang = $derived(language.current);
  const t = $derived(T[lang]);
</script>

<section aria-label={t.titel}>
  {#if report === 'unbekannt'}
    <NoReport />
  {:else}
    <div class="bericht">
      <p class="kopf"><b>{t.titel}</b><span class="gilt">{report.gebiet}, {t.gilt} {validUntil(report, clock.now, lang)}</span></p>
      <ul>
        {#each byElevation(report.stufen) as level, i (i)}
          <li>
            <LevelBadge level={level.stufe} />
            <span><b>{t.stufe} {level.stufe}, {levelWord(level.stufe, lang)}</b> {elevation(level, lang)}</span>
          </li>
        {/each}
      </ul>
    </div>
  {/if}
  {@render children?.()}
</section>

<style>
  .bericht {
    display: grid;
    gap: 0.4em;
  }
  .kopf,
  ul {
    display: flex;
    flex-wrap: wrap;
    align-items: baseline;
    gap: 0.35em 1.75em;
  }
  .kopf {
    gap: 0 0.75em;
  }
  b {
    font-weight: 650;
  }
  li {
    display: flex;
    align-items: center;
    gap: 0.5em;
    line-height: 1.3;
  }
  .gilt {
    font-size: max(0.85em, var(--text-klein));
    color: var(--text-leise);
  }
</style>
