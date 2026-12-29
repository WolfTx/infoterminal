/** „dalle 10:00 alle 12:30“ ist die längste einfache Zeitangabe. Was darüber hinausgeht, ist ein Satz. */
const LONGEST = 22;

/** Kurze Angaben stehen groß, damit man sie auf einen Blick findet; ein Satz liest sich in Textgröße besser. */
export function isShort(value: string): boolean {
  return value.length <= LONGEST;
}
