<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Device\Jpeg;
use Infoterminal\Housekeeping;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Http\Upload;

$key = ['X-Geraeteschluessel' => Site::DEVICE_KEY];
$json = static fn (Response $response): mixed => json_decode($response->body, true, 512, JSON_THROW_ON_ERROR);

/** Lädt ein Bild hoch, das zum Zeitpunkt des Prüfstands aufgenommen ist; $form ersetzt einzelne Felder. */
$photo = static fn (Bench $bench, array $form = [], array $files = []): Response => $bench->post(
    '/api/webcam',
    $form + ['aufgenommen' => $bench->now, 'fremde_quelle' => '', 'titel' => 'Webcam Berghotel Muster'],
    ['X-Geraeteschluessel' => Site::DEVICE_KEY],
    $files + ['bild' => fileWith(jpeg(1920, 1080, $bench->now)), 'klein' => fileWith(jpeg(1280, 720, $bench->now))],
);

test('Lebenszeichen: Alter in Sekunden, gezählt mit der Uhr des Servers', static function () use ($key, $json): void {
    $bench = new Bench();
    same(['alterSekunden' => null, 'zustand' => null], $json($bench->get('/api/lebenszeichen', $key)), 'noch nie gemeldet');
    // Die Uhr des Geräts darf falsch gehen, sie wird nicht benutzt.
    same(['ok' => true], $json($bench->send('/api/lebenszeichen', ['pfad' => '/de/wetter', 'sprache' => 'de', 'zustand' => 'aktiv', 'zeit' => '1970-01-01T00:00:00Z'])));
    same(['alterSekunden' => 0, 'zustand' => 'aktiv'], $json($bench->get('/api/lebenszeichen', $key)));
    $bench->wait('95 seconds');
    same(['alterSekunden' => 95, 'zustand' => 'aktiv'], $json($bench->get('/api/lebenszeichen', $key)));
    same(['zeit' => '2026-12-23T11:45:00+01:00', 'pfad' => '/de/wetter', 'sprache' => 'de', 'zustand' => 'aktiv'], $bench->data('lebenszeichen.json'));
    $bench->send('/api/lebenszeichen', ['pfad' => '/de/wetter', 'sprache' => 'de', 'zustand' => 'verdeckt']);
    same(['alterSekunden' => 0, 'zustand' => 'verdeckt'], $json($bench->get('/api/lebenszeichen', $key)), 'etwas liegt über der Seite');
    // Wird die Uhr des Servers zurückgestellt, ist das Alter unbekannt und nicht null Sekunden.
    $bench->now = '2026-12-23T09:00:00+01:00';
    same(null, $json($bench->get('/api/lebenszeichen', $key))['alterSekunden']);
});

test('Ohne Geräteschlüssel nimmt der Server nichts an', static function () use ($json): void {
    $bench = new Bench();
    foreach ([[], ['X-Geraeteschluessel' => ''], ['X-Geraeteschluessel' => strrev(Site::DEVICE_KEY)]] as $headers) {
        foreach (['/api/lebenszeichen', '/api/meldung', '/api/webcam'] as $path) {
            $response = $bench->send($path, ['pfad' => '/'], $headers);
            same([403, ['fehler' => 'Kein Zugang']], [$response->status, $json($response)], $path);
        }
        same(403, $bench->get('/api/lebenszeichen', $headers)->status, 'auch das Alter erfährt nur das Gerät');
    }
    same([], $bench->app()->storage->names('.'));
});

test('Meldungen: Unbrauchbares wird abgewiesen oder weggelassen, nie gespeichert', static function () use ($json): void {
    $bench = new Bench();
    foreach (['', '{kaputt', '"Text"', 'null', str_repeat('[', 40) . str_repeat(']', 40)] as $body) {
        same(400, $bench->send('/api/lebenszeichen', $body)->status, $body);
    }
    same(413, $bench->send('/api/meldung', '{"geraet":"' . str_repeat('x', 70_000) . '"}')->status);
    same([], $bench->app()->storage->names('.'));

    same(200, $bench->send('/api/lebenszeichen', ['pfad' => ['x'], 'sprache' => 7, 'zustand' => 'explodiert'])->status);
    same(['pfad' => '', 'sprache' => '', 'zustand' => null], array_slice($bench->data('lebenszeichen.json'), 1));
    $bench->send('/api/lebenszeichen', ['pfad' => str_repeat('ä', 500)]);
    same(200, mb_strlen($bench->data('lebenszeichen.json')['pfad']));

    $report = [
        'geraet' => 'infoterminal', 'version' => '0.1.0', 'zeit' => '2026-12-23T11:45:00+01:00', 'laufzeitSekunden' => 86_400, 'last' => [0.42, 0.5, 0.6],
        'speicherFreiMb' => 2310, 'platteFreiMb' => '41200', 'temperatur' => 54.5, 'adressen' => ['192.168.1.61', 5, '10.42.0.1'], 'fernseher' => 'an',
        'webcamAlterMinuten' => 6, 'fehler' => array_fill(0, 30, "Kamera\n\x07 antwortet nicht"), 'unbekannt' => 'x',
    ];
    same(['ok' => true], $json($bench->send('/api/meldung', $report)));
    same([
        'zeit' => '2026-12-23T11:45:00+01:00', 'geraet' => 'infoterminal', 'version' => '0.1.0', 'laufzeitSekunden' => 86_400, 'last' => 0.42,
        'speicherFreiMb' => 2310, 'platteFreiMb' => null, 'temperatur' => 54.5, 'adressen' => ['192.168.1.61', '10.42.0.1'], 'fernseher' => 'an',
    ], array_slice($bench->data('geraet.json'), 0, -1));
    same(10, count($bench->data('geraet.json')['fehler']), 'höchstens zehn Fehler');
    same(200, $bench->send('/api/meldung', [])->status, 'ein Gerät, das nichts ermitteln kann');
});

test('Webcam: hochladen, abfragen, Bild unverändert zurück', static function () use ($photo, $json): void {
    $bench = new Bench();
    same(['stand' => null, 'veraltet' => true, 'quellen' => [], 'daten' => null], $json($bench->get('/api/webcam')), 'noch kein Bild');
    same([200, ['ok' => true]], [($response = $photo($bench))->status, $json($response)]);

    $live = $json($bench->get('/api/webcam?sprache=it'));
    same([$bench->now, false, []], [$live['stand'], $live['veraltet'], $live['quellen']]);
    $camera = $live['daten'];
    same(['Webcam Berghotel Muster', null, false, $bench->now, []], [$camera['titel'], $camera['fremdeQuelle'], $camera['beispiel'], $camera['aufgenommen'], $camera['verlauf']]);
    same([[1920, 1080], [1280, 720]], [[$camera['gross']['breite'], $camera['gross']['hoehe']], [$camera['klein']['breite'], $camera['klein']['hoehe']]]);

    foreach (['gross' => jpeg(1920, 1080, $bench->now), 'klein' => jpeg(1280, 720, $bench->now)] as $size => $bytes) {
        $picture = $bench->get($camera[$size]['url']);
        same([200, 'image/jpeg', (string) strlen($bytes), 'public, max-age=86400'], [$picture->status, $picture->headers['Content-Type'], $picture->headers['Content-Length'], $picture->headers['Cache-Control']]);
        ob_start();
        ($picture->body)();
        ok(ob_get_clean() === $bytes, "$size: Inhalt");
    }
    same(400, $bench->get('/api/webcam?sprache=fr')->status);
    $bench->wait('45 minutes');
    same(false, $json($bench->get('/api/webcam'))['veraltet']);
    $bench->wait('1 second');
    same(true, $json($bench->get('/api/webcam'))['veraltet'], 'älter als alt_nach_minuten');
});

test('Webcam: falsche Daten ändern nichts am letzten Bild', static function () use ($photo, $json): void {
    $bench = new Bench();
    $photo($bench);
    $before = $bench->get('/api/webcam')->body;
    $files = $bench->app()->storage->names('webcam');
    $bench->wait('10 minutes');

    $whole = jpeg(1920, 1080);
    $scan = strpos($whole, "\xFF\xDA");
    $thumbnail = "Exif\0\0" . jpeg(160, 90);
    $wrong = [
        'ein Text' => 'Das ist kein Bild.',
        'leere Datei' => '',
        'PNG' => base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAYAAAAfFcSJAAAADUlEQVR42mNk+M9QDwADhgGAWjR9awAAAABJRU5ErkJggg=='),
        'GIF' => base64_decode('R0lGODlhAQABAIAAAAAAAP///yH5BAEAAAAALAAAAAABAAEAAAIBRAA7'),
        'PHP mit den ersten Bytes eines JPEG' => "\xFF\xD8\xFF<?php phpinfo();",
        'JPEG ohne Bilddaten' => substr($whole, 0, $scan),
        'JPEG, mittendrin abgebrochen' => substr($whole, 0, $scan + 40),
        'abgebrochen, das Vorschaubild darin aber vollständig' => substr(jpeg(1920, 1080, '', $thumbnail), 0, -60),
        'unsinnige Größe' => jpeg(60_000, 60_000),
    ];
    foreach ($wrong as $case => $content) {
        foreach (['bild', 'klein'] as $field) {
            $response = $photo($bench, files: [$field => fileWith($content)]);
            same([400, true], [$response->status, str_contains($json($response)['fehler'], "\"$field\"")], "$case als $field: $response->body");
        }
    }
    same(400, $bench->post('/api/webcam', ['aufgenommen' => $bench->now], ['X-Geraeteschluessel' => Site::DEVICE_KEY])->status, 'ohne Bilder');
    foreach (['', 'gestern', '23.12.2026 11:45', '2026-13-45T99:00'] as $time) {
        $response = $photo($bench, ['aufgenommen' => $time]);
        same([400, 'Angabe aufgenommen fehlt oder ist kein Zeitpunkt'], [$response->status, $json($response)['fehler']], $time);
    }
    same([$before, $files], [$bench->get('/api/webcam')->body, $bench->app()->storage->names('webcam')], 'alles beim Alten');
    same(200, $photo($bench, files: ['bild' => fileWith(jpeg(1920, 1080, '', $thumbnail))])->status, 'mit Vorschaubild und vollständig');
});

test('Webcam: zu große Bilder', static function () use ($photo, $json): void {
    throws(HttpError::class, static fn () => Jpeg::from(new Upload('/dev/null', 8 * 1024 * 1024 + 1, UPLOAD_ERR_OK), 'bild'), 'höchstens 8 MB');
    throws(HttpError::class, static fn () => Jpeg::from(new Upload('', 0, UPLOAD_ERR_INI_SIZE), 'bild'), 'höchstens 8 MB');
    throws(HttpError::class, static fn () => Jpeg::from(new Upload('', 0, UPLOAD_ERR_PARTIAL), 'bild'), 'nicht vollständig');
    // Über post_max_size verwirft PHP das ganze Formular; übrig bleibt nur die angekündigte Länge.
    $bench = new Bench();
    $response = $bench->app()->answer(new Request('POST', '/api/webcam', headers: ['x-geraeteschluessel' => Site::DEVICE_KEY, 'content-length' => '99000000']));
    same([413, true], [$response->status, str_contains($json($response)['fehler'], 'post_max_size')]);
});

test('Webcam: Tagesverlauf etwa alle zehn Minuten, nur von heute', static function () use ($photo, $json): void {
    $bench = new Bench('2026-12-23T08:00:00+01:00');
    // Auch wenn die Kamera alle zwei Minuten liefert, wächst der Verlauf nicht schneller.
    for ($shot = 0; $shot <= 60; $shot++) {
        $photo($bench);
        $bench->wait('2 minutes');
    }
    $times = array_column($json($bench->get('/api/webcam'))['daten']['verlauf'], 'zeit');
    same(['08:00', '08:10', '08:20', '09:50'], [substr($times[0], 11, 5), substr($times[1], 11, 5), substr($times[2], 11, 5), substr(end($times), 11, 5)]);
    same(12, count($times), 'das jüngste Bild steht nicht noch einmal im Verlauf');
    foreach ($json($bench->get('/api/webcam'))['daten']['verlauf'] as $picture) {
        same(200, $bench->get($picture['url'])->status, $picture['url']);
    }

    // Um Mitternacht beginnt ein neuer Tag, auch auf der Platte.
    $bench->now = '2026-12-23T23:55:00+01:00';
    $photo($bench);
    $bench->wait('10 minutes');
    $photo($bench);
    same([], $json($bench->get('/api/webcam'))['daten']['verlauf']);
    same(4, count(preg_grep('/\.jpg$/', $bench->app()->storage->names('webcam'))), 'das neue Bild und für eine Stunde noch das abgelöste');
    $bench->wait('61 minutes');
    $photo($bench);
    // Die Namen stehen in Weltzeit: 23:05 Uhr ist hier fünf nach Mitternacht.
    $left = array_map(static fn (string $name): string => substr($name, 0, 16) . strrchr($name, '-'), array_values(preg_grep('/\.jpg$/', $bench->app()->storage->names('webcam'))));
    sort($left);
    same(['20261223T230500Z-klein.jpg', '20261224T000600Z-gross.jpg', '20261224T000600Z-klein.jpg'], $left, 'gestern ist gelöscht');
});

test('Webcam: fällt sie aus, verschwindet der Verlauf von gestern trotzdem', static function () use ($photo, $json): void {
    $bench = new Bench('2026-12-23T15:00:00+01:00');
    foreach (range(1, 3) as $ignored) {
        $photo($bench);
        $bench->wait('10 minutes');
    }
    $bench->now = '2026-12-24T03:00:00+01:00';
    same([], $json($bench->get('/api/webcam'))['daten']['verlauf'], 'schon vor dem Aufräumen nicht mehr zu sehen');
    (new Housekeeping($bench->app()))->run();
    same(['20261223T142000Z', '20261223T142000Z'], array_map(static fn (string $name): string => substr($name, 0, 16), array_values(preg_grep('/\.jpg$/', $bench->app()->storage->names('webcam')))), 'nur das letzte Bild bleibt');
});

test('Webcam: abgeschalteter Verlauf, andere Kamera, Uhr geht vor, gleiches Bild noch einmal', static function () use ($photo, $json): void {
    $bench = new Bench();
    $photo($bench);
    $photo($bench);
    same([], $json($bench->get('/api/webcam'))['daten']['verlauf'], 'dasselbe Bild zweimal');
    $bench->wait('10 minutes');
    $photo($bench);
    same(1, count($json($bench->get('/api/webcam'))['daten']['verlauf']));
    $bench->configure("[webcam]\nverlauf = nein\n");
    same([], $json($bench->get('/api/webcam'))['daten']['verlauf'], 'abgeschaltet');
    $bench->configure('');
    $bench->wait('10 minutes');
    $photo($bench, ['titel' => 'Zufallhütte', 'fremde_quelle' => 'Foto-Webcam.eu']);
    $camera = $json($bench->get('/api/webcam'))['daten'];
    same(['Zufallhütte', 'Foto-Webcam.eu', []], [$camera['titel'], $camera['fremdeQuelle'], $camera['verlauf']], 'Bilder zweier Kameras mischen sich nicht');
    $bench->wait('10 minutes');
    $photo($bench, ['aufgenommen' => '2027-05-01T12:00:00+02:00', 'titel' => '  ']);
    $camera = $json($bench->get('/api/webcam'));
    same([$bench->now, 'Berghotel Muster'], [$camera['stand'], $camera['daten']['titel']], 'nie aus der Zukunft');
});

test('Webcam: Beispielbild der Vorführung, bis die Kamera das erste Mal liefert', static function () use ($photo, $json): void {
    $bench = new Bench();
    $camera = static fn (): array => $json($bench->get('/api/webcam'))['daten'];
    $title = 'Blick über den Zufrittsee zum Cevedale an einem klaren Wintermorgen, Foto: Erika Muster / Beispielarchiv Vinschgau, CC BY-SA 4.0';
    $photo($bench, ['beispiel' => '1', 'titel' => $title]);
    same([true, $title, null, []], [$camera()['beispiel'], $camera()['titel'], $camera()['fremdeQuelle'], $camera()['verlauf']], 'mit dem ganzen Urheber');
    $bench->wait('10 minutes');
    $photo($bench, ['beispiel' => '1', 'titel' => $title]);
    same([true, 1], [$camera()['beispiel'], count($camera()['verlauf'])], 'Beispielbilder unter sich');
    $samples = [...array_column($camera()['verlauf'], 'url'), $camera()['klein']['url'], $camera()['gross']['url']];

    // Derselbe Titel, damit es wirklich an der Angabe liegt.
    $bench->wait('10 minutes');
    $photo($bench, ['titel' => $title]);
    same([false, []], [$camera()['beispiel'], $camera()['verlauf']], 'mit der ersten Aufnahme ist beides weg');
    $bench->wait('10 minutes');
    $photo($bench, ['titel' => $title]);
    same(1, count($camera()['verlauf']));
    $bench->wait('61 minutes');
    $photo($bench, ['titel' => $title]);
    same(array_fill(0, count($samples), 404), array_map(static fn (string $url): int => $bench->get($url)->status, $samples), 'auch auf der Platte');

    $bench->wait('10 minutes');
    $photo($bench, ['beispiel' => '1', 'titel' => $title]);
    same([true, []], [$camera()['beispiel'], $camera()['verlauf']], 'Kamera wieder ausgetragen');
    foreach (['', '0', 'nein'] as $value) {
        $photo($bench, ['beispiel' => $value]);
        same(false, $camera()['beispiel'], "beispiel=$value");
    }
    // Ein Bild, das eine ältere Fassung des Servers gespeichert hat
    $bench->app()->storage->write('webcam/aktuell.json', array_diff_key($bench->data('webcam/aktuell.json'), ['beispiel' => true]));
    same(false, $camera()['beispiel']);
});

test('Webcam: Beispielbilder kommen reihum, im Verlauf steht jedes nur einmal', static function () use ($photo, $json): void {
    $bench = new Bench();
    $urls = [];
    foreach (['Berg', 'Haus', 'Wald', 'Berg', 'Haus', 'Wald', 'Berg'] as $sample) {
        $bench->wait('10 minutes');
        $photo($bench, ['beispiel' => '1'], ['bild' => fileWith(jpeg(1920, 1080, $sample))]);
        $camera = $json($bench->get('/api/webcam'))['daten'];
        $urls[$sample] = $camera['klein']['url'];
    }
    same([$urls['Haus'], $urls['Wald']], array_column($camera['verlauf'], 'url'));

    // Die Kamera darf dagegen zweimal dasselbe sehen, etwa nachts.
    foreach ([1, 2, 3] as $_) {
        $bench->wait('10 minutes');
        $photo($bench, [], ['bild' => fileWith(jpeg(1920, 1080, 'Nacht'))]);
    }
    same(2, count($json($bench->get('/api/webcam'))['daten']['verlauf']));
});

test('Webcam: Bildadressen führen zu nichts anderem', static function (): void {
    $bench = new Bench();
    file_put_contents("$bench->dir/daten.jpg", 'geheim');
    foreach (['aktuell', '../../konfig/geheim', '%2e%2e%2fdaten', '20261223T104500Z-0123abcd-gross', '20261223T104500Z-0123abcd-riesig', "20261223T104500Z-0123abcd-klein\n"] as $name) {
        same(404, $bench->get("/api/webcam/bild/$name.jpg")->status, $name);
    }
});
