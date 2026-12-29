<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use DateTimeImmutable;
use Infoterminal\House\OwnEvents;

/** Formular für einen eigenen Termin des Hauses */
final class EventForm extends Form
{
    public const MAX_TITLE = 80;
    public const MAX_TEXT = 400;
    public const MAX_PLACE = 80;

    /** Wonach die Seite einmal fragt, bevor sie speichert; der Wortlaut steht in vorlagen/termin.php */
    public const DELETED = 'geloescht';
    public const CHANGED = 'geaendert';
    public const TWIN = 'doppelt';

    /** Auswahl im Formular → Feld „wiederholung“ in der Datei */
    private const REPEAT = ['einmal' => null, 'woche' => 'woechentlich', 'tag' => 'taeglich'];

    /** Füllt das Formular mit einem gespeicherten Termin. */
    public static function from(array $entry): self
    {
        $text = static fn (mixed $value): string => is_string($value) ? $value : '';
        $input = [
            'art' => array_search($entry['wiederholung'] ?? null, self::REPEAT, true) ?: 'einmal',
            'wochentage' => array_map('strval', array_filter((array) ($entry['wochentage'] ?? []), 'is_numeric')),
            'ort' => $text($entry['ort'] ?? null),
            'datum' => $text($entry['datum'] ?? null),
            'bis_datum' => $text($entry['bisDatum'] ?? null),
            'von' => $text($entry['von'] ?? null),
            'bis' => $text($entry['bis'] ?? null),
            'stand' => self::version(OwnEvents::content($entry)),
        ];
        foreach (['de', 'it', 'en'] as $lang) {
            $input["titel_$lang"] = $text($entry['titel'][$lang] ?? null);
            $input["text_$lang"] = $text($entry['text'][$lang] ?? null);
        }
        return new self($input);
    }

    /**
     * @param array|null $old Eintrag, den das Formular ändert
     * @return array|null Eintrag für eigene-termine.json, noch ohne Kennung; null = Fehler stehen in $errors
     */
    public function check(DateTimeImmutable $now, ?array $old = null): ?array
    {
        $entry = [];
        foreach (['de', 'it', 'en'] as $lang) {
            $entry['titel'][$lang] = $this->text("titel_$lang", self::MAX_TITLE);
            $entry['text'][$lang] = $this->text("text_$lang", self::MAX_TEXT, true);
        }
        if ($entry['titel']['de'] === '') {
            $this->errors['titel_de'] = 'Bitte geben Sie dem Termin einen Namen, zum Beispiel „Grillabend“.';
        }
        $entry['ort'] = $this->text('ort', self::MAX_PLACE) ?: null;

        $kind = $this->value('art');
        if (!array_key_exists($kind, self::REPEAT)) {
            $this->errors['art'] = 'Bitte wählen Sie, wie oft der Termin stattfindet.';
            $kind = 'einmal';
        }
        $entry['wiederholung'] = self::REPEAT[$kind];
        $entry['wochentage'] = $kind === 'woche' ? array_values(array_filter(range(1, 7), fn (int $day): bool => $this->has('wochentage', (string) $day))) : [];
        if ($kind === 'woche' && $entry['wochentage'] === []) {
            $this->errors['wochentage'] = 'Bitte wählen Sie mindestens einen Wochentag.';
        }
        $this->checkDays($entry, $kind === 'einmal', $now);
        $this->checkTimes($entry);

        if ($this->errors === [] && OwnEvents::next($entry, $now) === null) {
            $this->reportPast($entry, $now);
        }
        $this->checkTranslations('titel', 'Name', $entry['titel'], $old['titel'] ?? null);
        $this->checkTranslations('text', 'Text', $entry['text'], $old['text'] ?? null);
        return $this->errors === [] ? $entry : null;
    }

    /** Was schon vorbei ist, käme nie ans Terminal. */
    private function reportPast(array $entry, DateTimeImmutable $now): void
    {
        if (OwnEvents::upcoming($entry, $now, 1) !== []) {
            $this->errors['bis'] = $entry['bis'] === null
                ? 'Ohne Ende gilt der Termin zwei Stunden nach dem Beginn als vorbei, also heute schon. Stimmt der Beginn? Dann geben Sie bitte auch das Ende an.'
                : 'Um diese Zeit ist der Termin heute schon vorbei. Stimmen Tag und Uhrzeit?';
            return;
        }
        $this->errors[$entry['bisDatum'] === null ? 'datum' : 'bis_datum'] = match (true) {
            ($entry['bisDatum'] ?? $entry['datum']) < $now->format('Y-m-d') => 'Dieser Tag ist schon vorbei. Bitte wählen Sie heute oder einen späteren.',
            default => 'Bis zu diesem Tag kommt keiner der gewählten Wochentage mehr vor.',
        };
    }

    private function checkDays(array &$entry, bool $isSingle, DateTimeImmutable $now): void
    {
        $entry['datum'] = $this->day('datum', $now);
        $entry['bisDatum'] = $this->day('bis_datum', $now);
        if ($entry['datum'] === null && !isset($this->errors['datum'])) {
            if ($isSingle) {
                $this->errors['datum'] = 'Bitte geben Sie an, an welchem Tag der Termin stattfindet.';
            } else {
                $entry['datum'] = $now->format('Y-m-d');
            }
        }
        if ($entry['datum'] !== null && $entry['bisDatum'] !== null && $entry['bisDatum'] < $entry['datum']) {
            $this->errors['bis_datum'] ??= 'Der letzte Tag liegt vor dem ersten.';
        }
    }

    private function checkTimes(array &$entry): void
    {
        $entry['von'] = $this->time('von');
        $entry['bis'] = $this->time('bis');
        if ($entry['bis'] === null || isset($this->errors['von'])) {
            return;
        }
        if ($entry['von'] === null) {
            $this->errors['von'] = 'Bitte geben Sie auch an, wann der Termin beginnt.';
        } elseif ($entry['bis'] === $entry['von'] || ($entry['bis'] < $entry['von'] && $entry['bis'] > '06:00')) {
            // Ein Ende in den frühen Morgenstunden ist gemeint: Der Abend geht über Mitternacht.
            $this->errors['bis'] = 'Das Ende liegt nicht nach dem Beginn.';
        }
    }
}
