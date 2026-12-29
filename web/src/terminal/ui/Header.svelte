<script lang="ts">
  import { HOUSE } from '../../lib/house';
  import { clock } from '../../lib/clock.svelte';
  import { capital, longDate, time } from '../../lib/format';
  import { language } from '../../lib/language.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import { navigation } from '../navigation.svelte';
  import Languages from './Languages.svelte';

  const topic = $derived(navigation.route.topic);
</script>

<header>
  <img class="logo" src="/logo/haus.svg" alt={HOUSE} />
  {#if topic}
    <h1>{TOPIC_INFO[topic].title[language.current]}</h1>
    <p class="nebenbei">{capital(longDate(clock.now, language.current))}</p>
  {:else}
    <p class="datum">{capital(longDate(clock.now, language.current))}</p>
  {/if}
  <time class="uhr" datetime={clock.now.toISOString()}>{time(clock.now, language.current)}</time>
  <Languages />
</header>

<style>
  header {
    display: flex;
    align-items: center;
    gap: 2.25rem;
    height: var(--kopf);
    padding: 0.75rem var(--rand) 0;
  }
  .logo {
    height: 100%;
    max-height: 6.25rem;
    width: auto;
    margin-left: -0.25rem;
  }
  h1,
  .datum {
    flex: 1;
    min-width: 0;
    padding-top: 0.6rem;
    font-family: var(--schrift-titel);
    font-weight: 600;
    line-height: 1.1;
  }
  h1 {
    font-size: var(--text-titel);
  }
  .datum {
    font-size: 2.5rem;
    font-variant-numeric: lining-nums;
  }
  .nebenbei {
    padding-top: 0.6rem;
    color: var(--text-leise);
    white-space: nowrap;
  }
  .uhr {
    padding-top: 0.4rem;
    font-size: 3.75rem;
    font-weight: 500;
    line-height: 1;
    letter-spacing: -0.02em;
    font-variant-numeric: tabular-nums;
  }
  @container seite (width < 92rem) {
    header {
      gap: 1.5rem;
    }
    .nebenbei {
      display: none;
    }
    .datum {
      font-size: 1.875rem;
    }
    h1 {
      font-size: 2.25rem;
    }
    .uhr {
      font-size: 2.75rem;
    }
  }
</style>
