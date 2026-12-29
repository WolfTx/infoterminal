<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\House\Notice;

/** Formular „Hinweis des Hauses“ */
final class NoticeForm extends Form
{
    /** Mehr liest im Vorbeigehen niemand, und die Startseite hat nur für wenige Zeilen Platz. */
    public const MAX = 220;

    /** Frage an jemanden, der einen Hinweis ersetzt, den er nicht gesehen hat */
    public const CHANGED = 'geaendert';

    /** Füllt das Formular mit dem Hinweis, der gerade gilt; ohne einen bleibt es leer. */
    public static function from(?array $file, DateTimeImmutable $now): self
    {
        $current = Notice::present($file, 'de', $now);
        if ($current === null) {
            return new self(['dauer' => 'heute', 'stand' => self::version(null)]);
        }
        $end = Clock::parse($current['bis'])?->format('Y-m-d');
        $choice = array_search($end, self::ends($now), true);
        return new self([
            'text_de' => (string) ($file['text']['de'] ?? ''),
            'text_it' => (string) ($file['text']['it'] ?? ''),
            'text_en' => (string) ($file['text']['en'] ?? ''),
            'dauer' => $choice ?: 'datum',
            'datum' => $choice === false ? (string) $end : '',
            'stand' => self::version($file),
        ]);
    }

    /** @return array<string, string> Auswahl → letzter Tag */
    public static function ends(DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        return ['heute' => $today, 'morgen' => Clock::shiftDay($today, 1), 'woche' => Clock::shiftDay($today, 7)];
    }

    /**
     * @param array|null $old Texte je Sprache, die gerade am Terminal stehen
     * @return array|null Inhalt von hinweis.json; null = Fehler stehen in $errors
     */
    public function check(DateTimeImmutable $now, ?array $old = null): ?array
    {
        $texts = ['de' => $this->text('text_de', self::MAX), 'it' => $this->text('text_it', self::MAX), 'en' => $this->text('text_en', self::MAX)];
        if ($texts['de'] === '') {
            $this->errors['text_de'] = 'Bitte schreiben Sie den Hinweis auf Deutsch. Ohne diesen Text kann er nicht erscheinen.';
        }
        $choice = $this->value('dauer');
        $until = self::ends($now)[$choice] ?? null;
        if ($choice === 'datum') {
            $until = $this->day('datum', $now);
            if ($until === null) {
                $this->errors['datum'] ??= 'Bitte geben Sie den Tag an, bis zu dem der Hinweis stehen soll.';
            } elseif ($until < $now->format('Y-m-d')) {
                $this->errors['datum'] = 'Dieser Tag ist schon vorbei. Bitte wählen Sie heute oder einen späteren.';
            }
        } elseif ($until === null) {
            $this->errors['dauer'] = 'Bitte wählen Sie, wie lange der Hinweis stehen soll.';
        }
        $this->checkTranslations('text', 'Text', $texts, $old);
        return $this->errors === [] ? ['text' => $texts, 'bis' => $until] : null;
    }
}
