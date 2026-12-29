<?php

declare(strict_types=1);

namespace Infoterminal\Fetch;

/** Antwort einer Quelle. Ist $error gesetzt, gilt der Abruf als gescheitert. */
final class Answer
{
    public function __construct(
        public readonly int $status,
        public readonly string $body = '',
        public readonly ?string $etag = null,
        public readonly ?string $lastModified = null,
        public readonly ?string $error = null,
        /** Die Anfrage ging nie an die Quelle: kein Internet oder kein DNS */
        public readonly bool $offline = false,
    ) {
    }
}
