<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Device\Report;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** POST /api/meldung, nur mit Geräteschlüssel: wie es dem Gerät geht, für Statusseite und Ausfallmeldung. */
final class DeviceReport implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $this->app->requireDevice($request);
        (new Report($this->app))->record($request->json());
        return Response::json(['ok' => true]);
    }
}
