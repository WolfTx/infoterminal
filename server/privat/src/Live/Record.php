<?php

declare(strict_types=1);

namespace Infoterminal\Live;

use DateTimeImmutable;
use Infoterminal\Clock;

/** Datei einer Quelle im Zwischenspeicher: letzter Stand, Fehlerzähler und Fehlerprotokoll. */
final class Record
{
    private const LOG_LENGTH = 20;

    public ?array $data = null;
    /** welches Programm den Stand umgewandelt hat, siehe LiveCache::conversion() */
    public ?string $conversion = null;
    public ?string $etag = null;
    public ?string $lastModified = null;
    /** letzter erfolgreicher Abruf */
    public ?DateTimeImmutable $fetched = null;
    /** letzter Abruf, egal wie er ausging */
    public ?DateTimeImmutable $tried = null;
    /** Abrufe in Folge, die gescheitert sind; ohne Internet bleibt es bei einem */
    public int $failures = 0;
    public ?DateTimeImmutable $retryAt = null;
    /** @var list<array{zeit: string, meldung: string}> neueste zuerst */
    public array $log = [];

    public static function fromArray(?array $file, int $format): self
    {
        $record = new self();
        if ($file === null) {
            return $record;
        }
        if (($file['format'] ?? null) === $format && is_array($file['daten'] ?? null)) {
            $record->fetched = Clock::parse($file['geholt'] ?? null);
            $record->data = $record->fetched === null ? null : $file['daten'];
        }
        if ($record->data !== null) {
            $record->conversion = self::string($file['umwandlung'] ?? null);
            $record->etag = self::string($file['etag'] ?? null);
            $record->lastModified = self::string($file['geaendert'] ?? null);
        }
        $record->tried = Clock::parse($file['versuch'] ?? null);
        $record->retryAt = Clock::parse($file['naechsterVersuch'] ?? null);
        $failures = $file['fehlerInFolge'] ?? 0;
        $record->failures = is_int($failures) ? max(0, $failures) : 0;
        $log = $file['fehler'] ?? [];
        $record->log = is_array($log) ? array_values(array_filter($log, 'is_array')) : [];
        return $record;
    }

    public function toArray(int $format): array
    {
        return [
            'format' => $format,
            'geholt' => $this->fetched ? Clock::iso($this->fetched) : null,
            'versuch' => $this->tried ? Clock::iso($this->tried) : null,
            'fehlerInFolge' => $this->failures,
            'naechsterVersuch' => $this->retryAt ? Clock::iso($this->retryAt) : null,
            'fehler' => $this->log,
            'umwandlung' => $this->conversion,
            'etag' => $this->etag,
            'geaendert' => $this->lastModified,
            'daten' => $this->data,
        ];
    }

    public function succeed(DateTimeImmutable $now): void
    {
        $this->fetched = $this->tried = $now;
        $this->failures = 0;
        $this->retryAt = null;
    }

    public function fail(DateTimeImmutable $now, string $message, int $wait): void
    {
        $this->tried = $now;
        $this->failures++;
        $this->retryAt = $now->modify("+$wait seconds");
        array_unshift($this->log, ['zeit' => Clock::iso($now), 'meldung' => mb_substr($message, 0, 300)]);
        $this->log = array_slice($this->log, 0, self::LOG_LENGTH);
    }

    private static function string(mixed $value): ?string
    {
        return is_string($value) ? $value : null;
    }
}
