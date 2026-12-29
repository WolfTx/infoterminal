/** Texte, die am Terminal und auf dem Handy gleich lauten. In „angebote“ steht der Umbruch für eine zweizeilige Schaltfläche. */
export const WORDS = {
  de: { gilt: 'Was gilt', regeln: 'Leistungen und Regeln', extras: 'Extras', fragen: 'Fragen', antworten: (n: number) => (n === 1 ? '1 Antwort' : `${n} Antworten`), haeufig: 'Häufige Fragen', links: 'Mehr dazu', angebote: 'Angebote mit\nGuest\u00a0Pass' },
  it: { gilt: 'Cosa comprende', regeln: 'Servizi e regole', extras: 'Extra', fragen: 'Domande', antworten: (n: number) => (n === 1 ? '1 risposta' : `${n} risposte`), haeufig: 'Domande frequenti', links: 'Per saperne di più', angebote: 'Proposte con\nGuest\u00a0Pass' },
  en: { gilt: 'What it covers', regeln: 'Benefits and rules', extras: 'Extras', fragen: 'Questions', antworten: (n: number) => (n === 1 ? '1 answer' : `${n} answers`), haeufig: 'Common questions', links: 'Find out more', angebote: 'Guest\u00a0Pass\noffers' },
};
