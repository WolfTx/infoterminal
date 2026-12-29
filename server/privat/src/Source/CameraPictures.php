<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use DateTimeZone;
use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\Device\Jpeg;
use Infoterminal\Fetch\Query;

/**
 * Bilder der fremden Webcams. Jedes holt der Server einmal und reicht es weiter: Der Anbieter erfährt
 * nichts über die Gäste, und viele Handys belasten ihn nicht mehr als eines.
 */
final class CameraPictures
{
    /** Ordner in der Ablage */
    public const DIR = 'webcams';

    /** Größe → Breite, Höhe, Kürzel im Archiv des Anbieters; null = nur als aktuelles Bild */
    public const SIZES = ['klein' => [400, 225, null], 'mittel' => [816, 459, 'la'], 'gross' => [1920, 1080, 'hd']];

    private const SITE = 'https://www.foto-webcam.eu/webcam';

    /** So lange (Sekunden) gibt es ein abgelöstes Bild noch: Eine offene Seite kennt das neue nicht gleich. */
    private const GRACE = 3600;

    public function __construct(private readonly App $app)
    {
    }

    /** Dateiname ohne Endung. Er nennt den Zeitpunkt, damit Browser das Bild unbesehen aufheben dürfen. */
    public static function nameOf(string $id, DateTimeImmutable $taken, string $size): string
    {
        return $id . '-' . $taken->setTimezone(new DateTimeZone('UTC'))->format('Ymd\THi\Z') . "-$size";
    }

    /** Pfad des Bilds, notfalls frisch geholt; null, wenn es keines unter diesem Namen gibt */
    public function path(string $name): ?string
    {
        if (preg_match('/^([a-z0-9-]+)-(\d{8}T\d{4}Z)-(klein|mittel|gross)$/D', $name, $match) !== 1) {
            return null;
        }
        [, $id, $moment, $size] = $match;
        $storage = $this->app->storage;
        $file = self::DIR . "/$name.jpg";
        if (is_file($storage->path($file))) {
            return $storage->path($file);
        }
        // Nur Bilder der letzten Stunde und nur von Kameras aus den Inhalten: Sonst bediente sich hier jeder am Archiv.
        $taken = DateTimeImmutable::createFromFormat('!Ymd\THi\Z', $moment, new DateTimeZone('UTC')) ?: null;
        $latest = $this->current()[$id] ?? null;
        $age = $taken && $latest ? $latest->getTimestamp() - $taken->getTimestamp() : -1;
        if ($age < 0 || $age > self::GRACE || $age % PublicCameras::STEP !== 0 || self::nameOf($id, $taken, $size) !== $name) {
            return null;
        }
        // Fragen mehrere zugleich, holt es einer, und die anderen warten auf ihn.
        $lock = $storage->lock(self::DIR . "/$id-$size", 15.0);
        if ($lock === null) {
            return null;
        }
        try {
            if (!is_file($storage->path($file))) {
                $picture = $this->fetch($id, $taken, $size, $age === 0);
                if ($picture === null) {
                    return null;
                }
                $storage->put($file, $picture->bytes);
                $this->sweep("$id-", "-$size.jpg", $file);
            }
        } finally {
            $lock->release();
        }
        return $storage->path($file);
    }

    /** Löscht abgelöste Bilder, auch wenn niemand mehr nach neuen fragt. */
    public function cleanUp(): void
    {
        $this->sweep('', '.jpg', '');
    }

    /** @return array<string, DateTimeImmutable> */
    private function current(): array
    {
        $source = new PublicCameras((new Catalog($this->app))->cameras());
        $state = $this->app->live()->load($source)[$source->name()];
        return $state->data === null ? [] : $source->present($state->data, $this->app->clock->now());
    }

    private function fetch(string $id, DateTimeImmutable $taken, string $size, bool $latest): ?Jpeg
    {
        [$width, , $archive] = self::SIZES[$size];
        $urls = [];
        if ($archive !== null) {
            // Aus dem Archiv, weil dort die Uhrzeit im Namen steht. Fehlt es noch, genügt das aktuelle.
            $urls[] = self::SITE . "/$id/" . $taken->setTimezone(Clock::zone())->format('Y/m/d/Hi') . "_$archive.jpg";
        }
        // Als Vorschau, die keine Uhrzeit nennt, genügt es auch für ein abgelöstes.
        if ($latest || $archive === null) {
            $urls[] = self::SITE . "/$id/current/$width.jpg";
        }
        foreach ($urls as $url) {
            $answer = $this->app->fetcher()->fetch(["webcam-$id" => new Query($url)])["webcam-$id"];
            $picture = $answer->error === null ? Jpeg::read($answer->body) : null;
            if ($picture !== null) {
                return $picture;
            }
            error_log("Infoterminal: Webcam $id: " . ($answer->error ?? 'Antwort ist kein ganzes JPEG'));
            if ($answer->offline) {
                break;
            }
        }
        return null;
    }

    private function sweep(string $start, string $end, string $keep): void
    {
        $storage = $this->app->storage;
        foreach ($storage->names(self::DIR) as $file) {
            $name = self::DIR . "/$file";
            if ($name !== $keep && str_starts_with($file, $start) && str_ends_with($file, $end)
                && $this->app->clock->now()->getTimestamp() - (int) @filemtime($storage->path($name)) > self::GRACE) {
                $storage->delete($name);
            }
        }
    }
}
