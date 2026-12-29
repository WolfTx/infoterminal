<script lang="ts">
  import { onMount } from 'svelte';
  import { content } from '../../lib/content.svelte';
  import Icon from '../../lib/icons/Icon.svelte';
  import { language } from '../../lib/language.svelte';
  import OpenMark from '../../lib/OpenMark.svelte';
  import { config } from '../config.svelte';
  import { idle } from '../idle.svelte';
  import { tv } from '../tv.svelte';
  import Page from '../ui/Page.svelte';

  const {}: { id: string | null } = $props();

  const T = {
    de: { leiser: 'Leiser', lauter: 'Lauter', aus: 'Ton aus', an: 'Ton an', wieder: 'Ton wieder an', gross: 'Ganzer Bildschirm', klein: 'Verkleinern', laedt: 'Das Fernsehbild wird geladen.', weg: 'Das Fernsehprogramm ist gerade nicht erreichbar. Wir versuchen es weiter.', nochmal: 'Jetzt neu versuchen', nicht: 'Fernsehen ist hier abgeschaltet.' },
    it: { leiser: 'Meno volume', lauter: 'Più volume', aus: 'Senza audio', an: 'Con audio', wieder: 'Riattivare l’audio', gross: 'Schermo intero', klein: 'Schermo normale', laedt: 'Caricamento del canale TV.', weg: 'Il canale TV al momento non è raggiungibile. Riproviamo.', nochmal: 'Riprovi ora', nicht: 'La televisione qui è disattivata.' },
    en: { leiser: 'Quieter', lauter: 'Louder', aus: 'Sound off', an: 'Sound on', wieder: 'Sound back on', gross: 'Full screen', klein: 'Exit full screen', laedt: 'Loading the TV picture.', weg: 'The TV channel cannot be reached right now. We keep trying.', nochmal: 'Try again now', nicht: 'Television is switched off here.' },
  };
  const t = $derived(T[language.current]);

  const settings = $derived(config.current.fernsehen);
  const info = $derived(content.current?.fernsehen);
  const STEPS = 6;
  const most = $derived(Math.max(settings.lautstaerkeHoechstens, 0.05));

  let level = $state(Math.min(Math.max(Math.round((config.current.fernsehen.lautstaerkeStart / Math.max(config.current.fernsehen.lautstaerkeHoechstens, 0.05)) * STEPS), 1), STEPS));
  const volume = $derived((level / STEPS) * most);
  let full = $state(false);
  /** Der Ton ging von selbst aus. Wer ihn selbst abgestellt hat, will nicht gefragt werden. */
  let hushed = $state(false);

  function setSound(on: boolean) {
    hushed = false;
    tv.setSound(on ? volume : null);
  }

  // Ton nur hier und nur, solange die Seite offen ist
  onMount(() => {
    setSound(true);
    return () => tv.setSound(null);
  });
  // Wer geht, soll den Empfang nicht zehn Minuten lang beschallen. Das Bild bleibt für die, die nur zusehen.
  $effect(() => {
    if (!tv.sound || settings.tonSekunden === 0 || idle.seconds < settings.tonSekunden) return;
    tv.setSound(null);
    hushed = true;
  });

  /** Kurz vor dem Rücksprung heißt es „kurz berühren“. Das soll das große Bild nicht verkleinern. */
  function toggle() {
    if (!idle.answered) full = !full;
  }

  function louder(step: 1 | -1) {
    level = Math.min(Math.max(level + step, 1), STEPS);
    setSound(true);
  }
</script>

{#snippet about()}
  {#if info}
    <OpenMark stand={info.stand} />
    <div class="fliesstext">{@html info.textHtml}</div>
  {/if}
{/snippet}

<Page limit={settings.zeitlimitMinuten * 60}>
  {#if !settings.aktiv}
    <p class="hinweis">{t.nicht}</p>
  {:else}
    <div class={['platz', { voll: full }]}>
      <div class="schirm">
        <div class="bild" {@attach tv.slot}></div>
        {#if tv.status === 'laedt'}
          <p class="meldung">{t.laedt}</p>
        {:else if tv.status === 'gestoert'}
          <div class="meldung">
            <p>{t.weg}</p>
            <button type="button" class="nochmal" onclick={() => tv.retry()}>{t.nochmal}</button>
          </div>
        {:else if hushed}
          <button type="button" class="wieder" onclick={() => setSound(true)}><Icon name="volume-2" />{t.wieder}</button>
        {/if}
        <button type="button" class="flaeche" aria-label={full ? t.klein : t.gross} onclick={toggle}>
          {#if full}<span class="schalter"><Icon name="minimize" />{t.klein}</span>{/if}
        </button>
      </div>
    </div>
    <div class="darunter">{@render about()}</div>
  {/if}

  {#snippet side()}
    <div class="daneben">{@render about()}</div>
  {/snippet}

  {#snippet tools()}
    {#if settings.aktiv}
      <button type="button" class="knopf" data-schnell aria-label={t.leiser} disabled={tv.sound && level <= 1} onclick={() => louder(-1)}><Icon name="volume-1" /><Icon name="minus" /></button>
      <span class="pegel" aria-hidden="true">
        {#each { length: STEPS } as _, i (i)}<i class={{ an: tv.sound && i < level }}></i>{/each}
      </span>
      <button type="button" class="knopf" data-schnell aria-label={t.lauter} disabled={tv.sound && level >= STEPS} onclick={() => louder(1)}><Icon name="volume-2" /><Icon name="plus" /></button>
      <button type="button" class="knopf" aria-label={tv.sound ? t.aus : t.an} onclick={() => setSound(!tv.sound)}><Icon name={tv.sound ? 'volume-x' : 'volume-2'} /><span class="ton">{tv.sound ? t.aus : t.an}</span></button>
      <button type="button" class="knopf gross" aria-label={t.gross} onclick={() => (full = true)}><Icon name="maximize" /><span class="wort">{t.gross}</span></button>
    {/if}
  {/snippet}
</Page>

<style>
  .platz {
    height: 100%;
    container-type: size;
  }
  /* So groß, wie der Platz es zulässt, und immer 16 : 9: Ein höherer Kasten zeigte über und unter dem Bild dunkle Balken. */
  .schirm {
    --fokus: var(--farbe-gold);
    position: relative;
    width: min(100cqw, 100cqh * 16 / 9);
    aspect-ratio: 16 / 9;
    margin: 0 auto;
    border-radius: var(--radius);
    overflow: hidden;
    background: #0d1826;
    color: #fff;
  }
  .voll {
    container-type: normal;
  }
  .voll .schirm {
    position: fixed;
    inset: 0;
    z-index: 10;
    width: auto;
    aspect-ratio: auto;
    border-radius: 0;
    background: #000;
  }
  .bild,
  .bild :global(video) {
    width: 100%;
    height: 100%;
    object-fit: contain;
  }
  .meldung {
    position: absolute;
    inset: 0;
    display: grid;
    place-content: center;
    justify-items: center;
    gap: 1.5rem;
    font-size: var(--text-gross);
    text-align: center;
  }
  .nochmal,
  .wieder {
    position: relative;
    z-index: 2;
    padding: 1rem 2rem;
    border-radius: var(--radius-gross);
    background: var(--farbe-grund);
    color: var(--text);
    font-size: var(--text-normal);
    font-weight: 600;
  }
  .wieder {
    position: absolute;
    bottom: 1rem;
    left: 50%;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    transform: translateX(-50%);
    font-size: 1.5rem;
  }
  .flaeche {
    position: absolute;
    inset: 0;
    width: 100%;
  }
  .schalter {
    position: absolute;
    right: 1rem;
    bottom: 1rem;
    display: flex;
    align-items: center;
    gap: 0.75rem;
    padding: 0.8rem 1.4rem 0.8rem 1.1rem;
    border-radius: var(--radius);
    background: rgb(23 23 23 / 0.82);
    font-size: 1.375rem;
    font-weight: 600;
    animation: ausblenden 600ms 5s both;
  }
  @keyframes ausblenden {
    to {
      opacity: 0;
    }
  }
  .schalter :global(svg),
  .wieder :global(svg) {
    width: 1.75rem;
    height: 1.75rem;
  }
  .fliesstext {
    margin-top: 1rem;
    font-size: 1.3125rem;
  }
  .darunter {
    display: none;
  }
  .pegel {
    display: flex;
    align-items: flex-end;
    gap: 0.4rem;
    height: 2.75rem;
    align-self: center;
  }
  .pegel i {
    width: 0.8rem;
    height: 100%;
    border-radius: 0.2rem;
    background: var(--farbe-boden-hell);
  }
  .pegel .an {
    background: var(--farbe-grund);
  }
  .hinweis {
    font-size: var(--text-gross);
  }
  @container seite (width < 92rem) {
    .wort,
    .pegel {
      display: none;
    }
  }
  /* Hochkant steht der Text unter dem Bild. Die Leiste ist zu schmal für alles; größer würde das Bild dort kaum, und ein Tipp darauf tut dasselbe. */
  @container seite (orientation: portrait) {
    .platz {
      height: auto;
      container-type: normal;
    }
    .schirm {
      width: 100%;
    }
    .darunter {
      display: block;
      margin-top: 2rem;
    }
    .darunter .fliesstext {
      font-size: 1.5rem;
    }
    .daneben,
    .ton,
    :global(nav) .knopf.gross {
      display: none;
    }
  }
</style>
