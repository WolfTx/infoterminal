<script lang="ts">
  import type { WetterCode } from '../types';

  /**
   * Wettersymbol zum Buchstaben des Landeswetterdienstes, zusammengesetzt aus wenigen
   * Bausteinen. So sehen alle 26 Symbole aus einem Guss aus.
   */
  interface Parts {
    sun?: 'frei' | 'halb' | 'klein';
    clouds?: 1 | 2;
    drops?: 1 | 2 | 3;
    flakes?: 1 | 2 | 3;
    bolt?: true;
    fog?: true;
  }

  const PARTS: Record<string, Parts> = {
    a: { sun: 'frei' },
    b: { sun: 'halb', clouds: 1 },
    c: { sun: 'halb', clouds: 1 },
    d: { sun: 'klein', clouds: 2 },
    e: { clouds: 2 },
    f: { sun: 'halb', clouds: 1, drops: 2 },
    g: { sun: 'halb', clouds: 1, drops: 3 },
    h: { clouds: 2, drops: 2 },
    i: { clouds: 2, drops: 3 },
    j: { clouds: 2, drops: 1 },
    k: { sun: 'frei', fog: true },
    l: { sun: 'halb', clouds: 1, flakes: 1 },
    m: { sun: 'halb', clouds: 1, flakes: 3 },
    n: { clouds: 2, flakes: 1 },
    o: { clouds: 2, flakes: 2 },
    p: { clouds: 2, flakes: 3 },
    q: { sun: 'halb', clouds: 1, drops: 1, flakes: 1 },
    r: { clouds: 2, drops: 1, flakes: 1 },
    s: { clouds: 1, fog: true },
    t: { fog: true },
    u: { sun: 'halb', clouds: 1, bolt: true, drops: 1 },
    v: { clouds: 2, bolt: true, drops: 2 },
    w: { sun: 'halb', clouds: 1, bolt: true, drops: 1, flakes: 1 },
    x: { clouds: 2, bolt: true, drops: 1, flakes: 1 },
    y: { sun: 'halb', clouds: 1, bolt: true, flakes: 1 },
    z: { clouds: 2, bolt: true, flakes: 1 },
  };

  let { code, label, night = false }: { code: WetterCode; label?: string; night?: boolean } = $props();

  const parts: Parts = $derived(PARTS[code] ?? { clouds: 1 });
  /** Was unter der Wolke hängt, der Reihe nach verteilt */
  const falling = $derived([
    ...(parts.bolt ? ['bolt'] : []),
    ...Array<string>(parts.drops ?? 0).fill('drop'),
    ...Array<string>(parts.flakes ?? 0).fill('flake'),
  ]);
  const small = $derived(code === 'b');
  const lift = $derived(falling.length > 0 || parts.fog ? -7 : 0);
  const rays = [0, 45, 90, 135, 180, 225, 270, 315];
</script>

<svg viewBox="0 0 64 64" role={label ? 'img' : undefined} aria-label={label} aria-hidden={label ? undefined : 'true'}>
  {#if parts.sun}
    {const [cx, cy, r] = $derived(parts.sun === 'frei' ? [32, parts.fog ? 25 : 32, 13] : parts.sun === 'halb' ? (small ? [28, 27, 12] : [24, 25 + lift / 2, 10.5]) : [20, 23 + lift / 2, 7.5])}
    {#if night}
      <path class="mond" transform="translate({cx - 32} {cy - 32}) translate(32 32) scale({r / 13}) translate(-32 -32)" d="M38 19.5a14 14 0 1 0 8 19.7A11.5 11.5 0 0 1 38 19.5z" />
    {:else}
      <circle class="sonne" {cx} {cy} {r} />
      <g class="strahlen">
        {#each rays as angle (angle)}
          <path d="M{cx} {cy - r - 3.5}v-{r > 10 ? 5 : 3.5}" transform="rotate({angle} {cx} {cy})" />
        {/each}
      </g>
    {/if}
  {/if}
  {#if parts.clouds === 2}
    <path class="wolke hinten" transform="translate(9 {-9 + lift}) scale(0.86)" d="M20 52a10 10 0 0 1-1.2-19.9A14 14 0 0 1 45.6 29 11.6 11.6 0 0 1 46 52z" />
  {/if}
  {#if parts.clouds}
    <path
      class="wolke"
      transform={small ? 'translate(20 21) scale(0.68)' : `translate(${parts.clouds === 2 ? -2 : 1} ${lift})`}
      d="M20 52a10 10 0 0 1-1.2-19.9A14 14 0 0 1 45.6 29 11.6 11.6 0 0 1 46 52z"
    />
  {/if}
  {#each falling as kind, i (i)}
    {const x = $derived(32 + (i - (falling.length - 1) / 2) * 12.5)}
    {#if kind === 'drop'}
      <path class="tropfen" transform="translate({x} 55.5)" d="M0-6.5c2.6 3.4 3.9 5.6 3.9 7.4a3.9 3.9 0 0 1-7.8 0c0-1.8 1.3-4 3.9-7.4z" />
    {:else if kind === 'flake'}
      <g class="flocke" transform="translate({x} 55.5)">
        <path d="M0-5.6V5.6M-4.85-2.8l9.7 5.6M-4.85 2.8l9.7-5.6" />
      </g>
    {:else}
      <path class="blitz" transform="translate({x} 54)" d="M1.5-9-5 2h4.2L-2.5 10 5-1.5H.6z" />
    {/if}
  {/each}
  {#if parts.fog}
    <g class="nebel">
      {#each parts.clouds || parts.sun ? [50, 57] : [20, 29, 38, 47] as y, i (y)}
        <path d="M{i % 2 ? 16 : 10} {y}h{i % 2 ? 40 : 38}" />
      {/each}
    </g>
  {/if}
</svg>

<style>
  svg {
    width: 100%;
    height: 100%;
    overflow: visible;
  }
  .sonne {
    fill: #e2a52f;
  }
  .strahlen path {
    stroke: #e2a52f;
    stroke-width: 3;
    stroke-linecap: round;
  }
  .mond {
    fill: #b9a76a;
  }
  .wolke {
    fill: #e8eef2;
    stroke: #6f8290;
    stroke-width: 2.25;
    stroke-linejoin: round;
  }
  .hinten {
    fill: #b4c1cb;
  }
  .tropfen {
    fill: var(--wetter-regen);
  }
  .flocke path {
    stroke: #4b9acb;
    stroke-width: 2.4;
    stroke-linecap: round;
  }
  .blitz {
    fill: #e2a52f;
    stroke: #a56a00;
    stroke-width: 1;
    stroke-linejoin: round;
  }
  .nebel path {
    stroke: #8597a3;
    stroke-width: 3.25;
    stroke-linecap: round;
  }
</style>
