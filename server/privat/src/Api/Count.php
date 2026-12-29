<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\TopicCounter;

/** POST /api/zaehlung {"thema": "wandern"}: Eine Seite wurde über den QR-Code geöffnet. */
final class Count implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        if ($request->isForeign()) {
            // Sonst könnte jede fremde Seite die Zahlen hochtreiben und die Minutengrenze aufbrauchen.
            throw new HttpError(403, 'Kein Zugang');
        }
        $topic = $request->json()['thema'] ?? null;
        if (!is_string($topic) || !isset(TopicCounter::TOPICS[$topic])) {
            throw new HttpError(400, 'Dieses Thema gibt es nicht');
        }
        // Abgeschaltet ist kein Fehler: Die Handy-Seite kennt die Einstellung nicht und meldet trotzdem.
        if ($this->app->settings()->flag('zaehlung', 'aktiv')
            && !(new TopicCounter($this->app->storage, $this->app->clock))->count($topic)) {
            throw new HttpError(429, 'Zu viele Aufrufe', ['Retry-After' => '60']);
        }
        return Response::json(['ok' => true]);
    }
}
