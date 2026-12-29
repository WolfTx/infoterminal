import type { Attachment } from 'svelte/attachments';
import { phoneParts } from '../lib/phone';

/**
 * Macht Telefonnummern antippbar, wo immer sie in einem Text stehen: in Hinweisen, Beschreibungen,
 * Rechtstexten und Meldungen von außen. Das geschieht hier für alle Seiten auf einmal, denn ihre
 * Bausteine stehen auch am Terminal, und dort führt nichts nach draußen.
 *
 * Der Textknoten gehört Svelte. Er bleibt deshalb und behält den Anfang des Textes; Nummer und Rest
 * stehen dahinter, bis Svelte ihn ändert oder entfernt.
 */
export const phoneLinks: Attachment<HTMLElement> = (root) => {
  const split = new Map<Text, { start: string; added: ChildNode[] }>();

  const update = () => {
    for (const [node, { start, added }] of split) {
      if (node.isConnected && node.data === start) continue;
      for (const part of added) part.remove();
      split.delete(node);
    }
    const texts = document.createTreeWalker(root, NodeFilter.SHOW_TEXT);
    for (let node = texts.nextNode() as Text | null; node; node = texts.nextNode() as Text | null) {
      const [start, ...rest] = phoneParts(node.data);
      if (rest.length === 0 || node.parentElement!.closest('a, button')) continue;
      const added = rest.map(({ text, href }) => (href ? Object.assign(document.createElement('a'), { href, textContent: text }) : new Text(text)));
      node.data = start!.text;
      node.after(...added);
      split.set(node, { start: start!.text, added });
    }
    observer.takeRecords(); // Die eigenen Änderungen sind keine neuen.
  };
  const observer = new MutationObserver(update);
  observer.observe(root, { childList: true, characterData: true, subtree: true });
  update();
  return () => observer.disconnect();
};
