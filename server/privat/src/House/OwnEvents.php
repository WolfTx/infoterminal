<?php

declare(strict_types=1);

namespace Infoterminal\House;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Text;
use Infoterminal\Words;

/**
 * Eigene Termine des Hauses, z. B. „Grillabend“.
 *
 * Datei eigene-termine.json, eine Liste; das Format steht in server/LIESMICH.md. Die Termine
 * werden bei jeder Anfrage neu gelesen, damit eine Änderung im Formular sofort sichtbar ist.
 */
final class OwnEvents
{
    public const FILE = 'eigene-termine.json';

    /** So viele Tage nach dem letzten Termin verschwindet ein Eintrag aus der Datei. */
    public const KEEP_DAYS = 30;

    /**
     * @param int $max so viele künftige Termine je Veranstaltung
     * @return list<array> Veranstaltung[] nach web/src/lib/types.ts, ohne solche, die vorbei sind
     */
    public static function present(?array $file, string $lang, DateTimeImmutable $now, int $max): array
    {
        $events = [];
        foreach (array_filter($file ?? [], 'is_array') as $entry) {
            $title = Text::pick($entry['titel'] ?? null, $lang);
            $dates = self::upcoming($entry, $now, $max + 1); // einer mehr verrät, ob es danach weitergeht
            if ($title === null || $dates === []) {
                continue;
            }
            $text = Text::pick($entry['text'] ?? null, $lang);
            // Kopierte Einträge tragen dieselbe Kennung, die Oberfläche braucht eindeutige.
            for ($id = 'h-' . self::key($entry), $count = 2; isset($events[$id]); $count++) {
                $id = 'h-' . self::key($entry) . "-$count";
            }
            $events[$id] = [
                'id' => $id,
                'herkunft' => 'haus',
                'titel' => Text::line($title[0]),
                'kurz' => null,
                'absaetze' => $text === null ? [] : explode("\n", $text[0]),
                'termine' => array_slice($dates, 0, $max),
                'termineBis' => count($dates) > $max ? self::until($entry, $now) : null,
                'reihe' => self::run($entry, $now),
                'ort' => Text::line($entry['ort'] ?? null),
                'gemeinde' => null,
                'entfernung' => null, // steht beim Gast in jedem Umkreis
                'treffpunkt' => null,
                'lat' => null,
                'lon' => null,
                'anmeldung' => null,
                'preis' => null,
                'web' => null,
                'veranstalter' => null,
                // Entscheidend ist der Text; ist nur der Titel übersetzt, soll das erkennbar sein.
                'textSprache' => ($text ?? $title)[1],
            ];
        }
        return array_values($events);
    }

    /** Kennung eines Eintrags; mit vorangestelltem h- steht sie in der Adresse der Veranstaltung. */
    public static function key(array $entry): string
    {
        $id = $entry['id'] ?? null;
        // Von Hand eingetragene Termine haben womöglich keine Kennung; dann eine, die sich mit
        // dem Inhalt nicht ändert, solange Titel und Tag gleich bleiben.
        return is_string($id) && preg_match('/^[a-z0-9-]{1,40}$/iD', $id)
            ? strtolower($id)
            : substr(hash('sha256', json_encode([$entry['titel'] ?? null, $entry['datum'] ?? null])), 0, 8);
    }

    public static function find(?array $file, string $key): ?array
    {
        foreach (array_filter($file ?? [], 'is_array') as $entry) {
            if (self::key($entry) === $key) {
                return $entry;
            }
        }
        return null;
    }

    /** Der Eintrag ohne Kennung und abgesagte Tage: alles, was im Formular steht */
    public static function content(array $entry): array
    {
        return array_diff_key($entry, ['id' => 0, 'faelltAus' => 0]);
    }

    /** Steht genau derselbe Termin schon unter einer anderen Kennung in der Datei? */
    public static function hasTwin(?array $file, string $key, array $content): bool
    {
        return in_array($content, array_map(self::content(...), self::without($file, $key)), true);
    }

    /** Dateiinhalt mit dem Eintrag: ersetzt den mit derselben Kennung oder kommt hinten dazu */
    public static function with(?array $file, array $entry): array
    {
        $file = array_values(array_filter($file ?? [], 'is_array'));
        $place = array_search($entry['id'], array_map(self::key(...), $file), true);
        $file[$place === false ? count($file) : $place] = $entry;
        return $file;
    }

    public static function without(?array $file, string $key): array
    {
        return array_values(array_filter($file ?? [], static fn (mixed $entry): bool => is_array($entry) && self::key($entry) !== $key));
    }

    /** Dateiinhalt ohne Einträge, die seit mehr als KEEP_DAYS Tagen vorbei sind, und ohne abgesagte Tage, auf die es nicht mehr ankommt */
    public static function withoutOld(?array $file, DateTimeImmutable $now): array
    {
        $oldest = Clock::shiftDay($now->format('Y-m-d'), -self::KEEP_DAYS);
        $kept = [];
        foreach ($file ?? [] as $entry) {
            if (is_array($entry) && (self::lastDay($entry) ?? $oldest) < $oldest) {
                continue;
            }
            if (isset($entry['faelltAus'])) {
                $entry['faelltAus'] = self::cancelled($entry, $now);
            }
            $kept[] = $entry;
        }
        return $kept;
    }

    /** Eintrag einer Reihe, die am Tag $day ausfällt oder doch stattfindet */
    public static function withDay(array $entry, string $day, bool $takesPlace, DateTimeImmutable $now): array
    {
        $cancelled = self::cancelled($entry, $now);
        $entry['faelltAus'] = $takesPlace ? array_values(array_diff($cancelled, [$day])) : [...$cancelled, $day];
        return $entry;
    }

    /** Findet er an mehreren Tagen je einmal statt? Dann lässt sich ein einzelner davon absagen. */
    public static function isSeries(array $entry): bool
    {
        $first = Clock::day($entry['datum'] ?? null);
        return $first !== null && self::weekdays($entry, $first) !== null;
    }

    /** Gehört der Tag zur Reihe, und ist er noch nicht vorbei? Einer, der ausfällt, gehört weiter dazu. */
    public static function includes(array $entry, mixed $day, DateTimeImmutable $now): bool
    {
        $first = Clock::day($entry['datum'] ?? null);
        $last = Clock::day($entry['bisDatum'] ?? null);
        return $first !== null && Clock::day($day) !== null
            && $day >= max($first, $now->format('Y-m-d')) && ($last === null || $day <= $last)
            && in_array(self::weekday($day), self::weekdays($entry, $first) ?? [], true);
    }

    /** @return list<string> Tage ab heute, an denen die Reihe ausfällt */
    public static function cancelled(array $entry, DateTimeImmutable $now): array
    {
        $days = array_filter((array) ($entry['faelltAus'] ?? []), static fn (mixed $day): bool => self::includes($entry, $day, $now));
        sort($days);
        return array_values(array_unique($days));
    }

    /**
     * Nächster Termin, der nicht schon vorbei ist. Anders als in upcoming() fehlt einer von heute, sobald er
     * zu Ende ist: Wer abends absagt, meint nicht mehr den vom Vormittag.
     *
     * @return array{datum: string, von: string|null, bis: string|null, bisDatum: string|null}|null
     */
    public static function next(array $entry, DateTimeImmutable $now): ?array
    {
        foreach (self::upcoming($entry, $now, 2) as $date) {
            if (!self::isOver($date, $now)) {
                return $date;
            }
        }
        return null;
    }

    /** Wann, in Worten: „Jeden Mittwoch, 18:30 Uhr“ */
    public static function describe(array $entry, DateTimeImmutable $now): string
    {
        $first = Clock::day($entry['datum'] ?? null);
        if ($first === null) {
            return 'Ohne gültiges Datum';
        }
        $last = Clock::day($entry['bisDatum'] ?? null);
        $isLonger = $last !== null && $last > $first;
        $weekdays = self::weekdays($entry, $first);
        $names = array_values(array_intersect_key(Words::WEEKDAYS, array_flip($weekdays ?? [])));
        $days = match (true) {
            $weekdays === null => ucfirst(Words::day($first, $now)),
            count($names) === 0 => 'Ohne gültigen Wochentag',
            count($names) === 1 => "Jeden $names[0]",
            count($names) === 7 => 'Jeden Tag',
            default => 'Jeden ' . implode(', ', array_slice($names, 0, -1)) . ' und ' . end($names),
        };
        $from = Text::time($entry['von'] ?? null);
        $to = Text::time($entry['bis'] ?? null);
        return $days
            . ($weekdays !== null && $first > $now->format('Y-m-d') ? ($isLonger ? ' von ' : ' ab ') . Words::day($first, $now) : '')
            . ($isLonger ? ' bis ' . Words::day($last, $now) : '')
            . match (true) {
                $from === null => '',
                $to === null => ", $from Uhr",
                default => ", $from bis $to Uhr",
            };
    }

    /**
     * Nächste Termine eines Eintrags, ohne die abgesagten; leer = vorbei
     *
     * @return list<array{datum: string, von: string|null, bis: string|null, bisDatum: string|null}>
     */
    public static function upcoming(array $entry, DateTimeImmutable $now, int $max): array
    {
        $today = $now->format('Y-m-d');
        $first = Clock::day($entry['datum'] ?? null);
        if ($first === null) {
            return [];
        }
        $last = Clock::day($entry['bisDatum'] ?? null);
        $date = static fn (string $day, ?string $until = null): array => [
            'datum' => $day,
            'von' => Text::time($entry['von'] ?? null),
            'bis' => Text::time($entry['bis'] ?? null),
            'bisDatum' => $until,
        ];

        $weekdays = self::weekdays($entry, $first);
        if ($weekdays === null) {
            // Hier bezeichnet bisDatum den letzten Tag einer Veranstaltung, die mehrere ganze Tage dauert.
            return max($first, $last ?? $first) < $today ? [] : [$date($first, $last !== null && $last > $first ? $last : null)];
        }

        $dates = [];
        $cancelled = self::cancelled($entry, $now);
        $day = max($first, $today);
        // Spätestens nach sieben Tagen kommt ein passender Wochentag; die Grenze schützt vor
        // Einträgen, die keinen gültigen enthalten.
        for ($step = 0; $step < 7 * ($max + count($cancelled)) && count($dates) < $max && ($last === null || $day <= $last); $step++) {
            if (in_array(self::weekday($day), $weekdays, true) && !in_array($day, $cancelled, true)) {
                $dates[] = $date($day);
            }
            $day = Clock::shiftDay($day, 1);
        }
        return $dates;
    }

    /**
     * Erster und letzter Tag, wenn der Termin jeden Tag am Stück stattfindet; ohne letzten Tag null,
     * ebenso, solange noch ein abgesagter Tag bevorsteht
     *
     * @return array{von: string, bis: string}|null
     */
    private static function run(array $entry, DateTimeImmutable $now): ?array
    {
        $first = Clock::day($entry['datum'] ?? null);
        $last = Clock::day($entry['bisDatum'] ?? null);
        if ($first === null || $last === null || $last <= $first || self::cancelled($entry, $now) !== []) {
            return null;
        }
        $weekdays = self::weekdays($entry, $first);
        return $weekdays === null || array_diff(range(1, 7), $weekdays) === [] ? ['von' => $first, 'bis' => $last] : null;
    }

    /** Tag des letzten Termins einer Reihe; „offen“, wenn sie kein Ende hat */
    private static function until(array $entry, DateTimeImmutable $now): string
    {
        $last = self::lastDay($entry);
        $cancelled = self::cancelled($entry, $now);
        while ($last !== null && (!self::includes($entry, $last, $now) || in_array($last, $cancelled, true))) {
            $last = Clock::shiftDay($last, -1);
        }
        return $last ?? 'offen';
    }

    /** Letzter Tag eines Eintrags; null = kein Ende oder kein gültiges Datum */
    private static function lastDay(array $entry): ?string
    {
        $first = Clock::day($entry['datum'] ?? null);
        $last = Clock::day($entry['bisDatum'] ?? null);
        return $first === null || self::weekdays($entry, $first) !== null ? $last : max($first, $last ?? $first);
    }

    /** Gerechnet wie isOver in web/src/lib/events.ts: ohne Ende zwei Stunden nach Beginn */
    private static function isOver(array $date, DateTimeImmutable $now): bool
    {
        ['datum' => $day, 'von' => $from, 'bis' => $to, 'bisDatum' => $last] = $date;
        $end = new DateTimeImmutable(($last ?? $day) . ' ' . ($to ?? $from ?? '24:00'), Clock::zone());
        return $now >= match (true) {
            $from !== null && $to === null => $end->modify('+2 hours'),
            $from !== null && $to <= $from => $end->modify('+1 day'),
            default => $end,
        };
    }

    /** @return list<int>|null Wochentage, an denen der Termin stattfindet; null = keine Reihe, auch wenn er mehrere ganze Tage dauert */
    private static function weekdays(array $entry, string $first): ?array
    {
        return match ($entry['wiederholung'] ?? null) {
            'taeglich' => range(1, 7),
            'woechentlich' => array_map('intval', array_filter((array) ($entry['wochentage'] ?? []), 'is_numeric'))
                ?: [self::weekday($first)],
            // Wer „25. bis 27. Dezember, 18:00 bis 22:00 Uhr“ einträgt, meint die Uhrzeit für jeden dieser Tage.
            default => Text::time($entry['von'] ?? null) !== null && (Clock::day($entry['bisDatum'] ?? null) ?? $first) > $first ? range(1, 7) : null,
        };
    }

    /** 1 = Montag … 7 = Sonntag */
    private static function weekday(string $day): int
    {
        return (int) (new DateTimeImmutable($day))->format('N');
    }
}
