<?php

declare(strict_types=1);

namespace Infoterminal;

use DateTimeImmutable;
use DateTimeInterface;
use DateTimeZone;

/**
 * Die einzige Uhr des Servers, immer in Südtiroler Zeit.
 *
 * Kein anderer Code fragt time() oder new DateTime('now'). Nur so lassen sich Tests und
 * Bildschirmtests auf den Zeitpunkt einer Aufzeichnung stellen.
 */
final class Clock
{
    private function __construct(private readonly ?DateTimeImmutable $fixed)
    {
    }

    public static function real(): self
    {
        return new self(null);
    }

    /** Uhr, die auf einem Zeitpunkt stehen bleibt, z. B. "2026-12-23T11:45:00+01:00". */
    public static function fixed(string $moment): self
    {
        return new self((new DateTimeImmutable($moment, self::zone()))->setTimezone(self::zone()));
    }

    public function now(): DateTimeImmutable
    {
        return $this->fixed ?? new DateTimeImmutable('now', self::zone());
    }

    /** Sekunden seit einem Zeitpunkt; null, wenn es keinen gibt oder er in der Zukunft liegt. */
    public function age(?DateTimeImmutable $moment): ?int
    {
        if ($moment === null) {
            return null;
        }
        $age = $this->now()->getTimestamp() - $moment->getTimestamp();
        // Liegt der Zeitpunkt deutlich voraus, ging die Uhr beim Speichern falsch. Dann ist das
        // Alter unbekannt; eine 0 sähe aus, als wäre gerade eben etwas geschehen.
        return $age < -60 ? null : max(0, $age);
    }

    public static function zone(): DateTimeZone
    {
        static $zone = new DateTimeZone('Europe/Rome');
        return $zone;
    }

    /**
     * Liest eine Zeitangabe einer Quelle. Ohne eigene Zeitzone gilt $zone: Manche Quellen
     * liefern Ortszeit ohne Zusatz. Gibt null zurück, wenn die Angabe unbrauchbar ist.
     */
    public static function parse(mixed $moment, ?DateTimeZone $zone = null): ?DateTimeImmutable
    {
        // Ohne das Muster würde DateTimeImmutable auch "", "now" oder "monday" annehmen, und in
        // "2026-12-23T" ohne Uhrzeit das T als Zeitzone lesen.
        if (!is_string($moment) || !preg_match('/^\d{4}-\d{2}-\d{2}(T\d|\s|$)/', $moment)) {
            return null;
        }
        try {
            return (new DateTimeImmutable($moment, $zone ?? self::zone()))->setTimezone(self::zone());
        } catch (\Exception) {
            return null;
        }
    }

    /** Zeitangabe für die Schnittstelle: 2026-12-23T11:45:00+01:00 */
    public static function iso(DateTimeInterface $moment): string
    {
        return $moment->format(DateTimeInterface::ATOM);
    }

    /** Prüft einen Kalendertag im Format YYYY-MM-DD, auch auf Tage wie den 30. Februar. */
    public static function day(mixed $day): ?string
    {
        if (!is_string($day) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $day, $part)) {
            return null;
        }
        return checkdate((int) $part[2], (int) $part[3], (int) $part[1]) ? $day : null;
    }

    /** Verschiebt einen Kalendertag um ganze Tage, unabhängig von der Zeitumstellung. */
    public static function shiftDay(string $day, int $days): string
    {
        return (new DateTimeImmutable($day . ' 12:00', new DateTimeZone('UTC')))
            ->modify(($days < 0 ? '' : '+') . $days . ' days')
            ->format('Y-m-d');
    }
}
