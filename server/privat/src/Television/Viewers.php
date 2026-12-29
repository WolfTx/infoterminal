<?php

declare(strict_types=1);

namespace Infoterminal\Television;

use Infoterminal\Clock;
use Infoterminal\Storage;

/**
 * Wer schaut gerade über das Relais zu? Jeder Zuschauer kostet den Server rund 5 Mbit/s, deshalb
 * sind nur zwei zugelassen: das Terminal und einer zur Probe.
 *
 * Ein Zuschauer ist eine zufällige Nummer im Cookie. Er gilt als gegangen, wenn er eine Weile
 * nichts mehr abgerufen hat; abmelden kann sich ein Videospieler nicht.
 */
final class Viewers
{
    private const FILE = 'fernsehen.json';
    private const MAX = 2;

    /** Ein Segment dauert 12 Sekunden. Wer dreimal keines holt, ist weg. */
    private const GONE_AFTER = 40;

    /** Nicht jeder Abruf muss auf die Platte. */
    private const NOTE_EVERY = 10;

    public function __construct(private readonly Storage $storage, private readonly Clock $clock)
    {
    }

    /** Merkt sich, dass dieser Zuschauer noch da ist. false = kein Platz mehr */
    public function admit(string $viewer): bool
    {
        $age = $this->ages($this->storage->read(self::FILE))[$viewer] ?? null;
        if ($age !== null && $age < self::NOTE_EVERY) {
            return true;
        }
        $file = $this->storage->update(self::FILE, function (?array $file) use ($viewer): array {
            $present = array_intersect_key($file['zuschauer'] ?? [], $this->ages($file));
            if (isset($present[$viewer]) || count($present) < self::MAX) {
                $present[$viewer] = Clock::iso($this->clock->now());
            }
            return ['zuschauer' => $present] + ($file ?? []);
        });
        return isset($file['zuschauer'][$viewer]);
    }

    /** Zufälliger Schlüssel, mit dem das Relais seine eigenen Adressen unterschreibt */
    public function key(): string
    {
        $key = $this->storage->read(self::FILE)['schluessel'] ?? null;
        return is_string($key) ? $key : $this->storage->update(
            self::FILE,
            static fn (?array $file): array => ($file ?? []) + ['schluessel' => bin2hex(random_bytes(32))],
        )['schluessel'];
    }

    /** @return array<string, int> Zuschauer → Sekunden seit dem letzten Abruf, nur wer noch da ist */
    private function ages(?array $file): array
    {
        $ages = array_map(fn (string $seen): ?int => $this->clock->age(Clock::parse($seen)), $file['zuschauer'] ?? []);
        return array_filter($ages, static fn (?int $age): bool => $age !== null && $age <= self::GONE_AFTER);
    }
}
