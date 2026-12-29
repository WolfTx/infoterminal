<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Source\Catalog;
use Infoterminal\Source\Departures;

/** GET /api/abfahrten?halt=…: nächste Abfahrten einer Haltestelle (Live<Abfahrten>). */
final class DepartureBoard implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $stop = $request->query('halt');
        // Nur Haltestellen aus den Inhalten: Sonst ließe sich der Server als offener
        // Durchgang zur Fahrplanauskunft benutzen.
        $efa = (new Catalog($this->app))->stops()[$stop]['efa']
            ?? throw new HttpError(404, 'Diese Haltestelle gibt es hier nicht');

        $source = new Departures($stop, $efa, $lang);
        $state = $this->app->live()->load($source)[$source->name()];
        return Response::live(
            $state->data === null ? null : $source->present($state->data, $this->app->clock->now()),
            $state->fetched,
            $state->stale,
            [$source->credit($lang)],
        );
    }
}
