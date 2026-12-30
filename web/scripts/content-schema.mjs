/**
 * Schema der redaktionellen Inhalte (inhalte/*.yaml).
 *
 * Streng: unbekannte Felder sind ein Fehler, damit Tippfehler in den YAML-Dateien
 * auffallen, bevor sie als leere Stelle am Terminal erscheinen.
 */
import { z } from 'zod';

/** Text in den drei Gästesprachen. Deutsch, Italienisch und Englisch sind Pflicht. */
export const text = z.strictObject({
  de: z.string().trim().min(1),
  it: z.string().trim().min(1),
  en: z.string().trim().min(1),
});

/** Name oder Angabe, die überall gleich lautet („Stallwies“) oder je Sprache anders („Lyfialm“, „Malga Lyfi“) */
const wort = z.union([z.string().trim().min(1), text]);

/**
 * belegt = Aussage stammt aus einer verlässlichen Quelle.
 * offen  = das Hotel muss es noch bestätigen; im Demonstrator auf Wunsch sichtbar markiert.
 */
export const stand = z.enum(['belegt', 'offen']);

const id = z.string().regex(/^[a-z0-9]+(-[a-z0-9]+)*$/, 'nur Kleinbuchstaben, Ziffern und Bindestriche');
const url = z.url();
/** Webadresse, bei Bedarf je Sprache eine eigene */
const adresse = z.union([url, z.strictObject({ de: url, it: url, en: url })]);
const datum = z.string().regex(/^\d{4}-\d{2}-\d{2}$/, 'Datum als JJJJ-MM-TT');
const uhrzeit = z.string().regex(/^(\d|1\d|2[0-3]):[0-5]\d$/, 'Uhrzeit wie "7:00" oder "18:30", in Anführungszeichen');
const telefon = z.string().regex(/^\+?[0-9 ]{3,24}$/, 'nur Ziffern und Leerzeichen, international mit +');
const lat = z.number().min(46).max(47.2);
const lon = z.number().min(10).max(12.5);
const monat = z.number().int().min(1).max(12);
/** Tag im Jahr, MM-TT */
const tag = z.string().regex(/^(0[1-9]|1[0-2])-(0[1-9]|[12]\d|3[01])$/, 'Tag im Jahr als MM-TT');

export const quelle = z.strictObject({
  name: z.string().min(1),
  url: url.optional(),
  /** Tag des Abrufs, YYYY-MM-DD */
  abgerufen: datum.optional(),
  lizenz: z.string().optional(),
});

/** Gemeinsame Felder aller Einträge, die belegt oder offen sein können. */
const pflege = {
  stand,
  /** Nur für uns und das Hotel: was zu klären ist. Wird nie an Gäste ausgeliefert. */
  intern: z.string().optional(),
  quellen: z.array(quelle).optional(),
};

const kontakt = z.strictObject({
  name: wort.optional(),
  telefon: telefon.optional(),
  email: z.email().optional(),
  web: adresse.optional(),
  adresse: wort.optional(),
});

/** Außerhalb dieser Tage zeigen Terminal und Handy den Eintrag nicht. */
const gueltig = z.strictObject({ von: datum.optional(), bis: datum.optional() }).optional();

const verweis = z.strictObject({ titel: text, url: adresse, gueltig });

/** Ein Satz oder zwei; mit „gueltig“ verschwindet er am Stichtag von selbst. */
const hinweis = text.extend({ gueltig });

/** inhalte/bilder.yaml */
export const bilder = z.record(
  id,
  z.strictObject({
    datei: z.string().regex(/^[A-Za-z0-9._-]+\.(jpg|jpeg|png|webp)$/),
    alt: text,
    urheber: z.string().optional(),
    /** hotel = vom Hotel, Rechte vor öffentlichem Betrieb klären; frei = freie Lizenz */
    rechte: z.enum(['hotel', 'frei', 'offen']),
    lizenz: z.string().optional(),
    quelle: url.optional(),
    /** Bildmittelpunkt für Zuschnitte, z. B. "60% 40%" */
    fokus: z.string().regex(/^\d{1,3}% \d{1,3}%$/).default('50% 50%'),
    /** Eignet sich für den ruhigen Bildwechsel im Ruhezustand (quer, ohne Gäste, gute Qualität) */
    ruhezustand: z.boolean().default(false),
    /** Monate, in denen es im Ruhezustand läuft, z. B. Schnee von 12 bis 3; ohne Angabe immer */
    saison: z.strictObject({ von: monat, bis: monat }).optional(),
    intern: z.string().optional(),
  }),
);

/** inhalte/haus.yaml */
export const haus = z.strictObject({
  kontakt: z.strictObject({
    name: z.string(),
    strasse: wort,
    plz: z.string(),
    ort: wort,
    telefon,
    email: z.email(),
    web: adresse,
    cin: z.string(),
    lat,
    lon,
    hoehe: z.number(),
  }),
  einleitung: text,
  abschnitte: z.array(
    z.strictObject({
      id,
      symbol: id,
      titel: text,
      /** eine Zeile für Listen */
      kurz: text,
      /** Markdown: Absätze, Listen, **fett** */
      text,
      zeiten: z.array(z.strictObject({ was: text, wann: text })).optional(),
      kontakt: kontakt.optional(),
      bild: id.optional(),
      ...pflege,
    }),
  ).min(1),
});

/** inhalte/zimmer.yaml */
export const zimmer = z.strictObject({
  einleitung: text,
  /** Bilder der Übersicht */
  bilder: z.array(id).min(1),
  ausstattung: z.record(id, z.strictObject({ symbol: id, titel: text })),
  zimmer: z.array(
    z.strictObject({
      nummer: z.string().regex(/^[0-9a-z-]+$/),
      name: wort,
      art: z.enum(['zimmer', 'appartement', 'ferienhaus']),
      stock: z.number().int().optional(),
      personen: z.strictObject({ von: z.number().int(), bis: z.number().int() }).optional(),
      quadratmeter: z.number().optional(),
      kurz: text,
      text: text.optional(),
      ausstattung: z.array(id),
      bilder: z.array(id),
      web: adresse.optional(),
      cin: z.string().optional(),
      ...pflege,
    }),
  ).min(1),
});

const punkt = z.strictObject({ name: wort, lat, lon, hoehe: z.number().optional() });

/** inhalte/touren/<id>.yaml, dazu <id>.gpx mit Höhen */
export const tour = z.strictObject({
  id,
  art: z.enum(['wandern', 'rad']),
  /** Bei Wandern: spaziergang | wanderung | bergtour | winter. Bei Rad: genuss | rennrad | mtb */
  typ: z.enum(['spaziergang', 'wanderung', 'bergtour', 'winter', 'genuss', 'rennrad', 'mtb']),
  /** Reihenfolge in der Liste, kleine Zahl zuerst */
  reihe: z.number().int(),
  titel: text,
  kurz: text,
  text,
  /** Persönlicher Tipp des Hauses. Erst eintragen, wenn das Hotel ihn geliefert hat. */
  tipp: text.optional(),
  /** Sperre oder Umleitung, die man vor dem Losgehen kennen muss. Steht gleich unter dem Namen, also ein bis zwei kurze Sätze. */
  achtung: text.optional(),
  /** Die Tour quert steile Hänge oder führt darunter durch: Dann fällt sie schon aus, wenn irgendwo im Gebiet Lawinenstufe 3 gilt. */
  steileHaenge: z.boolean().optional(),
  schwierigkeit: z.enum(['leicht', 'mittel', 'schwer']),
  /** reine Geh- bzw. Fahrzeit für die ganze Strecke */
  dauerMinuten: z.number().int().positive(),
  laengeKm: z.number().positive(),
  aufstieg: z.number().int().nonnegative(),
  abstieg: z.number().int().nonnegative(),
  hoechsterPunkt: z.number().int(),
  tiefsterPunkt: z.number().int(),
  rundweg: z.boolean(),
  saison: z.strictObject({ von: monat, bis: monat, text }),
  start: z.strictObject({
    name: text,
    lat,
    lon,
    hoehe: z.number(),
    haltestelle: z.strictObject({
      name: wort,
      linien: z.array(z.string()),
      gehminuten: z.number().int().nonnegative(),
      /** Wann der Bus so weit fährt, falls nicht jeden Tag. Steht klein geschrieben hinter der Haltestelle. */
      nur: text.optional(),
      /** Kennung für die Abfahrten, falls die Haltestelle am Terminal geführt wird */
      halt: id.optional(),
    }).optional(),
    parkplatz: text.optional(),
    vomHotel: text.optional(),
  }),
  wegpunkte: z.array(punkt).default([]),
  /** Wegnummern bzw. Beschilderung, z. B. "150" */
  wegnummern: z.array(z.string()).default([]),
  einkehr: z.array(
    z.strictObject({
      name: wort,
      text: text.optional(),
      kontakt: kontakt.optional(),
      lat: lat.optional(),
      lon: lon.optional(),
    }),
  ).default([]),
  hinweise: z.array(hinweis).default([]),
  /** Tour auf Komoot, nur auf der Handy-Seite sichtbar */
  komoot: url.optional(),
  bild: id.optional(),
  ...pflege,
});

/** inhalte/sehenswertes.yaml */
export const sehenswertes = z.strictObject({
  orte: z.array(
    z.strictObject({
      id,
      art: z.enum(['natur', 'kirche', 'burg', 'museum', 'hof', 'sport', 'ort', 'aussicht']),
      reihe: z.number().int(),
      titel: text,
      kurz: text,
      text,
      ort: wort,
      lat,
      lon,
      hoehe: z.number().optional(),
      /** Straßenkilometer ab Hotel, für Karten und Listen */
      entfernungKm: z.number().positive().optional(),
      /** Wege ab Hotel in Worten */
      anreise: text.optional(),
      oeffnung: text.optional(),
      /** Zeiträume im Jahr, auch über Neujahr; ohne Angabe gilt der Ort als offen */
      offen: z.array(z.strictObject({ von: tag, bis: tag })).min(1).optional(),
      /** Kennung der Tour, auf der man den Ort erkundet. Passt sie nicht zur Jahreszeit, passt auch der Ort nicht. */
      tour: id.optional(),
      eintritt: text.optional(),
      hinweise: z.array(hinweis).default([]),
      kontakt: kontakt.optional(),
      bild: id.optional(),
      ...pflege,
    }),
  ).min(1),
});

/** inhalte/guestpass.yaml */
export const guestpass = z.strictObject({
  titel: text,
  /** die Leistung in einem Satz; steht groß voran */
  kurz: text,
  einleitung: text,
  gueltigkeit: z.array(
    z.strictObject({ symbol: id, titel: text, text, stand, intern: z.string().optional() }),
  ),
  /** Extras der laufenden Saison; ausserhalb der Daten werden sie nicht gezeigt. */
  saisonen: z.array(
    z.strictObject({
      titel: text,
      von: datum,
      bis: datum,
      extras: z.array(
        z.strictObject({ titel: text, text, wann: text.optional(), ort: wort.optional(), kontakt: kontakt.optional() }),
      ),
    }),
  ),
  fragen: z.array(z.strictObject({ frage: text, antwort: text })).default([]),
  links: z.array(verweis),
  bild: id.optional(),
  ...pflege,
});

/** inhalte/fahrplaene.yaml */
export const fahrplaene = z.strictObject({
  haltestellen: z.array(
    z.strictObject({
      id,
      name: z.string(),
      /** Kennung in der EFA-Auskunft der STA */
      efa: z.string(),
      art: z.enum(['bus', 'bahn']),
      titel: text,
      weg: text,
    }),
  ).min(1),
  /** Tafel „Letzter Bus zurück“; werktags = Montag bis Samstag, sonntags = auch an Feiertagen */
  letzteBusse: z.array(z.strictObject({ ort: wort, dazu: text.optional(), werktags: uhrzeit, sonntags: uhrzeit, gueltig })).default([]),
  hinweise: z.array(z.strictObject({ titel: text, text, gueltig })).default([]),
  bahnen: z.array(
    z.strictObject({
      id,
      /** Kennung im Open Data Hub für den Status offen/zu */
      odh: z.string().optional(),
      titel: text,
      text,
      saison: text,
      /** fenster: von der ersten bis zur letzten Fahrt, mit Pause zwei; eine leere Liste heißt geschlossen */
      zeiten: z.array(z.strictObject({ von: datum, bis: datum, fenster: z.array(z.strictObject({ von: uhrzeit, bis: uhrzeit })), text })).default([]),
      preise: z.array(z.strictObject({ was: text, preis: wort })).default([]),
      kontakt: kontakt.optional(),
      lat,
      lon,
      bild: id.optional(),
      ...pflege,
    }),
  ),
  links: z.array(verweis),
});

/** inhalte/verkehr.yaml */
export const verkehr = z.strictObject({
  nummern: z.array(
    z.strictObject({
      id,
      nummer: telefon,
      /** weitere Nummer, z. B. vom ausländischen Handy */
      zusatz: z.strictObject({ nummer: telefon, text }).optional(),
      titel: text,
      text,
      wichtig: z.boolean().default(false),
      ...pflege,
    }),
  ).min(1),
  panne: text,
  links: z.array(verweis),
});

const partnerEintrag = z.strictObject({
  titel: text,
  kurz: text,
  text,
  zeiten: z.array(z.strictObject({ was: text, wann: text })).default([]),
  /** Angebote bzw. Behandlungen, gruppiert */
  angebote: z.array(
    z.strictObject({
      titel: text,
      punkte: z.array(z.strictObject({ name: text, dauer: wort.optional(), preis: wort.optional() })),
    }),
  ).default([]),
  /** steht unter der Preisliste, z. B. „Preise vom Dezember 2026“ */
  preisstand: text.optional(),
  kontakt: kontakt.optional(),
  links: z.array(verweis).default([]),
  bilder: z.array(id).default([]),
  logo: id.optional(),
  ...pflege,
});

/** inhalte/partner.yaml */
export const partner = z.strictObject({ kosmetik: partnerEintrag, reiterhof: partnerEintrag });

/** inhalte/fernsehen.yaml */
export const fernsehen = z.strictObject({
  titel: text,
  kurz: text,
  text,
  links: z.array(verweis),
  ...pflege,
});

/** inhalte/wetter.yaml: feste Begleittexte zu Wetter, Lawinen und Webcam */
export const wetter = z.strictObject({
  webcam: z.strictObject({ titel: text, text, ...pflege }),
  /** Fremde Webcams von foto-webcam.eu; id ist der Name in der Adresse dort und bei uns */
  kameras: z.array(
    z.strictObject({
      id: z.string().regex(/^(?!webcam|hauskamera|berge|lawinen)[a-z0-9-]+$/),
      name: text,
      text,
      hoehe: z.number().int().positive(),
      blick: z.enum(['N', 'NO', 'O', 'SO', 'S', 'SW', 'W', 'NW']),
      lat: z.number().min(44).max(49),
      lon: z.number().min(8).max(15),
    }),
  ),
  lawinen: z.strictObject({ text, link: verweis }),
  links: z.array(verweis),
});

/** inhalte/recht.yaml */
export const recht = z.strictObject({
  impressum: z.strictObject({ titel: text, text, ...pflege }),
  datenschutz: z.strictObject({ titel: text, text, ...pflege }),
  quellen: z.array(
    z.strictObject({ name: wort, wofuer: text, lizenz: wort.optional(), url: adresse }),
  ),
});

/**
 * inhalte/nur-terminal.yaml
 * Diese Einträge landen NICHT in den öffentlichen Dateien. Der Server gibt sie nur
 * mit dem Geräteschlüssel heraus. Zum Eintrag „wlan“ setzt er Name und Passwort ein, die das
 * Personal unter /verwaltung/wlan pflegt; sie stehen nie in dieser Datei.
 */
export const nurTerminal = z.strictObject({
  eintraege: z.array(
    z.strictObject({
      id,
      symbol: id,
      titel: text,
      text,
      ...pflege,
    }),
  ),
});

/** Datei → Schema. Touren werden einzeln geprüft. */
export const dateien = {
  'bilder.yaml': bilder,
  'haus.yaml': haus,
  'zimmer.yaml': zimmer,
  'sehenswertes.yaml': sehenswertes,
  'guestpass.yaml': guestpass,
  'fahrplaene.yaml': fahrplaene,
  'verkehr.yaml': verkehr,
  'partner.yaml': partner,
  'fernsehen.yaml': fernsehen,
  'wetter.yaml': wetter,
  'recht.yaml': recht,
  'nur-terminal.yaml': nurTerminal,
};
