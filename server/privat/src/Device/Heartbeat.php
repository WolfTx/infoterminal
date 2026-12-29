<?php

declare(strict_types=1);

namespace Infoterminal\Device;

use DateTimeImmutable;
use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\OperatingHours;
use Infoterminal\Text;

/**
 * Lebenszeichen der Anzeige: Die Terminal-Ansicht meldet sich jede Minute, auch nachts.
 *
 * Festgehalten wird immer die Uhrzeit des Servers. So stimmt das Alter auch dann, wenn die Uhr
 * des Geräts falsch geht.
 */
final class Heartbeat
{
    private const FILE = 'lebenszeichen.json';
    private const STATES = ['aktiv', 'ruhe', 'nacht', 'verdeckt'];

    public function __construct(private readonly App $app)
    {
    }

    public function record(array $message): void
    {
        $state = $message['zustand'] ?? null;
        $this->app->storage->write(self::FILE, [
            'zeit' => Clock::iso($this->app->clock->now()),
            'pfad' => mb_substr(Text::line($message['pfad'] ?? null) ?? '', 0, 200),
            'sprache' => mb_substr(Text::line($message['sprache'] ?? null) ?? '', 0, 5),
            'zustand' => in_array($state, self::STATES, true) ? $state : null,
        ]);
    }

    /** @return array{pfad: string, sprache: string, zustand: string|null}|null null = noch nie gemeldet */
    public function last(): ?array
    {
        $file = $this->app->storage->read(self::FILE);
        return $this->seen() === null ? null : [
            'pfad' => (string) ($file['pfad'] ?? ''),
            'sprache' => (string) ($file['sprache'] ?? ''),
            'zustand' => $file['zustand'] ?? null,
        ];
    }

    public function seen(): ?DateTimeImmutable
    {
        return Clock::parse($this->app->storage->read(self::FILE)['zeit'] ?? null);
    }

    /** Sekunden seit dem letzten Lebenszeichen; null = noch nie eines */
    public function age(): ?int
    {
        return $this->app->clock->age($this->seen());
    }

    /**
     * Sekunden, in denen sich die Anzeige hätte melden müssen und es nicht getan hat. Was vor Beginn
     * der Betriebszeit war, zählt nicht: Nachts darf das Gerät ausgeschaltet sein.
     *
     * @return int|null null = jetzt wird keines erwartet (Betriebspause, oder es gab noch nie eines)
     */
    public function silence(): ?int
    {
        $clock = $this->app->clock;
        $seen = $this->seen();
        $open = (new OperatingHours($this->app->settings()))->openSince($clock->now());
        return $seen === null || $open === null ? null : $clock->age(max($seen, $open));
    }

    /** Ab so vielen Sekunden Stille gilt die Anzeige als ausgefallen. */
    public function patience(): int
    {
        return (int) (60 * $this->app->settings()->number('ausfallmeldung', 'nach_minuten', 2, 1440));
    }
}
