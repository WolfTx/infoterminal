<?php

declare(strict_types=1);

namespace Infoterminal;

use DateTimeImmutable;

/** Betriebszeit des Bildschirms aus server.ini. Sie darf über Mitternacht gehen, z. B. 17:00 bis 01:00. */
final class OperatingHours
{
    private readonly string $from;
    private readonly string $to;

    public function __construct(Settings $settings)
    {
        $from = $settings->time('terminal', 'betrieb_von');
        $to = $settings->time('terminal', 'betrieb_bis');
        // Fehlt eine der beiden Zeiten, bleibt der Bildschirm lieber an als dunkel.
        $always = $from === '' || $to === '' || $from === $to;
        $this->from = $always ? '' : $from;
        $this->to = $always ? '' : $to;
    }

    /** @return array{von: string, bis: string}|null null = immer an; so steht es in der Schnittstelle */
    public function toArray(): ?array
    {
        return $this->from === '' ? null : ['von' => $this->from, 'bis' => $this->to];
    }

    /** Wann der laufende Betrieb begonnen hat. null = der Bildschirm ist gerade planmäßig dunkel. */
    public function openSince(DateTimeImmutable $now): ?DateTimeImmutable
    {
        if ($this->from === '') {
            return $now->setTimestamp(0);
        }
        $time = $now->format('H:i');
        $overnight = $this->from > $this->to;
        $open = $overnight ? $time >= $this->from || $time < $this->to : $time >= $this->from && $time < $this->to;
        if (!$open) {
            return null;
        }
        $day = $now->format('Y-m-d');
        // Kurz nach Mitternacht läuft noch der Betrieb vom Vorabend.
        return Clock::parse(($time < $this->from ? Clock::shiftDay($day, -1) : $day) . " $this->from");
    }
}
