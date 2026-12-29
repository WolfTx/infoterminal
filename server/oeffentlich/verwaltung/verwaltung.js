/*
 * Macht die Formulare bequemer: Zeichen zählen, Vorschau beim Tippen, Kennwort anzeigen.
 * Ohne dieses Skript funktioniert alles genauso, geprüft wird auf dem Server.
 */
'use strict';

/** Zählt wie der Server: Leerraum am Rand und doppelte Leerzeichen gelten nicht. */
function lengthOf(field) {
  const lines = field.value.split(/\r?\n/).map((line) => line.replace(/\s+/g, ' ').trim());
  return [...lines.filter(Boolean).join('\n')].length;
}

function countCharacters(field) {
  const max = Number(field.dataset.hoechstens);
  const counter = document.createElement('p');
  counter.className = 'zaehler';
  const update = () => {
    const left = max - lengthOf(field);
    counter.textContent = left < 0 ? `${-left} Zeichen zu viel` : `noch ${left} Zeichen`;
    counter.classList.toggle('zu-viel', left < 0);
    // Bei kurzen Feldern stört die Zahl, solange sie nicht knapp wird.
    counter.hidden = !field.rows && left > 20;
  };
  field.after(counter);
  field.addEventListener('input', update);
  update();
}

/** Passt der Text nicht in den Zettel, steht er kleiner da, wie am Terminal. Passt er auch dann nicht: false */
function fit(note) {
  const text = note.querySelector('p');
  // Ein paar Pixel Unterschied kommen vom Runden, erst eine ganze Zeile fehlt wirklich.
  const isCut = () => text.scrollHeight >= text.clientHeight + 5;
  note.classList.remove('klein');
  note.classList.toggle('klein', isCut());
  return !isCut();
}

function keepUpToDate(update) {
  addEventListener('resize', update);
  // Erst mit der richtigen Schrift steht fest, wie der Text umbricht.
  document.fonts.ready.then(update);
}

function showPreview(note) {
  const field = document.getElementById(note.dataset.vorschau);
  const text = note.querySelector('p');
  const warning = document.createElement('p');
  warning.className = 'zu-lang';
  warning.hidden = true;
  warning.textContent = 'Am Terminal ist für den Text zu wenig Platz: Die Gäste sehen nur so viel wie hier. Bitte kürzen Sie ihn.';
  note.closest('.vorschau').append(warning);
  const update = () => {
    const value = field.value.replace(/\s+/g, ' ').trim();
    text.textContent = value || 'Hier erscheint Ihr Text.';
    note.hidden = value === '' && field.lang !== 'de';
    warning.hidden = fit(note);
  };
  field.addEventListener('input', update);
  keepUpToDate(update);
}

function offerToReveal(field) {
  const button = document.createElement('button');
  button.type = 'button';
  // Das Feld bleibt, wo es ist: Aus der Seite genommen, verlöre es den Cursor, und womöglich tippt schon jemand.
  field.after(button);
  const update = (isVisible) => {
    field.type = isVisible ? 'text' : 'password';
    button.textContent = isVisible ? 'Verbergen' : 'Anzeigen';
    button.setAttribute('aria-label', isVisible ? 'Kennwort verbergen' : 'Kennwort anzeigen');
  };
  button.addEventListener('click', () => update(field.type === 'password'));
  // Der Browser soll sich das Kennwort merken können und es nicht als Text in der Liste früherer Eingaben ablegen.
  field.form.addEventListener('submit', () => update(false));
  update(false);
}

document.querySelectorAll('[data-hoechstens]').forEach(countCharacters);
document.querySelectorAll('[data-vorschau]').forEach(showPreview);
document.querySelectorAll('.zettel:not([data-vorschau])').forEach((note) => keepUpToDate(() => fit(note)));
document.querySelectorAll('input[type=password]').forEach(offerToReveal);
document.querySelectorAll('[data-ohne-skript]').forEach((element) => element.remove());

// Wer einen Tag auswählt, meint auch „bis zu einem bestimmten Tag“. Nötig für Browser, die das
// Feld immer zeigen, weil sie :has() nicht kennen.
document.querySelector('[name=dauer][value=datum]')?.form.elements.datum.addEventListener('input', (event) => {
  event.target.form.elements.dauer.value = 'datum';
});

// „Zurück“ holt eine Seite oft so aus dem Speicher des Browsers, wie man sie verlassen hat: nach dem Speichern mit
// dem alten Stand, nach dem Abmelden mit allem, was darauf stand. Dann kommt sie neu vom Server. Eingaben, die er
// nicht angenommen hat, bleiben stehen, damit niemand etwas zweimal tippen muss.
const opened = Date.now();
// Ein Formular ist überholt, wenn der Server es angenommen hat, jede andere Seite, sobald er irgendetwas angenommen hat.
let sent = document.querySelector('.schreiben') ? Infinity : opened;
addEventListener('submit', () => (sent = Date.now()));
const isLogin = document.getElementById('kennwort') !== null;
// Abgemeldet hat man sich vielleicht in einem anderen Tab. Eine Warnung steht über der Anmeldung nur, wenn sie abgelaufen
// ist oder nicht genügt: Dann führt „Zurück“ noch zu dem, was jemand gerade getippt hat.
if (isLogin && !document.querySelector('main > [role=alert]')) sessionStorage.setItem('abgemeldet', opened);
// Steht über dem Inhalt eine Meldung, hat der Server fast immer etwas angenommen. Wenn nicht, kommt eine Seite nur
// einmal zu oft neu.
if (document.querySelector('main > [role]')) sessionStorage.setItem('angenommen', opened);
// „Zurück“ von „Ihre Eingaben sind noch da“ holt eine Anmeldung ohne sie. Bis zur nächsten Seite merkt sie sich deshalb der Tab.
const draft = isLogin && !location.search.includes('abgemeldet') ? document.querySelector('[name=entwurf]') : null;
if (draft) {
  const page = draft.form.elements.weiter.value;
  if (draft.value) sessionStorage.setItem('entwurf', JSON.stringify([page, draft.value]));
  const [path, text] = JSON.parse(sessionStorage.getItem('entwurf') ?? '[]');
  if (path === page) draft.value = text;
} else sessionStorage.removeItem('entwurf');
addEventListener('pageshow', ({ persisted }) => {
  const last = (name) => Number(sessionStorage.getItem(name));
  if (persisted && (isLogin || last('angenommen') > sent || last('abgemeldet') > opened)) location.replace(location.pathname);
  // Das Formular bleibt stehen, am Terminal steht aber vielleicht schon etwas anderes.
  else if (persisted && last('angenommen') > opened) document.getElementById('jetzt')?.replaceChildren('Das stand am Terminal, als Sie diese Seite geöffnet haben');
});

// Alle Quellen zu holen dauert ein paar Sekunden; ohne Zeichen tippt man noch einmal.
document.querySelectorAll('[data-warten]').forEach((button) => {
  button.form.addEventListener('submit', () => {
    button.textContent = button.dataset.warten;
    // Erst danach sperren: Ein gesperrter Knopf wird nicht mitgeschickt.
    setTimeout(() => (button.disabled = true));
  });
});
