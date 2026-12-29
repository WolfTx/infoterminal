import { spawnSync } from 'node:child_process';
import { copyFileSync, mkdirSync, readFileSync, rmSync, writeFileSync } from 'node:fs';
import { join } from 'node:path';
import { afterAll, beforeAll, describe, expect, it } from 'vitest';
import { testFolder } from '../browser/server.mjs';

const script = join(import.meta.dirname, '../../scripts/build-content.mjs');
const inhalte = join(import.meta.dirname, '../../../inhalte');
let folder: string;

/** Eigene Inhalte mit einer einzigen Tour */
beforeAll(() => {
  folder = testFolder('infoterminal-inhalte-');
  mkdirSync(join(folder, 'touren'));
  for (const file of ['sehenswertes.yaml', 'touren/plimaschlucht.yaml', 'touren/plimaschlucht.gpx']) copyFileSync(join(inhalte, file), join(folder, file));
});
afterAll(() => rmSync(folder, { recursive: true }));

function check(file: string) {
  const { status, stderr } = spawnSync(process.execPath, [script, '--pruefen', file], { encoding: 'utf8', env: { ...process.env, INFOTERMINAL_INHALTE: folder } });
  return { status, found: stderr.split('\n').filter((line) => /^(Hinweis|FEHLER)/.test(line)) };
}

describe('Prüfung der Inhalte', () => {
  it('findet ein Ausflugsziel, dessen Tour es nicht gibt', () => {
    const { status, found } = check('sehenswertes.yaml');
    expect(status).toBe(1);
    expect(found).toContain('FEHLER   sehenswertes.yaml: zufrittsee: Tour "zufrittsee" gibt es nicht');
    expect(found.join('\n')).not.toContain('"plimaschlucht"');
  });

  it('weist auf eine Gehzeit hin, die nicht zur Linie passt', () => {
    const file = 'touren/plimaschlucht.yaml';
    const text = readFileSync(join(inhalte, file), 'utf8');
    expect(check(file)).toEqual({ status: 0, found: [] });
    for (const wrong of [15, 250]) {
      writeFileSync(join(folder, file), text.replace(/^dauerMinuten: .*$/m, `dauerMinuten: ${wrong}`));
      const { status, found } = check(file);
      expect(status).toBe(0);
      expect(found).toEqual([expect.stringMatching(`^Hinweis  ${file}: dauerMinuten: angegeben ${wrong}, aus der Linie rund \\d+$`)]);
    }
  });
});
