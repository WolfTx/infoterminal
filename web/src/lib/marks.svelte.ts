/**
 * „Vom Hotel zu bestätigen“: In der Vorführung sind Angaben gekennzeichnet, die noch niemand im
 * Haus geprüft hat. Im Betrieb schaltet die Einstellung `markierungen` das ab.
 */
class Marks {
  show = $state(false);
}

export const marks = new Marks();
