<?php

declare(strict_types=1);

namespace Infoterminal\Http;

/** Hochgeladene Datei, wie PHP sie entgegengenommen hat. $error ist einer der Werte UPLOAD_ERR_…. */
final class Upload
{
    public function __construct(
        public readonly string $path,
        public readonly int $size,
        public readonly int $error,
    ) {
    }
}
