/** Eine Angabe aus Live-Daten. `usual` gilt, solange es keine gibt oder eine Antwort nicht passt; die Seite bleibt stehen. */
export function safe<T>(usual: T, current: () => T | undefined): T {
  try {
    return current() ?? usual;
  } catch (error) {
    console.error('Angabe aus Live-Daten fehlgeschlagen', error);
    return usual;
  }
}

/** Die Quelle ohne ihre Daten. Scheitert ein Baustein an einer Antwort, sagt er damit, dass es gerade keine Angaben gibt. */
export function withoutData<Source extends object>(source: Source): Source {
  return { ...source, data: null, live: null, stale: true, loading: false };
}
