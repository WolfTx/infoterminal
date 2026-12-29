/** Adresse zum Anrufen. In den Inhalten stehen Nummern mit Leerzeichen, auch geschützten; hier sind nur Ziffern erlaubt. */
export function telHref(number: string): string {
  return `tel:${number.replace(/[^+\d]/g, '')}`;
}

/**
 * Nummer im laufenden Text, nur mit Landesvorwahl: So wird aus einer Uhrzeit, einem Preis oder
 * einem Datum nie ein Anruf, auch nicht, wenn sie gleich hinter der Nummer stehen.
 */
const NUMBER = /(\+\d{2}(?:\s?\d){8,10}(?![-–.:,]?\d))/;

/** Steht davor „SMS an“, „SMS al“ oder „text“, schreibt man dorthin, statt anzurufen. */
const TEXT_TO = /\b(SMS\s\S+|text)\s$/i;

/** Zerlegt Text an seinen Telefonnummern, abwechselnd Text und Nummer; nur die Nummern haben eine Adresse. */
export function phoneParts(text: string): { text: string; href?: string }[] {
  return text.split(NUMBER).map((part, i, all) => {
    if (i % 2 === 0) return { text: part };
    const href = telHref(part);
    return { text: part, href: TEXT_TO.test(all[i - 1]!) ? href.replace('tel:', 'sms:') : href };
  });
}
