<?php

declare(strict_types=1);

namespace Infoterminal;

use RuntimeException;

/**
 * Einstellungen aus server.ini und geheim.ini.
 *
 * Die Standardwerte stehen nur in der Vorlage server.beispiel.ini, damit Doku und Verhalten
 * nicht auseinanderlaufen. Ein unzulässiger Wert wird durch den Standardwert ersetzt und
 * steht danach in problems(), statt das Terminal anzuhalten.
 */
final class Settings
{
    private const YES = ['ja', '1', 'true', 'yes', 'an'];
    private const NO = ['nein', '0', 'false', 'no', 'aus'];

    /** @var array<string, string> Meldung nach Schlüssel, damit mehrfaches Lesen nichts verdoppelt */
    private array $problems = [];

    private function __construct(
        private readonly IniFile $template,
        private readonly IniFile $own,
        private readonly IniFile $secrets,
    ) {
    }

    public static function load(string $template, string $configDir): self
    {
        if (!is_file($template)) {
            throw new RuntimeException('Vorlage server.beispiel.ini fehlt');
        }
        return new self(
            IniFile::load($template),
            IniFile::load($configDir . '/server.ini'),
            IniFile::load($configDir . '/geheim.ini'),
        );
    }

    public function text(string $section, string $key): string
    {
        return $this->checked($section, $key, static fn (string $value): string => $value);
    }

    public function flag(string $section, string $key): bool
    {
        return $this->checked($section, $key, static fn (string $value): ?bool => match (true) {
            in_array(strtolower($value), self::YES, true) => true,
            in_array(strtolower($value), self::NO, true) => false,
            default => null,
        });
    }

    public function number(string $section, string $key, float $min, float $max): float
    {
        return $this->checked($section, $key, static fn (string $value): ?float => self::within($value, $min, $max));
    }

    /** Eine Zahl oder das Wort auto */
    public function numberOrAuto(string $section, string $key, float $min, float $max): float|string
    {
        return $this->checked($section, $key, static fn (string $value): float|string|null =>
            strtolower($value) === 'auto' ? 'auto' : self::within($value, $min, $max));
    }

    public function choice(string $section, string $key, string ...$allowed): string
    {
        return $this->checked($section, $key, static fn (string $value): ?string =>
            in_array(strtolower($value), $allowed, true) ? strtolower($value) : null);
    }

    /** Uhrzeit als HH:MM oder '' für „nicht gesetzt“ */
    public function time(string $section, string $key): string
    {
        return $this->checked($section, $key, static fn (string $value): ?string => match (true) {
            $value === '' => '',
            $value === '24:00' => '00:00',
            (bool) preg_match('/^([01]?\d|2[0-3])[:.]([0-5]\d)$/', $value, $part) => sprintf('%02d:%s', $part[1], $part[2]),
            default => null,
        });
    }

    /** Vollständige Adresse ohne Schrägstrich am Ende oder '' */
    public function url(string $section, string $key): string
    {
        return $this->checked($section, $key, static fn (string $value): ?string =>
            $value === '' || preg_match('~^https?://[^\s/"<>]+(/[^\s"<>]*)?$~i', $value) ? rtrim($value, '/') : null);
    }

    /** Name, auf Wunsch mit Telefonnummer. Er steht mitten in einem Satz, deshalb höchstens 80 Zeichen. */
    public function contact(string $section, string $key): string
    {
        return $this->checked($section, $key, static fn (string $value): ?string => preg_match('/^(?=.*\pL).{1,80}$/u', $value) === 1 ? $value : null);
    }

    /** Schlüssel oder Kennwort-Hash aus geheim.ini; '' = nicht gesetzt */
    public function secret(string $key): string
    {
        return $this->secrets->values[''][$key] ?? '';
    }

    /** Was bisher an den Dateien aufgefallen ist; alles nennt App::settingsProblems(). Nie Werte aus geheim.ini. */
    public function problems(): array
    {
        $unknown = [];
        foreach ($this->own->values as $section => $values) {
            foreach (array_keys($values) as $key) {
                if (!isset($this->template->values[$section][$key])) {
                    $unknown[] = "server.ini: Schlüssel \"$key\" im Abschnitt [$section] ist unbekannt";
                }
            }
        }
        return [...$this->own->problems, ...$this->secrets->problems, ...$unknown, ...array_values($this->problems)];
    }

    private static function within(string $value, float $min, float $max): ?float
    {
        $number = str_replace(',', '.', $value);
        return is_numeric($number) && $number >= $min && $number <= $max ? (float) $number : null;
    }

    private function checked(string $section, string $key, callable $convert): mixed
    {
        $own = $this->own->values[$section][$key] ?? null;
        if ($own !== null) {
            $value = $convert($own);
            if ($value !== null) {
                return $value;
            }
            $this->problems["$section.$key"] = "server.ini: \"$own\" ist für \"$key\" im Abschnitt [$section] nicht zulässig, es gilt der Standardwert";
        }
        $default = $this->template->values[$section][$key] ?? null;
        return ($default === null ? null : $convert($default))
            ?? throw new RuntimeException("Vorlage server.beispiel.ini: [$section] $key fehlt oder ist unzulässig");
    }
}
