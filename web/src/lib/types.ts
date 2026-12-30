/**
 * Vertrag zwischen Inhalten, Server und Oberfläche.
 *
 * Teil 1: gebaute Inhalte (/inhalte/<sprache>.json), erzeugt von scripts/build-content.mjs.
 * Teil 2: Antworten der Schnittstelle (/api/…), geliefert vom PHP-Server.
 *
 * Alle Texte liegen bereits in der angefragten Sprache vor. Felder mit der Endung
 * „Html“ sind beim Bau aus Markdown erzeugt und enthalten nur sichere Grundelemente.
 */

export type Lang = 'de' | 'it' | 'en';
export const LANGS: readonly Lang[] = ['de', 'it', 'en'];

export type Stand = 'belegt' | 'offen';

// ---------------------------------------------------------------------------
// Teil 1: Inhalte
// ---------------------------------------------------------------------------

export interface Bild {
  id: string;
  alt: string;
  urheber?: string;
  lizenz?: string;
  quelle?: string;
  breite: number;
  hoehe: number;
  /** Bildmittelpunkt für object-position, z. B. "60% 40%" */
  fokus: string;
  /** Anfang des Dateinamens samt Prüfsumme; Datei: <basis>-<breite>.webp */
  basis: string;
  /** vorhandene Breiten, aufsteigend */
  breiten: number[];
  /** sehr kleine Vorschau als data:-Adresse, bis das Bild geladen ist */
  vorschau: string;
  ruhezustand: boolean;
  /** Monate 1–12, in denen das Bild im Ruhezustand läuft; ohne Angabe immer */
  saison?: { von: number; bis: number };
}

export interface Kontakt {
  name?: string;
  telefon?: string;
  email?: string;
  web?: string;
  adresse?: string;
}

export interface Verweis {
  titel: string;
  url: string;
}

export interface Zeitangabe {
  was: string;
  wann: string;
}

export interface HausKontakt {
  name: string;
  strasse: string;
  plz: string;
  ort: string;
  telefon: string;
  email: string;
  web: string;
  cin: string;
  lat: number;
  lon: number;
  hoehe: number;
}

export interface HausAbschnitt {
  id: string;
  symbol: string;
  titel: string;
  kurz: string;
  textHtml: string;
  zeiten?: Zeitangabe[];
  kontakt?: Kontakt;
  bild?: string;
  stand: Stand;
}

export interface Ausstattung {
  id: string;
  symbol: string;
  titel: string;
}

export type ZimmerArt = 'zimmer' | 'appartement' | 'ferienhaus';

export interface Zimmer {
  nummer: string;
  name: string;
  art: ZimmerArt;
  stock?: number;
  personen?: { von: number; bis: number };
  quadratmeter?: number;
  kurz: string;
  textHtml?: string;
  ausstattung: string[];
  bilder: string[];
  web?: string;
  cin?: string;
  stand: Stand;
}

export interface Punkt {
  name: string;
  lat: number;
  lon: number;
  hoehe?: number;
}

export type TourArt = 'wandern' | 'rad';
export type TourTyp = 'spaziergang' | 'wanderung' | 'bergtour' | 'winter' | 'genuss' | 'rennrad' | 'mtb';
export type Schwierigkeit = 'leicht' | 'mittel' | 'schwer';

export interface Einkehr {
  name: string;
  text?: string;
  kontakt?: Kontakt;
  lat?: number;
  lon?: number;
}

export interface Tour {
  id: string;
  art: TourArt;
  typ: TourTyp;
  titel: string;
  kurz: string;
  textHtml: string;
  tipp?: string;
  /** Sperre oder Umleitung, die man vor dem Losgehen kennen muss; steht gleich unter dem Namen */
  achtung?: string;
  /** Quert steile Hänge oder führt darunter durch; zählt bei Wintertouren für die Lawinengefahr */
  steileHaenge?: boolean;
  schwierigkeit: Schwierigkeit;
  dauerMinuten: number;
  laengeKm: number;
  aufstieg: number;
  abstieg: number;
  hoechsterPunkt: number;
  tiefsterPunkt: number;
  rundweg: boolean;
  /** Monate 1–12; geht die Saison über den Jahreswechsel, ist von größer als bis */
  saison: { von: number; bis: number; text: string };
  start: {
    name: string;
    lat: number;
    lon: number;
    hoehe: number;
    /** nur: wann der Bus überhaupt so weit fährt, falls nicht jeden Tag */
    haltestelle?: { name: string; linien: string[]; gehminuten: number; nur?: string; halt?: string };
    parkplatz?: string;
    vomHotel?: string;
  };
  wegpunkte: Punkt[];
  wegnummern: string[];
  einkehr: Einkehr[];
  hinweise: string[];
  komoot?: string;
  bild?: string;
  stand: Stand;
  /** Rahmen der Strecke: [West, Süd, Ost, Nord] */
  rahmen: [number, number, number, number];
}

/** /touren/<id>.json, wird erst mit der Tourseite geladen */
export interface TourLinie {
  id: string;
  /** Punkte [lon, lat, Höhe in m, Strecke in m ab Start] */
  punkte: [number, number, number, number][];
}

export type OrtArt = 'natur' | 'kirche' | 'burg' | 'museum' | 'hof' | 'sport' | 'ort' | 'aussicht';

export interface Ort {
  id: string;
  art: OrtArt;
  titel: string;
  kurz: string;
  textHtml: string;
  ort: string;
  lat: number;
  lon: number;
  hoehe?: number;
  entfernungKm?: number;
  anreise?: string;
  oeffnung?: string;
  /** Zeiträume im Jahr als MM-TT, auch über Neujahr; ohne Angabe gilt der Ort als offen */
  offen?: { von: string; bis: string }[];
  /** Kennung der Tour, auf der man den Ort erkundet */
  tour?: string;
  eintritt?: string;
  hinweise: string[];
  kontakt?: Kontakt;
  bild?: string;
  stand: Stand;
}

export interface GuestPass {
  titel: string;
  /** die Leistung in einem Satz */
  kurz: string;
  einleitungHtml: string;
  gueltigkeit: { symbol: string; titel: string; text: string; stand: Stand }[];
  saisonen: {
    titel: string;
    von: string;
    bis: string;
    extras: { titel: string; text: string; wann?: string; ort?: string; kontakt?: Kontakt }[];
  }[];
  fragen: { frage: string; antwort: string }[];
  links: Verweis[];
  bild?: string;
  stand: Stand;
}

export interface Haltestelle {
  id: string;
  name: string;
  art: 'bus' | 'bahn';
  titel: string;
  weg: string;
}

export interface Bahn {
  id: string;
  titel: string;
  textHtml: string;
  saison: string;
  /** von und bis sind Tage, in fenster Uhrzeiten wie „7:00“; ohne Fenster ist die Bahn geschlossen */
  zeiten: { von: string; bis: string; fenster: { von: string; bis: string }[]; text: string }[];
  preise: { was: string; preis: string }[];
  kontakt?: Kontakt;
  lat: number;
  lon: number;
  bild?: string;
  stand: Stand;
}

/** Abfahrt der letzten Verbindung nach Gand, Uhrzeiten wie „20:08“ */
export interface LetzterBus {
  ort: string;
  dazu?: string;
  /** Montag bis Samstag */
  werktags: string;
  /** auch an Feiertagen */
  sonntags: string;
}

export interface Fahrplaene {
  haltestellen: Haltestelle[];
  letzteBusse: LetzterBus[];
  hinweise: { titel: string; text: string }[];
  bahnen: Bahn[];
  links: Verweis[];
}

export interface Notrufnummer {
  id: string;
  nummer: string;
  zusatz?: { nummer: string; text: string };
  titel: string;
  text: string;
  wichtig: boolean;
  stand: Stand;
}

export interface Partner {
  titel: string;
  kurz: string;
  textHtml: string;
  zeiten: Zeitangabe[];
  angebote: { titel: string; punkte: { name: string; dauer?: string; preis?: string }[] }[];
  preisstand?: string;
  kontakt?: Kontakt;
  links: Verweis[];
  bilder: string[];
  logo?: string;
  stand: Stand;
}

export interface Quellenangabe {
  name: string;
  wofuer: string;
  /** fehlt, wo keine belegt ist */
  lizenz?: string;
  url: string;
}

/** /inhalte/<sprache>.json */
export interface Inhalte {
  sprache: Lang;
  haus: { kontakt: HausKontakt; einleitungHtml: string; abschnitte: HausAbschnitt[] };
  zimmer: { einleitungHtml: string; bilder: string[]; ausstattung: Ausstattung[]; zimmer: Zimmer[] };
  touren: Tour[];
  sehenswertes: Ort[];
  guestpass: GuestPass;
  fahrplaene: Fahrplaene;
  verkehr: { nummern: Notrufnummer[]; panneHtml: string; links: Verweis[] };
  partner: { kosmetik: Partner; reiterhof: Partner };
  fernsehen: { titel: string; kurz: string; textHtml: string; links: Verweis[]; stand: Stand };
  wetter: {
    webcam: { titel: string; text: string; stand: Stand };
    kameras: Kamera[];
    lawinen: { text: string; link: Verweis };
    links: Verweis[];
  };
  recht: {
    impressum: { titel: string; textHtml: string; stand: Stand };
    datenschutz: { titel: string; textHtml: string; stand: Stand };
    quellen: Quellenangabe[];
  };
  bilder: Record<string, Bild>;
}

/** Fremde Webcam aus inhalte/wetter.yaml */
export interface Kamera {
  /** Name der Kamera bei foto-webcam.eu, zugleich das Ende unserer Adresse */
  id: string;
  name: string;
  text: string;
  /** Meter über dem Meer */
  hoehe: number;
  blick: 'N' | 'NO' | 'O' | 'SO' | 'S' | 'SW' | 'W' | 'NW';
  /** ganze Kilometer Luftlinie vom Haus, aus lat und lon gerechnet */
  entfernung: number;
}

// ---------------------------------------------------------------------------
// Teil 2: Schnittstelle
// ---------------------------------------------------------------------------

/** Umschlag jeder Live-Antwort */
export interface Live<T> {
  /** wann die Daten zuletzt erfolgreich geholt wurden; null, wenn noch nie */
  stand: string | null;
  /** true, wenn der letzte Abruf scheiterte oder die Daten älter sind als vorgesehen */
  veraltet: boolean;
  quellen: { name: string; url: string; lizenz?: string }[];
  daten: T | null;
}

/**
 * Wettercode des Landeswetterdienstes (Buchstabe):
 * a wolkenlos, b heiter, c wolkig, d stark bewölkt, e bedeckt, f wolkig/mäßiger Regen,
 * g wolkig/starker Regen, h bedeckt/mäßiger Regen, i bedeckt/starker Regen,
 * j bedeckt/leichter Regen, k durchscheinende Bewölkung, l wolkig/leichter Schneefall,
 * m wolkig/starker Schneefall, n bedeckt/leichter Schneefall, o bedeckt/mäßiger Schneefall,
 * p bedeckt/starker Schneefall, q wolkig/Schneeregen, r bedeckt/Schneeregen, s Hochnebel,
 * t Nebel, u wolkig/Gewitter mit mäßigen Schauern, v bedeckt/Gewitter mit starken Schauern,
 * w wolkig/Gewitter mit Schneeregen, x bedeckt/Gewitter mit Schneeregen,
 * y wolkig/Gewitter mit Schneefall, z bedeckt/Gewitter mit Schneefall
 */
export type WetterCode = string;

export interface WetterJetzt {
  station: string;
  hoehe: number;
  gemessen: string;
  temperatur: number | null;
  feuchte: number | null;
  windKmh: number | null;
  boeenKmh: number | null;
  windRichtung: string | null;
  niederschlagMm: number | null;
  schneehoeheCm: number | null;
}

export interface WetterTag {
  /** YYYY-MM-DD */
  datum: string;
  min: number;
  max: number;
  code: WetterCode;
  beschreibung: string;
  regenProzent: number | null;
  niederschlagMm: number | null;
  sonnenstunden: number | null;
}

export interface WetterStunde {
  zeit: string;
  temperatur: number;
  code: WetterCode;
  beschreibung: string;
  regenProzent: number | null;
  niederschlagMm: number | null;
}

export interface Bergwetter {
  /** YYYY-MM-DD */
  datum: string;
  titel: string;
  text: string;
  temp1000: number | null;
  temp2000: number | null;
  temp3000: number | null;
  temp4000: number | null;
  /** Nullgradgrenze in m */
  nullgrad: number | null;
  schneefallgrenze: { von: number; bis: number } | null;
  wind: string | null;
  /** HH:MM */
  sonnenaufgang: string | null;
  sonnenuntergang: string | null;
}

export interface LawinenStufe {
  stufe: 1 | 2 | 3 | 4 | 5;
  /** Höhe in m, "waldgrenze" oder null (keine Grenze) */
  von: number | 'waldgrenze' | null;
  bis: number | 'waldgrenze' | null;
}

export interface Lawinen {
  /** höchste Stufe im Gebiet */
  hoechste: 1 | 2 | 3 | 4 | 5;
  stufen: LawinenStufe[];
  gebiet: string;
  ueberschrift: string | null;
  text: string | null;
  /** z. B. "Triebschnee", schon übersetzt */
  probleme: string[];
  gueltigVon: string;
  gueltigBis: string;
}

export interface Wetter {
  jetzt: WetterJetzt | null;
  /** fünf Tage ab heute */
  tage: WetterTag[];
  /** Drei-Stunden-Werte ab jetzt */
  stunden: WetterStunde[];
  land: {
    ausgegeben: string;
    titel: string;
    text: string;
    lage: string | null;
    temperaturen: string | null;
    tendenzTitel: string | null;
    tendenz: string | null;
  } | null;
  /** heute und morgen */
  berge: Bergwetter[];
  /** null: kein gültiger Bericht, im Sommer oder weil der Dienst keinen liefert */
  lawinen: Lawinen | null;
}

export interface Termin {
  /** YYYY-MM-DD */
  datum: string;
  /** HH:MM */
  von: string | null;
  bis: string | null;
  /** letzter Tag bei mehrtägigen Terminen, YYYY-MM-DD */
  bisDatum: string | null;
}

export interface Veranstaltung {
  /** kurz und stabil, steht in der Adresse */
  id: string;
  herkunft: 'region' | 'haus';
  titel: string;
  kurz: string | null;
  absaetze: string[];
  /** künftige Termine, aufsteigend, höchstens 12 */
  termine: Termin[];
  /** letzter Tag (YYYY-MM-DD), wenn es mehr Termine gibt, als in termine stehen; „offen“ bei einer Reihe ohne Ende */
  termineBis: string | null;
  /**
   * Läuft sie jeden Tag am Stück: erster und letzter Tag (YYYY-MM-DD) dieser Strecke. Anders als in
   * termine zählen vergangene Tage mit, und sie endet nicht an der Höchstzahl. Sonst null.
   */
  reihe: { von: string; bis: string } | null;
  /** Nennt die Quelle nur den Ortsteil: der bekannte Ort, an dem die Koordinaten liegen, sonst der Ortsteil */
  ort: string | null;
  /** null auch, wenn `ort` sie schon nennt */
  gemeinde: string | null;
  treffpunkt: string | null;
  lat: number | null;
  lon: number | null;
  /** Luftlinie vom Haus in ganzen Kilometern; null bei eigenen Terminen und wo die Quelle keinen Ort kennt */
  entfernung: number | null;
  anmeldung: string | null;
  preis: string | null;
  /** Seite zu genau diesem Termin; die allgemeine Adresse des Veranstalters steht in dessen Kontakt */
  web: string | null;
  veranstalter: Kontakt | null;
  /** tatsächliche Sprache des Textes (Rückfall auf Deutsch) */
  textSprache: Lang;
}

export interface Abfahrt {
  linie: string;
  art: 'bus' | 'bahn' | 'seilbahn';
  ziel: string;
  geplant: string;
  erwartet: string;
  /** Minuten, 0 = pünktlich */
  verspaetung: number;
  /** false = nur Fahrplan, keine Echtzeit */
  echtzeit: boolean;
  faelltAus: boolean;
  steig: string | null;
}

export interface Abfahrten {
  halt: string;
  name: string;
  abfahrten: Abfahrt[];
  meldungen: string[];
}

export interface BahnStatus {
  /** passt zu Fahrplaene.bahnen[].id */
  id: string;
  /** ob Saison ist, nicht ob die Bahn gerade fährt; null = unbekannt */
  offen: boolean | null;
}

export interface Verkehrsmeldung {
  id: string;
  gebiet: 'martell' | 'vinschgau' | 'paesse' | 'weitere';
  /** radweg: betrifft nur Radwege, auch wenn „gesperrt“ dasteht */
  art: 'sperre' | 'baustelle' | 'behinderung' | 'pass' | 'wetter' | 'veranstaltung' | 'radweg' | 'info';
  /** 3 = gesperrt, 2 = Behinderung, 1 = Hinweis */
  schwere: 1 | 2 | 3;
  strasse: string;
  text: string;
  /** YYYY-MM-DD oder null */
  von: string | null;
  bis: string | null;
  gemeldet: string | null;
  lat: number | null;
  lon: number | null;
}

export interface WebcamBild {
  url: string;
  breite: number;
  hoehe: number;
}

export interface Webcam {
  titel: string;
  /** null = Kamera des Hauses; sonst Name der fremden Kamera, die in der Vorführung einspringt */
  fremdeQuelle: string | null;
  /** true = Foto aus dem Bestand, das in der Vorführung den Platz der Kamera hält; steht am Bild dabei */
  beispiel: boolean;
  aufgenommen: string;
  gross: WebcamBild;
  klein: WebcamBild;
  /** Tagesverlauf, älteste zuerst; von den Beispielbildern jedes einmal. Leer, wenn abgeschaltet */
  verlauf: { zeit: string; url: string }[];
}

/** Fremde Webcam, die gerade ein Bild liefert; Name und Text stehen unter Kamera. */
export interface OffeneWebcam {
  id: string;
  aufgenommen: string;
  /** alle drei zeigen dasselbe ganze Bild in 16:9 */
  klein: WebcamBild;
  mittel: WebcamBild;
  gross: WebcamBild;
}

export interface Hinweis {
  text: string;
  textSprache: Lang;
  /** Ablauf; danach liefert der Server null */
  bis: string | null;
}

/** /api/terminal-inhalte, nur mit Geräteschlüssel */
export interface TerminalInhalt {
  id: string;
  symbol: string;
  titel: string;
  textHtml: string;
  /** nur beim Eintrag „wlan“, vom Server eingesetzt; daraus entsteht der QR-Code, der das Handy verbindet */
  wlan?: { name: string; passwort: string; art: 'WPA' | 'offen' };
  stand: Stand;
}

export type RuhezustandArt = 'fernsehen' | 'bilder' | 'wechsel';

/** /api/konfiguration */
export interface TerminalConfig {
  version: string;
  /** z. B. https://berghotel-muster.example oder http://192.168.1.20:8085, ohne Schrägstrich am Ende; leer, solange das Gerät in keinem Netz ist */
  basisAdresse: string;
  /** Vorführung: Rückfallwege und Markierungen sind erlaubt */
  demo: boolean;
  /** „vom Hotel zu bestätigen“ an offenen Inhalten zeigen */
  markierungen: boolean;
  zeitlimitSekunden: number;
  ruhezustandMinuten: number;
  ruhezustand: RuhezustandArt;
  startbild: 'fernsehen' | 'webcam';
  /** null = immer an */
  betriebszeiten: { von: string; bis: string } | null;
  /** 'auto' oder Faktor, z. B. 1.25 */
  groesse: 'auto' | number;
  fernsehen: {
    aktiv: boolean;
    streams: Record<Lang, string>;
    /** Rückfallweg über den eigenen Server, falls der direkte Weg scheitert */
    relais: Record<Lang, string>;
    /** 0–1 */
    lautstaerkeStart: number;
    lautstaerkeHoechstens: number;
    zeitlimitMinuten: number;
    /** So lange nach der letzten Berührung bleibt der Ton an; 0 = solange die Seite offen ist */
    tonSekunden: number;
  };
}
