<?php

declare(strict_types=1);

namespace Infoterminal\Http;

use RuntimeException;

/** Abbruch mit einer Antwort, die der Aufrufer lesen darf. Der Text geht nach außen. */
final class HttpError extends RuntimeException
{
    /** @param array<string, string> $headers */
    public function __construct(
        public readonly int $status,
        string $message,
        public readonly array $headers = [],
    ) {
        parent::__construct($message);
    }
}
