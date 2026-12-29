<script lang="ts">
  /**
   * „Powered by“ mit dem Logo von T-Wolf.it nach dessen Logohandbuch: unverändert in Form und Farbe, nie
   * schmaler als 200 Pixel. Zum Logo gehört ringsum freier Raum (84,7 % seiner Höhe). Er steckt hier schon
   * darin: Kein Text, kein anderes Logo und kein Rand darf hineinragen.
   */
  let {
    ground,
    before = '',
    href,
  }: {
    ground: 'dunkel' | 'hell';
    /** steht vor „Powered by“ */
    before?: string;
    /** Ein Tipp auf das Logo führt dorthin; nur am Handy */
    href?: string;
  } = $props();
</script>

{#snippet logo()}
  <!-- Der Name der Datei nennt die Farbe der Schrift, nicht die des Grunds. -->
  <img src="/logo/t-wolf-{ground === 'dunkel' ? 'hell' : 'dunkel'}.svg" alt="T-Wolf.it" width="1115" height="242" />
{/snippet}

<p>
  <span>{before}Powered{'\u00a0'}by</span>
  {#if href}<a {href} target="_blank" rel="noopener">{@render logo()}</a>{:else}{@render logo()}{/if}
</p>

<style>
  /* Reicht die Breite nicht, rückt das Logo unter den Text. Mit --umbruch: nowrap bricht stattdessen der Text um. */
  p {
    display: flex;
    flex-wrap: var(--umbruch, wrap);
    align-items: center;
  }
  a {
    flex: none;
  }
  /* Mit großer Schrift im Browser wüchse das Logo am Handy sonst über den Rand hinaus. */
  img {
    --breite: max(200px, min(12.5rem, 40vw));
    display: block;
    flex: none;
    width: var(--breite);
    height: auto;
    margin: calc(var(--breite) * 242 / 1115 * 0.847);
  }
</style>
