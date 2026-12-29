import type { Environment } from 'vitest/runtime';

/** Wie der Speicher des Browsers: Object.keys nennt nur die Einträge. */
class Storage {
  [name: string]: unknown;
  getItem(name: string) {
    return this[name] ?? null;
  }
  setItem(name: string, value: string) {
    this[name] = value;
  }
  removeItem(name: string) {
    delete this[name];
  }
}

/**
 * Umgebung der Einheitstests: das Wenige vom Browser, das die Module schon beim Laden brauchen.
 * Übersetzt wird wie für den Browser (viteEnvironment), denn in der Fassung für den Server täte ein
 * $effect nichts.
 */
export default {
  name: 'browser',
  viteEnvironment: 'client',
  setup(global) {
    const page = new EventTarget();
    Object.assign(global, {
      addEventListener: page.addEventListener.bind(page),
      removeEventListener: page.removeEventListener.bind(page),
      dispatchEvent: page.dispatchEvent.bind(page),
      document: Object.assign(new EventTarget(), { visibilityState: 'visible', querySelector: () => null }),
      location: { hash: '', search: '', pathname: '/' },
      localStorage: new Storage(),
    });
    return { teardown: () => undefined };
  },
} satisfies Environment;
