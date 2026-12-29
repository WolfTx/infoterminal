<?php

declare(strict_types=1);

namespace Infoterminal\Device;

use DateTimeImmutable;
use DateTimeZone;
use Infoterminal\App;
use Infoterminal\Clock;
use RuntimeException;

/**
 * Bilder der Webcam: das letzte in groß und klein, dazu die kleinen des Tages.
 *
 * Welche Bilder gelten, steht nur in aktuell.json; alles andere im Ordner ist Abfall. Jedes Bild
 * heißt nach seinem Zeitpunkt und seinem Inhalt, damit Browser es unbesehen aufheben dürfen.
 */
final class Webcam
{
    private const DIR = 'webcam';
    private const FILE = self::DIR . '/aktuell.json';

    /** So viele Sekunden liegen zwischen zwei Bildern des Tagesverlaufs mindestens (knapp zehn Minuten). */
    private const STEP = 540;

    /** So lange (Sekunden) bleibt ein abgelöstes Bild liegen, weil eine offene Seite es noch laden kann. */
    private const GRACE = 3600;

    public function __construct(private readonly App $app)
    {
    }

    /** @param bool $sample ein Foto, das in der Vorführung den Platz der Kamera hält */
    public function save(Jpeg $big, Jpeg $small, DateTimeImmutable $taken, string $title, ?string $foreign, bool $sample): void
    {
        $this->alone(function () use ($big, $small, $taken, $title, $foreign, $sample): void {
            $storage = $this->app->storage;
            // Weltzeit, weil die Stunde der Zeitumstellung sonst zweimal vorkäme.
            $stem = $taken->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THis\Z') . '-' . substr(hash('sha256', $big->bytes), 0, 8);
            $storage->put(self::DIR . "/$stem-gross.jpg", $big->bytes);
            $storage->put(self::DIR . "/$stem-klein.jpg", $small->bytes);

            $previous = $this->current();
            // Bilder zweier Kameras ergeben keinen gemeinsamen Verlauf, Beispielbild und Aufnahme auch nicht.
            $same = $previous !== null
                && [$previous['titel'], $previous['fremdeQuelle'], $previous['beispiel']] === [$title, $foreign, $sample];
            $current = [
                'titel' => $title,
                'fremdeQuelle' => $foreign,
                'beispiel' => $sample,
                'aufgenommen' => Clock::iso($taken),
                'gross' => ['datei' => "$stem-gross", 'breite' => $big->width, 'hoehe' => $big->height],
                'klein' => ['datei' => "$stem-klein", 'breite' => $small->width, 'hoehe' => $small->height],
                'verlauf' => $same ? $this->history($previous, "$stem-klein") : [],
            ];
            $storage->write(self::FILE, $current);
            $this->sweep($current);
        });
    }

    /** Inhalt von aktuell.json mit dem Verlauf von heute; null = es gab noch nie ein Bild */
    public function current(): ?array
    {
        $current = $this->app->storage->read(self::FILE);
        return $this->takenAt($current) === null
            ? null
            : ['verlauf' => $this->ofToday($current['verlauf'] ?? [])] + $current + ['beispiel' => false];
    }

    /** Sekunden seit der letzten Aufnahme; null = noch kein Bild */
    public function age(): ?int
    {
        return $this->app->clock->age($this->takenAt($this->current()));
    }

    /** Pfad eines Bilds; null, wenn der Name nicht von hier stammt */
    public function path(string $name): ?string
    {
        return preg_match('/^\d{8}T\d{6}Z-[0-9a-f]{8}-(gross|klein)$/D', $name) === 1
            ? $this->app->storage->path(self::DIR . "/$name.jpg")
            : null;
    }

    /** Löscht den Verlauf von gestern, auch wenn die Kamera keine neuen Bilder mehr liefert. */
    public function cleanUp(): void
    {
        $this->alone(function (): void {
            $current = $this->current();
            if ($current !== null) {
                // Erst löschen: Auf einer vollen Platte lässt sich vorher nichts schreiben.
                $this->sweep($current);
                $this->app->storage->write(self::FILE, $current);
            }
        });
    }

    private function takenAt(?array $picture): ?DateTimeImmutable
    {
        return Clock::parse($picture['aufgenommen'] ?? null);
    }

    /** Tagesverlauf, um das bisher aktuelle Bild ergänzt */
    private function history(array $previous, string $newest): array
    {
        $history = $previous['verlauf'] ?? [];
        // Bleibt die Antwort aus, schickt das Gerät dasselbe Bild noch einmal.
        $isRepeat = $previous['klein']['datei'] === $newest;
        $last = Clock::parse(end($history)['zeit'] ?? null);
        if (!$isRepeat && ($last === null || $this->takenAt($previous)->getTimestamp() - $last->getTimestamp() >= self::STEP)) {
            $history[] = ['zeit' => $previous['aufgenommen'], 'datei' => $previous['klein']['datei']];
        }
        if ($previous['beispiel']) {
            // Die Fotos der Vorführung kommen reihum immer wieder, im Verlauf steht jedes nur einmal.
            $content = static fn (string $name): string => substr($name, 17, 8);
            $history = array_filter($history, static fn (array $picture): bool => $content($picture['datei']) !== $content($newest));
        }
        return $this->ofToday($history);
    }

    private function ofToday(array $history): array
    {
        if (!$this->app->settings()->flag('webcam', 'verlauf')) {
            return [];
        }
        $today = $this->app->clock->now()->format('Y-m-d');
        return array_values(array_filter($history, static fn (array $picture): bool =>
            Clock::parse($picture['zeit'])?->format('Y-m-d') === $today));
    }

    private function sweep(array $current): void
    {
        $used = [$current['gross']['datei'], $current['klein']['datei'], ...array_column($current['verlauf'], 'datei')];
        $limit = $this->app->clock->now()->getTimestamp() - self::GRACE;
        foreach ($this->app->storage->names(self::DIR) as $file) {
            $name = basename($file, '.jpg');
            if ($this->path($name) !== null && !in_array($name, $used, true) && strtotime(substr($name, 0, 16)) < $limit) {
                $this->app->storage->delete(self::DIR . "/$file");
            }
        }
    }

    /** Aufnehmen und Aufräumen nie gleichzeitig, sonst verschwände ein Bild, bevor es eingetragen ist. */
    private function alone(callable $work): void
    {
        $lock = $this->app->storage->lock(self::DIR . '/ordner', 10.0)
            ?? throw new RuntimeException('Der Ordner der Webcam ist gesperrt');
        try {
            $work();
        } finally {
            $lock->release();
        }
    }
}
