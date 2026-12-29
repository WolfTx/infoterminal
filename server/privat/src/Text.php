<?php

declare(strict_types=1);

namespace Infoterminal;

/** Bringt fremde und von Hand eingetippte Werte in eine Form, die sich ohne Prüfung anzeigen lässt. */
final class Text
{
    /** Einzeiliger Text ohne überflüssigen Leerraum; null, wenn nichts übrig bleibt */
    public static function line(mixed $value): ?string
    {
        $text = is_string($value) ? self::squeeze($value) : '';
        return $text === '' ? null : $text;
    }

    /** Text mit Absätzen, getrennt durch einfache Zeilenumbrüche; null, wenn nichts übrig bleibt */
    public static function block(mixed $value): ?string
    {
        $lines = is_string($value) ? self::split($value) : [];
        return $lines === [] ? null : implode("\n", $lines);
    }

    /**
     * Zerlegt HTML in Absätze aus reinem Text: keine Tags, Entitäten aufgelöst.
     *
     * Ohne die Erweiterung dom, weil sie auf dem Webspace nicht vorausgesetzt wird. Gebraucht
     * wird nur die Gliederung, und die Oberfläche setzt den Text ohnehin als Text ein.
     *
     * @return list<string>
     */
    public static function paragraphs(mixed $html): array
    {
        if (!is_string($html)) {
            return [];
        }
        $text = preg_replace('~<!--.*?-->|<(script|style)\b.*?</\1\s*>~is', '', $html);
        // Zeilenumbrüche im Quelltext von HTML bedeuten nichts, die von Tags schon.
        $text = preg_replace('~\s+~u', ' ', $text);
        $text = preg_replace('~<li\b[^>]*>~i', "\n– ", $text);
        $text = preg_replace('~</?(p|div|br|ul|ol|h[1-6]|tr|table|blockquote|section|article)\b[^>]*>|</li>~i', "\n", $text);
        $text = strip_tags($text);
        // Manche Quellen kodieren doppelt: &amp;nbsp;
        for ($round = 0; $round < 2; $round++) {
            $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        }
        return array_values(array_filter(self::split($text), static fn (string $line): bool => $line !== '–'));
    }

    /**
     * Wählt aus Texten je Sprache den passenden; leere fallen auf Deutsch zurück.
     *
     * @param mixed $texts erwartet ['de' => …, 'it' => …, 'en' => …]
     * @return array{string, string}|null Text und seine tatsächliche Sprache
     */
    public static function pick(mixed $texts, string $lang): ?array
    {
        foreach ([$lang, 'de', 'it', 'en'] as $candidate) {
            $text = self::block($texts[$candidate] ?? null);
            if ($text !== null) {
                return [$text, $candidate];
            }
        }
        return null;
    }

    /** Zahl aus einer Zahl oder einem Text wie "12.5"; null bei "--" und allem anderen */
    public static function number(mixed $value): ?float
    {
        return is_numeric($value) ? (float) $value : null;
    }

    /** Uhrzeit als HH:MM aus "8:30", "08:30" oder "08:30:00" */
    public static function time(mixed $value): ?string
    {
        return is_string($value) && preg_match('/^([01]?\d|2[0-3]):([0-5]\d)(:\d{2})?$/D', trim($value), $part)
            ? sprintf('%02d:%s', $part[1], $part[2])
            : null;
    }

    /** @return list<string> */
    private static function split(string $text): array
    {
        $lines = array_map(self::squeeze(...), preg_split('/\R/u', $text));
        return array_values(array_filter($lines, static fn (string $line): bool => $line !== ''));
    }

    private static function squeeze(string $text): string
    {
        // Unsichtbare Zeichen (weicher Trennstrich, Nullbreite, BOM) stammen aus Textprogrammen.
        $text = preg_replace('/[\x{00AD}\x{200B}\x{2060}\x{FEFF}]/u', '', $text);
        return trim(preg_replace('/[\s\x{00A0}\x{202F}]+/u', ' ', $text));
    }
}
