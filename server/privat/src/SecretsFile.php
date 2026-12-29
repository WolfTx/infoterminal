<?php

declare(strict_types=1);

namespace Infoterminal;

use RuntimeException;

/** Ändert einen Eintrag in geheim.ini, ohne den Rest der Datei, ihre Rechte oder ihren Besitzer anzutasten. */
final class SecretsFile
{
    public function __construct(private readonly string $path)
    {
    }

    /** @param string $value ohne Anführungszeichen, z. B. eine Prüfsumme */
    public function set(string $key, string $value): void
    {
        clearstatcache();
        $before = @stat($this->path) ?: null;
        $text = $before === null ? '' : @file_get_contents($this->path);
        if ($text === false) {
            throw new RuntimeException('geheim.ini ist nicht lesbar');
        }
        $line = "$key = \"$value\"";
        // Als Funktion, weil $2 aus der Prüfsumme sonst als Verweis auf eine Fundstelle gälte.
        $changed = preg_replace_callback("/^[ \t]*{$key}[ \t]*=.*$/mi", static fn (): string => $line, $text, 1, $count);
        if ($count === 0) {
            $changed .= ($text === '' || str_ends_with($text, "\n") ? '' : "\n") . "$line\n";
        }
        $this->replace($changed, $before);
    }

    private function replace(string $text, ?array $before): void
    {
        $previous = umask(0077); // nie auch nur einen Augenblick für andere lesbar
        $temporary = $this->path . '.' . bin2hex(random_bytes(4)) . '.neu';
        try {
            is_dir(dirname($this->path)) || @mkdir(dirname($this->path), 0700, true);
            $handle = @fopen($temporary, 'xb');
            if ($handle === false || fwrite($handle, $text) !== strlen($text) || !fflush($handle) || !fsync($handle)) {
                throw new RuntimeException('geheim.ini lässt sich nicht schreiben. Fehlen die Rechte für den Ordner?');
            }
            fclose($handle);
            if ($before !== null) {
                @chown($temporary, $before['uid']);
                @chgrp($temporary, $before['gid']);
                chmod($temporary, $before['mode'] & 0777);
                clearstatcache();
                if ([fileowner($temporary), filegroup($temporary)] !== [$before['uid'], $before['gid']]) {
                    // Im Kiosk liest auch der Dienst diese Datei. Gehörte sie danach jemand anderem, stünde er vor verschlossener Tür.
                    throw new RuntimeException('geheim.ini gehört einem anderen Benutzer. Bitte den Befehl mit dessen Rechten ausführen, z. B. mit sudo.');
                }
            }
            rename($temporary, $this->path);
        } finally {
            umask($previous);
            is_file($temporary) && unlink($temporary);
        }
    }
}
