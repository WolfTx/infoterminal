#!/usr/bin/env node
/**
 * Zustände des Terminals im Zeitraffer: Hinweis vor dem Rücksprung, Ruhezustand und Wecken,
 * Nacht, Fernsehen im ganzen Bildschirm und mit Ton, neues WLAN, unbrauchbare Antworten, verlorene Dateien.
 * Dazu alles, was ein Gast mit den Fingern anstellt, die Stelle im Text und die neue Fassung, und was die
 * Verwaltung im Browser tut.
 *
 *   node tests/browser/zustaende.mjs                         am fertigen Bau (werkzeuge/bauen.sh)
 *   INFOTERMINAL_PORT=8130 node tests/browser/zustaende.mjs  am laufenden Entwicklungsserver
 *   node tests/browser/zustaende.mjs Nacht Wechsel           nur Fälle, deren Name eines der Wörter enthält
 */
import assert from 'node:assert/strict';
import { readFileSync, rmSync } from 'node:fs';
import { join } from 'node:path';
import { fingers, inspect, launch, open, readCodes } from './harness.mjs';
import { DEVICE_KEY, RECORDED_TIME, startServer, testFolder } from './server.mjs';

const settings = JSON.parse(readFileSync(new URL('../muster/konfiguration.json', import.meta.url), 'utf8'));
const open24 = { ...settings, betriebszeiten: null };
const openDaytime = { ...settings, betriebszeiten: { von: '06:30', bis: '22:30' } };
const withSound = (tonSekunden) => ({ ...open24, fernsehen: { ...settings.fernsehen, tonSekunden } });
const weather = JSON.parse(readFileSync(new URL('../muster/wetter.de.json', import.meta.url), 'utf8'));
const events = JSON.parse(readFileSync(new URL('../muster/veranstaltungen.de.json', import.meta.url), 'utf8'));

const tests = {
  'Hinweis vor dem Rücksprung: eine Berührung verlängert, sonst geht es zum deutschen Start': async (start) => {
    const page = await start('/it/haus');
    const notice = page.getByText('Questa pagina si chiude');
    await pass(page, 60);
    assert.equal(await notice.count(), 0, 'Hinweis zu früh');
    await pass(page, 12);
    assert.ok(await notice.isVisible(), 'Hinweis fehlt');
    await page.touchscreen.tap(960, 400);
    await notice.waitFor({ state: 'detached' });
    assert.equal(await address(page), '#/it/haus');
    await pass(page, 95);
    assert.equal(await address(page), '#/de');
    assert.equal(await page.evaluate(() => document.documentElement.lang), 'de');
  },

  'Ruhezustand: die erste Berührung weckt nur, die zweite öffnet die Kachel darunter': async (start) => {
    const page = await start('/en/haus');
    await pass(page, 185);
    assert.ok(await page.locator('.ruhe').isVisible(), 'kein Ruhezustand');
    await page.waitForTimeout(400);
    const tile = await page.locator('.kachel', { hasText: 'Unser Haus' }).boundingBox();
    const [x, y] = [tile.x + tile.width / 2, tile.y + tile.height / 2];
    await page.touchscreen.tap(x, y);
    await page.locator('.ruhe').waitFor({ state: 'detached' });
    assert.equal(await address(page), '#/de', 'Die weckende Berührung hat etwas ausgelöst');
    await settled(page);
    await page.touchscreen.tap(x, y);
    await page.waitForTimeout(200);
    assert.equal(await address(page), '#/de/haus');
  },

  'Ruhezustand im Wechsel: Fernsehen, nach fünf Minuten Bilder, dann wieder Fernsehen': async (start) => {
    const page = await start('/de', { overrides: { '/api/konfiguration': { ...open24, ruhezustand: 'wechsel' } } });
    await pass(page, 185);
    const shows = () => page.locator('.ruhe').evaluate((element) => (element.classList.contains('mitfernsehen') ? 'Fernsehen' : 'Bilder'));
    assert.equal(await shows(), 'Fernsehen');
    const texts = new Set();
    for (let i = 0; i < 6; i += 1) {
      await pass(page, 14);
      texts.add(await page.locator('.spalte .termin').last().innerText());
    }
    assert.ok(texts.size > 1, 'Die Termine des Tages wechseln nicht');
    await pass(page, 220);
    assert.equal(await shows(), 'Bilder');
    assert.ok(await page.locator('.ruhe').getByAltText('Berghotel Muster').isVisible(), 'Über den Bildern fehlt das Logo');
    await pass(page, 300);
    assert.equal(await shows(), 'Fernsehen');
  },

  'Ruhezustand: Der längste Hinweis steht in jeder Größe ganz da, und der Boden springt nicht, wenn danach ein Termin kommt': async (start) => {
    const { text } = LONGEST_NOTE.daten;
    assert.equal(text.length, 220); // Mehr nimmt die Verwaltung nicht an.
    for (const ruhezustand of ['fernsehen', 'bilder']) {
      for (const size of ['tv', 'zoll15', 'tablet', 'hoch']) {
        const page = await start('/de', { size, overrides: { '/api/konfiguration': { ...open24, ruhezustand }, '/api/hinweis': LONGEST_NOTE } });
        await pass(page, 185);
        const ground = () => page.locator('.ruhe .boden').boundingBox();
        const note = page.locator('.ruhe').getByText(text).filter({ visible: true });
        assert.equal(await note.count(), 1, `${ruhezustand}, ${size}: kein Hinweis`);
        assert.deepEqual(await inspect(page, false), [], `${ruhezustand}, ${size}`);
        const { y } = await ground();
        const box = await note.boundingBox();
        if (ruhezustand === 'fernsehen') assert.ok(box.y + box.height <= y, `${size}: Der Hinweis reicht in den Boden`);
        await pass(page, 14);
        assert.ok(ruhezustand === 'fernsehen' || (await note.count()) === 0, 'Nach dem Hinweis kommt kein Termin');
        assert.deepEqual(await inspect(page, false), [], `${ruhezustand}, ${size}, nächster Termin`);
        assert.equal((await ground()).y, y, `${ruhezustand}, ${size}: Der Boden springt`);
      }
    }
    // Ein eingefügter Link hat keine Stelle zum Umbrechen. Hochkant schöbe er Uhr und Wetter aus dem Bild.
    const page = await start('/de', { size: 'hoch', overrides: { '/api/hinweis': note('x'.repeat(220)) } });
    await pass(page, 185);
    assert.equal(await page.locator('.ruhe.mitfernsehen').getByText('xxx').filter({ visible: true }).count(), 1);
    assert.deepEqual(await inspect(page, false), [], 'Text ohne Leerstelle');
  },

  'Temperatur: Dabei steht, wo und wann sie gemessen ist, im Ruhezustand die Uhrzeit erst nach einer Stunde. Eine Vorhersage hat keinen Ort': async (start) => {
    const measuredAt = (gemessen) => (page) => alter(page, '/api/wetter', ({ daten }) => { daten.jetzt = gemessen && { ...daten.jetzt, gemessen }; });
    const text = async (page, where) => (await page.locator(where).innerText()).replace(/\s+/g, ' ');
    for (const [size, where] of [['tv', '.himmel .wetter'], ['handy', '.heute']]) {
      assert.match(await text(await start('/de', { size }), where), /Hintermartell, 1\.720 m, 11:40/, size);
      const forecast = await text(await start('/de', { size, before: measuredAt(null) }), where);
      assert.match(forecast, /0°/, size);
      assert.doesNotMatch(forecast, /Hintermartell/, size);
    }
    for (const [ruhezustand, size, gemessen, shown] of [
      ['fernsehen', 'tv', '2026-12-23T11:40:00+01:00', '−1° Hintermartell, 1.720 m'],
      ['fernsehen', 'tablet', '2026-12-23T10:40:00+01:00', '−1° Hintermartell, 1.720 m, 10:40'],
      ['bilder', 'tv', '2026-12-23T10:40:00+01:00', '−1° Hintermartell, 1.720 m, 10:40'],
      ['bilder', 'hoch', '2026-12-23T11:40:00+01:00', '−1° Hintermartell, 1.720 m'],
      ['bilder', 'tablet', '2026-12-23T11:40:00+01:00', '−1°'],
      ['bilder', 'tv', null, '0°'],
    ]) {
      const page = await start('/de', { size, overrides: { '/api/konfiguration': { ...open24, ruhezustand } }, before: measuredAt(gemessen) });
      await pass(page, 185);
      assert.equal(await text(page, '.ruhe .wetter'), shown, `${ruhezustand}, ${size}`);
    }
  },

  'Nacht: schwarz und ohne Fernsehen, auf Berührung trotzdem da, morgens von selbst an': async (start) => {
    const page = await start('/de', { time: '2026-12-23T22:24:00+01:00', overrides: { '/api/konfiguration': openDaytime } });
    await pass(page, 185);
    assert.ok(await page.locator('.ruhe').isVisible(), 'vor 22:30 schon dunkel');
    await pass(page, 300);
    assert.ok(await page.locator('.nacht').isVisible(), 'nach 22:30 nicht dunkel');
    assert.equal(await page.locator('video').count(), 0, 'Das Fernsehbild läuft nachts weiter');
    await page.touchscreen.tap(960, 700);
    await page.locator('.nacht').waitFor({ state: 'detached' });
    assert.equal(await address(page), '#/de');
    await pass(page, 185);
    assert.ok(await page.locator('.nacht').isVisible(), 'wird nach dem Wecken nicht wieder dunkel');
    await page.clock.fastForward('08:00:00');
    await pass(page, 3);
    assert.ok(await page.locator('.ruhe').isVisible(), 'morgens nicht wieder an');
  },

  'Fernsehen: Ton nur auf der Seite, im ganzen Bildschirm liegt der Hinweis obenauf': async (start) => {
    const page = await start('/de/fernsehen', { overrides: { '/api/konfiguration': withSound(0) } });
    const video = () => page.evaluate(() => { const v = document.querySelector('video'); return v && { ton: !v.muted, volume: v.volume, breite: v.getBoundingClientRect().width }; });
    const before = await video();
    assert.ok(before.ton && before.volume <= settings.fernsehen.lautstaerkeHoechstens, `Ton: ${JSON.stringify(before)}`);
    await page.getByRole('button', { name: 'Ganzer Bildschirm' }).last().tap();
    await page.waitForTimeout(200);
    assert.equal((await video()).breite, 1920);
    await pass(page, 585);
    assert.ok((await video()).ton, 'Mit ton_sekunden = 0 soll der Ton anbleiben');
    const covered = await page.getByText('Diese Seite schließt').evaluate((element) => {
      element.style.pointerEvents = 'auto';
      const box = element.getBoundingClientRect();
      const top = document.elementFromPoint(box.x + box.width / 2, box.y + box.height / 2);
      element.style.pointerEvents = '';
      return top !== element;
    });
    assert.ok(!covered, 'Der Hinweis liegt hinter dem Fernsehbild');
    await page.touchscreen.tap(960, 540);
    await page.waitForTimeout(200);
    assert.equal(await page.getByText('Diese Seite schließt').count(), 0);
    assert.equal((await video()).breite, 1920, 'Die Antwort auf den Hinweis hat das Bild verkleinert');
    await page.waitForTimeout(1100);
    await page.touchscreen.tap(960, 540);
    await page.waitForTimeout(200);
    assert.ok((await video()).breite < 1920, 'Antippen verkleinert nicht');
    await settled(page);
    await page.getByRole('button', { name: 'Start', exact: true }).tap();
    await page.waitForTimeout(500);
    const after = await video();
    assert.ok(after && !after.ton, 'Auf der Startseite ist der Ton noch an');
  },

  'Fernsehen: Nach 90 Sekunden ohne Berührung geht nur der Ton aus, und im Bild holt ihn eine Schaltfläche zurück': async (start) => {
    const page = await start('/de/fernsehen');
    const again = page.getByRole('button', { name: 'Ton wieder an' });
    const width = () => page.evaluate(() => document.querySelector('.schirm video').getBoundingClientRect().width);
    const tap = async (button) => {
      await button.tap();
      await settled(page);
    };
    await pass(page, 80);
    await page.touchscreen.tap(960, 60);
    await pass(page, 80);
    assert.deepEqual([await sound(page), await again.count()], [{ ton: true, knopf: 'Ton aus' }, 0], 'Eine Berührung zählt nicht neu');
    await pass(page, 12);
    assert.deepEqual(await sound(page), { ton: false, knopf: 'Ton an' });
    assert.equal(await page.evaluate(() => document.querySelector('.schirm video').paused), false, 'Das Bild steht');

    await tap(page.getByRole('button', { name: 'Ganzer Bildschirm' }).last());
    await tap(again);
    assert.deepEqual([await sound(page), await width(), await again.count()], [{ ton: true, knopf: 'Ton aus' }, 1920, 0]);
    await pass(page, 95);
    assert.ok(await again.isVisible(), 'Beim zweiten Mal geht der Ton nicht aus');
    assert.equal(await width(), 1920);

    await tap(page.getByRole('button', { name: 'Verkleinern' }));
    assert.equal((await sound(page)).ton, false, 'Das Verkleinern hat den Ton eingeschaltet');
    await tap(page.getByRole('button', { name: 'Ton an', exact: true }));
    assert.deepEqual([(await sound(page)).ton, await again.count()], [true, 0]);
    await tap(page.getByRole('button', { name: 'Ton aus' }));
    assert.equal(await again.count(), 0, 'Wer den Ton selbst ausschaltet, wird gefragt');
    await pass(page, 95);
    assert.equal(await again.count(), 0, 'Wer den Ton selbst ausgeschaltet hat, wird nach 90 Sekunden gefragt');
  },

  'Fernsehen: Wer gleich noch eine andere Sprache antippt, hört den Sender trotzdem': async (start) => {
    const page = await start('/de/fernsehen', { before: slowTv });
    const language = (name) => page.locator('nav').getByRole('button', { name }).click();
    await language('Italiano');
    await language('English');
    await page.waitForFunction(() => document.querySelector('.schirm video')?.currentTime > 0, null, { timeout: 8000, polling: 100 });
    assert.deepEqual(await sound(page), { ton: true, knopf: 'Sound off' });
    await page.getByRole('button', { name: 'Sound off' }).click();
    assert.deepEqual(await sound(page), { ton: false, knopf: 'Sound on' });
  },

  'Fernsehen: Schnell hin und her gibt es Ton nur auf der Seite, und der Knopf sagt, was gilt': async (start) => {
    const page = await start('/de', { before: slowTv });
    const go = async (button, shown) => {
      await page.getByRole('button', { name: button, exact: true }).click();
      await page.locator(shown).waitFor();
    };
    const watch = () => go('Fernsehen mit Ton', '.schirm');
    const home = () => go('Start', '.kacheln');
    const on = { ton: true, knopf: 'Ton aus' };
    const off = { ton: false, knopf: null };
    for (const pause of [0, 50, 300]) {
      await watch();
      await home();
      await page.waitForTimeout(pause);
      assert.deepEqual(await sound(page), off, `Startseite nach ${pause} ms`);
      await watch();
      await home();
      await watch();
      await page.waitForTimeout(pause);
      assert.deepEqual(await sound(page), on, `Fernsehseite nach ${pause} ms`);
      await home();
    }
    await page.unroute(PIECES); // Im Zeitraffer käme das gebremste Bild nicht nach.
    await pass(page, 185);
    assert.ok(await page.locator('.ruhe video').isVisible(), 'kein Fernsehbild im Ruhezustand');
    assert.deepEqual(await sound(page), off, 'Ruhezustand');
    await page.touchscreen.tap(960, 540);
    await page.locator('.ruhe').waitFor({ state: 'detached' });
    assert.deepEqual(await sound(page), off, 'nach dem Wecken');
    await watch();
    assert.deepEqual(await sound(page), on, 'Fernsehseite nach dem Ruhezustand');
  },

  'Fernsehen: Nach einer halben Minute auf einer anderen Seite geht es weiter, ohne neu zu laden': async (start) => {
    const page = await start('/de');
    const source = () => page.evaluate(() => document.querySelector('.himmel video')?.src);
    const before = await source();
    assert.ok(before, 'kein Fernsehbild auf der Startseite');
    await page.getByRole('button', { name: 'Quellen' }).click();
    await pass(page, 30);
    await page.getByRole('button', { name: 'Start', exact: true }).click();
    await page.locator('.kacheln').waitFor();
    assert.equal(await source(), before);
  },

  'Fernsehen: Wer auf einer anderen Seite die Sprache wechselt, findet den Sender in dieser Sprache vor': async (start) => {
    const lists = [];
    const page = await start('/de', { before: (blank) => blank.on('request', (request) => request.url().includes('.m3u8') && lists.push(request.url())) });
    assert.match(lists[0], /programm\.m3u8/);
    await page.getByRole('button', { name: 'Quellen' }).click();
    await page.locator('nav').getByRole('button', { name: 'Italiano' }).click();
    lists.length = 0;
    await page.getByRole('button', { name: 'Inizio', exact: true }).click();
    await page.waitForFunction(() => document.querySelector('.himmel video')?.currentTime > 0, null, { timeout: 8000, polling: 100 });
    assert.ok(lists.length > 0 && lists.every((url) => url.includes('programm-it.m3u8')), `Abgerufen: ${lists.join(', ') || 'nichts'}`);
  },

  'Fernsehen: Verweigert sich der Sender, kommt das Bild über den eigenen Server, nach einer Störung von selbst': async (start) => {
    const asked = [];
    const gone = new Set(['Sender']);
    const divert = (route) => {
      const [url, headers] = [route.request().url(), route.request().headers()];
      const place = url.includes('/api/fernsehen/') ? 'Server' : 'Sender';
      if (url.includes('.m3u8')) asked.push({ place, key: headers['x-geraeteschluessel'] });
      return gone.has(place) ? route.abort() : route.fallback();
    };
    // Verweigerte Abrufe schreibt der Browser in die Konsole, deshalb quiet.
    const page = await start('/de/fernsehen', { quiet: true, before: (blank) => blank.route(TELEVISION, divert) });
    const runs = () => page.waitForFunction(() => document.querySelector('.schirm video')?.currentTime > 0, null, { timeout: 8000, polling: 100 });
    await runs();
    assert.equal(asked[0].place, 'Sender', 'Der Sender selbst kommt zuerst');
    assert.ok(asked.some(({ place, key }) => place === 'Server' && key === DEVICE_KEY), 'Der eigene Server erkennt das Gerät nicht');
    assert.ok(asked.every(({ place, key }) => place === 'Server' || key === undefined), 'Der Sender bekommt den Geräteschlüssel');

    gone.add('Server');
    const notice = page.getByText('Das Fernsehprogramm ist gerade nicht erreichbar');
    for (let i = 0; i < 30 && !(await notice.isVisible()); i += 1) await pass(page, 5);
    assert.ok(await notice.isVisible(), 'Die Störung wird nicht gemeldet');
    gone.clear();
    asked.length = 0;
    for (let i = 0; i < 14 && (await notice.isVisible()); i += 1) await pass(page, 5);
    assert.equal(await notice.count(), 0, 'Der Sender ist wieder da, das Bild nicht');
    await runs();
    assert.equal(asked[0].place, 'Sender', 'Nach der Störung geht es nicht zuerst zum Sender');
  },

  'Fernsehen: Ohne Sender bleiben Start und Ruhezustand bei den Bildern, bis er wieder da ist': async (start) => {
    // Zählt, wie oft der leere Platz fürs Fernsehen wiederkommt.
    const watch = () => {
      window.plaetze = 0;
      new MutationObserver((changes) => {
        for (const { addedNodes } of changes) for (const node of addedNodes) if (node.querySelector?.('.fernsehen') || node.matches?.('.fernsehen')) window.plaetze += 1;
      }).observe(document.body, { childList: true, subtree: true });
    };
    const places = () => page.evaluate(() => window.plaetze);
    const page = await start('/de', { quiet: true, before: (blank) => blank.route(TELEVISION, (route) => route.abort()) });
    const photo = page.locator('.himmel button.bild:not(:has(.fernsehen))');
    for (let i = 0; i < 30 && !(await photo.isVisible()); i += 1) await pass(page, 5);
    assert.ok(await photo.isVisible(), 'Auf dem Start steht kein Bild');
    await page.evaluate(watch);
    await pass(page, 120);
    assert.equal(await places(), 0, 'Auf dem Start kommt der leere Platz wieder');
    const rest = page.locator('.ruhe:not(.mitfernsehen) .bild').first();
    for (let i = 0; i < 20 && !(await rest.isVisible()); i += 1) await pass(page, 10);
    assert.ok(await rest.isVisible(), 'Im Ruhezustand fehlen die Bilder');
    await pass(page, 120);
    assert.equal(await places(), 0, 'Im Ruhezustand kommt der leere Platz wieder');
    await page.unroute(TELEVISION);
    const running = () => page.evaluate(() => document.querySelector('.ruhe.mitfernsehen video')?.currentTime > 0);
    for (let i = 0; i < 16 && !(await running()); i += 1) await pass(page, 5);
    assert.ok(await running(), 'Der Sender ist wieder da, das Bild nicht');
  },

  'Fernsehen abgeschaltet: Nichts verweist darauf, nichts ruft es ab, Webcam und Bilder treten an seine Stelle': async (start) => {
    const asked = [];
    const picture = { url: '/logo/haus.svg', breite: 16, hoehe: 9 }; // Hier genügt irgendein Bild vom Server.
    const webcam = { titel: 'Blick ins Tal', fremdeQuelle: null, beispiel: false, aufgenommen: RECORDED_TIME, gross: picture, klein: picture, verlauf: [] };
    const page = await start('/de', {
      overrides: { '/api/konfiguration': { ...open24, fernsehen: { ...open24.fernsehen, aktiv: false } }, '/api/webcam': { stand: RECORDED_TIME, veraltet: false, quellen: [], daten: webcam } },
      before: (blank) => blank.on('request', (request) => TELEVISION.test(request.url()) && asked.push(request.url())),
    });
    await page.locator('.himmel').getByRole('button', { name: 'Blick ins Tal' }).waitFor({ timeout: 5000 });
    assert.equal(await page.locator('.himmel').getByText('Fernsehen').count(), 0, 'Die Startseite verweist auf das Fernsehen');
    await pass(page, 185);
    assert.ok(await page.locator('.ruhe:not(.mitfernsehen) .bild').first().isVisible(), 'Im Ruhezustand fehlen die Bilder');
    assert.deepEqual([await page.locator('video').count(), asked], [0, []]);
  },

  'Weder Fernsehen noch das Bild der Webcam kommen an, ob mit Fehler oder ganz ohne Antwort: Dann steht auf der Startseite ein Foto, und im Ruhezustand läuft das nächste': async (start) => {
    const lost = { url: '/webcam/verloren.jpg', breite: 16, hoehe: 9 };
    const webcam = { titel: 'Blick ins Tal', fremdeQuelle: null, beispiel: false, aufgenommen: RECORDED_TIME, gross: lost, klein: lost, verlauf: [] };
    for (const lose of [(route) => route.abort(), () => undefined]) {
      let known = false; // Hinge das Bild schon beim Laden der Seite, würde der Browser damit nie fertig.
      const page = await start('/de', {
        quiet: true, // Das fehlende Bild meldet der Browser selbst.
        tv: 'aus',
        before: async (blank) => {
          await blank.route('**/verloren.jpg', lose);
          await blank.route((url) => url.pathname === '/api/webcam', (route) => route.fulfill({ json: broken(known ? webcam : null, RECORDED_TIME) }));
        },
      });
      known = true;
      await pass(page, 130);
      assert.ok(await page.locator('.himmel .bild figure img').isVisible(), 'Auf der Startseite fehlt das Foto');
      await pass(page, 55);
      assert.ok(await page.locator('.ruhe:not(.mitfernsehen) .bild').first().isVisible(), 'Im Ruhezustand fehlen die Bilder');
      // Das Bild der Webcam wäre das zweite von allen, jedes steht 14 Sekunden. Zuoberst liegt das letzte.
      for (let i = 0; i < 6; i += 1) {
        await pass(page, 5);
        assert.ok(await page.locator('.ruhe .bild').last().locator('figure img').isVisible(), 'Im Ruhezustand fehlt das Foto');
      }
    }
  },

  'Webcam: Kommt das neue Bild nicht an, bleibt das davor mit seiner Uhrzeit, auch im Ruhezustand, aber höchstens eine halbe Stunde': async (start) => {
    let webcam = picture('/logo/haus.svg', 20);
    let lost = 0;
    const page = await start('/de', {
      quiet: true, // Das fehlende Bild meldet der Browser selbst.
      overrides: { '/api/konfiguration': { ...open24, startbild: 'webcam', ruhezustand: 'bilder' } },
      before: async (blank) => {
        await blank.route('**/verloren.jpg', (route) => { lost += 1; return route.abort(); });
        await blank.route((url) => url.pathname === '/api/webcam', (route) => route.fulfill({ json: webcam }));
      },
    });
    const former = (where) => page.locator(`${where} .bild`, { hasText: 'Webcam, 11:25' }).locator('img[src="/logo/haus.svg"]');
    assert.ok(await former('.himmel').isVisible(), 'Auf der Startseite fehlt das Bild');
    webcam = picture('/webcam/verloren.jpg', 0);
    await pass(page, 130);
    assert.ok(lost > 0, 'Das neue Bild ist nicht angefordert');
    assert.ok(await former('.himmel').isVisible(), 'Auf der Startseite steht nicht mehr das Bild davor');
    await pass(page, 55);
    for (let i = 0; i < 8 && !(await former('.ruhe').isVisible()); i += 1) await pass(page, 5);
    assert.ok(await former('.ruhe').isVisible(), 'Im Ruhezustand fehlt das Bild davor');
    await pass(page, 8 * 60);
    assert.equal(await former('.himmel').count(), 0, 'Das Bild ist älter als eine halbe Stunde und steht noch da');
    assert.equal(await page.locator('.himmel .bild figure img').count(), 1, 'Auf der Startseite fehlt das Foto');
    // Im Zeitraffer hängen ausgeblendete Bilder noch nach. Erst danach ist zu sehen, was wirklich an der Reihe ist.
    await page.waitForFunction(() => document.querySelectorAll('.ruhe .bild').length === 1, null, { polling: 100 });
    for (let i = 0; i < 12; i += 1) {
      assert.equal(await former('.ruhe').count(), 0, 'Im Ruhezustand läuft das Bild weiter mit');
      await pass(page, 13);
    }
  },

  'Webcam: Wer eine andere Sprache antippt, behält das neueste Bild, auch wenn der Server gerade nicht antwortet': async (start) => {
    let webcam = picture('/logo/haus.svg', 10);
    const page = await start('/de', {
      quiet: true, // Den Ausfall meldet der Browser selbst.
      overrides: { '/api/konfiguration': { ...open24, startbild: 'webcam' } },
      before: (blank) => blank.route((url) => url.pathname === '/api/webcam', (route) => (webcam ? route.fulfill({ json: webcam }) : route.abort())),
    });
    const newest = page.locator('.himmel .bild', { hasText: 'Webcam, 11:45' }).locator('img[src="/logo/symbol.svg"]');
    await pass(page, 20); // Nach zehn Sekunden holt das Terminal, was es in den anderen Sprachen bereithält.
    webcam = picture('/logo/symbol.svg', 0);
    await pass(page, 125);
    assert.ok(await newest.isVisible(), 'Das neue Bild kommt nicht');
    webcam = null;
    await page.getByRole('banner').getByRole('button', { name: 'Italiano' }).tap();
    await pass(page, 5);
    assert.equal(await page.evaluate(() => document.documentElement.lang), 'it');
    assert.ok(await newest.isVisible(), 'Auf Italienisch steht wieder ein älteres Bild da');
  },

  'Webcams der Umgebung: Mit den Knöpfen und im Film geht es reihum, jeder Ort hat seine Adresse, und die Quelle steht im Bild': async (start) => {
    const page = await start('/de/wetter/webcam');
    const film = page.getByRole('group', { name: 'Webcams' }).getByRole('button');
    const names = await film.allInnerTexts();
    assert.equal(names.length, 33, 'Alle Kameras der Inhalte stehen in den Aufzeichnungen, eine davon ist abgeschaltet');
    const at = async (name, path) => {
      await page.locator('h2', { hasText: name }).waitFor({ timeout: 5000 });
      assert.deepEqual([await address(page), await page.locator('.film [aria-current="true"]').innerText()], [`#/de/wetter/${path}`, name]);
      assert.match(await page.locator('figcaption').innerText(), /^11:30\s+www\.foto-webcam\.eu$/);
    };
    await at(names[0], 'webcam');
    await page.getByRole('button', { name: 'Voriger Ort' }).tap();
    await at(names[32], 'innsbruck');
    await settled(page);
    // Vom ersten zum letzten Ort gleitet der Film eine Weile.
    const inFilm = () => {
      const film = document.querySelector('.film');
      return film.lastElementChild.getBoundingClientRect().bottom <= film.getBoundingClientRect().bottom + 1;
    };
    await page.waitForFunction(inFilm, null, { timeout: 5000, polling: 100 }).catch(() => assert.fail('Der gewählte Ort steht nicht ganz im Film'));
    await page.getByRole('button', { name: 'Nächster Ort' }).tap();
    await at(names[0], 'webcam');
    await settled(page); // Solange der Film noch gleitet, hält ein Finger ihn nur an.
    await film.nth(1).tap();
    await at(names[1], 'weissbrunnferner');
    await settled(page);
    await page.getByRole('banner').getByRole('button', { name: 'Italiano' }).tap();
    await page.locator('h2', { hasText: 'Val d’Ultimo' }).waitFor({ timeout: 5000 });
    await settled(page);
    await page.getByRole('button', { name: 'Indietro' }).tap();
    assert.equal(await address(page), '#/it/wetter');
  },

  'Webcams der Umgebung: Die Kamera des Hauses kommt zuerst, solange nur Beispielbilder da sind, zuletzt': async (start) => {
    for (const beispiel of [false, true]) {
      const own = picture('/logo/haus.svg', 5);
      own.daten = { ...own.daten, beispiel, verlauf: [{ zeit: '2026-12-23T11:20:00+01:00', url: '/logo/symbol.svg' }] };
      const page = await start('/de/wetter/webcam', { overrides: { '/api/webcam': own } });
      const film = page.locator('.film button');
      await film.nth(33).waitFor({ timeout: 5000 });
      const names = await film.allInnerTexts();
      assert.deepEqual([names.length, names.indexOf(beispiel ? 'Beispielbild' : 'Berghotel Muster')], [34, beispiel ? 33 : 0]);
      if (beispiel) {
        await film.nth(33).tap();
        await settled(page);
      }
      await page.locator('figure img[src="/logo/haus.svg"]').waitFor({ timeout: 5000 });
      assert.equal(await address(page), `#/de/wetter/${beispiel ? 'hauskamera' : 'webcam'}`);
      // Den Tag zurückblättern kann man nur bei der echten Kamera.
      assert.equal(await page.getByRole('button', { name: 'Früher' }).count(), beispiel ? 0 : 1);
      if (!beispiel) {
        await page.getByRole('button', { name: 'Früher' }).tap();
        await page.locator('figure img[src="/logo/symbol.svg"]').waitFor({ timeout: 5000 });
      }
      await page.getByRole('button', { name: 'Nächster Ort' }).tap();
      await page.locator('h2', { hasText: 'Cevedale' }).waitFor({ timeout: 5000 });
      assert.equal(await address(page), `#/de/wetter/${beispiel ? 'webcam' : 'langenferner'}`);
    }
  },

  'Webcams der Umgebung am Handy: Der Ort aus dem QR-Code steht oben, das Bild führt zum Anbieter': async (start) => {
    const page = await start('/de/wetter/meran', { size: 'handy' });
    assert.equal(await page.locator('main h2').first().innerText(), 'Webcams in der Umgebung');
    const picture = page.locator('figure a').first();
    const shows = async (name, id) => {
      await page.locator('h3', { hasText: name }).waitFor({ timeout: 5000 });
      assert.deepEqual([await picture.getAttribute('href'), await picture.getAttribute('target')], [`https://www.foto-webcam.eu/webcam/${id}/`, '_blank']);
      assert.equal(await page.getByRole('link', { name: 'www.foto-webcam.eu' }).getAttribute('href'), `https://www.foto-webcam.eu/webcam/${id}/`);
    };
    await shows('Meran', 'meran');
    await page.locator('.film button', { hasText: 'Bozen' }).tap();
    await shows('Bozen', 'gantkofel');
  },

  'Umkreis der Webcams: Der Gast schränkt ein, das Handy übernimmt es, und der nächste Gast sieht wieder alle': async (start) => {
    const page = await start('/de/wetter/innsbruck');
    const film = page.locator('.film button');
    const step = (km) => page.getByRole('button', { name: `Umkreis ${km} Kilometer` });
    await page.locator('h2', { hasText: 'Innsbruck' }).waitFor({ timeout: 5000 });
    assert.equal(await film.count(), 33);
    await step(25).tap();
    await page.locator('h2', { hasText: 'Cevedale' }).waitFor({ timeout: 5000 });
    assert.deepEqual([await film.count(), await address(page), await step(25).getAttribute('aria-pressed')], [5, '#/de/wetter/webcam', 'true']);
    await settled(page);
    const folder = testFolder('infoterminal-qr-');
    try {
      const qr = page.getByRole('img', { name: /^QR-Code/ });
      await qr.screenshot({ path: join(folder, 'umkreis.png') });
      const base = (await qr.getAttribute('aria-label')).slice('QR-Code: '.length);
      assert.equal(readCodes(folder, [{ datei: 'umkreis.png', seite: 'Webcams', text: `http://${base}?q&umkreis=25` }]) ?? '', '');
    } finally {
      rmSync(folder, { recursive: true, force: true });
    }
    const phone = await start('/de/wetter/webcam?q&umkreis=25', { size: 'handy' });
    await phone.locator('.film button').first().waitFor({ timeout: 5000 });
    assert.equal(await phone.locator('.film button').count(), 5);
    await phone.getByRole('button', { name: 'Umkreis 50 Kilometer' }).tap();
    assert.equal(await phone.locator('.film button').count(), 11);
    await pass(page, 185);
    await page.evaluate(() => { location.hash = '#/de/wetter/webcam'; });
    await film.nth(32).waitFor({ timeout: 5000 });
    assert.equal(await step(100).getAttribute('aria-pressed'), 'true');
  },

  'Umkreis der Termine: Weniger Kilometer, weniger Termine, und jeder weiter entfernte ist weg': async (start) => {
    const page = await start('/de/veranstaltungen');
    const far = async (where) => (await where.locator('.ort').allInnerTexts()).flatMap((text) => /· (\d+)\skm/.exec(text)?.[1] ?? []).map(Number);
    const all = await far(page);
    assert.ok(Math.max(...all) > 30 && Math.max(...all) <= 40, `Entfernungen: ${all}`);
    await page.getByRole('button', { name: 'Umkreis 20 Kilometer' }).tap();
    await settled(page);
    const near = await far(page);
    assert.ok(near.length > 0 && near.length < all.length && Math.max(...near) <= 20, `Entfernungen: ${near}`);
    const phone = await start('/de/veranstaltungen?umkreis=20', { size: 'handy' });
    await phone.locator('.ort').first().waitFor({ timeout: 5000 });
    assert.ok(Math.max(...(await far(phone))) <= 20);
    await phone.getByRole('button', { name: 'Umkreis 40 Kilometer' }).tap();
    const rows = phone.locator('main section').first().locator('li');
    assert.equal(await rows.count(), 8, 'Ein voller Tag zeigt zuerst acht Termine');
    const more = phone.getByRole('button', { name: /^Alle \d+ Termine zeigen$/ }).first();
    const count = Number(/\d+/.exec(await more.innerText())[0]);
    await more.tap();
    assert.equal(await rows.count(), count);
  },

  'Das Logo von T-Wolf.it ist überall mindestens 200 Pixel breit, unverzerrt und hat ringsum Platz': async (start) => {
    const places = [['/de', 'tv'], ['/it', 'tablet'], ['/de', 'zoll15'], ['/it', 'hoch'], ['/de/impressum', 'tv'], ['/de', 'handy'], ['/en', 'handyklein']];
    for (const [path, size] of places) {
      const page = await start(path, { size });
      const logo = page.getByRole('img', { name: 'T-Wolf.it' });
      assert.equal(await logo.count(), 1, `${path}, ${size}`);
      const { width, ratio, near } = await logo.evaluate((image) => {
        image.scrollIntoView({ block: 'center' });
        const { left, top, right, bottom, width, height } = image.getBoundingClientRect();
        const room = height * 0.847 - 1;
        const outside = left - room < 0 || right + room > document.documentElement.clientWidth;
        const near = outside ? ['Seitenrand'] : [];
        // Alles, was Text oder Bild ist und in den Freiraum ragt; Flächen dahinter zählen nicht.
        for (const other of document.body.querySelectorAll('img, svg, button, a, span, p')) {
          if (other.contains(image) || other.closest('.kette, .wecken') || !other.checkVisibility()) continue;
          const box = other.getBoundingClientRect();
          if (box.width > 0 && box.left < right + room && box.right > left - room && box.top < bottom + room && box.bottom > top - room) near.push(`${other.tagName} ${other.textContent.trim().slice(0, 30)}`);
        }
        return { width, ratio: width / height / (1115 / 242), near };
      });
      assert.ok(width >= 200 && Math.abs(ratio - 1) < 0.01, `${path}, ${size}: ${width} Pixel breit, Verhältnis ${ratio}`);
      assert.deepEqual(near, [], `${path}, ${size}: ragt in den Freiraum`);
    }
  },

  'Direkter Wechsel zwischen Themen: die Auswahl der neuen Seite steht auf dem Boden': async (start) => {
    const page = await start('/de/haus');
    const labels = new Set();
    for (const topic of ['zimmer', 'haus', 'kosmetik', 'reiterhof', 'kosmetik', 'wetter', 'wandern', 'radfahren', 'zimmer', 'guestpass']) {
      await page.evaluate((hash) => { location.hash = hash; }, `#/de/${topic}`);
      await page.waitForTimeout(150);
      assert.equal(await page.locator('.auswahlreihe').count(), 1, `Auswahl fehlt auf ${topic}`);
      labels.add(await page.locator('.auswahlreihe [role="group"]').getAttribute('aria-label'));
    }
    assert.ok(labels.size > 4, `Die Auswahl wechselt nicht mit: ${[...labels].join(', ')}`);
  },

  'Veranstaltungen: Leere Tage sind gesperrt, „Einzelheiten“ öffnet nach dem Blättern, was oben steht': async (start) => {
    // In den Aufzeichnungen ist jeden Tag etwas los.
    const before = (page) => alter(page, '/api/veranstaltungen', (answer) => {
      answer.daten = answer.daten.filter(({ termine }) => termine.every(({ datum, bisDatum }) => datum > '2026-12-24' || (bisDatum ?? datum) < '2026-12-24'));
    });
    const page = await start('/de/veranstaltungen', { before });
    assert.ok(await page.getByRole('button', { name: 'Morgen 24.12. nichts eingetragen' }).isDisabled(), 'Der leere Tag lässt sich antippen');
    await page.getByRole('button', { name: /^Später/ }).click();
    // Geblättert wird sanft. Was oben steht, gilt erst, wenn die Liste zur Ruhe gekommen ist.
    await page.evaluate(() => document.addEventListener('scrollend', () => document.body.classList.add('steht'), { capture: true }));
    await page.getByRole('button', { name: 'Weiterlesen' }).click();
    await page.locator('body.steht').waitFor();
    const top = await page.locator('article li').evaluateAll((rows) => {
      const edge = document.querySelector('article').getBoundingClientRect().top;
      const index = rows.findIndex((row) => row.getBoundingClientRect().top >= edge - 1);
      return { index, title: rows[index].querySelector('.titel').textContent };
    });
    assert.ok(top.index > 0, 'Die Liste blättert nicht');
    await page.getByRole('button', { name: 'Einzelheiten' }).click();
    await page.getByRole('heading', { name: top.title }).waitFor({ timeout: 5000 });
  },

  'Start: Fehlen die Termine der Region, gelten die des Hauses nicht als alle': async (start) => {
    const own = events.daten.slice(0, 1).map((event) => ({ ...event, herkunft: 'haus' }));
    const only = (daten) => ({ overrides: { '/api/veranstaltungen': { ...events, stand: null, veraltet: true, daten } } });
    for (const [lang, words, line] of [['de', 'nur Termine des Hauses', 'Im Tal und in der Umgebung'], ['it', 'solo gli eventi dell’hotel', 'In valle e nei dintorni'], ['en', 'hotel events only', 'In the valley and nearby']]) {
      const page = await start(`/${lang}`, only(own));
      assert.equal(await page.locator('.himmel .heute h2 small').first().innerText(), words);
      assert.equal(await page.locator('.kachel .zeile').nth(1).innerText(), line);
    }
    const empty = await start('/de', only(null));
    assert.equal(await empty.locator('.himmel .heute .leer').innerText(), 'Die Veranstaltungen lassen sich gerade nicht abrufen.');
  },

  'Start: Wie viele Termine noch kommen, ist gezählt wie auf der Kachel, ohne die Ausstellungen': async (start) => {
    const hike = { ...events.daten[0], reihe: null, termineBis: null };
    const exhibition = (id) => ({ ...hike, id, titel: `Ausstellung ${id}`, termine: [{ datum: '2026-12-10', von: null, bis: null, bisDatum: '2027-01-10' }] });
    const concert = { ...hike, id: 'konzert', titel: 'Konzert', termine: [{ datum: '2026-12-23', von: '20:00', bis: null, bisDatum: null }] };
    const two = ['14:00', '16:00'].map((von) => ({ ...concert, id: von, titel: `Führung um ${von}`, termine: [{ ...concert.termine[0], von }] }));
    for (const [added, more, tile] of [[[], [], 'Heute 2 Termine'], [[concert], ['und ein weiterer Termin'], 'Heute 3 Termine']]) {
      const daten = [...two, exhibition('a'), exhibition('b'), ...added];
      const page = await start('/de', { overrides: { '/api/veranstaltungen': { ...events, daten }, '/api/hinweis': LONGEST_NOTE } });
      assert.equal(await page.locator('.himmel .heute li').count(), 2);
      assert.deepEqual(await page.locator('.himmel .heute h2 small').allInnerTexts(), more);
      assert.ok(await page.locator('.kachel').getByText(tile, { exact: true }).isVisible(), tile);
    }
  },

  'Start: Sind die Termine nicht zu gebrauchen, bleibt der Hinweis des Hauses stehen': async (start) => {
    const nameless = ['a', 'b'].map((id) => ({ ...events.daten[0], id, titel: null, termine: [{ datum: '2026-12-23', von: '14:00', bis: null, bisDatum: null }] }));
    for (const daten of [[{}], [null], {}, nameless]) {
      const page = await start('/de', { quiet: true, overrides: { '/api/veranstaltungen': { ...events, daten }, '/api/hinweis': LONGEST_NOTE } });
      const what = JSON.stringify(daten).slice(0, 40);
      assert.ok(await page.locator('.himmel .hinweis p').isVisible(), what);
      assert.equal(await page.locator('.himmel .heute .leer').innerText(), 'Die Veranstaltungen lassen sich gerade nicht abrufen.', what);
    }
  },

  'Veranstaltungen: Zu den Extras im Guest Pass führt eine Schaltfläche, „Zurück“ wieder her': async (start) => {
    const [list, event, extras] = ['/de/veranstaltungen', '/de/veranstaltungen/0bb2b28d_2026-12-23_1000', '/de/guestpass/extras'];
    // In der Liste ist es eine Karte neben den Tagen, bei einem Termin eine Schaltfläche in der Leiste.
    const offers = (page) => page.getByRole('button', { name: /^(Angebote mit Guest Pass|Guest\sPass Angebote)$/ });
    const page = await start('/de');
    for (const path of [list, event]) {
      await go(page, path);
      await offers(page).tap();
      await settled(page);
      assert.equal(await address(page), `#${extras}`);
      await page.getByRole('button', { name: 'Zurück' }).tap();
      await settled(page);
      assert.equal(await address(page), `#${path}`);
    }

    const own = { ...events, daten: events.daten.map((item) => ({ ...item, herkunft: 'haus' })) };
    assert.equal(await offers(await start(event, { overrides: { '/api/veranstaltungen': own } })).count(), 0, 'Sie steht auch bei einem Termin des Hauses');
    assert.equal(await offers(await start(list, { time: '2027-05-03T11:45:00+02:00' })).count(), 0, 'Sie bleibt, wenn es keine Extras gibt');

    // Neben Zurück, Start und dem Blättern ist auf kleinen Geräten und hochkant am wenigsten Platz.
    for (const size of ['tablet', 'hoch']) {
      for (const path of [list, event]) assert.deepEqual(await inspect(await start(path.replace('/de', '/it'), { size }), false), [], `${size} ${path}`);
    }

    for (const path of [list, event]) {
      const phone = await start(path, { size: 'handy' });
      await phone.getByRole('link', { name: 'Angebote mit Guest Pass' }).tap();
      await phone.getByRole('heading', { name: 'Extras', exact: true }).waitFor();
      assert.equal(new URL(phone.url()).pathname, extras);
    }
  },

  'Ausflugsziel mit einer Tour: Im Winter sagt es dasselbe wie sie, und „Zurück“ führt von ihr wieder hin': async (start) => {
    const [place, tour, hint] = ['#/de/sehenswertes/plimaschlucht', '#/de/wandern/plimaschlucht', 'Passt jetzt nicht, geeignet von Juni bis Oktober.'];
    const page = await start('/de/sehenswertes');
    assert.ok(await page.getByText('Ziele mit weißer Nummer').isVisible(), 'Weiße Nummern sind nicht erklärt');
    const card = page.locator('.auswahlreihe .karte', { hasText: 'Plimaschlucht' });
    assert.equal(await card.locator('.kurzwort').innerText(), 'Geeignet ab Juni');
    await card.click();
    await settled(page);
    assert.equal(await address(page), place);
    const [main, bar] = [page.getByRole('main'), page.getByRole('navigation')];
    assert.ok(await main.getByText(hint).isVisible(), 'Der Hinweis der Tour fehlt');
    assert.ok(await main.getByText('Schnee, Eis und Lawinen').isVisible(), 'Die Begründung fehlt');
    await bar.getByRole('button', { name: 'Zur Tour' }).tap();
    await settled(page);
    assert.equal(await address(page), tour);
    assert.ok(await main.getByText(hint).isVisible());
    await bar.getByRole('button', { name: 'Zurück' }).tap();
    await settled(page);
    assert.equal(await address(page), place);

    const phone = await start('/de/sehenswertes/plimaschlucht', { size: 'handy' });
    assert.ok(await phone.getByText(hint).isVisible(), 'Am Handy fehlt der Hinweis der Tour');
    assert.ok(await phone.getByText('Schnee, Eis und Lawinen').isVisible(), 'Am Handy fehlt die Begründung');
    await phone.getByRole('link', { name: 'Zur Tour' }).tap();
    await phone.getByRole('heading', { name: 'Plima-Schluchtenweg' }).waitFor();
    assert.equal(new URL(phone.url()).pathname, '/de/wandern/plimaschlucht');
  },

  'Kein gültiger Lawinenbericht: Die Kachel sagt es, und steile Touren gibt es erst nach Rückfrage': async (start) => {
    const noReport = { '/api/wetter': { ...weather, daten: { ...weather.daten, lawinen: null } } };
    const page = await start('/de', { overrides: noReport });
    assert.ok(await page.locator('.kachel', { hasText: 'Derzeit kein Lawinenbericht' }).isVisible());
    await go(page, '/de/wandern');
    assert.ok(await page.getByText('erst nach Rückfrage, der Lawinenbericht fehlt gerade.').isVisible());
    const cards = await page.locator('.auswahlreihe .karte').evaluateAll((all) => all.map((card) => [card.querySelector('.titel').textContent, card.querySelector('.kurzwort').textContent.split(' · ')[0]]));
    const steep = cards.filter(([, word]) => word === 'erst nachfragen').map(([title]) => title);
    assert.deepEqual(steep, ['Winterwanderung nach Stallwies', 'Schneeschuhrunde zur Lyfialm'], JSON.stringify(cards));
    await go(page, '/de/wandern/schneeschuhrunde-lyfialm');
    assert.ok(await page.getByText('keinen gültigen Lawinenbericht').isVisible());
    assert.ok(await page.getByText('Der Weg führt durch steiles Gelände.').isVisible());
  },

  'Wetter lädt noch: Niemand behauptet, dass der Lawinenbericht fehlt': async (start) => {
    // Merkt sich, was je auf der Kachel stand. Am nächsten Tag ist der Bericht abgelaufen, den das Gerät noch kennt.
    const watch = () => {
      window.gezeigt = new Set();
      new MutationObserver(() => {
        const line = document.querySelector('.kachel .zeile')?.textContent;
        if (line) window.gezeigt.add(line);
      }).observe(document, { childList: true, characterData: true, subtree: true });
    };
    const line = (page) => page.locator('.kachel .zeile').first();
    let held;
    const slowly = async (page) => {
      await page.addInitScript(watch);
      await page.route('**/api/wetter?*', async (route) => {
        await line(page).waitFor();
        await held;
        await route.fallback();
      });
    };
    const page = await start('/de', { before: slowly });
    const shown = () => page.evaluate(() => [...window.gezeigt]);
    assert.deepEqual(await shown(), ['Bergwetter und Livebild', 'Lawinengefahr: Stufe\u00a03']);
    let answer;
    held = new Promise((done) => { answer = done; });
    await page.clock.setSystemTime(new Date('2026-12-24T11:45:00+01:00'));
    await page.reload();
    await line(page).waitFor();
    await page.waitForTimeout(600);
    assert.ok(!(await shown()).includes('Derzeit kein Lawinenbericht'), (await shown()).join(', '));
    answer();
    await line(page).filter({ hasText: 'Derzeit kein Lawinenbericht' }).waitFor();
  },

  'Wetter lädt noch: Ein gemerkter Lawinenbericht, der noch gilt, zählt auf jeder Seite vom ersten Bild an': async (start) => {
    const paths = ['/de/wandern', '/de/wandern/schneeschuhrunde-lyfialm', '/de/wetter/lawinen'];
    for (const [size, path] of ['tv', 'handy'].flatMap((size) => paths.map((path) => [size, path]))) {
      const page = await start(path, { size });
      const told = () => page.evaluate(() => [...document.querySelectorAll('main *')].filter((element) => element.children.length === 0 && /Lawinen|Stufe/.test(element.textContent)).map((element) => element.textContent.trim()));
      const before = await told();
      assert.ok(before.length > 0, `${size} ${path}: nichts zur Lawinengefahr`);
      await page.route('**/api/wetter?*', () => undefined);
      // Der Bericht gilt noch, aber der letzte Abruf ist über eine Stunde her.
      await page.clock.setSystemTime(new Date('2026-12-23T13:00:00+01:00'));
      await page.reload();
      await page.getByRole('main').waitFor();
      await page.waitForTimeout(600);
      assert.deepEqual(await told(), before, `${size} ${path}`);
    }
  },

  'Verkehr und Seilbahn laden noch: Der Stand von gestern gilt nicht für heute': async (start) => {
    const page = await start('/de', {
      before: async (page) => {
        await alter(page, '/api/verkehr', (answer) => { answer.daten = []; });
        await alter(page, '/api/bahnen', (answer) => { answer.daten.find(({ id }) => id === 'st-martin').offen = false; });
      },
    });
    const lines = page.locator('.kachel .zeile');
    const both = async () => [await lines.nth(5).innerText(), await lines.nth(7).innerText()];
    const known = ['Seilbahn St. Martin geschlossen', 'Martelltal ohne Behinderung'];
    assert.deepEqual(await both(), known);
    let answer;
    const held = new Promise((done) => { answer = done; });
    await page.route(/\/api\/(verkehr|bahnen)\?/, async (route) => {
      await held;
      await route.fallback();
    });
    await page.clock.setSystemTime(new Date('2026-12-24T07:00:00+01:00'));
    await page.reload();
    await lines.first().waitFor();
    await page.waitForTimeout(600);
    assert.deepEqual(await both(), ['Bus, Bahn und Seilbahnen', 'Straßen, Notruf, Pannendienst']);
    answer();
    await lines.filter({ hasText: known[1] }).waitFor();
    assert.deepEqual(await both(), known);
  },

  'Quellen: Eine Lizenz steht nur da, wo eine belegt ist': async (start) => {
    for (const size of ['tv', 'handy']) {
      const page = await start('/de/quellen', { size });
      const licence = (name) => page.locator('main li', { hasText: name }).locator('.lizenz').allInnerTexts();
      assert.deepEqual(await licence('Verkehrsmeldezentrale Südtirol'), ['CC0 1.0'], size);
      assert.deepEqual(await licence('südtirolmobil (STA)'), [], size);
    }
  },

  'WLAN neu eingetragen: Wer danach die Hausseite öffnet, sieht es sofort': async (start) => {
    let entries = [];
    const page = await start('/de', { before: (page) => page.route(/\/api\/terminal-inhalte/, (route) => route.fulfill({ json: entries })) });
    entries = [{ id: 'wlan', symbol: 'wifi', titel: 'WLAN', textHtml: '<p>Kostenlos.</p>', stand: 'belegt', wlan: { name: 'Gaestenetz', passwort: 'Bergsommer', art: 'WPA' } }];
    await page.locator('.kachel', { hasText: 'Unser Haus' }).tap().then(() => settled(page));
    await page.getByRole('button', { name: 'WLAN' }).tap();
    await page.getByText('Bergsommer').filter({ visible: true }).waitFor({ timeout: 3000 });
    assert.ok(await page.getByLabel('Mit dem WLAN verbinden').isVisible(), 'der QR-Code zum Verbinden fehlt');
  },

  'Stile und Schriften beim Laden verloren: Die Seite lädt sich einmal neu und steht richtig da': async (start) => {
    let loads = 0;
    let lost = 0;
    const page = await start('/de', {
      quiet: true,
      before: async (page) => {
        page.on('domcontentloaded', () => (loads += 1));
        await page.route(/\.(css|woff2)$/, (route) => {
          if (loads > 0) return route.fallback();
          lost += 1;
          return route.abort();
        });
      },
    });
    assert.ok(lost > 0, 'Der Ausfall kam nicht an');
    // Neu geladen wird nach zwei Sekunden; auf einem beschäftigten Rechner ist das hier schon geschehen.
    if (loads < 2) {
      const reloaded = page.waitForEvent('domcontentloaded');
      await page.clock.runFor(2500);
      await reloaded;
    }
    await page.locator('.kachel').nth(9).waitFor();
    // Andere Schriften lädt der Browser erst, wenn sie vorkommen.
    const styled = () => {
      const there = (family) => [...document.fonts].some((font) => font.family.replaceAll('"', '') === family && font.status === 'loaded');
      return getComputedStyle(document.querySelector('.kacheln')).display === 'grid' && there('Inter') && there('Playfair Display');
    };
    await page.waitForFunction(styled, null, { timeout: 8000, polling: 100 });
    await pass(page, 70);
    assert.equal(loads, 2, 'lädt immer wieder neu');
  },

  'Stilblatt einer Themenseite verloren: Der nächste Versuch holt es nach': async (start) => {
    let lost = 0;
    const page = await start('/de', { quiet: true, before: (page) => page.route(/\/RoomsPage[^/]*\.css/, (route) => ((lost += 1) === 1 ? route.abort() : route.fallback())) });
    await page.evaluate(() => { location.hash = '#/de/zimmer'; });
    await page.locator('.themenseite img').first().waitFor();
    assert.ok(lost > 0, 'Der Ausfall kam nicht an');
    // Die Regeln eines gescheiterten Blatts darf man nicht lesen.
    const rules = await page.evaluate(() => [...document.querySelectorAll('link[rel="stylesheet"][href*="/RoomsPage"]')].map(({ sheet }) => { try { return sheet.cssRules.length; } catch { return 0; } }));
    assert.ok(rules.length === 1 && rules[0] > 0, 'Die Stile der Seite fehlen');
  },

  'Handy, Programm nicht zu gebrauchen: Name, Nummer und Webseite des Hotels stehen trotzdem da': async (start) => {
    const page = await start('/it/haus', { size: 'handy', quiet: true, before: (page) => page.route(/\/(assets\/handy-[^/]+\.js|src\/handy\/main\.ts)/, (route) => route.abort()) });
    await pass(page, 2);
    const early = page.locator('.erst');
    assert.match(await early.innerText(), /Berghotel Muster/);
    // Er blendet erst nach einer Sekunde ein.
    await early.evaluate(async (element) => { await Promise.all(element.getAnimations().map(({ finished }) => finished)); });
    assert.equal(await early.evaluate((element) => getComputedStyle(element).opacity), '1');
    assert.equal(await early.getByRole('link').count(), 2);
  },

  'Vorführung: Die Adresse ohne Pfad öffnet am Handy den großen Bildschirm, ganz im Bild. QR-Codes und das echte Haus bleiben bei den Handyseiten': async (start) => {
    const shown = async (path, demo) => {
      const overrides = { '/api/konfiguration': { ...open24, demo }, '/api/terminal-inhalte': [] };
      const page = await start(path, { size: 'handy', overrides });
      return { page, where: await page.evaluate(() => location.pathname + location.hash) };
    };
    const { page, where } = await shown('/', true);
    assert.equal(where, '/terminal#/de');
    assert.equal(await page.evaluate(() => document.documentElement.clientWidth), 1080);
    const logo = await page.locator('footer').getByAltText('T-Wolf.it').boundingBox();
    const ground = await page.evaluate(() => ({ breite: document.documentElement.clientWidth, hoehe: document.documentElement.clientHeight }));
    assert.ok(logo.x > 0 && logo.x + logo.width < ground.breite && logo.y + logo.height < ground.hoehe, 'Das Logo ist angeschnitten');
    assert.equal((await shown('/de', true)).where, '/de');
    assert.equal((await shown('/de/wetter?q', true)).where, '/de/wetter');
    assert.equal((await shown('/', false)).where, '/de');
  },

  'Startseite in niedrigen Fenstern: Das Bild endet über der Bergkette, das Logo steht frei': async (start) => {
    const page = await start('/de');
    for (const [width, height] of [[1366, 641], [1280, 585], [1440, 789], [820, 1180], [768, 954], [1920, 1080]]) {
      await page.setViewportSize({ width, height });
      await page.waitForTimeout(500);
      const { bild, boden, logo, kachel } = await page.evaluate(() => {
        const box = (selector) => document.querySelector(selector).getBoundingClientRect().toJSON();
        return { bild: box('.himmel .bild'), boden: box('.boden'), logo: box('footer img[alt="T-Wolf.it"]'), kachel: box('.kacheln') };
      });
      const size = `${width} × ${height}`;
      assert.ok(bild.bottom <= boden.top + 1, `${size}: Das Bild reicht ${Math.round(bild.bottom - boden.top)} Pixel in den Boden`);
      const free = logo.height * 0.84;
      assert.ok(logo.top - kachel.bottom >= free && height - logo.bottom >= free && width - logo.right >= free, `${size}: Um das Logo ist zu wenig frei`);
    }
  },

  'Handy, Seitenwechsel: Titel, Fokus und Rollposition stimmen, die Inhalte kommen nur einmal': async (start) => {
    const fetched = [];
    const page = await start('/de/wandern', { size: 'handy', before: (page) => page.on('request', (request) => request.url().includes('/inhalte/') && fetched.push(request.url())) });
    const now = () => page.evaluate(() => ({ titel: document.title, fokus: document.activeElement.tagName, oben: Math.round(scrollY) }));
    assert.deepEqual(await now(), { titel: 'Wandern · Berghotel Muster', fokus: 'BODY', oben: 0 });
    assert.equal(await page.locator('.erst').count(), 0, 'Der feste Inhalt steht noch da');
    const tour = page.locator('main a[href="/de/wandern/plimaschlucht"]').last();
    await tour.scrollIntoViewIfNeeded();
    const { oben } = await now();
    assert.ok(oben > 0);
    await tour.tap();
    await page.waitForTimeout(300);
    assert.deepEqual(await now(), { titel: 'Plima-Schluchtenweg · Wandern · Berghotel Muster', fokus: 'H1', oben: 0 });
    await page.goBack();
    await page.waitForTimeout(300);
    assert.deepEqual(await now(), { titel: 'Wandern · Berghotel Muster', fokus: 'H1', oben });
    assert.equal(fetched.length, 1);
  },

  'Handy, Karte auf langsamer Leitung: Die beschriftete Skizze weicht erst, wenn es etwas zu sehen gibt': async (start) => {
    /** Öffnet eine Tour, fünf Sekunden nachdem die Karte angelegt ist. `files` kommen erst mit `arrive`, oder nie. */
    const open = async (files, lost = false) => {
      let arrive;
      const arrived = new Promise((done) => { arrive = done; });
      const before = async (page) => {
        await inPieces(page);
        await page.route(files, async (route) => {
          // Ohne den Anfang der großen Dateien gäbe es gar keine Karte.
          if (route.request().headers().range?.startsWith('bytes=0-')) return route.fallback();
          if (lost) return route.abort();
          await arrived;
          return route.fallback();
        });
      };
      const page = await start('/de', { size: 'handy', quiet: true, before });
      await page.goto(new URL('/de/wandern/schneeschuhrunde-lyfialm', page.url()).href);
      await page.locator('.maplibregl-canvas').waitFor({ state: 'attached' });
      await pass(page, 5);
      return { page, arrive, sketch: page.locator('.skizze .name', { hasText: 'Lyfialm' }), map: page.locator('.karte[data-bereit]') };
    };
    // Ohne Kacheln oder ohne Schrift wäre die Karte ein Strich ohne Namen.
    for (const files of ['**/karten/**', '**/karten/schrift/**']) {
      const { page, arrive, sketch, map } = await open(files);
      assert.ok((await sketch.isVisible()) && (await map.count()) === 0, `Die Skizze ist zu früh weg: ${files}`);
      arrive();
      await sketch.waitFor({ state: 'detached' });
      assert.ok(await page.getByRole('button', { name: 'Näher heran' }).isVisible());
    }
    // Fehlen nur Hütten und Gipfel, füllt sich die Karte vor den Augen des Gastes.
    const { arrive, sketch, map } = await open('**/karten/punkte.json');
    await sketch.waitFor({ state: 'detached' });
    assert.equal(await map.getAttribute('data-bereit'), 'teilweise');
    arrive();
    await map.and(map.page().locator('[data-bereit="vollstaendig"]')).waitFor();
    // Kommt gar nichts, meldet sich MapLibre trotzdem fertig.
    const nothing = await open('**/karten/**', true);
    await nothing.page.waitForTimeout(1500);
    assert.ok((await nothing.sketch.isVisible()) && (await nothing.map.count()) === 0, 'Ohne eine einzige Kachel ist die Skizze weg');
  },

  'Handy, Schneeschuhrunde: Wer Schneeschuhe leihen will, kann gleich anrufen': async (start) => {
    // Im nächsten Winter ist der Hinweis auf die geführten Wanderungen von 2026/27 weg, der Verleih bleibt.
    for (const time of ['2026-12-23T11:45:00+01:00', '2027-12-28T11:45:00+01:00']) {
      const page = await start('/de/wandern/schneeschuhrunde-lyfialm', { size: 'handy', time });
      const rental = page.locator('li, p', { hasText: 'Schneeschuhe verleiht der Gasthof Stallwies' }).last();
      assert.equal(await rental.getByRole('link').getAttribute('href'), 'tel:+390473744552', time);
    }
  },

  'Handy, Guest Pass: Der Flyer der Saison steht in der Sprache des Gastes da und nach ihr nicht mehr': async (start) => {
    const flyer = (page) => page.getByRole('main').getByRole('link', { name: 'PDF' });
    for (const lang of ['de', 'it', 'en']) {
      const page = await start(`/${lang}/guestpass`, { size: 'handy' });
      assert.match(await flyer(page).getAttribute('href'), new RegExp(`winter-2026-2027-${lang}\\.pdf$`));
    }
    const later = await start('/de/guestpass', { size: 'handy', time: '2027-04-28T11:45:00+02:00' });
    assert.ok(await later.getByRole('link', { name: 'Fahrplanauskunft südtirolmobil' }).isVisible());
    assert.equal(await flyer(later).count(), 0, 'Der alte Flyer steht noch da');
  },

  'Handy, Sprache ohne Netz gewählt: Alles bleibt in der alten, mit dem Netz kommt die neue von selbst': async (start) => {
    const page = await start('/de/haus', { size: 'handy', quiet: true });
    const shown = () => page.evaluate(() => [document.documentElement.lang, document.querySelector('.zurueck').innerText, document.querySelector('.sprachen [aria-current]').lang]);
    await page.context().setOffline(true);
    await page.getByRole('link', { name: 'Italiano' }).tap();
    const notice = page.getByText('Die Seite lässt sich gerade nicht laden.');
    await notice.waitFor();
    assert.deepEqual(await shown(), ['de', 'Alle Themen', 'de']);
    await page.context().setOffline(false);
    await notice.waitFor({ state: 'detached' });
    assert.deepEqual(await shown(), ['it', 'Tutti i temi', 'it']);
  },

  'Handy mit doppelter Schriftgröße: Alles passt in die Breite, und kein Wort zerfällt in Buchstaben': async (start) => {
    // Auf der Startseite passt jedes Wort in eine Zeile. Sonst darf ein langes umbrechen, am Handy trennt es der Browser nach Silben.
    for (const [path, lines] of [['/de', 1], ['/it', 1], ['/en', 1], ['/de/fahrplaene', 2], ['/de/fahrplaene/hinweise', 2], ['/de/sehenswertes', 2]]) {
      const page = await start(path, { size: 'handyklein' });
      const devtools = await page.context().newCDPSession(page);
      await devtools.send('Page.enable');
      await devtools.send('Page.setFontSizes', { fontSizes: { standard: 32 } });
      await page.waitForTimeout(200);
      const { size, width, torn } = await page.evaluate((most) => {
        const words = [];
        const texts = document.createTreeWalker(document.querySelector('main'), NodeFilter.SHOW_TEXT);
        for (let node = texts.nextNode(); node; node = texts.nextNode()) {
          for (const { 0: word, index } of node.data.matchAll(/[\p{L}]+/gu)) {
            const range = document.createRange();
            range.setStart(node, index);
            range.setEnd(node, index + word.length);
            if (new Set([...range.getClientRects()].map((box) => Math.round(box.top))).size > most) words.push(word);
          }
        }
        return { size: parseFloat(getComputedStyle(document.documentElement).fontSize), width: document.documentElement.scrollWidth, torn: words };
      }, lines);
      assert.ok(size > 22, `Die große Schrift kommt nicht an: ${size}`);
      assert.equal(width, 320, path);
      assert.deepEqual(torn, [], path);
      await page.setViewportSize({ width: 1, height: 640 });
      assert.equal(await page.evaluate(() => getComputedStyle(document.documentElement).fontSize), '16px', 'Die Schrift schrumpft mit dem Fenster auf nichts');
    }
  },

  'Handy, unbrauchbare Antworten: Jede Seite steht, es fehlt nur, was live ist': async (start) => {
    for (const path of ['/de', '/de/wetter', '/de/wandern', '/de/wandern/plimaschlucht', '/de/fahrplaene', '/de/fahrplaene/st-martin', '/de/verkehr/panne']) {
      const uncaught = [];
      const page = await start(path, { size: 'handy', quiet: true, overrides: BROKEN, before: (page) => page.on('pageerror', (error) => uncaught.push(error.message)) });
      assert.ok(await page.locator('h1').isVisible(), path);
      assert.equal(await page.getByText('Die Seite lässt sich gerade nicht laden.').count(), 0, path);
      assert.deepEqual(uncaught, [], path);
    }
  },

  'Terminal, unbrauchbare Antworten: Auf jeder Seite steht, was nicht live ist': async (start) => {
    const pages = [
      ['/de/verkehr', 3, 'Notruf'], ['/de/verkehr/weitere', 3, 'Notruf'], ['/de/verkehr/panne', 3, 'Pannenhilfe (ACI)'],
      ['/de/fahrplaene', 6, 'So kommen Sie hin'], ['/de/fahrplaene/hinweise', 6, 'Letzter Bus zurück'], ['/de/fahrplaene/st-martin', 6, 'Fährt heute laut Fahrplan'],
      ['/de/wetter', 4, 'Das Wetter lässt sich gerade nicht abrufen.'], ['/de/wetter/lawinen', 4, 'keinen gültigen Lawinenbericht'], ['/de/wetter/webcam', 4, 'Im Moment gibt es kein Bild.'],
    ];
    for (const [path, cards, fixed] of pages) {
      const uncaught = [];
      const page = await start(path, { quiet: true, overrides: BROKEN, before: (page) => page.on('pageerror', (error) => uncaught.push(error.message)) });
      assert.ok(await page.locator('main').getByText(fixed).first().isVisible(), `${path}: „${fixed}“ fehlt`);
      assert.equal(await page.locator('.auswahlreihe .karte').count(), cards, path);
      assert.deepEqual(uncaught, [], path);
    }
  },

  'Eine unbrauchbare Stufe im Lawinenbericht kostet auf der Startseite höchstens eine Zeile': async (start) => {
    const uncaught = [];
    const page = await start('/de', {
      quiet: true,
      before: async (page) => {
        page.on('pageerror', (error) => uncaught.push(error.message));
        await alter(page, '/api/wetter', ({ daten }) => daten.lawinen.stufen.push(null));
      },
    });
    assert.equal(await page.locator('.kachel').count(), 10);
    assert.deepEqual(uncaught, []);
  },

  'Unbrauchbare Antworten: Kacheln und Bedienung bleiben': async (start) => {
    const page = await start('/de', { quiet: true, overrides: BROKEN });
    assert.equal(await page.locator('.kachel').count(), 10);
    await page.locator('.kachel', { hasText: 'Unser Haus' }).tap();
    await page.waitForTimeout(200);
    assert.equal(await address(page), '#/de/haus');
    await pass(page, 185);
    await page.touchscreen.tap(960, 540);
    await page.waitForTimeout(200);
    assert.equal(await page.locator('.kachel').count(), 10, 'nach dem Ruhezustand fehlt die Startseite');
  },

  'Antworten werden unbrauchbar, während die Seite offen ist: Die nächste steht sofort ganz da, und Start führt zu allen Kacheln': async (start) => {
    const [today, later] = ['/de/veranstaltungen', '/de/veranstaltungen/spaeter'];
    for (const [path, next, part] of [[today], [later], [today, '/de/haus', '.auswahlreihe .karte'], [later, '/de/fernsehen', 'nav [aria-label="Ganzer Bildschirm"]']]) {
      const { page, spoil, uncaught } = await spoilable(start, path, { ...open24, zeitlimitSekunden: 900 });
      assert.ok((await page.locator('.auswahlreihe .karte').count()) > 1, path);
      spoil();
      await pass(page, 185);
      assert.ok(await page.getByText('Die Inhalte lassen sich gerade nicht laden.').isVisible(), `${path} ist nicht gescheitert`);
      if (next) {
        await page.evaluate((hash) => { location.hash = hash; }, next);
        await settled(page);
        assert.equal(await page.getByText('Die Inhalte lassen sich gerade nicht laden.').count(), 0, `${path}: ${next} steht nicht sofort da`);
        await go(page, next);
        assert.ok(await page.locator(part).first().isVisible(), `${path}: Auf ${next} fehlt ${part}`);
      }
      await page.getByRole('button', { name: 'Start', exact: true }).tap();
      await settled(page);
      assert.equal(await page.locator('.kachel').count(), 10, path);
      await page.locator('.kachel', { hasText: 'Fahrpläne' }).tap();
      await settled(page);
      assert.equal(await page.locator('.auswahlreihe .karte').count(), 6, path);
      await page.getByRole('button', { name: 'Zurück', exact: true }).tap();
      await settled(page);
      assert.equal(await address(page), '#/de', path);
      assert.deepEqual(uncaught, [], path);
    }
  },

  'Scheitert nur die Auswahl einer Seite, steht die der nächsten sofort da': async (start) => {
    const spoil = ({ daten }) => daten.stunden.forEach((hour) => { hour.beschreibung = 5; });
    const page = await start('/de/haus', { quiet: true, before: (page) => alter(page, '/api/wetter', spoil) });
    await go(page, '/de/wetter');
    assert.ok(await page.locator('main').getByText('Gemessen um').isVisible());
    assert.equal(await page.locator('.auswahlreihe').count(), 0, 'Von der gescheiterten Auswahl steht noch etwas da');
    await go(page, '/de/haus');
    assert.ok(await page.locator('.auswahlreihe .karte').first().isVisible());
  },

  'Antworten werden im Ruhezustand unbrauchbar: Er bleibt, und die Berührung weckt wie sonst': async (start) => {
    for (const ruhezustand of ['fernsehen', 'bilder']) {
      const { page, spoil, uncaught } = await spoilable(start, '/de', { ...open24, ruhezustand });
      await pass(page, 185);
      spoil();
      await pass(page, 185);
      assert.ok(await page.locator('.ruhe').getByAltText('Berghotel Muster').isVisible(), ruhezustand);
      await page.touchscreen.tap(960, 540);
      await page.locator('.ruhe').waitFor({ state: 'detached' });
      assert.equal(await page.locator('.kachel').count(), 10, ruhezustand);
      assert.deepEqual(uncaught, [], ruhezustand);
    }
  },

  'Auswahlreihe: Wechselt man innerhalb eines Themas, bleibt sie dieselbe und dort, wo sie steht': async (start) => {
    const page = await start('/de/fahrplaene', { size: 'tablet' });
    const strip = page.locator('.auswahlreihe .rahmen');
    await page.getByRole('button', { name: 'Weiter nach rechts' }).tap();
    await settled(page);
    await strip.evaluate((element) => { window.reihe = element; });
    const before = await strip.evaluate((element) => { element.addEventListener('scroll', () => { window.links = Math.min(window.links ?? Infinity, element.scrollLeft); }); return element.scrollLeft; });
    assert.ok(before > 100, 'Die Reihe rollt nicht');
    await page.locator('.auswahlreihe .karte').last().tap();
    await settled(page);
    assert.equal(await address(page), '#/de/fahrplaene/tarscher-alm');
    assert.ok(await strip.evaluate((element, stood) => element === window.reihe && (window.links ?? stood) >= stood - 1, before), 'Die Reihe ist neu entstanden oder zurückgesprungen');
  },

  'Unbrauchbare Antworten: Am Terminal bleiben alle Touren da': async (start) => {
    const cards = (page) => page.locator('.auswahlreihe .karte');
    const usual = await cards(await start('/de/wandern')).count();
    assert.ok(usual > 0);
    const halfReport = { '/api/wetter': broken({ ...weather.daten, lawinen: { ...weather.daten.lawinen, stufen: null } }) };
    for (const overrides of [BROKEN, halfReport]) {
      const page = await start('/de/wandern', { quiet: true, overrides });
      assert.equal(await cards(page).count(), usual);
      assert.ok(await page.getByText('keinen gültigen Lawinenbericht').isVisible(), 'Es fehlt, dass es keinen Lawinenbericht gibt');
      await go(page, '/de/wandern/schneeschuhrunde-lyfialm');
      assert.ok(await page.getByRole('heading', { name: 'Schneeschuhrunde zur Lyfialm' }).isVisible());
    }
  },

  'Doppeltipp auf jede Kachel, Mitte und Beschriftung: Ihr Thema öffnet sich und nichts dahinter': async (start) => {
    const page = await start('/de');
    const touch = await fingers(page);
    const opened = { mitte: [], beschriftung: [] };
    for (let i = 0; i < 10; i += 1) {
      const tile = page.locator('.kachel').nth(i);
      for (const [where, target] of [['mitte', tile], ['beschriftung', tile.locator('.titel')]]) {
        await touch.rapid(await middle(target));
        await settled(page);
        opened[where].push(await address(page));
        await go(page, '/de');
      }
    }
    assert.deepEqual(opened.mitte.filter((hash) => !/^#\/de\/\w+$/.test(hash)), []);
    assert.equal(new Set(opened.mitte).size, 10);
    assert.deepEqual(opened.beschriftung, opened.mitte);
  },

  'Doppelklick mit der Maus: Er zählt einmal, bei der Lautstärke zweimal': async (start) => {
    const page = await start('/de');
    const twice = async (locator) => {
      const { x, y } = await middle(locator);
      await page.mouse.dblclick(x, y, { delay: 40 });
      await page.waitForTimeout(300);
    };
    for (const [tile, path] of [['Fahrpläne', 'fahrplaene'], ['Unser Haus', 'haus'], ['Verkehr', 'verkehr']]) {
      await twice(page.locator('.kachel', { hasText: tile }));
      assert.equal(await address(page), `#/de/${path}`);
      await go(page, '/de');
    }
    await go(page, '/de/fernsehen');
    const volume = () => page.evaluate(() => document.querySelector('video').volume);
    const before = await volume();
    await twice(page.getByRole('button', { name: 'Leiser' }));
    const down = before - (await volume());
    await page.getByRole('button', { name: 'Lauter' }).click();
    assert.ok(Math.abs(down - 2 * ((await volume()) - before + down)) < 0.01, 'Zweimal leiser und einmal lauter passen nicht zusammen');
  },

  'Doppeltipp auf Start, Zurück und Weiterlesen wirkt einmal': async (start) => {
    const page = await start('/de');
    const touch = await fingers(page);
    const twice = async (name) => {
      await touch.rapid(await middle(page.getByRole('button', { name, exact: true })));
      await settled(page);
      return address(page);
    };
    await go(page, '/de/veranstaltungen');
    assert.equal(await twice('Start'), '#/de');
    await page.locator('.kachel', { hasText: 'Wandern' }).tap();
    await settled(page);
    await page.locator('.auswahlreihe .karte').first().tap();
    await settled(page);
    assert.match(await address(page), /^#\/de\/wandern\/./);
    assert.equal(await twice('Zurück'), '#/de/wandern');
    assert.equal(await twice('Zurück'), '#/de');

    /** So weit blättert die Liste, wenn jemand so oft auf „Weiterlesen“ tippt. */
    const read = async (times) => {
      await go(page, '/de');
      await go(page, '/de/veranstaltungen/spaeter');
      const stands = page.evaluate(() => new Promise((done) => {
        addEventListener('scrollend', ({ target }) => target.matches('.haupt .rahmen') && done(Math.round(target.scrollTop)), { capture: true });
      }));
      await touch.rapid(await middle(page.getByRole('button', { name: 'Weiterlesen' })), times);
      return stands;
    };
    const once = await read(1);
    assert.ok(once > 0, 'Die Liste blättert nicht');
    assert.equal(await read(2), once);
  },

  'Doppeltipp weckt nur, aus dem Ruhezustand wie aus der Nacht': async (start) => {
    for (const [screen, options] of [['.ruhe', {}], ['.nacht', { time: '2026-12-23T23:00:00+01:00', overrides: { '/api/konfiguration': openDaytime } }]]) {
      const page = await start('/de', options);
      const tile = await middle(page.locator('.kachel').first());
      await pass(page, 185);
      assert.ok(await page.locator(screen).isVisible(), `${screen} fehlt`);
      await (await fingers(page)).rapid(tile);
      await page.locator(screen).waitFor({ state: 'detached' });
      await settled(page);
      assert.equal(await address(page), '#/de', `${screen}: Der zweite Tipp hat eine Kachel geöffnet`);
    }
  },

  'Schnell hintereinander zählt bei Lautstärke, Kartenzoom und Bilderpfeil jeder Tipp, bei „Ton aus“ nur der erste': async (start) => {
    const page = await start('/de/fernsehen');
    const touch = await fingers(page);
    const rapid = async (name, times) => {
      await touch.rapid(await middle(page.getByRole('button', { name, exact: true })), times);
      await page.waitForTimeout(500);
    };
    const level = () => page.locator('.pegel .an').count();
    const before = await level();
    await rapid('Leiser', 2);
    assert.equal(await level(), before - 2, 'Leiser');
    await rapid('Lauter', 3);
    assert.equal(await level(), before + 1, 'Lauter');
    await settled(page);
    await rapid('Ton aus', 2);
    assert.ok(await page.evaluate(() => document.querySelector('video').muted), 'Der zweite Tipp hat den Ton wieder eingeschaltet');

    await go(page, '/de/zimmer');
    await rapid('Nächstes Bild', 2);
    const picture = () => page.locator('.galerie .vorschau [aria-current="true"]').getAttribute('aria-label');
    for (let i = 0; i < 20 && !(await picture()).startsWith('Bild 3 '); i += 1) await page.waitForTimeout(250);
    assert.match(await picture(), /^Bild 3 /, 'Der Bilderpfeil lässt Tipps aus');

    await go(page, '/de/wandern');
    await page.locator('.karte[data-bereit]').waitFor();
    /** Abstand zweier Nummern auf der Karte. Mit jeder Zoomstufe verdoppelt er sich ungefähr. */
    const gap = () => page.evaluate(() => { const [a, b] = [...document.querySelectorAll('.nummer')].map((number) => number.getBoundingClientRect()); return Math.hypot(a.x - b.x, a.y - b.y); });
    const far = await gap();
    await rapid('Näher heran', 3);
    for (let i = 0; i < 20 && (await gap()) < far * 4; i += 1) await page.waitForTimeout(250);
    assert.ok((await gap()) > far * 4, 'Die Karte lässt Tipps aus');
  },

  'Neben einer aufliegenden Hand zählt ein Tipp, von zwei Fingern zugleich der erste': async (start) => {
    const page = await start('/de');
    const touch = await fingers(page);
    const [hiking, cycling] = await Promise.all(['Wandern', 'Radfahren'].map((name) => middle(page.locator('.kachel', { hasText: name }))));
    const hand = { x: 1300, y: 1058, id: 1, radiusX: 30, radiusY: 30 }; // unten neben den Verweisen, wo es nichts anzutippen gibt
    await touch.down(hand);
    await touch.wait(300);
    await touch.down(hand, { ...hiking, id: 2 });
    await touch.wait(60);
    await touch.up({ ...hiking, id: 2 });
    await settled(page);
    assert.equal(await address(page), '#/de/wandern', 'Die Hand sperrt den Finger');
    await touch.up();
    await settled(page);
    assert.equal(await address(page), '#/de/wandern', 'Das Abheben der Hand hat etwas ausgelöst');

    await go(page, '/de');
    await touch.down({ ...cycling, id: 1 });
    await touch.wait(40);
    await touch.down({ ...cycling, id: 1 }, { ...hiking, id: 2 });
    await touch.wait(60);
    await touch.up({ ...hiking, id: 2 });
    await touch.up();
    await settled(page);
    assert.equal(await address(page), '#/de/radfahren');
  },

  'Finger rutscht bei 4K um 20 Pixel: Kachel und Zeile zählen den Tipp, beim Rollen löst er nichts aus': async (start) => {
    const page = await start('/de', { size: '4k' });
    const touch = await fingers(page);
    const slide = async (locator, dx, dy) => {
      await touch.slide(await middle(locator), dx, dy);
      await settled(page);
      return address(page);
    };
    assert.equal(await slide(page.locator('.kachel', { hasText: 'Sehenswertes' }), 20, 0), '#/de/sehenswertes');
    const card = page.locator('.auswahlreihe .karte').nth(3);
    assert.equal(await slide(card, -20, 0), '#/de/sehenswertes', 'Die Auswahlreihe ist ein wenig gerollt');
    assert.equal(await slide(card, -1500, 0), '#/de/sehenswertes', 'Die Auswahlreihe ist gerollt');
    assert.ok((await page.locator('.auswahlreihe .rahmen').evaluate((element) => element.scrollLeft)) > 0, 'Die Auswahlreihe rollt nicht');

    await go(page, '/de/veranstaltungen/spaeter');
    const row = page.locator('article li button').nth(2);
    assert.equal(await slide(row, 0, -20), '#/de/veranstaltungen/spaeter', 'Die Liste ist ein wenig gerollt');
    assert.equal(await slide(row, 0, -200), '#/de/veranstaltungen/spaeter', 'Die Liste ist gerollt');
    assert.ok((await scrolled(page)) > 0, 'Die Liste rollt nicht');
    await scroll(page, 0);
    assert.notEqual(await slide(row, 20, 0), '#/de/veranstaltungen/spaeter', 'quer zur Liste');
  },

  'Langer Druck öffnet eine Kachel, hält der Finger aber eine gleitende Liste an, öffnet er nichts': async (start) => {
    const page = await start('/de/veranstaltungen/spaeter');
    const touch = await fingers(page);
    const row = await middle(page.locator('article li button').nth(3));
    const swipe = () => touch.slide(row, 0, -200, 0);
    await swipe();
    const end = await rested(page); // So weit gleitet sie, wenn niemand sie anhält.
    await page.evaluate(() => addEventListener('touchstart', ({ target }) => { window.ziel = target.closest('button'); }, true));
    for (let held = 0, tries = 0; held < 3; tries += 1) {
      assert.ok(tries < 15, 'Der Finger trifft die Liste nie, solange sie gleitet');
      await scroll(page, 0);
      await swipe();
      await touch.wait(50 + 100 * (tries % 5));
      await touch.down(row);
      await touch.wait(900);
      const gliding = (await scrolled(page)) < end;
      const sameRow = await page.evaluate(({ x, y }) => window.ziel?.contains(document.elementFromPoint(x, y)), row);
      await touch.up();
      await settled(page);
      // Auf einem beschäftigten Rechner ruhte sie vielleicht schon. Dann galt der Druck der Zeile.
      if (gliding) assert.equal(await address(page), '#/de/veranstaltungen/spaeter');
      else await go(page, '/de/veranstaltungen/spaeter');
      // Lag er zwischen den Zeilen oder ist beim Anhalten eine andere darunter gerückt, öffnet auch ein fehlerhaftes Programm nichts.
      if (gliding && sameRow) held += 1;
    }
    await go(page, '/de');
    await touch.hold(await middle(page.locator('.kachel', { hasText: 'Wandern' })), 900);
    await settled(page);
    assert.equal(await address(page), '#/de/wandern');
  },

  'Sprachwechsel mitten im Text: Die Stelle bleibt stehen, auch wenn die Liste erst nachkommt': async (start) => {
    const slowly = (page) =>
      page.route(/\/api\/veranstaltungen\?.*sprache=it/, async (route) => {
        await new Promise((done) => setTimeout(done, 1500));
        await route.fallback();
      });
    for (const path of ['wandern/winterspaziergang-schmelz', 'wetter/lawinen', 'veranstaltungen/spaeter']) {
      const page = await start(`/de/${path}`, { size: 'tablet', before: slowly });
      await scroll(page, 400);
      await page.getByRole('navigation').getByRole('button', { name: 'Italiano' }).tap();
      await page.waitForTimeout(2500);
      assert.equal(await address(page), `#/it/${path}`);
      // Auf zwei Zeilen genau: Ist die Übersetzung weiter oben länger, hält der Browser lieber den Absatz fest.
      const top = await scrolled(page);
      assert.ok(Math.abs(top - 400) < 80, `${path}: ${top} statt 400`);
    }
  },

  'Zurück in eine lange Liste: wieder an derselben Stelle, der nächste Gast beginnt oben': async (start) => {
    const visit = async (page, row) => {
      const before = await scrolled(page);
      await page.locator('article li button').nth(row).tap();
      await settled(page);
      assert.match(await address(page), /^#\/de\/veranstaltungen\/(?!spaeter)/);
      await page.getByRole('button', { name: 'Zurück' }).tap();
      await grounded(page);
      assert.equal(await address(page), '#/de/veranstaltungen/spaeter');
      assert.equal(await scrolled(page), before);
    };
    // Hochkant ist der Boden unter einem Termin niedriger. Bis er wieder oben ist, reicht die Liste nicht so weit.
    const upright = await start('/de/veranstaltungen/spaeter', { size: 'hoch' });
    await scroll(upright, await upright.locator('.haupt .rahmen').evaluate((element) => element.scrollHeight - element.clientHeight));
    await visit(upright, -1);

    const page = await start('/de/veranstaltungen/spaeter');
    await scroll(page, 600);
    await visit(page, 8);
    await pass(page, 95);
    assert.equal(await address(page), '#/de');
    await page.locator('.kachel', { hasText: 'Veranstaltungen' }).tap();
    await settled(page);
    await page.locator('.auswahlreihe .karte', { hasText: 'Später' }).tap();
    await settled(page);
    assert.equal(await address(page), '#/de/veranstaltungen/spaeter');
    assert.equal(await scrolled(page), 0);
  },

  'Startseite auf Italienisch oder Englisch: Der Hinweis erscheint in jeder Größe und verdeckt keine Kachel': async (start) => {
    const text = { it: 'lo schermo torna in tedesco', en: 'The screen returns to German' };
    for (const [size, lang] of [['tv', 'it'], ['zoll15', 'en'], ['tablet', 'it'], ['hoch', 'en']]) {
      const page = await start(`/${lang}`, { size });
      const notice = page.getByText(text[lang]);
      await pass(page, 75);
      assert.ok(await notice.isVisible(), `Hinweis fehlt: ${size} ${lang}`);
      assert.equal(await covers(notice, '.kachel'), 0, `Der Hinweis verdeckt Kacheln: ${size} ${lang}`);
      await page.touchscreen.tap(...Object.values(await middle(notice)));
      await notice.waitFor({ state: 'detached' });
      assert.equal(await address(page), `#/${lang}`);
      await pass(page, 95);
      assert.equal(await address(page), '#/de');
    }
  },

  'Alter Stand auf der Startseite: Er steht bei Terminen und Verkehr, eine Sperre bleibt rot, und die Seilbahn gilt nicht mehr als geschlossen': async (start) => {
    const outdated = (change) => (answer) => {
      Object.assign(answer, { stand: '2026-12-22T21:05:00+01:00', veraltet: true });
      change?.(answer.daten);
    };
    const before = async (page) => {
      await alter(page, '/api/veranstaltungen', outdated());
      await alter(page, '/api/verkehr', outdated((reports) => { reports.find(({ gebiet }) => gebiet === 'martell').schwere = 3; }));
      await alter(page, '/api/bahnen', outdated((lifts) => { lifts.find(({ id }) => id === 'st-martin').offen = false; }));
    };
    const texts = {
      de: ['Stand Di 22.12., 21:05, Verbindung unterbrochen', 'Straße gesperrt, Stand Di 22.12.', 'Bus, Bahn und Seilbahnen'],
      it: ['Dati del mar 22/12, 21:05, collegamento interrotto', 'Strada chiusa, dati del mar 22/12', 'Autobus, treni e funivie'],
      en: ['As of Tue 22 Dec, 21:05, connection lost', 'Road closed, as of Tue 22 Dec', 'Departures and cable cars'],
    };
    for (const size of ['tv', 'zoll15', 'tablet', 'hoch']) {
      for (const [lang, [events, closed, lifts]] of Object.entries(texts)) {
        const page = await start(`/${lang}`, { size, before });
        const line = (locator) => locator.innerText().then((text) => text.replace(/\s+/g, ' '));
        // Kleine Geräte quer zeigen von den Terminen nur die Zahl auf der Kachel.
        if (['tv', 'hoch'].includes(size)) assert.equal(await line(page.locator('.himmel .heute .gestoert')), events);
        assert.equal(await line(page.locator('.kachel .alert')), closed);
        assert.ok(await page.locator('.kachel').getByText(lifts, { exact: true }).isVisible(), `${size} ${lang}: „${lifts}“ fehlt`);
        assert.deepEqual(await inspect(page, false), [], `${size} ${lang}`);
      }
    }
  },

  'Startseite: Weder ein alter Stand noch verspätete Busse nehmen den Terminen und dem längsten Hinweis den Platz': async (start) => {
    const late = (departure) => {
      const expected = new Date(new Date(departure.geplant).getTime() + 7 * 60_000).toISOString();
      Object.assign(departure, { verspaetung: 7, erwartet: expected });
    };
    for (const size of ['tv', 'zoll15', 'tablet', 'hoch']) {
      for (const lang of ['de', 'it', 'en']) {
        let down = true;
        const before = async (page) => {
          for (const api of ['wetter', 'abfahrten', 'veranstaltungen']) {
            await alter(page, `/api/${api}`, (answer) => {
              if (down) Object.assign(answer, { stand: '2026-12-22T21:05:00+01:00', veraltet: true });
              if (api === 'abfahrten') answer.daten.abfahrten.forEach(late);
            });
          }
        };
        const page = await start(`/${lang}`, { size, before, overrides: { '/api/hinweis': LONGEST_NOTE } });
        const check = async (stale) => {
          const where = `${size} ${lang}, ${stale ? 'ohne' : 'wieder mit'} Verbindung`;
          for (const part of ['.wetter', '.abfahrten']) assert.equal(await page.locator(`.himmel ${part} .gestoert`).isVisible(), stale, `${where}: Stand in ${part}`);
          assert.ok(await page.locator('.himmel .abfahrten li').first().isVisible(), `${where}: keine Abfahrt`);
          assert.deepEqual(await inspect(page, false), [], where);
          const below = await page.evaluate(() => {
            const bottoms = [...document.querySelectorAll('.himmel .heute li, .himmel .hinweis p')].map((element) => element.getBoundingClientRect()).filter(({ height }) => height > 0).map(({ bottom }) => bottom);
            return (Math.max(...bottoms) - document.querySelector('.himmel').getBoundingClientRect().bottom) / parseFloat(getComputedStyle(document.documentElement).fontSize);
          });
          assert.ok(below < 2, `${where}: ${below.toFixed(1)} rem unter dem Himmel, ab zwei beginnt die Bergkette`);
        };
        await check(true);
        down = false;
        await pass(page, 65); // Nach einem alten Stand fragt die Seite jede Minute nach.
        await check(false);
        assert.ok(await page.locator('.himmel .wetter ol').isVisible(), `${size} ${lang}: Die nächsten Tage fehlen noch immer`);
      }
    }
  },

  'Weniger Bewegung eingestellt: Es gibt keine Übergänge, und der Boden steht nach einem Wechsel sofort': async (start) => {
    const page = await start('/de', { size: 'tablet' });
    await page.emulateMedia({ reducedMotion: 'reduce' });
    const [height, moving] = await page.evaluate(() => new Promise((done) => {
      // Der Beobachter meldet sich, bevor der Browser das nächste Bild zeichnet.
      new MutationObserver((_, observer) => {
        const ground = document.querySelector('.boden.auswahl');
        if (!ground) return;
        observer.disconnect();
        done([ground.getBoundingClientRect().height, document.getAnimations().filter((one) => one instanceof CSSTransition).length]);
      }).observe(document.body, { attributes: true, childList: true, subtree: true });
      location.hash = '#/de/haus/hunde';
    }));
    await settled(page);
    assert.equal(height, (await page.locator('.boden.auswahl').boundingBox()).height, 'Der Boden steht nicht sofort');
    assert.equal(moving, 0, 'Es laufen Übergänge');
    assert.deepEqual(await inspect(page, false), []);
  },

  'Startseite: Neben einem langen Titel fällt zuerst die Gemeinde weg, erst dann der ganze Ort': async (start) => {
    for (const [title, expected] of [['Escursione', 'Hotel Waldheim, Martello'], [undefined, 'Hotel Waldheim'], ['Escursione guidata con le ciaspole nella Val Martello, pranzo in malga', '']]) {
      const before = (page) => alter(page, '/api/veranstaltungen', (answer) => {
        const hike = answer.daten.find(({ ort }) => ort === 'Hotel Waldheim');
        hike.titel = title ?? hike.titel;
        // Neben einem Hinweis ist nur für zwei Platz, und was schon begonnen hat, kommt nach allem anderen.
        answer.daten = [hike, answer.daten.find(({ ort, termine }) => ort !== hike.ort && termine[0].datum === '2026-12-23' && termine[0].von === '14:00')];
      });
      const page = await start('/it', { before, overrides: { '/api/hinweis': LONGEST_NOTE } });
      const place = page.locator('.heute li', { hasText: title ?? 'Escursione' }).locator('small');
      assert.equal((await place.isVisible()) ? await place.innerText() : '', expected, title);
      assert.deepEqual(await inspect(page, false), [], title);
    }
  },

  'Hinweis auf einer Themenseite: Karten und QR-Code bleiben in jeder Größe frei': async (start) => {
    for (const size of ['tv', 'zoll15', 'tablet', 'hoch']) {
      const page = await start('/de/wandern', { size });
      await page.touchscreen.tap(10, 10); // Die Karte lädt mitunter lange, und die Zeit zählt sonst ab dem Öffnen.
      await pass(page, 75);
      assert.equal(await covers(page.getByText('Diese Seite schließt'), '[aria-label^="QR-Code"], .auswahlreihe .karte'), 0, size);
    }
  },

  'Vorführung mit Zugangscode: Der QR-Code bringt ihn mit, und zum Abtippen steht er in jeder Größe ganz da': async (start) => {
    const overrides = { '/api/konfiguration': { ...open24, basisAdresse: 'https://vorschau.example' } };
    const access = 'mk4w-w7mh'; // m und w sind breit: Von tausend zufälligen Codes ist höchstens einer breiter.
    const folder = testFolder('infoterminal-qr-');
    const codes = [];
    const photograph = async (page, name, text) => {
      codes.push({ datei: `${name}.png`, seite: name, text });
      await page.getByRole('img', { name: /^QR-Code/ }).screenshot({ path: join(folder, `${name}.png`) });
    };
    try {
      for (const size of ['tv', 'zoll43', 'zoll24', 'zoll20', 'zoll15', 'tablet', 'hoch']) {
        const page = await start('/de/wandern', { size, overrides, access });
        for (const [lang, word] of [['de', 'Code'], ['it', 'codice'], ['en', 'code']]) {
          // Beim Guest Pass ist die Spalte über dem Kasten am vollsten.
          for (const topic of ['wandern', 'guestpass']) {
            await page.evaluate((hash) => { location.hash = hash; }, `/${lang}/${topic}`);
            await page.getByRole('img', { name: `QR-Code: vorschau.example/${lang}/${topic}` }).waitFor({ timeout: 10_000 });
            assert.ok(await page.getByText(`vorschau.example (${word} ${access})`).isVisible(), `${size}, ${lang}`);
            await settled(page);
            assert.deepEqual(await inspect(page, false), [], `${size}, ${lang}, ${topic}`);
            await photograph(page, `${size}-${lang}-${topic}`, `https://vorschau.example/${lang}/${topic}?q&zugang=${access}`);
          }
        }
      }
      const page = await start('/de/wandern', { overrides });
      assert.ok(await page.getByText('scannen oder öffnen: vorschau.example').isVisible());
      assert.equal(await page.getByText('(Code').count(), 0);
      await photograph(page, 'ohne', 'https://vorschau.example/de/wandern?q');
      assert.equal(readCodes(folder, codes) ?? '', '');
    } finally {
      rmSync(folder, { recursive: true, force: true });
    }
  },

  'Neue Fassung: Wer den Bildschirm gerade geweckt hat, liest ungestört, neu geladen wird im nächsten Ruhezustand': async (start) => {
    const page = await start('/de', { serviceWorkers: 'allow', before: (page) => page.addInitScript(fakeWorker) });
    await page.evaluate(() => { window.alt = true; });
    await page.touchscreen.tap(960, 60);
    await pass(page, 190);
    assert.ok(await page.locator('.ruhe').isVisible(), 'kein Ruhezustand');
    assert.ok(await page.evaluate(() => window.fassung.gefragt), 'Im Ruhezustand darf der neue Worker nicht übernehmen');
    await page.touchscreen.tap(960, 540);
    await settled(page);
    await page.locator('.kachel', { hasText: 'Unser Haus' }).tap();
    await page.evaluate(() => window.fassung.uebernimmt());
    await pass(page, 20);
    assert.deepEqual(await page.evaluate(() => [window.alt, location.hash]), [true, '#/de/haus']);
    await pass(page, 150);
    const reloaded = page.waitForEvent('domcontentloaded');
    await page.clock.runFor(20_000);
    await reloaded;
    await page.locator('.ruhe').waitFor();
    assert.equal(await page.evaluate(() => window.alt), undefined);
  },

  'Maßstab: Das Stylesheet rechnet wie das Programm, sonst bliebe bei 4K einzelner Text halb so groß': async (start) => {
    for (const size of ['tv', '4k', 'zoll43', 'hoch']) {
      const page = await start('/de', { size });
      const [running, before] = await page.evaluate(() => {
        const root = document.documentElement;
        const now = () => parseFloat(getComputedStyle(root).fontSize);
        const running = now();
        root.style.fontSize = '';
        return [running, now()];
      });
      assert.ok(Math.abs(running - before) < 0.01, `${size}: ${before} statt ${running} Pixel je rem`);
    }
  },

  'Neue Fassung in der Nacht: Nach dem Neuladen bleibt der Bildschirm schwarz': async (start) => {
    const page = await beforeUpdateAtNight(start);
    // Solange das Programm noch lädt, ist nur der Grund der Seite zu sehen.
    let release;
    const held = new Promise((done) => { release = done; });
    await page.route('**/assets/terminal-*.js', (route) => held.then(() => route.continue()));
    // Der Server darf sich mit den Einstellungen Zeit lassen.
    let answer;
    const late = new Promise((done) => { answer = done; });
    await page.route('**/api/konfiguration', (route) => late.then(() => route.fallback()));
    await page.evaluate(() => window.fassung.uebernimmt());
    const ground = await page.waitForFunction(() => {
      const app = document.querySelector('#app:empty');
      return app?.clientHeight === innerHeight && getComputedStyle(app).backgroundColor;
    });
    const loading = await ground.jsonValue();
    release();
    await page.locator('.nacht').waitFor();
    await pass(page, 5);
    answer();
    await pass(page, 5);
    assert.deepEqual([loading, ...(await screens(page))], ['rgb(0, 0, 0)', 'nacht']);
  },

  'Neue Fassung in der Nacht, und der Server antwortet nicht: Es bleibt schwarz, und morgens geht der Bildschirm trotzdem an': async (start) => {
    const page = await beforeUpdateAtNight(start, { quiet: true });
    await page.route('**/api/konfiguration', (route) => route.abort());
    const reloaded = page.waitForEvent('domcontentloaded');
    await page.evaluate(() => window.fassung.uebernimmt());
    await reloaded;
    await page.locator('.nacht').waitFor();
    await pass(page, 130);
    assert.deepEqual(await screens(page), ['nacht']);
    await page.clock.fastForward('08:00:00');
    await pass(page, 3);
    assert.ok(await page.locator('.ruhe').isVisible(), 'Am Morgen bleibt es dunkel');
  },

  'Neustart in der Nacht: Der Kiosk bleibt von Anfang an schwarz, eine Berührung weckt ihn. Von Hand gestartet steht erst drei Minuten lang die Startseite': async (start) => {
    const options = { time: '2026-12-23T03:31:00+01:00', overrides: { '/api/konfiguration': openDaytime }, before: (page) => page.addInitScript(watchScreens) };
    const kiosk = await start('/de', { ...options, kiosk: true });
    await pass(kiosk, 2);
    assert.ok(await kiosk.locator('.nacht').isVisible(), 'Beim allerersten Start wird es nicht dunkel, sobald die Betriebszeiten da sind');
    await kiosk.reload();
    await kiosk.locator('.nacht').waitFor();
    await pass(kiosk, 60);
    assert.deepEqual(await screens(kiosk), ['nacht']);
    await kiosk.touchscreen.tap(960, 700);
    await kiosk.locator('.nacht').waitFor({ state: 'detached' });
    await settled(kiosk);
    await pass(kiosk, 60);
    assert.equal(await kiosk.locator('.kachel').count(), 10, 'Geweckt wird es gleich wieder dunkel');
    await pass(kiosk, 125);
    assert.ok(await kiosk.locator('.nacht').isVisible(), 'wird nach dem Wecken nicht wieder dunkel');

    const byHand = await start('/de', options);
    await pass(byHand, 165);
    assert.deepEqual(await screens(byHand), ['kachel']);
    await pass(byHand, 20);
    assert.ok(await byHand.locator('.nacht').isVisible(), 'nach drei Minuten nicht dunkel');
  },

  'Verwaltung: Kommt das Skript spät, bleiben Cursor und Kennwort im Feld, wie sie waren': async (start) => {
    if (!server) return;
    const page = await start('/verwaltung/', {
      size: 'handy',
      before: (page) => page.route('**/verwaltung.js*', async (route) => {
        await page.locator('#kennwort:focus').waitFor();
        await page.keyboard.type('erdbere');
        await page.keyboard.press('ArrowLeft');
        await page.keyboard.press('ArrowLeft');
        await route.continue();
      }),
    });
    await page.getByRole('button', { name: 'Kennwort anzeigen' }).waitFor();
    await page.keyboard.type('e');
    assert.deepEqual(await page.evaluate(() => [document.activeElement.id, document.activeElement.value]), ['kennwort', 'erdbeere']);
  },

  'Verwaltung: „Zurück“ zeigt nach dem Speichern ein leeres Formular und nach dem Abmelden nichts mehr. Was nicht gespeichert ist, bleibt stehen': async () => {
    if (!server) return;
    // Playwright schaltet den Speicher ab, aus dem Browser bei „Zurück“ eine Seite holen.
    const remembering = await launch({ ignoreDefaultArgs: ['--disable-back-forward-cache'] });
    const signIn = async (path) => {
      const { page } = await open(remembering, 'handy', path, { ...target, time: null });
      await logIn(page);
      return page;
    };
    const back = async (page) => {
      await page.goBack({ waitUntil: 'commit' });
      await page.waitForTimeout(1000);
    };
    try {
      const page = await signIn('/verwaltung/termine');
      const name = page.getByLabel('Name des Termins');
      const save = page.getByRole('button', { name: 'Termin speichern' });
      await page.getByRole('link', { name: 'Neuen Termin anlegen' }).tap();
      await name.fill('Grillabend');
      await save.tap();
      await page.getByText('Es ist noch nichts gespeichert.').waitFor(); // Der Tag fehlt.
      await back(page);
      assert.equal(await name.inputValue(), 'Grillabend', 'Die Eingabe ist weg');

      await page.locator('[name=datum]').fill(new Date(Date.now() + 7 * 86_400_000).toISOString().slice(0, 10));
      await save.tap();
      await page.getByRole('heading', { name: 'Eigene Termine' }).waitFor();
      await back(page);
      assert.equal(await name.inputValue(), '', 'Das Formular des gespeicherten Termins steht noch da');
      await back(page);
      assert.ok(await page.getByRole('heading', { name: 'Grillabend' }).isVisible(), 'In der Liste fehlt der gespeicherte Termin');

      // Eine andere Seite mit demselben Formular bleibt stehen. Was am Terminal steht, darf sie dann nicht mehr behaupten.
      const twice = await signIn('/verwaltung/wlan');
      const change = async (password) => {
        await twice.getByLabel('Passwort', { exact: true }).fill(password);
        await twice.getByRole('button', { name: 'Am Terminal anzeigen' }).tap();
        await twice.getByText('Das WLAN ist gespeichert.').waitFor();
      };
      await twice.getByLabel('Name des WLANs').fill('Gaestenetz');
      await change('Bergsommer');
      await twice.getByRole('link', { name: 'Termine' }).tap();
      await twice.getByRole('link', { name: 'WLAN' }).tap();
      await change('Bergwinter');
      for (let i = 0; i < 3; i += 1) await back(twice);
      assert.doesNotMatch(await twice.locator('.jetzt').innerText(), /steht gerade am Terminal[^]*Bergsommer/, 'Nach „Zurück“ steht angeblich noch das alte WLAN am Terminal');

      // Abgemeldet wird nur auf dem Server, der Browser weiß nichts davon: So endet eine Anmeldung nach acht Stunden.
      const expired = await signIn('/verwaltung/termine/neu');
      await expired.getByLabel('Name des Termins').fill('Fondueabend');
      const session = (await expired.context().cookies()).find((cookie) => cookie.name === 'verwaltung');
      await fetch(`${server.base}/verwaltung/abmelden`, { method: 'POST', headers: { cookie: `verwaltung=${session.value}` } });
      await expired.getByRole('link', { name: 'Abbrechen' }).tap();
      await expired.getByText('Ihre Anmeldung ist abgelaufen.').waitFor();
      await back(expired);
      assert.equal(await expired.getByLabel('Name des Termins').inputValue(), 'Fondueabend', 'Mit der Anmeldung ist auch die Eingabe weg');
      // Abgeschickt und dann zurückgegangen, statt sich anzumelden
      await expired.getByRole('button', { name: 'Termin speichern' }).tap();
      await expired.getByText('aber Ihre Eingaben sind noch da').waitFor();
      await back(expired);
      await logIn(expired);
      assert.equal(await expired.getByLabel('Name des Termins').inputValue(), 'Fondueabend', 'Nach „Zurück“ von der Anmeldung ist die Eingabe weg');

      // Nur die erste Seite nach dem Anmelden behält Chromium auch über das Abmelden hinaus.
      const wifi = await signIn('/verwaltung/wlan');
      await wifi.getByRole('button', { name: 'Abmelden' }).tap();
      await wifi.getByText('Sie sind abgemeldet.').waitFor();
      await back(wifi);
      assert.ok(await wifi.getByLabel('Kennwort', { exact: true }).isVisible(), 'Nach dem Abmelden steht die Seite noch da');

      // Abgemeldet in einem zweiten Tab: Der erste erfährt es erst, wenn darin jemand weitertippt.
      const first = await signIn('/verwaltung/wlan');
      const second = await first.context().newPage();
      await second.goto(`${server.base}/verwaltung/`);
      await second.getByRole('button', { name: 'Abmelden' }).tap();
      await second.getByText('Sie sind abgemeldet.').waitFor();
      await first.getByRole('link', { name: 'Termine' }).tap();
      await first.getByLabel('Kennwort', { exact: true }).waitFor();
      await back(first);
      assert.ok(await first.getByLabel('Kennwort', { exact: true }).isVisible(), 'Im zweiten Tab abgemeldet, steht im ersten die Seite noch da');
    } finally {
      await remembering.close();
    }
  },

  'Verwaltung: Wer doppelt auf „Dieses Mal fällt aus“ tippt, sagt nur diesen einen Tag ab': async (start) => {
    if (!server) return;
    const page = await signedIn(start, '/verwaltung/termine/neu', 'handy');
    await page.getByLabel('Name des Termins').fill('Fünf Tibeter');
    await page.getByText('Jeden Tag').tap();
    await page.getByRole('button', { name: 'Termin speichern' }).tap();
    const cancel = page.getByRole('button', { name: 'Dieses Mal fällt aus' });
    const cancelled = page.getByRole('button', { name: 'Doch nicht' });
    const touch = await fingers(page);
    for (const expected of [1, 2]) {
      await cancel.waitFor();
      await page.waitForFunction(() => document.getAnimations().length === 0, null, { polling: 100 }); // So lange reagiert der Knopf auf einer neuen Seite nicht.
      await touch.rapid(await middle(cancel));
      await cancelled.nth(expected - 1).waitFor();
      await page.waitForTimeout(700);
      assert.equal(await cancelled.count(), expected);
    }
  },

  'Verwaltung: Jede Seite passt auf das schmalste Handy, und am Tablet stehen alle Reiter neben „Abmelden“': async (start) => {
    if (!server) return;
    const page = await signedIn(start, '/verwaltung/status', 'handyklein');
    const tabs = await page.locator('nav a').evaluateAll((links) => links.map((link) => link.getAttribute('href')));
    assert.equal(tabs.length, 5);
    // Ohne einen Aufruf fehlt die Tabelle; „Veranstaltungen“ ist darin das längste Wort.
    await fetch(`${server.base}/api/zaehlung`, { method: 'POST', body: JSON.stringify({ thema: 'veranstaltungen' }) });
    for (const path of [...tabs, '/verwaltung/termine/neu']) {
      await page.goto(server.base + path);
      // Die Vorschau zeigt den Hinweis verkleinert, dort ist auch die Schrift klein.
      assert.deepEqual((await inspect(page, true)).filter((found) => !found.startsWith('Schrift')), [], path);
    }
    await page.setViewportSize({ width: 768, height: 1024 });
    const [tabRow, logout] = await page.locator('nav, .abmelden').evaluateAll((parts) => parts.map((part) => Math.round(part.getBoundingClientRect().bottom)));
    assert.equal(logout, tabRow);
  },
};

const broken = (daten, stand = '2026-12-23T11:00:00Z') => ({ stand, veraltet: false, quellen: [], daten });
/** Antwort der Webcam. Als Bild genügt hier irgendeines vom Server. */
function picture(url, minutesAgo) {
  const file = { url, breite: 16, hoehe: 9 };
  const aufgenommen = new Date(Date.parse(RECORDED_TIME) - minutesAgo * 60_000).toISOString();
  return broken({ titel: 'Blick ins Tal', fremdeQuelle: null, beispiel: false, aufgenommen, gross: file, klein: file, verlauf: [] }, RECORDED_TIME);
}
const BROKEN = {
  '/api/wetter': broken({}, 'kaputt'), '/api/veranstaltungen': broken([{}]), '/api/abfahrten': broken({ abfahrten: [null] }, 'kaputt'),
  '/api/verkehr': broken([null], 'kaputt'), '/api/bahnen': broken({}), '/api/hinweis': broken({ text: null }), '/api/webcam': broken({}),
  '/api/webcams': broken([{}, null]),
};
const note = (text) => ({ stand: '2026-12-23T11:00:00Z', veraltet: false, quellen: [], daten: { text, textSprache: 'de', bis: null } });
const LONGEST_NOTE = note('Wegen Wartungsarbeiten an der Warmwasserversorgungsanlage gibt es zwischen Donnerstagvormittag und Freitagnachmittag kein Warmwasser. Auskunft über Ausweichmöglichkeiten bekommen Sie an der Rezeption oder beim Frühstück.');
/** Verändert die Antworten einer Schnittstelle. Geholt werden sie ohne route.fetch(): Endet der Fall gerade dann, bräche das alle Fälle ab. */
const alter = (page, api, change) =>
  page.route((url) => url.pathname === api, async (route) => {
    const request = route.request();
    const answer = await (await fetch(request.url(), { headers: request.headers() })).json();
    change(answer);
    await route.fulfill({ json: answer });
  });
/**
 * Öffnet eine Seite, deren Antworten auf Zuruf unbrauchbar werden, und sammelt, was dabei niemand auffängt.
 * Danach gehören drei Minuten in den Zeitraffer: Die Termine kommen alle zwei Minuten neu, und erst zur
 * nächsten vollen Minute rechnet alles noch einmal, was an ihnen hängt.
 */
async function spoilable(start, path, config) {
  let spoilt = false;
  const uncaught = [];
  const page = await start(path, {
    quiet: true,
    overrides: { '/api/konfiguration': config },
    before: async (page) => {
      page.on('pageerror', (error) => uncaught.push(error.message));
      for (const [api, body] of Object.entries(BROKEN)) await page.route((url) => url.pathname === api, (route) => (spoilt ? route.fulfill({ json: body }) : route.fallback()));
    },
  });
  return { page, uncaught, spoil: () => { spoilt = true; } };
}
const address = (page) => page.evaluate(() => location.hash);
const PIECES = /testbild\.ts/;
const TELEVISION = /sender\.example|\/api\/fernsehen\//;
/** Beim echten Sender dauert es ein, zwei Sekunden, bis das Bild kommt. So lange ist der Wechsel heikel. */
const slowTv = (page) =>
  page.route(PIECES, async (route) => {
    await new Promise((resolve) => setTimeout(resolve, 600));
    await route.fallback();
  });
/** Liefert die Kartendaten in Stücken wie der Webspace. Der Server von PHP kann nur ganze Dateien; mit der Karte wären dann schon alle Kacheln da. */
const inPieces = (page) =>
  page.route('**/*.pmtiles', (route) => {
    const file = readFileSync(new URL(`../../public${new URL(route.request().url()).pathname}`, import.meta.url));
    const [from, to] = route.request().headers().range.match(/\d+/g).map(Number);
    const body = file.subarray(from, to + 1);
    return route.fulfill({ status: 206, headers: { 'content-range': `bytes ${from}-${from + body.length - 1}/${file.length}` }, body });
  });
/** Ist Ton zu hören, und was steht auf dem Knopf dafür? */
const sound = (page) =>
  page.evaluate(() => {
    const video = document.querySelector('video');
    const button = [...document.querySelectorAll('nav [aria-label]')].find(({ ariaLabel }) => /^(Ton|Sound) (an|aus|on|off)$/.test(ariaLabel));
    return { ton: video !== null && !video.muted && video.volume > 0, knopf: button?.ariaLabel ?? null };
  });
/** Wechselt die Seite ohne Berührung. */
async function go(page, path) {
  await page.evaluate((hash) => { location.hash = hash; }, path);
  await page.locator(path === '/de' ? '.kacheln' : '.themenseite').waitFor();
  await grounded(page);
}
/** Wartet, bis kein Übergang mehr läuft. Auf einem beschäftigten Rechner bewegt sich zwischen zwei Messungen noch nichts. */
const still = (page) =>
  page.waitForFunction(() => !document.getAnimations().some((one) => one instanceof CSSTransition && one.playState === 'running'), null, { polling: 100 });
/** Wartet, bis der Boden steht: Er ist auf jeder Art von Seite anders hoch und fährt beim Wechsel dorthin. */
async function grounded(page) {
  await still(page);
  const height = async () => (await page.locator('main').boundingBox()).height;
  for (let last = 0; last !== (await height()); await settled(page)) last = await height();
}
/** Nach einem Tipp, der etwas ausgelöst hat, wirkt eine halbe Sekunde lang keiner mehr (terminal/taps.ts). Wartet das ab. */
const settled = (page) => page.evaluate(() => new Promise((done) => setTimeout(() => setTimeout(done, 700))));
/** Mitte eines Elements, sobald es ruhig liegt */
async function middle(locator) {
  await still(locator.page());
  for (let last; ; await locator.page().waitForTimeout(250)) {
    const { x, y, width, height } = await locator.boundingBox();
    if (last && last.x === x && last.y === y) return { x: x + width / 2, y: y + height / 2 };
    last = { x, y };
  }
}
/** So viele dieser Elemente verdeckt der Hinweis vor dem Rücksprung. */
const covers = (notice, selector) =>
  notice.evaluate((element, wanted) => {
    const a = element.getBoundingClientRect();
    const boxes = [...document.querySelectorAll(wanted)].map((other) => other.getBoundingClientRect());
    return boxes.filter((b) => a.top < b.bottom && a.bottom > b.top && a.left < b.right && a.right > b.left).length;
  }, selector);
/** So weit ist der Text oder die Liste geblättert. */
const scrolled = (page) => page.locator('.haupt .rahmen').evaluate((element) => Math.round(element.scrollTop));
/** Wartet, bis nichts mehr gleitet, und sagt, wie weit geblättert ist. */
async function rested(page) {
  for (let last; ; await settled(page)) {
    const top = await scrolled(page);
    if (top === last) return top;
    last = top;
  }
}
async function scroll(page, top) {
  await page.locator('.haupt .rahmen').evaluate((element, to) => element.scrollTo({ top: to }), top);
  await settled(page);
  assert.equal(await scrolled(page), top, 'Die Seite lässt sich nicht so weit blättern');
}
/**
 * Steht für den Service Worker des Browsers: Eine neue Fassung wartet, und der Test bestimmt, wann ihr
 * Worker übernimmt. Wie das mit einem echten geht, prüft offline.mjs.
 */
function fakeWorker() {
  const registration = Object.assign(new EventTarget(), { installing: null, update: async () => undefined });
  const workers = Object.assign(new EventTarget(), { controller: {}, register: async () => registration });
  registration.waiting = { postMessage: () => { window.fassung.gefragt = true; } };
  window.fassung = {
    gefragt: false,
    uebernimmt() {
      registration.waiting = null;
      workers.dispatchEvent(new Event('controllerchange'));
    },
  };
  Object.defineProperty(navigator, 'serviceWorker', { value: workers });
}
/** Merkt sich, was seit dem Laden der Seite zu sehen war: die Startseite, den Ruhezustand, die Nacht. */
function watchScreens() {
  window.gezeigt = new Set();
  new MutationObserver(() => {
    for (const name of ['kachel', 'ruhe', 'nacht']) if (document.querySelector(`.${name}`)) window.gezeigt.add(name);
  }).observe(document, { childList: true, subtree: true });
}
const screens = (page) => page.evaluate(() => [...window.gezeigt]);
/** Das dunkle Terminal kurz vor einer neuen Fassung (siehe fakeWorker). Sie vergisst beim Laden die gemerkten Einstellungen. */
async function beforeUpdateAtNight(start, options) {
  const page = await start('/de', {
    serviceWorkers: 'allow',
    time: '2026-12-23T23:00:00+01:00',
    overrides: { '/api/konfiguration': openDaytime },
    before: async (page) => {
      await page.addInitScript(fakeWorker);
      await page.addInitScript(watchScreens);
    },
    ...options,
  });
  await page.touchscreen.tap(960, 60);
  await pass(page, 190);
  assert.ok(await page.locator('.nacht').isVisible(), 'nicht dunkel');
  await page.addInitScript(() => Object.keys(localStorage).filter((key) => key !== 'geraeteschluessel').forEach((key) => localStorage.removeItem(key)));
  return page;
}
/**
 * Zeitraffer in kleinen Schritten, nach der Uhr der Seite: Sie läuft zwischen den Schritten in echter Zeit
 * mit, und auf einem beschäftigten Rechner sind das etliche Sekunden. Auch das Fernsehbild läuft in echter
 * Zeit. Steht es für das Terminal länger als 15 Sekunden still, gilt das als Störung. Deshalb wartet jeder
 * Schritt auf das nächste Bild.
 */
async function pass(page, seconds) {
  const look = () => page.evaluate(() => [Date.now(), document.querySelector('video')?.currentTime]);
  let [now, position] = await look();
  for (const end = now + seconds * 1000; now < end; ) {
    const before = position;
    await page.clock.runFor(Math.min(end - now, 10_000));
    [now, position] = await look();
    for (let i = 0; i < 40 && before !== undefined && position === before; i += 1) {
      await page.waitForTimeout(50);
      [now, position] = await look();
    }
  }
  await page.waitForTimeout(150);
}
/** Kennwort der Verwaltung. Es gibt sie nur am echten Server, nicht am Entwicklungsserver. */
const PASSWORD = 'erdbeere-2026';
async function logIn(page) {
  await page.getByLabel('Kennwort', { exact: true }).fill(PASSWORD);
  await page.getByRole('button', { name: 'Anmelden' }).tap();
  await page.getByRole('button', { name: 'Abmelden' }).waitFor();
}
async function signedIn(start, path, size) {
  const page = await start(path, { size });
  await logIn(page);
  return page;
}

const words = process.argv.slice(2);
const chosen = Object.entries(tests).filter(([name]) => words.length === 0 || words.some((word) => name.includes(word)));
if (chosen.length === 0) throw new Error(`Kein Fall enthält: ${words.join(', ')}`);

const server = process.env.INFOTERMINAL_PORT ? null : await startServer({ port: Number(process.env.INFOTERMINAL_TESTPORT ?? 8171), password: PASSWORD });
const target = server ? { base: server.base, key: DEVICE_KEY, time: RECORDED_TIME } : {};
const browser = await launch();
let failed = 0;

/** Prüft einen Fall und gibt zurück, woran er gescheitert ist. */
async function run([name, test]) {
  const contexts = [];
  const start = async (path, { quiet = false, size = 'tv', ...options } = {}) => {
    const { context, page, problems } = await open(browser, size, path, { ...target, ...options, overrides: { '/api/konfiguration': open24, ...options.overrides } });
    contexts.push({ context, problems: quiet ? [] : problems });
    return page;
  };
  let reason = null;
  try {
    await test(start);
    for (const { problems } of contexts) assert.deepEqual(problems, []);
    console.log(`✓ ${name}`);
  } catch (error) {
    reason = String(error.message).split('\n').slice(0, 6).join('\n  ');
  }
  // Nicht darauf warten: Lädt die Seite gerade neu, kommt das Schließen nie zum Ende. Den Rest erledigt browser.close().
  for (const { context } of contexts) context.close().catch(() => undefined);
  return reason;
}

/** Mehr zugleich, und die Fälle warten aufeinander: Aus einem Doppeltipp würden zwei einzelne. */
const AT_ONCE = 6;
/** Was in der Verwaltung eingetragen wird, sehen alle Seiten dieses Servers. Ihre Fälle kommen deshalb danach. */
const isAdmin = ([name]) => name.startsWith('Verwaltung:');
for (const batch of [chosen.filter((one) => !isAdmin(one)), chosen.filter(isAdmin)]) {
  const again = [];
  await Promise.all(
    Array.from({ length: AT_ONCE }, async () => {
      while (batch.length > 0) {
        const one = batch.shift();
        const reason = await run(one);
        if (reason !== null) again.push([one, reason]);
      }
    }),
  );
  // Ist der Rechner anderweitig beschäftigt, reißt im Gedränge leicht eine Zeitgrenze. Ein echter Fehler zeigt sich
  // auch allein, und was erst dann besteht, steht im Ergebnis dabei.
  for (const [one, before] of again) {
    const reason = await run(one);
    if (reason === null) {
      console.log(`– Erst allein bestanden: ${one[0]}\n  ${before}`);
      continue;
    }
    failed += 1;
    console.error(`✗ ${one[0]}\n  ${reason}`);
  }
}
await browser.close();
await server?.remove();
process.exitCode = failed ? 1 : 0;
