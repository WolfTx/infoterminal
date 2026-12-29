<?php

declare(strict_types=1);

namespace Infoterminal;

/**
 * Gehaltene Sperre. Endet der Prozess unerwartet, gibt das Betriebssystem sie von selbst frei;
 * eine Sperre kann deshalb nie hängen bleiben.
 */
final class Lock
{
    /** @param resource|null $handle null, wenn sich keine Sperrdatei anlegen ließ */
    public function __construct(private mixed $handle)
    {
    }

    public function release(): void
    {
        if ($this->handle !== null) {
            flock($this->handle, LOCK_UN);
            fclose($this->handle);
            $this->handle = null;
        }
    }
}
