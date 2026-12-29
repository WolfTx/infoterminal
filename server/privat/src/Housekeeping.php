<?php

declare(strict_types=1);

namespace Infoterminal;

use Infoterminal\Admin\LoginBrake;
use Infoterminal\Admin\Sessions;
use Infoterminal\Device\Webcam;
use Infoterminal\House\OwnEvents;
use Infoterminal\Source\CameraPictures;

/** Räumt im Datenordner auf, was niemand mehr braucht. Läuft mit dem Wächter alle paar Minuten. */
final class Housekeeping
{
    /**
     * Ordner, in denen der Server Dateien ablegt. Nur dort räumt er auf: Auf dem Gerät liegt im
     * selben Datenordner auch, was andere Programme brauchen.
     */
    private const FOLDERS = ['.', 'quellen', 'quellen-aufzeichnung', 'webcam', CameraPictures::DIR];

    /** Reste eines Schreibvorgangs, den ein Stromausfall unterbrochen hat */
    private const LEFTOVER = '/\.[0-9a-f]{8}\.neu$/D';
    private const LEFTOVER_AGE = 3600;

    /** Stand einer Quelle, nach der seit Wochen niemand gefragt hat, z. B. eine frühere Haltestelle */
    private const UNUSED_SOURCE = '~^quellen[a-z-]*/[a-z0-9-]+\.json$~D';
    private const UNUSED_AGE = 30 * 86_400;

    public function __construct(private readonly App $app)
    {
    }

    public function run(): void
    {
        $storage = $this->app->storage;
        $now = $this->app->clock->now();
        // Zuerst löschen: Alles Weitere schreibt und scheitert, solange die Platte voll ist.
        foreach (self::FOLDERS as $folder) {
            foreach ($storage->names($folder) as $file) {
                $name = "$folder/$file";
                $age = $now->getTimestamp() - (int) @filemtime($storage->path($name));
                if (preg_match(self::LEFTOVER, $name) && $age > self::LEFTOVER_AGE
                    || preg_match(self::UNUSED_SOURCE, $name) && $age > self::UNUSED_AGE) {
                    $storage->delete($name);
                }
            }
        }
        (new Webcam($this->app))->cleanUp();
        (new CameraPictures($this->app))->cleanUp();
        (new Sessions($this->app))->cleanUp();
        (new LoginBrake($storage, $this->app->clock))->cleanUp();
        $storage->tidy(OwnEvents::FILE, static fn (array $file): array => OwnEvents::withoutOld($file, $now));
    }
}
