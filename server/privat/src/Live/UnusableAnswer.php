<?php

declare(strict_types=1);

namespace Infoterminal\Live;

use RuntimeException;

/** Die Quelle hat geantwortet oder auch nicht, jedenfalls lässt sich nichts daraus machen. */
final class UnusableAnswer extends RuntimeException
{
    /** @param bool $offline siehe Fetch\Answer */
    public function __construct(string $message, public readonly bool $offline = false)
    {
        parent::__construct($message);
    }
}
