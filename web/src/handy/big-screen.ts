import { isEntrance } from '../lib/route';
import { router } from './router.svelte';
import { settings } from './settings.svelte';

/** Ab dieser Breite ist das Fenster kein Handy mehr, und der Streifen der Vorführung zeigt seinen Knopf (ui/DemoNote.svelte). */
const WIDE = '(width >= 60rem)';
/** Antwortet der Server so lange nicht, kommt die Handyseite. */
const PATIENCE = 3000;

/**
 * In der Vorführung soll jeder zuerst sehen, worum es geht: den großen Bildschirm. Im echten Haus gehört die
 * Startadresse den Handys der Gäste. Seiten aus einem QR-Code bleiben in beiden Fällen Handyseiten.
 *
 * Liefert die Adresse der großen Ansicht oder null.
 */
export async function bigScreen(): Promise<string | null> {
  const { pathname, search } = router.entry;
  if (!isEntrance(pathname, matchMedia(WIDE).matches)) return null;
  await Promise.race([settings.load(), new Promise((resolve) => setTimeout(resolve, PATIENCE))]);
  // Ein Zugangscode muss mit, die QR-Codes brauchen ihn.
  return settings.demo ? `/terminal${search}#/${router.route.lang}` : null;
}
