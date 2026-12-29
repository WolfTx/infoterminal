<?php

declare(strict_types=1);

namespace Infoterminal;

use DateTimeImmutable;

/**
 * Termine als Kalenderdatei (.ics) nach RFC 5545.
 *
 * Sie kommt vom Server und nicht aus der Seite, weil Safari auf dem iPhone mit einer im Browser
 * erzeugten Datei nichts anfangen kann. Eine ausgelieferte öffnet gleich den Kalender.
 */
final class CalendarFile
{
    /** Die Norm verlangt zur Zeitzone ihre Regeln; so stimmt die Uhrzeit auch auf Handys mit anderer Zeitzone. */
    private const ZONE_RULES = [
        'BEGIN:VTIMEZONE',
        'TZID:Europe/Rome',
        'BEGIN:DAYLIGHT',
        'DTSTART:19700329T020000',
        'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU',
        'TZOFFSETFROM:+0100',
        'TZOFFSETTO:+0200',
        'TZNAME:CEST',
        'END:DAYLIGHT',
        'BEGIN:STANDARD',
        'DTSTART:19701025T030000',
        'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU',
        'TZOFFSETFROM:+0200',
        'TZOFFSETTO:+0100',
        'TZNAME:CET',
        'END:STANDARD',
        'END:VTIMEZONE',
    ];

    /**
     * @param list<array{id: string, titel: string, termin: array, text: string, ort: string, url: string, lat: float|null, lon: float|null}> $entries
     *        termin wie Termin in web/src/lib/types.ts. Die Kennung bleibt bei demselben Termin gleich,
     *        damit der Kalender ihn beim zweiten Speichern nicht verdoppelt.
     * @param string $domain macht die Kennungen weltweit eindeutig, z. B. die Webseite des Hauses
     */
    public static function of(array $entries, DateTimeImmutable $now, string $domain): string
    {
        $lines = ['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//T-Wolf.it//Infoterminal//DE', ...self::ZONE_RULES];
        foreach ($entries as $entry) {
            array_push(
                $lines,
                'BEGIN:VEVENT',
                "UID:$entry[id]@$domain",
                'DTSTAMP:' . gmdate('Ymd\THis\Z', $now->getTimestamp()),
                ...self::period($entry['termin']),
                ...[
                    'SUMMARY:' . self::escape($entry['titel']),
                    'DESCRIPTION:' . self::escape($entry['text']),
                    'LOCATION:' . self::escape($entry['ort']),
                    "URL:$entry[url]",
                    ...($entry['lat'] === null || $entry['lon'] === null ? [] : ["GEO:$entry[lat];$entry[lon]"]),
                    'END:VEVENT',
                ],
            );
        }
        return implode('', array_map(self::fold(...), [...$lines, 'END:VCALENDAR']));
    }

    /** @return array{string, string} Beginn und Ende */
    private static function period(array $date): array
    {
        ['datum' => $first, 'von' => $start, 'bis' => $end, 'bisDatum' => $last] = $date;
        $digits = static fn (string $value): string => strtr($value, ['-' => '', ':' => '']);
        if ($start === null) {
            // Ganztägig zählt der erste Tag danach als Ende.
            return ["DTSTART;VALUE=DATE:{$digits($first)}", "DTEND;VALUE=DATE:{$digits(Clock::shiftDay($last ?? $first, 1))}"];
        }
        [$endDay, $endTime] = match (true) {
            // 20:00 bis 02:00: Das Ende liegt am nächsten Tag, ohne dass bisDatum gesetzt ist.
            $end !== null => [$last ?? ($end <= $start ? Clock::shiftDay($first, 1) : $first), $end],
            // Ohne bekanntes Ende: mehrtägig bis zum Schluss des letzten Tages, sonst zwei Stunden. So lange
            // steht der Termin auch auf den Seiten noch im Programm (isOver in web/src/lib/events.ts).
            $last !== null => [Clock::shiftDay($last, 1), '00:00'],
            default => explode(' ', (new DateTimeImmutable("$first $start", Clock::zone()))->modify('+2 hours')->format('Y-m-d H:i')),
        };
        $at = static fn (string $day, string $time): string => "TZID=Europe/Rome:{$digits($day)}T{$digits($time)}00";
        return ["DTSTART;{$at($first, $start)}", "DTEND;{$at($endDay, $endTime)}"];
    }

    private static function escape(string $text): string
    {
        return strtr($text, ['\\' => '\\\\', ';' => '\\;', ',' => '\\,', "\r\n" => '\\n', "\n" => '\\n']);
    }

    /** Höchstens 75 Oktette je Zeile, samt dem Leerzeichen, mit dem eine Fortsetzung beginnt; ein Zeichen wird nie zerteilt. */
    private static function fold(string $line): string
    {
        $folded = mb_strcut($line, 0, 75, 'UTF-8');
        for ($rest = substr($line, strlen($folded)); $rest !== ''; $rest = substr($rest, strlen($part))) {
            $part = mb_strcut($rest, 0, 74, 'UTF-8');
            $folded .= "\r\n $part";
        }
        return "$folded\r\n";
    }
}
