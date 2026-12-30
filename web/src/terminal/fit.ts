import type { Attachment } from 'svelte/attachments';

/** Unterlängen ragen ein wenig über ihre Zeile hinaus, bei 4K um mehrere Pixel. Eine Zeile zu viel ist immer höher. */
const overflows = (node: Element) => node.scrollHeight - node.clientHeight > parseFloat(getComputedStyle(document.documentElement).fontSize) / 4;

/** Misst sofort, damit ein neuer Text nie erst angeschnitten dasteht, und noch einmal, sooft sich der Rahmen ändert. */
function measured(node: HTMLElement, measure: () => void): () => void {
  measure();
  const observer = new ResizeObserver(measure);
  observer.observe(node);
  return () => observer.disconnect();
}

/**
 * Passt ein Text nicht in seinen Rahmen, bekommt dieser die Klasse „klein“ und damit kleinere Schrift.
 * Reicht auch die nicht, kommt „knapp“ dazu, damit ihm daneben etwas Platz machen kann.
 * Was hier und bei `drop` gemessen wird, nennt der Aufrufer, damit bei neuem Text neu gemessen wird.
 */
export const shrink =
  (_text: string): Attachment<HTMLElement> =>
  (node) => {
    const parts = [node, ...node.children];
    return measured(node, () => {
      node.classList.remove('klein', 'knapp');
      node.classList.toggle('klein', parts.some(overflows));
      node.classList.toggle('knapp', parts.some(overflows));
    });
  };

/**
 * Läuft der Rahmen über, fallen diese Teile der Reihe nach weg, bis der Rest passt. Sonst stünde da etwas
 * Abgeschnittenes. Ist der Rest allein noch zu lang, bekommt der Rahmen die Klasse „klein“.
 */
export const drop =
  (parts: string[], _text: string): Attachment<HTMLElement> =>
  (node) => {
    const found = parts.map((part) => node.querySelector<HTMLElement>(part)).filter((part) => part !== null);
    return measured(node, () => {
      node.classList.remove('klein');
      for (const part of found) part.hidden = false;
      for (const part of found) {
        if (!overflows(node)) return;
        part.hidden = true;
      }
      node.classList.toggle('klein', overflows(node));
    });
  };
