<?php

declare(strict_types=1);

namespace Infoterminal;

use DateTimeImmutable;

/**
 * Zeitangaben in Worten, wie man sie sagen würde: „heute, 14:05 Uhr“, „vor 3 Minuten“.
 * Für Verwaltung, Statusseite und Mails; ohne die Erweiterung intl, die auf dem Webspace fehlen kann.
 */
final class Words
{
    public const WEEKDAYS = [1 => 'Montag', 'Dienstag', 'Mittwoch', 'Donnerstag', 'Freitag', 'Samstag', 'Sonntag'];

    /** In Südtirol heißt der erste Monat Jänner. */
    private const MONTHS = [1 => 'Jänner', 'Februar', 'März', 'April', 'Mai', 'Juni', 'Juli', 'August', 'September', 'Oktober', 'November', 'Dezember'];

    /** Mittwoch, 23. Dezember; mit Jahr, wenn es nicht das laufende ist */
    public static function date(string $day, DateTimeImmutable $now): string
    {
        $date = new DateTimeImmutable($day);
        return self::WEEKDAYS[(int) $date->format('N')] . ', ' . $date->format('j. ') . self::MONTHS[(int) $date->format('n')]
            . ($date->format('Y') === $now->format('Y') ? '' : $date->format(' Y'));
    }

    /** heute, morgen, gestern oder das Datum */
    public static function day(string $day, DateTimeImmutable $now): string
    {
        $today = $now->format('Y-m-d');
        return match ($day) {
            $today => 'heute',
            Clock::shiftDay($today, 1) => 'morgen',
            Clock::shiftDay($today, -1) => 'gestern',
            default => self::date($day, $now),
        };
    }

    /** heute, 14:05 Uhr */
    public static function moment(DateTimeImmutable $moment, DateTimeImmutable $now): string
    {
        return self::day($moment->format('Y-m-d'), $now) . $moment->format(', H:i') . ' Uhr';
    }

    /** vor 3 Minuten */
    public static function ago(int $seconds): string
    {
        return $seconds < 60 ? 'gerade eben' : 'vor ' . self::span($seconds, true);
    }

    /** eine Stunde, 5 Stunden, 1 Tag 4 Stunden; mit $dative so, wie es nach „vor“ steht: 5 Tagen */
    public static function span(int $seconds, bool $dative = false): string
    {
        $minutes = intdiv($seconds, 60);
        [$number, $unit, $rest, $small] = match (true) {
            $minutes < 60 => [$minutes, 'Minute', 0, ''],
            $minutes < 1440 => [intdiv($minutes, 60), 'Stunde', $minutes % 60, 'Minute'],
            default => [intdiv($minutes, 1440), 'Tag', intdiv($minutes % 1440, 60), 'Stunde'],
        };
        $count = static fn (int $number, string $unit): string => "$number $unit" . match (true) {
            $number === 1 => '',
            $unit === 'Tag' => $dative ? 'en' : 'e',
            default => 'n',
        };
        return match (true) {
            $minutes < 1 => 'weniger als ' . ($dative ? 'einer' : 'eine') . ' Minute',
            // Die kleinere Einheit nur, solange sie ins Gewicht fällt
            $rest > 0 && $number < 3 => $count($number, $unit) . ' ' . $count($rest, $small),
            $number > 1 => $count($number, $unit),
            $unit === 'Tag' => $dative ? 'einem Tag' : 'ein Tag',
            default => ($dative ? 'einer' : 'eine') . " $unit",
        };
    }
}
