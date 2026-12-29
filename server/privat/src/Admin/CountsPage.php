<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\TopicCounter;

/** /verwaltung/aufrufe: welche Themen die Gäste über die QR-Codes öffnen */
final class CountsPage extends Page
{
    /** Zeiträume in Tagen, heute eingeschlossen */
    private const SPANS = [1 => 'Heute', 7 => '7 Tage', 30 => '30 Tage'];

    protected function show(Request $request, Session $session): Response
    {
        $rows = [];
        foreach ((new TopicCounter($this->app->storage, $this->app->clock))->sums(array_keys(self::SPANS)) as $topic => $sums) {
            $rows[TopicCounter::TOPICS[$topic]] = $sums;
        }
        uasort($rows, static fn (array $a, array $b): int => [$b[30], $b[7]] <=> [$a[30], $a[7]]);
        $max = [];
        foreach (array_keys(self::SPANS) as $span) {
            $max[$span] = max([1, ...array_column($rows, $span)]);
        }
        return $this->page('aufrufe', $session, [
            'title' => 'Aufrufe über die QR-Codes',
            'active' => 'aufrufe',
            'spans' => self::SPANS,
            'rows' => $rows,
            'max' => $max,
            'isCounting' => $this->app->settings()->flag('zaehlung', 'aktiv'),
        ]);
    }
}
