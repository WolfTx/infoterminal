<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Source\Avalanches;
use Infoterminal\Source\Bulletin;
use Infoterminal\Source\Forecast;
use Infoterminal\Source\Station;

/** GET /api/wetter: Vorhersage, Messstation, Landes- und Bergwetter, Lawinen in einem (Live<Wetter>). */
final class Weather implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $sources = [
            'vorhersage' => $forecast = new Forecast(),
            'station' => $station = new Station(),
            'bericht' => $bulletin = new Bulletin($lang),
            'lawinen' => $avalanches = new Avalanches($lang),
        ];
        $states = $this->app->live()->load(...array_values($sources));
        $now = $this->app->clock->now();
        $data = array_map(static fn ($source) => $states[$source->name()]->data, $sources);

        $sky = $data['vorhersage'] === null
            ? ['tage' => [], 'stunden' => []]
            : $forecast->present($data['vorhersage'], $lang, $now);
        $current = $data['station'] === null ? null : $station->present($data['station'], $lang, $now);
        $report = $data['bericht'] === null
            ? ['land' => null, 'berge' => []]
            : $bulletin->present($data['bericht'], $now);
        $danger = $data['lawinen'] === null ? null : $avalanches->present($data['lawinen'], $now);

        // Stand, Alter und Quellenangaben richten sich nach dem, was tatsächlich zu sehen ist:
        // Eine Messstation in Wartung macht die übrige Seite nicht „veraltet“.
        $shown = array_filter([
            'vorhersage' => $sky['tage'] !== [],
            'station' => $current !== null,
            'bericht' => $report['land'] !== null || $report['berge'] !== [],
            'lawinen' => $danger !== null,
        ]);
        $fetched = $credits = [];
        $stale = !isset($shown['vorhersage']);
        foreach (array_intersect_key($sources, $shown) as $source) {
            $state = $states[$source->name()];
            $fetched[] = $state->fetched;
            $credits[] = $source->credit($lang);
            $stale = $stale || $state->stale;
        }
        if ($shown === []) {
            return Response::live(null, null, true, [$forecast->credit($lang), $bulletin->credit($lang)]);
        }
        return Response::live([
            'jetzt' => $current,
            ...$sky,
            'land' => $report['land'],
            'berge' => $report['berge'],
            'lawinen' => $danger,
        ], min($fetched), $stale, $credits);
    }
}
