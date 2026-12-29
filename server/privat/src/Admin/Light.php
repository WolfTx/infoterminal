<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

/** Ampel der Statusseite, nach Schwere geordnet. Das Wort steht immer dabei, nie nur die Farbe. */
enum Light: int
{
    case Neutral = 0;
    case Good = 1;
    case Warning = 2;
    case Failure = 3;

    public static function worst(self ...$lights): self
    {
        return self::from(max([0, ...array_map(static fn (self $light): int => $light->value, $lights)]));
    }

    public function word(): string
    {
        return ['Keine Angabe', 'In Ordnung', 'Achtung', 'Störung'][$this->value];
    }

    /** Name für das Stylesheet */
    public function css(): string
    {
        return ['neutral', 'gut', 'achtung', 'stoerung'][$this->value];
    }

    public function sign(): string
    {
        return ['–', '✓', '!', '×'][$this->value];
    }
}
