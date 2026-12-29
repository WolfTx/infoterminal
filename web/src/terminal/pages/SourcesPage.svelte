<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import { language } from '../../lib/language.svelte';
  import PictureCredits from '../../lib/PictureCredits.svelte';
  import { host } from '../../lib/host';
  import LegalPage from './legal/LegalPage.svelte';

  const {}: { id: string | null } = $props();

  const PROGRAMS = {
    de: 'Die Lizenzen der verwendeten Programme können Sie auf dem Handy öffnen.',
    it: 'Le licenze dei programmi utilizzati si possono aprire sul telefono.',
    en: 'You can open the licences of the software used here on your phone.',
  };
</script>

<LegalPage topic="quellen">
  <div class="verzeichnis">
    <ul>
      {#each content.current!.recht.quellen as { name, wofuer, lizenz, url }}
        <li>
          <p><strong>{name}</strong><br />{host(url)}</p>
          <p>{wofuer}</p>
          {#if lizenz}<p class="lizenz">{lizenz}</p>{/if}
        </li>
      {/each}
    </ul>
    <PictureCredits />
    <p class="programme">{PROGRAMS[language.current]}</p>
  </div>
</LegalPage>

<style>
  .verzeichnis {
    font-size: 1.25rem;
    line-height: 1.4;
  }
  li {
    display: grid;
    grid-template-columns: 1.1fr 1fr 1fr;
    gap: 0.25rem 2rem;
    padding: 0.9rem 0;
    border-top: 1px solid var(--linie);
  }
  li:first-child {
    border-top: 0;
  }
  p {
    overflow-wrap: anywhere;
  }
  .lizenz {
    color: var(--text-leise);
  }
  .programme {
    padding: 0.9rem 0 1.5rem;
    border-top: 1px solid var(--linie);
  }
</style>
