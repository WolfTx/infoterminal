<?php

declare(strict_types=1);

namespace Infoterminal;

/**
 * Liest INI-Dateien Zeile für Zeile.
 *
 * Bewusst nicht parse_ini_file(): Dort macht ein einziger Tippfehler die ganze Datei
 * unlesbar, und alle Einstellungen fielen auf die Standardwerte zurück (Vorführung an,
 * Fernsehen an). Hier geht nur die fehlerhafte Zeile verloren, und sie wird gemeldet.
 */
final class IniFile
{
    /** @param array<string, array<string, string>> $values nach Abschnitt; '' = vor dem ersten */
    private function __construct(public readonly array $values, public readonly array $problems)
    {
    }

    /** Eine fehlende Datei ist kein Fehler: Dann gelten überall die Standardwerte. */
    public static function load(string $path): self
    {
        if (!file_exists($path)) {
            return new self([], []);
        }
        $text = @file_get_contents($path);
        return $text === false
            ? new self([], [basename($path) . ' ist nicht lesbar'])
            : self::parse($text, basename($path));
    }

    public static function parse(string $text, string $file): self
    {
        $values = [];
        $problems = [];
        $section = '';
        // Manche Editoren setzen eine unsichtbare Kennung (BOM) an den Anfang.
        $lines = preg_split('/\r\n|\r|\n/', preg_replace('/^\xEF\xBB\xBF/', '', $text));
        foreach ($lines as $index => $line) {
            $line = trim($line);
            if ($line === '' || $line[0] === ';' || $line[0] === '#') {
                continue;
            }
            if (preg_match('/^\[\s*(\w+)\s*\]\s*([;#].*)?$/', $line, $match)) {
                $section = strtolower($match[1]);
                continue;
            }
            $value = preg_match('/^(\w+)\s*=\s*(.*)$/', $line, $match) ? self::value($match[2]) : null;
            if ($value === null) {
                $problems[] = $file . ', Zeile ' . ($index + 1) . ' ist nicht lesbar';
                continue;
            }
            $values[$section][strtolower($match[1])] = $value;
        }
        return new self($values, $problems);
    }

    private static function value(string $raw): ?string
    {
        if ($raw !== '' && ($raw[0] === '"' || $raw[0] === "'")) {
            return preg_match('/^(["\'])(.*?)\1\s*([;#].*)?$/', $raw, $match) ? $match[2] : null;
        }
        // Ohne Anführungszeichen endet der Wert an einem Kommentar.
        return rtrim(preg_replace('/(^|\s)[;#].*$/', '', $raw));
    }
}
