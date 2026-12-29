<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Source;

/** GET /api/verkehr: Verkehrsmeldungen von heute, das Tal zuerst (Live<Verkehrsmeldung[]>). */
final class Traffic implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $source = new Source\Traffic();
        $state = $this->app->live()->load($source)[$source->name()];
        return Response::live(
            $state->data === null ? null : $source->present($state->data, $lang, $this->app->clock->now()),
            $state->fetched,
            $state->stale,
            [$source->credit($lang)],
        );
    }
}
