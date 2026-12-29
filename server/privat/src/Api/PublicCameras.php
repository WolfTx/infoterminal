<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Source;

/** GET /api/webcams: fremde Webcams, die gerade ein Bild liefern (Live<OffeneWebcam[]>). Namen und Texte stehen in den Inhalten. */
final class PublicCameras implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $ids = (new Source\Catalog($this->app))->cameras();
        $source = new Source\PublicCameras($ids);
        if ($ids === []) {
            return Response::live([], $this->app->clock->now(), false, [$source->credit($lang)]);
        }
        $state = $this->app->live()->load($source)[$source->name()];
        $cameras = null;
        if ($state->data !== null) {
            $cameras = [];
            foreach ($source->present($state->data, $this->app->clock->now()) as $id => $taken) {
                $pictures = [];
                foreach (Source\CameraPictures::SIZES as $size => [$width, $height]) {
                    $name = Source\CameraPictures::nameOf($id, $taken, $size);
                    $pictures[$size] = ['url' => "/api/webcams/bild/$name.jpg", 'breite' => $width, 'hoehe' => $height];
                }
                $cameras[] = ['id' => $id, 'aufgenommen' => Clock::iso($taken)] + $pictures;
            }
        }
        return Response::live($cameras, $state->fetched, $state->stale, [$source->credit($lang)]);
    }
}
