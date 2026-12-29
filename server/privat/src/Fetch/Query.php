<?php

declare(strict_types=1);

namespace Infoterminal\Fetch;

/** Eine Anfrage. Mit den Kennungen des letzten Stands darf die Quelle „unverändert“ antworten. */
final class Query
{
    public function __construct(
        public readonly string $url,
        public readonly ?string $etag = null,
        public readonly ?string $lastModified = null,
    ) {
    }
}
