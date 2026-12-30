<script lang="ts">
  import { language } from '../../lib/language.svelte';
  import QrCode from '../../lib/QrCode.svelte';
  import { radiusQuery } from '../../lib/radius.svelte';
  import { buildPath } from '../../lib/route';
  import { config } from '../config.svelte';
  import { device } from '../device';
  import { navigation } from '../navigation.svelte';

  /**
   * Die gezeigte Seite fürs Handy. Der Zusatz ?q lässt den Server zählen, wie oft gescannt wird.
   * Zum Abtippen steht nur der Anfang der Adresse da: Der ist kurz und führt zum Start mit allen Themen.
   * War das Gerät noch in keinem Netz, gibt es keine Adresse und damit nichts zu scannen.
   * Ist die Seite für die Vorführung verschlossen, bringt der QR-Code den Zugangscode mit; wer abtippt, braucht ihn auch.
   */
  const T = {
    de: { titel: 'Aufs Handy mitnehmen', wie: 'Mit der Handykamera scannen oder öffnen:', zugang: 'Code' },
    it: { titel: 'Porti la pagina con sé', wie: 'Inquadri il codice con la fotocamera o apra', zugang: 'codice' },
    en: { titel: 'Take it with you', wie: 'Scan with your phone camera or open', zugang: 'code' },
  };
  const t = $derived(T[language.current]);

  const address = $derived(config.current.basisAdresse + buildPath(navigation.route));
  const readable = $derived(address.replace(/^https?:\/\//, ''));
  const [host] = $derived(readable.split('/'));
  const access = device.access ? `&zugang=${encodeURIComponent(device.access)}` : '';
</script>

{#if config.current.basisAdresse}
  <section aria-label={t.titel}>
    <div class="code"><QrCode text="{address}?q{radiusQuery(navigation.route.topic)}{access}" label="QR-Code: {readable}" /></div>
    <div class="worte">
      <h2>{t.titel}</h2>
      <p>{t.wie} <b>{#each host!.split(/(?=\.)/) as part, i (i)}<wbr /><span>{part}</span>{/each}</b> {#if device.access}({t.zugang} <b>{device.access}</b>){/if}</p>
    </div>
  </section>
{/if}

<style>
  section {
    display: grid;
    grid-template-columns: 11.5rem minmax(0, 1fr);
    align-items: center;
    gap: 1.25rem;
    padding: 0.75rem 1.25rem 0.75rem 0.75rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-weiss);
  }
  h2 {
    font-size: 1.75rem;
  }
  p {
    margin-top: 0.6rem;
    font-size: 1.25rem;
    line-height: 1.35;
    color: var(--text-leise);
  }
  /* Rückt ganz in die nächste Zeile. Ist die Adresse auch dafür zu lang, bricht sie vor einem Punkt um. */
  b {
    display: inline-block;
    max-width: 100%;
    font-weight: 600;
  }
  span {
    white-space: nowrap;
  }
  @container seite (width < 92rem) {
    section {
      grid-template-columns: minmax(0, 1fr);
      gap: 0.25rem;
      padding: 0.5rem 0.75rem 0.9rem;
    }
    h2 {
      font-size: 1.375rem;
    }
    p {
      margin-top: 0.25rem;
      font-size: 1.125rem;
    }
  }
  @container seite (orientation: portrait) {
    section {
      grid-template-columns: 11.5rem minmax(0, 1fr);
      gap: 1.25rem;
    }
  }
</style>
