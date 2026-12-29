<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Fetch\Answer;
use Infoterminal\Fetch\Query;
use Infoterminal\Housekeeping;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Source\PublicCameras;

$json = static fn ($response): array => json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);
/** Beantwortet die Frage nach der Liste aus der Aufzeichnung und jede nach einem Bild mit $reply; $asked nennt die Bilder. */
$scripted = static fn (Bench $bench, array &$asked, \Closure &$reply): ScriptedFetcher => new ScriptedFetcher(static function (string $name, Query $query) use ($bench, &$asked, &$reply): Answer {
    if ($name === 'webcams') {
        return new Answer(200, file_get_contents("$bench->recordings/webcams.json"));
    }
    $asked[] = $query->url;
    return $reply($query);
});
/** Kennung → Uhrzeit der Kameras, die es bei diesen Einträgen um 11:45 Uhr zu sehen gibt */
$shown = static function (array $cameras, string $now = '2026-12-23T11:45:00+01:00'): array {
    $source = new PublicCameras(array_column($cameras, 'id'));
    return array_map(static fn ($taken): string => $taken->format('H:i'), $source->present($source->parse(['webcams' => ['cams' => $cameras]], moment($now)), moment($now)));
};
$at = static fn (string $time): int => moment("2026-12-23T$time+01:00")->getTimestamp();

test('Webcams: die aus den Inhalten, in deren Reihenfolge, jede ganz und in 16:9', static function () use ($json): void {
    $live = $json((new Bench())->get('/api/webcams?sprache=it'));
    same(['langenferner', 'trafoi', 'tisenjoch', 'meran'], array_column($live['daten'], 'id'), 'eine ist abgeschaltet');
    foreach ($live['daten'] as $camera) {
        same('2026-12-23T11:30:00+01:00', $camera['aufgenommen'], $camera['id']);
        foreach (['klein' => 400, 'mittel' => 816, 'gross' => 1920] as $size => $width) {
            same(["/api/webcams/bild/$camera[id]-20261223T1030Z-$size.jpg", $width], [$camera[$size]['url'], $camera[$size]['breite']]);
            ok(abs($camera[$size]['breite'] / $camera[$size]['hoehe'] - 16 / 9) < 0.001, "$camera[id] $size");
        }
    }
    same(['foto-webcam.eu'], array_column($live['quellen'], 'name'), 'der Anbieter verlangt, dass er genannt ist');
});

test('Webcams: Die Uhrzeit ist die volle Zehnerminute, auch wenn das Bild etwas früher oder später ankam', static function () use ($shown, $at): void {
    foreach (['11:27:30' => '11:30', '11:29:59' => '11:30', '11:30:00' => '11:30', '11:33:10' => '11:30', '11:36:30' => '11:30', '11:37:00' => '11:40'] as $uploaded => $time) {
        same(['meran' => $time], $shown([['id' => 'meran', 'modtime' => $at($uploaded)]]), "hochgeladen um $uploaded");
    }
});

test('Webcams: Was drei Stunden alt, abgeschaltet oder verborgen ist, fehlt', static function () use ($shown, $at): void {
    $camera = static fn (string $id, string $time, array $more = []): array => $more + ['id' => $id, 'modtime' => $at($time), 'offline' => false, 'hidden' => false];
    same(['meran' => '11:40', 'trafoi' => '08:50'], $shown([
        $camera('meran', '11:40:05'), $camera('trafoi', '08:50:00'), $camera('gantkofel', '08:40:00'),
        $camera('tisenjoch', '11:40:00', ['offline' => true]), $camera('chavalatsch', '11:40:00', ['hidden' => true]), ['id' => 'rittnerhorn'],
    ]));
    foreach ([[], ['cams' => []], ['cams' => [['id' => 'zugspitze', 'modtime' => $at('11:40:00')]]]] as $answer) {
        throws(UnusableAnswer::class, static fn () => (new PublicCameras(['meran']))->parse(['webcams' => $answer], moment('2026-12-23T11:45:00+01:00')));
    }
});

test('Webcams: Jedes Bild holt der Server einmal, mit der Uhrzeit aus dem Archiv, und hebt es auf', static function () use ($scripted): void {
    $bench = new Bench();
    $asked = [];
    $reply = static fn (Query $query): Answer => new Answer(200, jpeg(1920, 1080, $query->url));
    $bench->fetcher = $scripted($bench, $asked, $reply);
    $site = 'https://www.foto-webcam.eu/webcam';
    foreach (['gross' => "$site/meran/2026/12/23/1130_hd.jpg", 'mittel' => "$site/meran/2026/12/23/1130_la.jpg", 'klein' => "$site/meran/current/400.jpg"] as $size => $url) {
        $asked = [];
        for ($i = 0; $i < 3; $i++) {
            $response = $bench->get("/api/webcams/bild/meran-20261223T1030Z-$size.jpg");
            same([200, 'image/jpeg'], [$response->status, $response->headers['Content-Type']], $size);
        }
        same([$url], $asked, $size);
    }
});

test('Webcams: Fehlt das Bild im Archiv noch, genügt das aktuelle; ohne Internet bleibt es bei einem Versuch', static function () use ($scripted): void {
    $bench = new Bench();
    $asked = [];
    $reply = static fn (Query $query): Answer => str_contains($query->url, '/current/') ? new Answer(200, jpeg(1920, 1080)) : new Answer(404, error: 'HTTP 404');
    $bench->fetcher = $scripted($bench, $asked, $reply);
    same(200, $bench->get('/api/webcams/bild/trafoi-20261223T1030Z-gross.jpg')->status);
    same(['1130_hd.jpg', '1920.jpg'], array_map('basename', $asked));

    $asked = [];
    same(404, $bench->get('/api/webcams/bild/trafoi-20261223T1020Z-gross.jpg')->status, 'unter 11:20 stünde sonst ein Bild von 11:30');
    same(['1120_hd.jpg'], array_map('basename', $asked));

    foreach (['kein Bild' => [new Answer(200, '<html>'), 2], 'halbes Bild' => [new Answer(200, substr(jpeg(), 0, 300)), 2], 'kein Internet' => [new Answer(0, error: 'Kein Internet', offline: true), 1]] as $case => [$answer, $tries]) {
        $asked = [];
        $reply = static fn (): Answer => $answer;
        same([404, $tries], [$bench->get('/api/webcams/bild/meran-20261223T1030Z-gross.jpg')->status, count($asked)], $case);
    }
});

test('Webcams: Bildadressen führen nur zu Bildern der letzten Stunde von Kameras aus den Inhalten', static function (): void {
    $bench = new Bench();
    foreach (['meran-20261223T1030Z-klein', 'meran-20261223T0930Z-klein'] as $name) {
        same(200, $bench->get("/api/webcams/bild/$name.jpg")->status, $name);
    }
    foreach ([
        'meran-20261223T0920Z-klein', 'meran-20261223T1040Z-klein', 'meran-20261223T1025Z-klein', 'meran-20261323T1030Z-klein', 'meran-20261223T1030Z-riesig', 'zugspitze-20261223T1030Z-klein',
        'kalterersee-20261223T1030Z-klein', 'gantkofel-20261223T1030Z-klein', 'meran', '../../konfig/geheim', '%2e%2e%2fdaten', "meran-20261223T1030Z-klein\n", 'MERAN-20261223T1030Z-klein', '',
    ] as $name) {
        same(404, $bench->get("/api/webcams/bild/$name.jpg")->status, $name);
    }
});

test('Webcams: Abgelöste Bilder bleiben eine Stunde, danach räumt der Server sie weg', static function (): void {
    $bench = new Bench();
    $now = moment($bench->now)->getTimestamp();
    $path = static fn (string $name): string => "$bench->dir/daten/webcams/$name";
    $bench->get('/api/webcams/bild/meran-20261223T1030Z-klein.jpg');
    $files = ['meran-20261223T0930Z-klein.jpg' => 3601, 'meran-20261223T1000Z-klein.jpg' => 3599, 'trafoi-20261223T0930Z-gross.jpg' => 3601];
    foreach ($files as $name => $age) {
        file_put_contents($path($name), 'x');
        touch($path($name), $now - $age);
    }
    touch($path('meran-20261223T1030Z-klein.jpg'), $now);
    (new Housekeeping($bench->app()))->run();
    same(['meran-20261223T1000Z-klein.jpg', 'meran-20261223T1030Z-klein.jpg'], array_values(preg_grep('/\.jpg$/', $bench->app()->storage->names('webcams'))));
});

test('Webcams: Antwortet der Anbieter nicht, bleibt die Liste leer, ohne dass etwas abstürzt', static function () use ($json): void {
    $bench = new Bench();
    $bench->recordings = Suite::dir();
    same(['stand' => null, 'veraltet' => true, 'daten' => null], array_diff_key($json($bench->get('/api/webcams')), ['quellen' => 0]));
    same(404, $bench->get('/api/webcams/bild/meran-20261223T1030Z-klein.jpg')->status);
});
