<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\House;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** GET /api/hinweis: Hinweis des Hauses oder null (Live<Hinweis | null>). */
final class Notice implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $now = $this->app->clock->now();
        $notice = House\Notice::present($this->app->storage->read(House\Notice::FILE), $lang, $now);
        // Die Datei ist die Quelle: Was hier steht, ist immer der Stand von jetzt.
        return Response::live($notice, $now, false);
    }
}
