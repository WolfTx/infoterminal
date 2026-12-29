<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Source\CameraPictures;

/** GET /api/webcams/bild/…: ein Bild, dessen Adresse in der Antwort von /api/webcams steht. */
final class PublicCameraPicture implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        return Response::jpeg((new CameraPictures($this->app))->path($request->param('datei'))
            ?? throw new HttpError(404, 'Dieses Bild gibt es nicht'));
    }
}
