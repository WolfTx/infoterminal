import { inSeason, monthOf } from './season';
import type { Bild, Lang } from './types';

/**
 * Bilder für den Ruhezustand: zuerst, was zur Jahreszeit gehört, dann alles, was immer passt.
 * Das erste steht auch auf der Startseite, wenn Fernsehen und Webcam fehlen.
 */
export function restPhotos(images: Record<string, Bild>, now: Date): Bild[] {
  const month = monthOf(now);
  const fitting = Object.values(images).filter((image) => image.ruhezustand && (!image.saison || inSeason(image.saison, month)));
  return [...fitting.filter((image) => image.saison), ...fitting.filter((image) => !image.saison)];
}

/** „Foto: Holger Uwe Schmitt, CC BY-SA 4.0“; die Lizenz bricht nicht um. */
export function creditLine({ urheber, lizenz }: Bild, lang: Lang): string | undefined {
  if (!urheber && !lizenz) return undefined;
  const licence = lizenz?.replaceAll(' ', '\u00a0').replaceAll('-', '\u2011');
  return `${lang === 'en' ? 'Photo' : 'Foto'}: ${[urheber, licence].filter(Boolean).join(', ')}`;
}

/** Für den Bildnachweis: Was denselben Urheber und keine eigene Quelle oder Lizenz hat, steht in einem Eintrag. */
export function creditGroups(images: Bild[]): Bild[][] {
  const groups = new Map<string, Bild[]>();
  for (const image of images) {
    if (!image.urheber && !image.lizenz) continue;
    const key = image.quelle ?? (image.lizenz ? image.id : `von ${image.urheber}`);
    groups.set(key, [...(groups.get(key) ?? []), image]);
  }
  return [...groups.values()];
}

/** Text der Lizenz im Netz, für die Links auf dem Handy */
export function licenceUrl(licence: string | undefined, lang: Lang): string | undefined {
  // „CC BY 3.0 DE“: Die alten Fassungen gibt es je Land.
  const [, kind, version, country] = /^CC (BY(?:-SA)?) (\d\.\d)(?: ([A-Z]{2}))?$/.exec(licence ?? '') ?? [];
  if (kind) return `https://creativecommons.org/licenses/${kind.toLowerCase()}/${version}/${country ? `${country.toLowerCase()}/` : ''}deed.${lang}`;
  return licence === 'CC0' ? `https://creativecommons.org/publicdomain/zero/1.0/deed.${lang}` : undefined;
}
