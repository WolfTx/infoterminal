<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/**
 * GET /api/gesund: Läuft der Server, und kann er arbeiten?
 *
 * Lässt sich nichts speichern, laufen zwar die Seiten, aber jede Anfrage geht ungebremst an die
 * Quellen, und was Anzeige, Gerät und Rezeption schicken, geht verloren. Das Gerät fragt hier vor dem
 * Öffnen des Browsers und bevor es ihn wegen fehlender Lebenszeichen neu startet.
 */
final class Health implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $this->app->settings(); // fehlt die Vorlage, wird daraus ein Fehler 500
        $ok = $this->app->storage->isWritable();
        if (!$ok) {
            error_log('Infoterminal: Im Datenordner lässt sich nichts speichern (Platte voll oder Rechte falsch): ' . $this->app->storage->path(''));
        }
        return Response::json(['ok' => $ok, 'version' => $this->app->version()], $ok ? 200 : 503);
    }
}
