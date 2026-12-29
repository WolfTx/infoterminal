/** Einstieg der Prüfseite karte-pruefung.html, nur zum Entwickeln und für die Standbilder */
import { mount } from 'svelte';
import { rootFontSize } from '../../terminal/scale';
import '../styles/tokens.css';
import { LANGS, type Inhalte, type Lang, type TourLinie } from '../types';
import Check from './Check.svelte';

const query = new URLSearchParams(location.search);
const lang = LANGS.find((l) => l === query.get('sprache')) ?? 'de';
const view = query.get('ansicht') ?? 'uebersicht';
const terminal = query.get('geraet') !== 'handy';

if (terminal && view !== 'standbild') document.documentElement.style.fontSize = `${rootFontSize({ width: innerWidth, height: innerHeight, inches: null, factor: 'auto' })}px`;

async function json<T>(url: string): Promise<T> {
  const response = await fetch(url);
  if (!response.ok) throw new Error(`${url}: HTTP ${response.status}`);
  return (await response.json()) as T;
}

const contents = Object.fromEntries(await Promise.all(LANGS.map(async (l) => [l, await json<Inhalte>(`/inhalte/${l}.json`)]))) as Record<Lang, Inhalte>;
const wanted = query.get('tour');
const tours = contents[lang].touren.filter((tour) => (view === 'uebersicht' ? !wanted || tour.art === wanted : tour.id === wanted));
const lines = view === 'orte' ? [] : await Promise.all(tours.map((tour) => json<TourLinie>(`/touren/${tour.id}.json`)));

mount(Check, { target: document.getElementById('app')!, props: { contents, lines, view, terminal, initialLang: lang } });
