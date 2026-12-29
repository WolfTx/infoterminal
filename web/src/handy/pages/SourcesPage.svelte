<script lang="ts">
  import { content } from '../../lib/content.svelte';
  import { language } from '../../lib/language.svelte';
  import PictureCredits from '../../lib/PictureCredits.svelte';
  import { TOPIC_INFO } from '../../lib/topics';
  import { host } from '../../lib/host';
  import Title from '../ui/Title.svelte';

  const {}: { id: string | null } = $props();

  const PROGRAMS = { de: 'Lizenzen der verwendeten Programme', it: 'Licenze dei programmi utilizzati', en: 'Licences of the software used' };
</script>

<Title title={TOPIC_INFO.quellen.title[language.current]} />
<ul>
  {#each content.current!.recht.quellen as { name, wofuer, lizenz, url }}
    <li>
      <strong>{name}</strong>
      <p>{wofuer}</p>
      {#if lizenz}<p class="lizenz">{lizenz}</p>{/if}
      <a href={url} target="_blank" rel="noopener">{host(url)}</a>
    </li>
  {/each}
</ul>
<PictureCredits links />
<!-- Die Datei entsteht erst beim Bau aus den eingebauten Bibliotheken. -->
<p class="programme"><a href="/lizenzen.txt">{PROGRAMS[language.current]}</a></p>

<style>
  ul {
    margin-top: 1rem;
  }
  li {
    padding: 0.9rem 0 0.4rem;
    border-top: 1px solid var(--linie);
    line-height: 1.4;
    overflow-wrap: anywhere;
  }
  .lizenz {
    font-size: var(--text-klein);
    color: var(--text-leise);
  }
  .programme {
    padding-top: 0.5rem;
    border-top: 1px solid var(--linie);
  }
  a {
    display: inline-flex;
    align-items: center;
    min-height: 2.75rem;
  }
</style>
