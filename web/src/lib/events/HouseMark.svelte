<script lang="ts">
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';

  /** Hebt Termine des Hauses hervor: Dorthin kommt man ohne Weg. */
  const T = { de: 'bei uns im Haus', it: 'qui in hotel', en: 'here at the hotel' };
</script>

<span class="haus"><span class="symbol"><Icon name="house" stroke={2} /></span>{T[language.current]}</span>

<style>
  .haus {
    color: var(--farbe-akzent);
    font-weight: 600;
    white-space: nowrap;
  }
  .symbol {
    display: inline-block;
    width: 1.1em;
    height: 1.1em;
    margin-right: 0.35em;
    vertical-align: -0.15em;
  }
</style>
