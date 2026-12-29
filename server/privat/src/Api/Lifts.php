<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Source\Catalog;
use Infoterminal\Source\LiftStatus;

/** GET /api/bahnen: Haben die Bergbahnen gerade Saison? (Live<BahnStatus[]>) */
final class Lifts implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $ids = (new Catalog($this->app))->lifts();
        $source = new LiftStatus($ids);
        if ($ids === []) {
            // Die Inhalte nennen keine Bahn mit Kennung: Dann gibt es nichts zu fragen.
            return Response::live([], $this->app->clock->now(), false, [$source->credit($lang)]);
        }
        $state = $this->app->live()->load($source)[$source->name()];
        return Response::live(
            $state->data === null ? null : $source->present($state->data),
            $state->fetched,
            $state->stale,
            [$source->credit($lang)],
        );
    }
}
