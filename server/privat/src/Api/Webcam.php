<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\Device;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Text;

/** /api/webcam: mit GET das letzte Bild und der Tagesverlauf (Live<Webcam>), mit POST ein neues vom Gerät. */
final class Webcam implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        return $request->method === 'POST' ? $this->receive($request) : $this->show($request);
    }

    private function show(Request $request): Response
    {
        $request->lang(); // Die Antwort ist in allen Sprachen gleich, eine falsche Angabe trotzdem ein Fehler.
        $webcam = new Device\Webcam($this->app);
        $current = $webcam->current();
        if ($current === null) {
            return Response::live(null, null, true);
        }
        $limit = 60 * $this->app->settings()->number('webcam', 'alt_nach_minuten', 1, 1440);
        $url = static fn (string $file): string => "/api/webcam/bild/$file.jpg";
        $picture = static fn (array $of): array => ['url' => $url($of['datei']), 'breite' => $of['breite'], 'hoehe' => $of['hoehe']];
        return Response::live([
            'titel' => $current['titel'],
            'fremdeQuelle' => $current['fremdeQuelle'],
            'beispiel' => $current['beispiel'],
            'aufgenommen' => $current['aufgenommen'],
            'gross' => $picture($current['gross']),
            'klein' => $picture($current['klein']),
            'verlauf' => array_map(static fn (array $of): array => ['zeit' => $of['zeit'], 'url' => $url($of['datei'])], $current['verlauf']),
        ], Clock::parse($current['aufgenommen']), ($webcam->age() ?? INF) > $limit);
    }

    private function receive(Request $request): Response
    {
        $this->app->requireDevice($request);
        if ($request->isTruncated()) {
            throw new HttpError(413, 'Das Formular kam nicht an, vermutlich ist es zu groß (post_max_size = ' . ini_get('post_max_size') . ')');
        }
        $big = Device\Jpeg::from($request->file('bild'), 'bild');
        $small = Device\Jpeg::from($request->file('klein'), 'klein');
        $taken = Clock::parse($request->field('aufgenommen'))
            ?? throw new HttpError(400, 'Angabe aufgenommen fehlt oder ist kein Zeitpunkt');
        (new Device\Webcam($this->app))->save(
            $big,
            $small,
            // Geht die Uhr des Geräts vor, stammt das Bild trotzdem nicht aus der Zukunft.
            min($taken, $this->app->clock->now()),
            // Bei einem Beispielbild gehört der Urheber zum Titel, den darf nichts abschneiden.
            mb_substr(Text::line($request->field('titel')) ?? $this->app->built('inhalte-server.json')['haus']['name'] ?? 'Webcam', 0, 200),
            Text::line(mb_substr($request->field('fremde_quelle'), 0, 100)),
            $request->field('beispiel') === '1',
        );
        return Response::json(['ok' => true]);
    }
}
