<?php

declare(strict_types=1);

namespace Infoterminal\Device;

use DateTimeImmutable;
use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\Text;

/**
 * Meldung des Geräts alle paar Minuten: wie es ihm geht. Kommt sie noch, das Lebenszeichen der
 * Anzeige aber nicht, hängt nur der Browser; bleibt beides aus, fehlt Strom oder Netz.
 */
final class Report
{
    private const FILE = 'geraet.json';

    public function __construct(private readonly App $app)
    {
    }

    /** Übernimmt nur bekannte Felder. Was das Gerät nicht ermitteln konnte, ist null. */
    public function record(array $message): void
    {
        $this->app->storage->write(self::FILE, [
            'zeit' => Clock::iso($this->app->clock->now()),
            'geraet' => self::short($message['geraet'] ?? null),
            'version' => self::short($message['version'] ?? null),
            'laufzeitSekunden' => self::number($message['laufzeitSekunden'] ?? null),
            'last' => self::number(is_array($message['last'] ?? null) ? reset($message['last']) : null),
            'speicherFreiMb' => self::number($message['speicherFreiMb'] ?? null),
            'platteFreiMb' => self::number($message['platteFreiMb'] ?? null),
            'temperatur' => self::number($message['temperatur'] ?? null),
            'adressen' => self::texts($message['adressen'] ?? null),
            'fernseher' => self::short($message['fernseher'] ?? null),
            'fehler' => self::texts($message['fehler'] ?? null),
        ]);
    }

    /** @return array<string, mixed>|null die Felder von oben; null = noch nie gemeldet */
    public function last(): ?array
    {
        $file = $this->app->storage->read(self::FILE);
        return Clock::parse($file['zeit'] ?? null) === null ? null : $file;
    }

    public function seen(): ?DateTimeImmutable
    {
        return Clock::parse($this->last()['zeit'] ?? null);
    }

    public function age(): ?int
    {
        return $this->app->clock->age($this->seen());
    }

    private static function short(mixed $value): ?string
    {
        $text = Text::line($value);
        return $text === null ? null : mb_substr($text, 0, 200);
    }

    private static function number(mixed $value): int|float|null
    {
        return is_int($value) || is_float($value) ? $value : null;
    }

    /** @return list<string> */
    private static function texts(mixed $values): array
    {
        $texts = array_map(self::short(...), is_array($values) ? array_values($values) : []);
        return array_slice(array_values(array_filter($texts, 'is_string')), 0, 10);
    }
}
