import { existsSync, readdirSync, readFileSync } from 'node:fs';
import { resolve } from 'node:path';
import { svelte } from '@sveltejs/vite-plugin-svelte';
import { defineConfig, type Plugin } from 'vite';
import { define, placeholders } from './scripts/house.mjs';

const root = import.meta.dirname;
const port = Number(process.env.INFOTERMINAL_PORT ?? 8130);
const samples = resolve(root, 'tests/muster');
const recordings = resolve(root, '../server/tests/aufzeichnungen');
const LICENCES = 'lizenzen.txt';

/**
 * Nur für die Entwicklung: /terminal liefert terminal.html, und ohne laufenden PHP-Server
 * (INFOTERMINAL_SERVER nicht gesetzt) kommen die Antworten von /api/… aus tests/muster, die Bilder
 * der fremden Webcams aus den Aufzeichnungen des Servers.
 */
function development(): Plugin {
  return {
    name: 'infoterminal-entwicklung',
    configureServer(server) {
      server.middlewares.use((request, response, next) => {
        const path = new URL(request.url ?? '/', 'http://lokal').pathname;
        if (path === '/terminal' || path === '/terminal/') {
          request.url = '/terminal.html';
          return next();
        }
        if (path.startsWith('/api/') && !process.env.INFOTERMINAL_SERVER) {
          const camera = /^\/api\/webcams\/bild\/([a-z0-9-]+)-\d{8}T/.exec(path)?.[1];
          if (camera && existsSync(resolve(recordings, `webcam-${camera}.jpg`))) {
            response.setHeader('Content-Type', 'image/jpeg');
            return response.end(readFileSync(resolve(recordings, `webcam-${camera}.jpg`)));
          }
          const query = new URL(request.url ?? '/', 'http://lokal').searchParams;
          const name = [path.slice(5), query.get('halt')].filter(Boolean).join('-');
          const lang = query.get('sprache') ?? 'de';
          const file = [`${name}.${lang}.json`, `${name}.json`].map((f) => resolve(samples, f)).find(existsSync);
          response.setHeader('Content-Type', 'application/json; charset=utf-8');
          if (request.method === 'POST') return response.end('{"ok":true}');
          if (!file) {
            response.statusCode = 404;
            return response.end('{"fehler":"kein Muster"}');
          }
          return response.end(readFileSync(file));
        }
        next();
      });
    },
  };
}

/** Setzt Name, Telefon und Webseite des Hauses in index.html und terminal.html ein */
function houseInHtml(): Plugin {
  const pattern = new RegExp(Object.keys(placeholders).join('|'), 'g');
  return { name: 'infoterminal-haus', transformIndexHtml: { order: 'pre', handler: (html) => html.replace(pattern, (key) => placeholders[key]!) } };
}

/** Name des Pakets, aus dem eine Datei stammt */
const packageOf = (path: string) => /.*\/node_modules\/((?:@[^/]+\/)?[^/]+)\//.exec(path)?.[1];

/**
 * MapLibre und hls.js kommen fertig gebündelt und enthalten weitere Bibliotheken. Vite sieht nur das
 * eine Paket; was darin steckt, steht in der Quellkarte neben der Datei. Liefert Name → Paket, in
 * dem er steckt.
 */
function packedInside(files: string[]): Map<string, string> {
  const found = new Map<string, string>();
  for (const file of files) {
    const host = packageOf(file);
    const map = `${file.split('?')[0]}.map`;
    if (!host || !existsSync(map)) continue;
    const { sources } = JSON.parse(readFileSync(map, 'utf8')) as { sources: string[] };
    for (const source of sources) {
      const name = packageOf(`/${source}`);
      if (name) found.set(name, host);
    }
  }
  return found;
}

/** Lizenztext eines Pakets: aus dem Paket selbst oder, wenn es keinen mitliefert, aus lizenzen/ */
function licenceOf(name: string): string | null {
  const folder = resolve(root, 'node_modules', name);
  const theirs = existsSync(folder) && readdirSync(folder).find((file) => /^licen[cs]e(\.|$)/i.test(file));
  const file = theirs ? resolve(folder, theirs) : resolve(root, 'lizenzen', `${name.replaceAll('/', '-')}.txt`);
  return existsSync(file) ? readFileSync(file, 'utf8').trim() : null;
}

/**
 * Ergänzt die Liste der Lizenzen, die Vite schreibt: Texte, die einem Paket fehlen, und alle fertig
 * eingebauten Bibliotheken. Fehlt ein Text ganz, bricht der Bau ab: Ohne ihn dürfen wir die
 * Bibliothek nicht weitergeben.
 */
function licenceTexts(): Plugin {
  return {
    name: 'infoterminal-lizenztexte',
    generateBundle: {
      order: 'post',
      handler(_options, bundle) {
        const list = bundle[LICENCES];
        if (list?.type !== 'asset') return this.error(`${LICENCES} fehlt im Bau.`);
        const text = (name: string) => licenceOf(name) ?? this.error(`Zu ${name} fehlt der Lizenztext. Bitte in web/lizenzen/ ablegen.`);
        const named = new Set<string>();
        const entries = String(list.source).split(/^(?=## )/m).map((entry) => {
          const [heading = '', ...rest] = entry.split('\n');
          const name = /^## (\S+) - /.exec(heading)?.[1];
          if (name) named.add(name);
          return !name || rest.join('').trim() ? `${entry.trimEnd()}\n\n` : `${heading}\n\n${text(name)}\n\n`;
        });
        const files = Object.values(bundle).flatMap((part) => (part.type === 'chunk' ? part.moduleIds : []));
        for (const [name, host] of [...packedInside(files)].sort()) {
          if (named.has(name)) continue;
          const about = resolve(root, 'node_modules', name, 'package.json');
          const { version, license } = existsSync(about) ? JSON.parse(readFileSync(about, 'utf8')) : {};
          entries.push(`## ${name}${version ? ` - ${version} (${license})` : ''}, enthalten in ${host}\n\n${text(name)}\n\n`);
        }
        list.source = entries.join('');
      },
    },
  };
}

export default defineConfig({
  root,
  // Je Port ein eigener Zwischenspeicher, damit mehrere Entwicklungsserver nebeneinander laufen
  cacheDir: resolve(root, `node_modules/.vite-${port}`),
  define,
  plugins: [svelte(), houseInHtml(), development(), licenceTexts()],
  build: {
    target: 'es2022',
    outDir: 'dist',
    emptyOutDir: true,
    // Lizenztexte der eingebauten Bibliotheken; die Schriften haben ihre eigenen unter schriften/
    license: { fileName: LICENCES },
    rolldownOptions: {
      input: { handy: resolve(root, 'index.html'), terminal: resolve(root, 'terminal.html') },
    },
  },
  server: {
    port,
    strictPort: true,
    ...(process.env.INFOTERMINAL_SERVER ? { proxy: { '/api': process.env.INFOTERMINAL_SERVER, '/verwaltung': process.env.INFOTERMINAL_SERVER } } : {}),
  },
});
