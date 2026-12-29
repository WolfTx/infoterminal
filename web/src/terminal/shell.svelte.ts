import type { Snippet } from 'svelte';

/** Blättern im Hauptbereich einer Seite. Die Schaltflächen dafür stehen in der Bodenleiste. */
export interface Pager {
  readonly canBack: boolean;
  readonly canForward: boolean;
  back(): void;
  forward(): void;
}

/** Was eine Themenseite dem Rahmen mitgibt */
export interface PageParts {
  /** Auswahlkarten auf dem Boden über der Leiste */
  strip: Snippet | undefined;
  /** Schaltflächen der Seite in der Mitte der Leiste, z. B. Lautstärke */
  tools: Snippet | undefined;
  /** mehrere lange Schaltflächen: Hochkant brauchen sie auch ohne Blättern eine eigene Zeile. */
  crowded: boolean;
  /** rechte Spalte, wenn sie auf schmalen Geräten ans Ende des Lesebereichs wandert (ScrollArea) */
  side: Snippet | undefined;
  /** eigenes Zeitlimit der Seite in Sekunden, z. B. beim Fernsehen; null = Standard */
  limit: number | null;
}

/** Boden und Leiste gehören dem Rahmen, damit sie beim Seitenwechsel stehen bleiben und sich nur heben oder senken. */
class Shell {
  page = $state.raw<PageParts | null>(null);
  pager = $state.raw<Pager | null>(null);
  /** Schmales Gerät im Querformat, z. B. 10 Zoll */
  narrow = $state(false);

  get strip(): Snippet | undefined {
    return this.page?.strip;
  }
  get tools(): Snippet | undefined {
    return this.page?.tools;
  }
  get side(): Snippet | undefined {
    return this.page?.side;
  }
  get limit(): number | null {
    return this.page?.limit ?? null;
  }
  /** Passt der Lesebereich nicht auf den Schirm? */
  get paging(): boolean {
    return this.pager !== null && (this.pager.canBack || this.pager.canForward);
  }
  /** Hochkant wird die Leiste dann zweizeilig (Bar.svelte, Höhe in App.svelte). */
  get twoRows(): boolean {
    return this.page?.tools !== undefined && (this.paging || this.page.crowded);
  }
}

export const shell = new Shell();
