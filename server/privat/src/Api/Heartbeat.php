<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Device;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/**
 * /api/lebenszeichen, nur mit Geräteschlüssel: Mit POST meldet sich die Anzeige, mit GET fragt
 * der Wächter auf dem Gerät, wie lange das her ist und ob die Seite dabei zu sehen war.
 */
final class Heartbeat implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $this->app->requireDevice($request);
        $heartbeat = new Device\Heartbeat($this->app);
        if ($request->method === 'POST') {
            $heartbeat->record($request->json());
            return Response::json(['ok' => true]);
        }
        return Response::json(['alterSekunden' => $heartbeat->age(), 'zustand' => $heartbeat->last()['zustand'] ?? null]);
    }
}
