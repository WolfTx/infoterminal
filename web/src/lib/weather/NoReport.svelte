<script lang="ts">
  import Icon from '../icons/Icon.svelte';
  import { language } from '../language.svelte';
  import { NO_REPORT } from './avalanche';
</script>

<!-- Im Winter ohne gültigen Lawinenbericht: Das muss dastehen, sonst liest man es als Entwarnung. -->
<p><span class="symbol"><Icon name="circle-alert" stroke={2} /></span>{NO_REPORT[language.current]}</p>

<style>
  p {
    display: flex;
    gap: 0.6em;
    font-weight: 600;
    line-height: 1.35;
    color: var(--stufe-behinderung);
  }
  .symbol {
    flex: none;
    width: 1.35em;
    height: 1.35em;
  }
</style>
