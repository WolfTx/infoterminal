<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Device\Webcam;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** GET /api/webcam/bild/…: ein Bild, dessen Adresse in der Antwort von /api/webcam steht. */
final class WebcamPicture implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        return Response::jpeg((new Webcam($this->app))->path($request->param('datei'))
            ?? throw new HttpError(404, 'Dieses Bild gibt es nicht'));
    }
}
