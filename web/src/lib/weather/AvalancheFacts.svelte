<script lang="ts">
  import { clock } from '../clock.svelte';
  import { language } from '../language.svelte';
  import Times from '../Times.svelte';
  import type { Lawinen } from '../types';
  import { validUntil } from './avalanche';

  /** Eckdaten des Lawinenberichts: wofür und wie lange er gilt, was die Gefahr ausmacht */
  let { report }: { report: Lawinen } = $props();

  const T = {
    de: { gebiet: 'Gebiet', gilt: 'Gültig bis', probleme: 'Lawinenprobleme' },
    it: { gebiet: 'Zona', gilt: 'Valido fino', probleme: 'Problemi valanghivi' },
    en: { gebiet: 'Area', gilt: 'Valid until', probleme: 'Avalanche problems' },
  };
  const t = $derived(T[language.current]);
</script>

<Times
  times={[
    { was: t.gebiet, wann: report.gebiet },
    { was: t.gilt, wann: validUntil(report, clock.now, language.current) },
    ...(report.probleme.length ? [{ was: t.probleme, wann: report.probleme.join(', ') }] : []),
  ]}
/>
