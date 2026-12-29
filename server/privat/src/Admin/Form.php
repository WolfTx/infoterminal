<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Text;

/**
 * Eingaben eines Formulars samt Fehlertexten.
 *
 * Unzulässige Eingaben bleiben stehen, damit niemand etwas zweimal tippen muss. Geprüft wird nur
 * hier und nicht zusätzlich im Browser: Dessen Meldungen klängen auf jedem Gerät anders.
 */
abstract class Form
{
    /** @var array<string, string> Fehlertext nach Feld */
    public array $errors = [];

    /** @var list<string> Was das Formular schon gefragt hat, für das versteckte Feld „gefragt“ */
    public array $asked;

    /** @param array<string, string|list<string>> $input Eingaben nach Feld */
    public function __construct(private readonly array $input)
    {
        $this->asked = array_values(array_filter(explode(' ', $this->value('gefragt'))));
    }

    public function value(string $field): string
    {
        $value = $this->input[$field] ?? '';
        return is_string($value) ? $value : '';
    }

    /** Ist ein Kästchen der Gruppe $field angekreuzt? */
    public function has(string $field, string $choice): bool
    {
        return in_array($choice, (array) ($this->input[$field] ?? []), true);
    }

    /**
     * Fragt nach, bevor gespeichert wird. false = Die Frage stand schon im Formular: Wer es damit noch
     * einmal schickt, hat sie beantwortet.
     */
    public function ask(string $question): bool
    {
        $isNew = !in_array($question, $this->asked, true);
        if ($isNew) {
            $this->asked[] = $question;
        }
        return $isNew;
    }

    /**
     * Hat jemand den gespeicherten Inhalt geändert, während das Formular offen stand? Seine Änderung ginge
     * unbemerkt verloren. Steht dort schon, was dieses Formular speichern will, hat nur jemand zweimal getippt.
     *
     * @param array|null $new was das Formular speichern will; null = noch nichts, es hat Fehler
     */
    public function isOutdated(array $stored, ?array $new): bool
    {
        $known = $this->value('stand');
        return $known !== '' && !in_array(self::version($stored), [$known, self::version($new)], true);
    }

    /** Merkmal eines gespeicherten Inhalts für das versteckte Feld „stand“ */
    public static function version(?array $content): string
    {
        return $content === null ? 'leer' : substr(hash('sha256', json_encode($content)), 0, 12);
    }

    /**
     * Ist nur der deutsche Text neu, sagt die Übersetzung womöglich noch das Alte. Das Personal soll es
     * erfahren, bevor es ein Gast liest.
     *
     * @param string $noun wie das Feld im Satz heißt: Text oder Name
     * @param array<string, string> $new Texte je Sprache, wie sie gespeichert würden
     * @param mixed $old dieselben, wie sie bisher gespeichert sind; null = noch keine
     */
    protected function checkTranslations(string $field, string $noun, array $new, mixed $old): void
    {
        $isOld = static fn (string $lang): bool => $new[$lang] === (Text::block($old[$lang] ?? null) ?? '');
        foreach (['it' => 'italienische', 'en' => 'englische'] as $lang => $language) {
            if ($new[$lang] !== '' && $isOld($lang) && !$isOld('de') && $this->ask("{$field}_$lang")) {
                $this->errors["{$field}_$lang"] ??= "Der $language $noun ist noch der alte. Passt er noch? Dann speichern Sie noch einmal. Sonst ändern oder leeren Sie ihn.";
            }
        }
    }

    /** Text eines Felds; zu lange meldet es, statt sie abzuschneiden. */
    protected function text(string $field, int $max, bool $isBlock = false): string
    {
        $value = $this->value($field);
        $text = ($isBlock ? Text::block($value) : Text::line($value)) ?? '';
        $excess = mb_strlen($text) - $max;
        if ($excess > 0) {
            $this->errors[$field] = "Der Text ist $excess Zeichen zu lang. Bitte kürzen Sie ihn auf höchstens $max Zeichen.";
        }
        return $text;
    }

    /**
     * Kalendertag als JJJJ-MM-TT; null, wenn das Feld leer oder unlesbar ist. Browser schicken dieses
     * Format von selbst. Wo es keine Datumsauswahl gibt, tippt man 24.12.2026 oder 24.12.
     */
    protected function day(string $field, DateTimeImmutable $now): ?string
    {
        $value = trim($this->value($field));
        if ($value === '') {
            return null;
        }
        $day = Clock::day($value);
        if ($day === null && preg_match('/^(\d{1,2})\.\s*(\d{1,2})\.\s*(\d{4})?$/', $value, $part)) {
            $day = Clock::day(sprintf('%04d-%02d-%02d', $part[3] ?? $now->format('Y'), $part[2], $part[1]));
            if ($day !== null && !isset($part[3]) && $day < $now->format('Y-m-d')) {
                $day = Clock::day(sprintf('%04d-%02d-%02d', $now->format('Y') + 1, $part[2], $part[1]));
            }
        }
        if ($day === null) {
            $this->errors[$field] = 'Dieses Datum gibt es nicht. Bitte schreiben Sie es so: ' . $now->format('d.m.Y');
        } elseif ($day > $now->modify('+2 years')->format('Y-m-d')) {
            $this->errors[$field] = 'Dieser Tag liegt mehr als zwei Jahre in der Zukunft. Stimmt das Jahr?';
        }
        return $day;
    }

    /** Uhrzeit als HH:MM; null, wenn das Feld leer oder unlesbar ist */
    protected function time(string $field): ?string
    {
        $value = trim(preg_replace('/\s*Uhr$/i', '', $this->value($field)));
        if ($value === '') {
            return null;
        }
        $value = strtr($value, '.', ':');
        $time = Text::time(str_contains($value, ':') ? $value : "$value:00");
        if ($time === null) {
            $this->errors[$field] = 'Diese Uhrzeit gibt es nicht. Bitte schreiben Sie sie so: 18:30';
        }
        return $time;
    }
}
