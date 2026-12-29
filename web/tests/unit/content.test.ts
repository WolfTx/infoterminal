import { afterEach, expect, it, vi } from 'vitest';
import { content } from '../../src/lib/content.svelte';

afterEach(() => void vi.unstubAllGlobals());

it('holt eine Sprache einmal, auch wenn mehrere sie gleichzeitig verlangen', async () => {
  const fetched = vi.fn(async (_url: string) => Response.json({}));
  vi.stubGlobal('fetch', fetched);
  await Promise.all([content.load('de'), content.load('de'), content.loadAll('de')]);
  await content.load('de');
  expect(fetched.mock.calls.map(([url]) => url)).toEqual(['/inhalte/de.json', '/inhalte/it.json', '/inhalte/en.json']);
});
