/**
 * Startet für Tests den echten PHP-Server mit dem fertigen Bau aus dist/, aber mit eigenen
 * Einstellungen, eigenen Laufzeitdaten und aufgezeichneten Antworten der Quellen.
 */
import { execFileSync, spawn } from 'node:child_process';
import { cpSync, mkdirSync, mkdtempSync, openSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { tmpdir } from 'node:os';
import { join, resolve } from 'node:path';

const project = resolve(import.meta.dirname, '../../..');
const recordings = join(project, 'server/tests/aufzeichnungen');

/** Eigener Ordner für einen Lauf, in INFOTERMINAL_TESTORDNER oder dort, wo das System Zwischendateien ablegt */
export function testFolder(prefix) {
  const parent = process.env.INFOTERMINAL_TESTORDNER ?? tmpdir();
  mkdirSync(parent, { recursive: true });
  return mkdtempSync(join(parent, prefix));
}

export const DEVICE_KEY = 'ab'.repeat(32);
/** Zeitpunkt der Aufzeichnungen, zugleich die Uhr des Servers */
export const RECORDED_TIME = readFileSync(join(recordings, 'zeitpunkt.txt'), 'utf8').trim();

/**
 * options: port, settings (Text für server.ini), password (Kennwort, das die ganze Verwaltung öffnet),
 * copy (eigene Kopie von dist/, die der Test verändern darf), source (nur die Schnittstelle, aus dem
 * Quellbaum statt aus dist/), data (Dateien im Datenordner: Name → Objekt)
 */
export async function startServer({ port, settings = '', password = '', copy = false, source = false, data = {} }) {
  const folder = testFolder('infoterminal-');
  const dist = copy ? join(folder, 'dist') : join(project, 'dist');
  if (copy) cpSync(join(project, 'dist'), dist, { recursive: true });
  for (const name of ['konfig', 'daten']) mkdirSync(join(folder, name));
  for (const [name, value] of Object.entries(data)) writeFileSync(join(folder, 'daten', name), JSON.stringify(value));
  writeFileSync(join(folder, 'konfig/server.ini'), settings);
  writeFileSync(join(folder, 'konfig/geheim.ini'), `geraeteschluessel = "${DEVICE_KEY}"\n`, { mode: 0o600 });
  const env = { ...process.env, INFOTERMINAL_KONFIG: join(folder, 'konfig'), INFOTERMINAL_DATEN: join(folder, 'daten') };
  if (password) execFileSync('php', [join(project, 'server/privat/bin/kennwort.php'), 'status'], { env, input: `${password}\n` });

  const base = `http://127.0.0.1:${port}`;
  let child;
  const running = () => child && child.exitCode === null && child.signalCode === null;
  // Bricht der Test ab, darf kein Server übrig bleiben: Der nächste Lauf spräche mit dem alten.
  process.on('exit', () => running() && process.kill(-child.pid, 'SIGTERM'));
  const server = {
    base,
    dist,
    folder,
    async start() {
      child = spawn('php', ['-S', `127.0.0.1:${port}`, '-t', join(source ? join(project, 'server') : dist, 'oeffentlich'), join(project, 'server/entwicklung/router.php')], {
        env: { ...env, PHP_CLI_SERVER_WORKERS: '6', INFOTERMINAL_AUFZEICHNUNG: recordings },
        stdio: ['ignore', 'ignore', process.env.INFOTERMINAL_TESTPROTOKOLL ? openSync(process.env.INFOTERMINAL_TESTPROTOKOLL, 'a') : 'ignore'],
        detached: true, // eigene Gruppe, damit stop() auch die Arbeiter trifft
      });
      for (let attempt = 0; attempt < 50; attempt += 1) {
        await new Promise((done) => setTimeout(done, 100));
        if (!running()) throw new Error(`Server startet nicht. Ist Port ${port} belegt?`);
        if (await fetch(`${base}/api/gesund`).then((r) => r.ok, () => false)) return;
      }
      throw new Error(`Server auf Port ${port} antwortet nicht`);
    },
    async stop() {
      if (!running()) return;
      const ended = new Promise((done) => child.once('exit', done));
      process.kill(-child.pid, 'SIGTERM');
      await ended;
    },
    async remove() {
      await server.stop();
      rmSync(folder, { recursive: true, force: true });
    },
  };
  await server.start();
  return server;
}
