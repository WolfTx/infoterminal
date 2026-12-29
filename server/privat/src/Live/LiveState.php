<?php

declare(strict_types=1);

namespace Infoterminal\Live;

use DateTimeImmutable;

/** Was der Zwischenspeicher zu einer Quelle weiß. */
final class LiveState
{
    public function __construct(
        /** Zwischenform der Quelle; null, wenn es noch nie eine gab */
        public readonly ?array $data,
        public readonly ?DateTimeImmutable $fetched,
        public readonly bool $stale,
    ) {
    }
}
