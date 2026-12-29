<?php

declare(strict_types=1);

namespace Infoterminal\Live;

use DateTimeImmutable;

/**
 * Eine fremde Datenquelle.
 *
 * Abruf und Umwandlung sind getrennt: Die Klasse nennt nur Adressen und wandelt Antworten um,
 * geholt und aufgehoben wird in LiveCache. So lässt sich jede Umwandlung mit aufgezeichneten
 * Antworten prüfen.
 *
 * parse() ergibt eine Zwischenform mit allen Sprachen und Zeitpunkten, die im Zwischenspeicher
 * liegt. Was vom Augenblick oder von der Sprache abhängt (vergangene Abfahrten weglassen,
 * Texte wählen), macht erst present() der jeweiligen Klasse beim Ausliefern. Ein alter Stand
 * zeigt dadurch nie Abfahrten, die längst weg sind.
 */
abstract class Source
{
    /** Bei jeder Änderung der Zwischenform erhöhen: Einen Stand mit anderer Nummer liest niemand mehr. */
    public const FORMAT = 1;

    /** Dateiname im Zwischenspeicher: Kleinbuchstaben, Ziffern, Bindestrich */
    abstract public function name(): string;

    /** So viele Sekunden gilt ein Stand als frisch. */
    abstract public function ttl(): int;

    /** @return array<string, string> Name der Anfrage (zugleich der Aufzeichnung) → Adresse */
    abstract public function requests(DateTimeImmutable $now): array;

    /**
     * Weitere Anfragen, die sich erst aus den ersten Antworten ergeben, z. B. Seite 2 und 3.
     *
     * @param array<string, mixed> $answers entpackte Antworten nach Name der Anfrage
     * @return array<string, string>
     */
    public function followUps(array $answers, DateTimeImmutable $now): array
    {
        return [];
    }

    /** Heißt „nicht gefunden“ bei dieser Quelle „gibt es zurzeit nicht“? parse() bekommt dann null. */
    public function acceptsMissing(): bool
    {
        return false;
    }

    /**
     * @param array<string, mixed> $answers entpackte Antworten nach Name der Anfrage
     * @throws UnusableAnswer wenn der Aufbau nicht stimmt; der letzte Stand bleibt dann erhalten. Das gilt
     *                        auch, wenn Einträge da sind und keiner lesbar ist: Als Erfolg gespeichert,
     *                        läse der Gast „keine Meldung“, wo es nur keine Auskunft gibt.
     */
    abstract public function parse(array $answers, DateTimeImmutable $now): array;

    /** @return array{name: string, url: string, lizenz?: string} */
    abstract public function credit(string $lang): array;
}
