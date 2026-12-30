import { isoDay, number, shortDate, time } from './format';
import type { Kamera, Lang, OffeneWebcam, Webcam } from './types';

const MOST_MINUTES = 30;

/** Ein älteres Bild zeigt einen anderen Himmel. Wo keine ganze Zeitangabe dabeisteht, bleibt es weg. */
export function isCurrent(webcam: Webcam | null, now: Date): webcam is Webcam {
  return webcam !== null && now.getTime() - new Date(webcam.aufgenommen).getTime() < MOST_MINUTES * 60_000;
}

const SAMPLE: Record<Lang, string> = { de: 'Beispielbild', it: 'immagine di esempio', en: 'sample picture' };

/** Fürs Schild am Bild: „12:05“, bei einer fremden Kamera mit Namen; ein Foto statt der Kamera heißt auch so. */
export function pictureLabel(webcam: Webcam, lang: Lang): string {
  if (webcam.beispiel) return SAMPLE[lang];
  return [time(webcam.aufgenommen, lang), webcam.fremdeQuelle].filter(Boolean).join(' · ');
}

/** Beim Beispielbild ist der Titel sein Urheber. Das Gerät schickt „Foto: …“, englisch heißt es „Photo“. */
export function pictureTitle({ beispiel, titel }: Webcam, lang: Lang): string {
  return beispiel && lang === 'en' ? titel.replace(/^Foto:/, 'Photo:') : titel;
}

/** Fremde Webcam samt dem Bild, das sie gerade liefert */
export interface Place extends Kamera {
  picture: OffeneWebcam;
}

/** Dieselbe Grenze wie im Server. Sie gilt hier noch einmal, weil der letzte Stand ohne Netz liegen bleibt. */
const PLACE_HOURS = 3;

/** Die Kameras aus den Inhalten, von denen es ein Bild von jetzt gibt, in deren Reihenfolge */
export function placesFrom(cameras: Kamera[], pictures: OffeneWebcam[] | null, now: Date): Place[] {
  const byId = new Map((pictures ?? []).map((picture) => [picture.id, picture]));
  return cameras.flatMap((camera) => {
    const picture = byId.get(camera.id);
    return picture && now.getTime() - Date.parse(picture.aufgenommen) < PLACE_HOURS * 3_600_000 ? [{ ...camera, picture }] : [];
  });
}

/** „12:05“, an einem anderen Tag mit Datum */
export const takenAt = (moment: string, now: Date, lang: Lang): string => (isoDay(moment) === isoDay(now) ? '' : `${shortDate(moment, lang)}, `) + time(moment, lang);

const DIRECTIONS: Record<Lang, Record<Kamera['blick'], string>> = {
  de: { N: 'Norden', NO: 'Nordosten', O: 'Osten', SO: 'Südosten', S: 'Süden', SW: 'Südwesten', W: 'Westen', NW: 'Nordwesten' },
  it: { N: 'nord', NO: 'nord-est', O: 'est', SO: 'sud-est', S: 'sud', SW: 'sud-ovest', W: 'ovest', NW: 'nord-ovest' },
  en: { N: 'north', NO: 'north-east', O: 'east', SO: 'south-east', S: 'south', SW: 'south-west', W: 'west', NW: 'north-west' },
};

/** „14 km Luftlinie, Kamera auf 3.300 m, Blick nach Süden“ */
export function standpoint({ entfernung, hoehe, blick }: Kamera, lang: Lang): string {
  const away = `${entfernung}\u00a0km`;
  const height = `${number(hoehe, lang)}\u00a0m`;
  const direction = DIRECTIONS[lang][blick];
  return { de: `${away} Luftlinie, Kamera auf ${height}, Blick nach ${direction}`, it: `${away} in linea d’aria, webcam a ${height}, vista verso ${direction}`, en: `${away} as the crow flies, camera at ${height}, facing ${direction}` }[lang];
}

/** So verlangt es der Anbieter: am Bildschirm als Text, am Handy als Link zur Kamera */
export const PLACE_SOURCE = 'www.foto-webcam.eu';
export const placeUrl = ({ id }: Kamera): string => `https://${PLACE_SOURCE}/webcam/${id}/`;
