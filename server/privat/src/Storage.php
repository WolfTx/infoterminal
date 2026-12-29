<?php

declare(strict_types=1);

namespace Infoterminal;

use RuntimeException;

/**
 * Laufzeitdaten: JSON-Dateien, dazu die Bilder der Webcam.
 *
 * Geschrieben wird immer in eine Nebendatei, die danach umbenannt wird. Ein Leser sieht so
 * entweder den alten oder den neuen Stand, nie einen halben, auch nicht nach einem Stromausfall.
 */
final class Storage
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * Nur für den Benutzer des Servers lesbar, auch als Sicherungskopie: das Passwort des WLANs und
     * die Anmeldungen. In denen warten Eingaben, die noch nicht gespeichert sind, auch dieses Passwort.
     */
    private const CONFIDENTIAL = '/^(wlan|sitzungen)\.json/';

    /** Größe der Probe in isWritable(): mehr, als der Stand einer einzelnen Quelle braucht. */
    private const PROBE = 65_536;

    public function __construct(private readonly string $dir)
    {
    }

    public function path(string $name): string
    {
        return $this->dir . '/' . $name;
    }

    /**
     * Lässt sich hier wirklich etwas speichern? Die Rechte allein sagen nichts über eine volle Platte
     * oder ein aufgebrauchtes Kontingent des Webspace.
     */
    public function isWritable(): bool
    {
        if (!$this->ensureDir($this->dir)) {
            return false;
        }
        // Der Name ist der eines unterbrochenen Schreibvorgangs: Bliebe die Probe liegen, räumte Housekeeping sie weg.
        $path = $this->path('probe.' . bin2hex(random_bytes(4)) . '.neu');
        $bytes = random_bytes(self::PROBE);
        try {
            return @file_put_contents($path, $bytes) === self::PROBE && @file_get_contents($path) === $bytes;
        } finally {
            @unlink($path);
        }
    }

    /** Inhalt einer Datei; null, wenn sie fehlt oder beschädigt ist. */
    public function read(string $name): ?array
    {
        $text = $this->text($name);
        if ($text === null) {
            return null;
        }
        $data = json_decode($text, true);
        if (!is_array($data)) {
            error_log("Infoterminal: $name ist beschädigt und wird übergangen");
            return null;
        }
        return $data;
    }

    public function write(string $name, array $data): void
    {
        $this->replace($this->path($name), json_encode($data, self::JSON));
    }

    /** Legt Bytes ab, z. B. ein Bild. */
    public function put(string $name, string $bytes): void
    {
        $this->replace($this->path($name), $bytes);
    }

    public function delete(string $name): void
    {
        @unlink($this->path($name));
    }

    /** @return list<string> Namen der Dateien in einem Ordner der Ablage, aufsteigend */
    public function names(string $dir): array
    {
        $names = @scandir($this->path($dir)) ?: [];
        return array_values(array_filter($names, fn (string $name): bool => is_file($this->path("$dir/$name"))));
    }

    /**
     * Liest, ändert und schreibt in einem Zug, damit sich gleichzeitige Änderungen nicht
     * überschreiben. $change bekommt den Inhalt (oder null) und gibt den neuen zurück.
     */
    public function update(string $name, callable $change): array
    {
        $lock = $this->lock($name, 5.0);
        if ($lock === null) {
            throw new RuntimeException("$name ist gesperrt");
        }
        try {
            $current = $this->read($name);
            if ($current === null && ($broken = $this->text($name)) !== null) {
                // Von Hand Eingetragenes nicht stillschweigend überschreiben.
                $this->replace($this->path($name) . '.defekt', $broken);
            }
            $data = $change($current);
            $this->write($name, $data);
            return $data;
        } finally {
            $lock->release();
        }
    }

    /** Wie update(), schreibt aber nur, wenn sich etwas ändert, und legt keine Datei neu an. */
    public function tidy(string $name, callable $change): void
    {
        $current = $this->read($name);
        if ($current !== null && $change($current) !== $current) {
            $this->update($name, static fn (?array $data): array => $change($data ?? []));
        }
    }

    /**
     * Sperrt einen Namen für andere Prozesse. Gibt null zurück, wenn ein anderer die Sperre
     * hält und sie innerhalb von $wait Sekunden nicht freigibt.
     *
     * Gesperrt wird eine eigene Datei: Die Datendatei selbst wird beim Schreiben ausgetauscht,
     * eine Sperre darauf ginge dabei verloren.
     */
    public function lock(string $name, float $wait = 0.0): ?Lock
    {
        $path = $this->path($name) . '.sperre';
        $handle = $this->ensureDir(dirname($path)) ? @fopen($path, 'c') : false;
        if ($handle === false) {
            // Ohne beschreibbaren Ordner gibt es keine Sperre. Lieber einmal zu oft abrufen, als dem
            // Gast gar nichts zeigen; /api/gesund und der Wächter melden den Zustand.
            return new Lock(null);
        }
        $deadline = microtime(true) + $wait;
        while (!flock($handle, LOCK_EX | LOCK_NB)) {
            if (microtime(true) >= $deadline) {
                fclose($handle);
                return null;
            }
            usleep(50_000);
        }
        return new Lock($handle);
    }

    private function text(string $name): ?string
    {
        $path = $this->path($name);
        $text = is_file($path) ? @file_get_contents($path) : false;
        return $text === false ? null : $text;
    }

    private function replace(string $path, string $content): void
    {
        if (!$this->ensureDir(dirname($path))) {
            throw new RuntimeException('Ordner für ' . basename($path) . ' lässt sich nicht anlegen');
        }
        $temporary = $path . '.' . bin2hex(random_bytes(4)) . '.neu';
        // Schon beim Anlegen, nicht erst danach: Wer die Datei einmal offen hat, läse sonst mit.
        $previous = preg_match(self::CONFIDENTIAL, basename($path)) ? umask(0077) : umask();
        $handle = @fopen($temporary, 'xb');
        umask($previous);
        if ($handle === false) {
            throw new RuntimeException(basename($path) . ' lässt sich nicht schreiben');
        }
        // fsync, weil der Rechner im Kiosk einfach vom Strom getrennt werden darf: Sonst kann
        // nach dem Umbenennen eine leere Datei übrig bleiben.
        $written = @fwrite($handle, $content) === strlen($content) && fflush($handle) && fsync($handle);
        fclose($handle);
        if (!$written || !@rename($temporary, $path)) {
            @unlink($temporary);
            throw new RuntimeException(basename($path) . ' lässt sich nicht schreiben');
        }
    }

    private function ensureDir(string $dir): bool
    {
        // Der zweite Blick fängt ab, dass ein anderer Prozess den Ordner gerade angelegt hat.
        return is_dir($dir) || @mkdir($dir, 0775, true) || is_dir($dir);
    }
}
