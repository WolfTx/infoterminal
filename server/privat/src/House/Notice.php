<?php

declare(strict_types=1);

namespace Infoterminal\House;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Text;

/**
 * Hinweis des Hauses auf der Startseite und im Ruhezustand, z. B. „Heute kein Abendessen“.
 *
 * Datei hinweis.json: {"text": {"de": "…", "it": "…", "en": "…"}, "bis": "2026-12-24T18:00"}.
 * "bis" darf auch ein Tag sein (gilt bis Mitternacht) oder null (gilt, bis jemand ihn löscht).
 */
final class Notice
{
    public const FILE = 'hinweis.json';

    /** @return array{text: string, textSprache: string, bis: string|null}|null */
    public static function present(?array $file, string $lang, DateTimeImmutable $now): ?array
    {
        $text = Text::pick($file['text'] ?? null, $lang);
        if ($text === null) {
            return null;
        }
        $until = $file['bis'] ?? null;
        $end = Clock::parse(Clock::day($until) === null ? $until : "$until 23:59:59");
        if ($end !== null && $end <= $now) {
            return null;
        }
        return ['text' => $text[0], 'textSprache' => $text[1], 'bis' => $end === null ? null : Clock::iso($end)];
    }
}
