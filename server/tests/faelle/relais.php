<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Clock;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Storage;
use Infoterminal\Television\Playlist;
use Infoterminal\Television\Viewers;

/**
 * Ein Server ohne Aufzeichnungen, dessen Sender die nachgestellte Quelle ist. Jeder Fall beginnt mit
 * leeren Plätzen. $streams: Pfade beim Sender für de, it, en
 *
 * @return array{int, string} Port und Datenordner
 */
$relay = static function (string $streams = '/live/sender.m3u8 /live/sender.m3u8?it /live/stockt.m3u8', string $on = 'ja'): array {
    static $dir = null;
    $port = port(3);
    $sender = source();
    if ($dir === null) {
        requireFreePort($port);
        $dir = Suite::dir();
        mkdir("$dir/konfig");
        file_put_contents("$dir/konfig/geheim.ini", 'geraeteschluessel = "' . Site::DEVICE_KEY . '"');
        (new Process(
            [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', Site::dir() . '/oeffentlich', __DIR__ . '/../../entwicklung/router.php'],
            ['INFOTERMINAL_KONFIG' => "$dir/konfig", 'INFOTERMINAL_DATEN' => "$dir/daten", 'PHP_CLI_SERVER_WORKERS' => '6'],
            "$dir/php.txt",
        ))->waitForPort($port);
    }
    [$de, $it, $en] = explode(' ', $streams) + ['', '', ''];
    file_put_contents("$dir/konfig/server.ini", "[fernsehen]\naktiv = $on\nstream_de = \"$sender$de\"\nstream_it = \"$sender$it\"\nstream_en = \"$sender$en\"\n[quellen]\nzeitlimit_sekunden = 1\n");
    @unlink("$dir/daten/fernsehen.json");
    return [$port, "$dir/daten"];
};
$device = 'X-Geraeteschluessel: ' . Site::DEVICE_KEY;
/** Abruf des Terminals: Es nennt immer den Geräteschlüssel. */
$get = static fn (int $port, string $path, array $headers = []): array => http($port, $path, [$device, ...$headers]);
$header = static fn (array $response, string $name): ?string => isset($response['headers'][$name]) ? implode(' | ', $response['headers'][$name]) : null;
/** Kopfzeile Cookie, wie sie ein Browser nach dieser Antwort schickt */
$cookie = static fn (array $response): string => 'Cookie: ' . explode(';', $response['headers']['set-cookie'][0])[0];
/** Adressen in einer Wiedergabeliste */
$addresses = static fn (string $playlist): array => array_values(preg_grep('/^[^#]/', explode("\n", $playlist)));
/** Pfade, die der Sender bisher ausgeliefert hat */
$calls = static fn (): array => preg_match_all('/GET (\S+)/', file_get_contents(sourceLog()), $match) ? $match[1] : [];

test('Ein Spieler bekommt Listen und Segmente, ohne den Sender zu kennen', static function () use ($relay, $get, $header, $cookie, $addresses): void {
    [$port, $data] = $relay();
    $start = $get($port, '/api/fernsehen/de.m3u8');
    same([200, 'application/vnd.apple.mpegurl', 'no-store'], [$start['status'], $header($start, 'content-type'), $header($start, 'cache-control')]);
    same(1, preg_match('~^fernsehen=[0-9a-f]{32}; Path=/api/fernsehen; HttpOnly; SameSite=Strict$~D', (string) $header($start, 'set-cookie')), (string) $header($start, 'set-cookie'));
    [$list] = $addresses($start['body']);
    same("#EXTM3U\n#EXT-X-STREAM-INF:BANDWIDTH=1,AVERAGE-BANDWIDTH=1\n$list\n", $start['body']);
    same(1, preg_match('~^/api/fernsehen/de/liste\.m3u8\?a=%2Flive%2Fsender\.m3u8%3Fhls_ctx%3Da1b2&p=[0-9a-f]{32}$~D', $list), $list);

    $playlist = $get($port, $list, [$cookie($start)]);
    same([200, null], [$playlist['status'], $header($playlist, 'set-cookie')]);
    $parts = $addresses($playlist['body']);
    same("#EXTM3U\n#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:12\n#EXTINF:12.000, no desc\n$parts[0]\n#EXTINF:12.000, no desc\n$parts[1]\n", $playlist['body']);
    same(1, preg_match('~^/api/fernsehen/de/teil\.ts\?a=%2Flive%2Fsender_1\.ts%3Fhls_ctx%3Da1b2&p=[0-9a-f]{32}$~D', $parts[0]), $parts[0]);
    ok(!str_contains($start['body'] . $playlist['body'], '127.0.0.1'), 'die Adresse des Senders steht in keiner Liste');

    $part = $get($port, $parts[0], [$cookie($start)]);
    same([200, 'video/mp2t', '2880000', 'no-store', 'nosniff'], [$part['status'], $header($part, 'content-type'), $header($part, 'content-length'), $header($part, 'cache-control'), $header($part, 'x-content-type-options')]);
    ok($part['body'] === str_repeat(hash('sha256', '/live/sender_1.ts', true), 90_000), 'Inhalt unverändert');
    same([null, null], [$header($part, 'set-cookie'), $header($part, 'access-control-allow-origin')], 'Kopfzeilen des Senders bleiben draußen');
    same([404, '{"fehler":"Diesen Abschnitt gibt es nicht mehr"}'], [($gone = $get($port, $parts[1], [$cookie($start)]))['status'], $gone['body']]);

    same(['fernsehen.json', 'fernsehen.json.sperre'], array_values(array_diff(scandir($data), ['.', '..'])), 'vom Fernsehen bleibt nichts auf der Platte');
});

test('Segmente gehen Stück für Stück durch, auch ohne angekündigte Länge', static function () use ($relay, $get, $device, $cookie, $addresses, $header): void {
    [$port] = $relay();
    $start = $get($port, '/api/fernsehen/en.m3u8');
    [$slow, $page] = $addresses($start['body']);
    $began = microtime(true);
    $stream = fopen("http://127.0.0.1:$port$slow", 'rb', false, stream_context_create(['http' => ['header' => [$device, $cookie($start)]]]));
    same('aaaa', fread($stream, 4));
    $first = microtime(true) - $began;
    $rest = stream_get_contents($stream);
    $total = microtime(true) - $began;
    fclose($stream);
    ok($first < 0.4 && $total > 0.55, sprintf('das erste Stück kommt sofort (%.2f s), nicht erst das ganze (%.2f s)', $first, $total));
    ok($rest === str_repeat('a', 199_996) . str_repeat('b', 200_000), 'Inhalt');
    $response = $get($port, $page, [$cookie($start)]);
    same([200, 'application/octet-stream'], [$response['status'], $header($response, 'content-type')], 'HTML vom Sender öffnet kein Browser als Seite');
});

test('Kein offener Proxy: nur die drei eingestellten Streams und was ihre Listen nennen', static function () use ($relay, $get, $cookie, $addresses, $calls): void {
    [$port] = $relay();
    $start = $get($port, '/api/fernsehen/de.m3u8');
    [$list] = $addresses($start['body']);
    [$part] = $addresses($get($port, $list, [$cookie($start)])['body']);
    $refused = [
        'ohne Unterschrift' => '/api/fernsehen/de/teil.ts?a=%2Fstand',
        'ohne alles' => '/api/fernsehen/de/teil.ts',
        'andere Datei' => str_replace('sender_1', 'sender_2', $part),
        'anderer Dienst' => preg_replace('/a=[^&]+/', 'a=' . rawurlencode('@127.0.0.1:' . port(2) . '/'), $part),
        'gekürzte Unterschrift' => substr($part, 0, -1),
        'Segment als Liste' => str_replace('teil.ts', 'liste.m3u8', $part),
        'Liste als Segment' => str_replace('liste.m3u8', 'teil.ts', $list),
        'andere Sprache' => str_replace('/de/', '/it/', $part),
    ];
    $before = $calls();
    ok(in_array('/live/sender.m3u8', $before, true), 'das Protokoll nennt die Abrufe');
    foreach ($refused as $case => $path) {
        same([403, '{"fehler":"Diese Adresse stammt nicht aus der Wiedergabeliste"}'], [($response = $get($port, $path, [$cookie($start)]))['status'], $response['body']], "$case: $path");
    }
    foreach (['/api/fernsehen/fr.m3u8', '/api/fernsehen/de', '/api/fernsehen/https%3A%2F%2Fbeispiel.it.m3u8', '/api/fernsehen/..%2Fde.m3u8', '/api/fernsehen/de/teil.ts/x'] as $path) {
        same(404, $get($port, $path, [$cookie($start)])['status'], $path);
    }
    same(400, $get($port, '/api/fernsehen/de/teil.ts?a[]=x', [$cookie($start)])['status']);
    same(405, http($port, '/api/fernsehen/de.m3u8', method: 'POST', body: 'x')['status']);
    same($before, $calls(), 'nichts davon ging hinaus');

    // Nennt die Liste einen fremden Server oder leitet der Sender um, folgt das Relais nicht.
    [$port] = $relay('/live/fremd.m3u8 /live/umgeleitet.m3u8');
    foreach (['de', 'it'] as $lang) {
        same([502, '{"fehler":"Der Sender antwortet nicht wie erwartet"}'], [($response = $get($port, "/api/fernsehen/$lang.m3u8"))['status'], $response['body']], $lang);
    }
    same(['/live/fremd.m3u8', '/live/umgeleitet.m3u8'], array_slice($calls(), count($before)));
});

test('Nur für das Terminal: Ohne Geräteschlüssel gibt es weder ein Bild noch einen Platz', static function () use ($relay, $get, $cookie, $addresses, $header, $calls): void {
    [$port, $data] = $relay();
    $start = $get($port, '/api/fernsehen/de.m3u8');
    [$list] = $addresses($start['body']);
    [$part] = $addresses($get($port, $list, [$cookie($start)])['body']);
    $before = [$calls(), file_get_contents("$data/fernsehen.json")];
    foreach ([[], ['X-Geraeteschluessel;'], ['X-Geraeteschluessel: ' . str_repeat('0', 64)]] as $key) { // mit Strichpunkt schickt curl sie leer
        foreach (['/api/fernsehen/it.m3u8', $list, $part] as $path) {
            // Auch wer einem laufenden Bild Cookie und Adresse abgeschaut hat, kommt nicht hinein.
            foreach ([[], [$cookie($start)], ['Cookie: fernsehen=' . str_repeat('0', 32)]] as $viewer) {
                $response = http($port, $path, [...$key, ...$viewer]);
                same([403, '{"fehler":"Kein Zugang"}', null], [$response['status'], $response['body'], $header($response, 'set-cookie')], $path);
            }
        }
    }
    same($before, [$calls(), file_get_contents("$data/fernsehen.json")], 'kein Abruf beim Sender, kein Platz belegt');
});

test('Höchstens zwei Zuschauer, unterschieden an ihrem Cookie', static function () use ($relay, $get, $cookie, $addresses, $header): void {
    [$port] = $relay();
    $first = $get($port, '/api/fernsehen/de.m3u8');
    $second = $get($port, '/api/fernsehen/it.m3u8');
    $third = $get($port, '/api/fernsehen/de.m3u8');
    same([200, 200, 503, '30', '{"fehler":"Es sehen schon zwei Geräte zu"}'], [$first['status'], $second['status'], $third['status'], $header($third, 'retry-after'), $third['body']]);
    foreach (['de', 'it', 'de'] as $lang) {
        same(200, $get($port, "/api/fernsehen/$lang.m3u8", [$cookie($first)])['status'], 'ein Wechsel der Sprache braucht keinen neuen Platz');
    }
    [$list] = $addresses($first['body']);
    same([200, 200], [$get($port, $list, [$cookie($first)])['status'], $get($port, $list, [$cookie($second)])['status']]);
    same(503, $get($port, $list, ['Cookie: fernsehen=' . str_repeat('0', 32)])['status'], 'ein erfundenes Cookie bringt keinen Platz');
    foreach ([[], ['Cookie: fernsehen=x']] as $headers) {
        same([403, '{"fehler":"Dieser Spieler nimmt keine Cookies an"}'], [($response = $get($port, $list, $headers))['status'], $response['body']]);
    }
});

test('Zuschauer: Der Platz wird frei, wenn 40 Sekunden lang keiner mehr etwas holt', static function (): void {
    $storage = new Storage(Suite::dir());
    $admit = static fn (string $viewer, string $time): bool => (new Viewers($storage, Clock::fixed("2026-12-23T$time+01:00")))->admit($viewer);
    same([true, true, false], [$admit('a', '20:00:00'), $admit('b', '20:00:00'), $admit('c', '20:00:01')]);
    foreach (['20:00:12', '20:00:24', '20:00:36'] as $time) {
        same([true, false], [$admit('a', $time), $admit('c', $time)], $time);
    }
    same([true, true, false], [$admit('c', '20:00:41'), $admit('a', '20:00:48'), $admit('b', '20:00:49')], 'b hat seit 20:00:00 nichts geholt');
    same(true, $admit('b', '06:00:00'), 'auch wenn die Uhr zurückgestellt wurde');
});

test('Der Sender fällt aus: kurze Absage statt langem Warten', static function () use ($relay, $get, $cookie): void {
    $unavailable = [502, '{"fehler":"Der Sender antwortet nicht wie erwartet"}'];
    [$port] = $relay('/live/wartung.m3u8 /500 /live/endlos.m3u8');
    // Der Spieler versucht es immer wieder. Mit seinem Cookie braucht er dafür nur einen Platz.
    $viewer = $cookie($get($port, '/api/fernsehen/de.m3u8'));
    $ask = static fn (int $port, string $lang): array => array_values(array_intersect_key($get($port, "/api/fernsehen/$lang.m3u8", [$viewer]), ['status' => 0, 'body' => 0]));
    foreach (['de' => 'Wartungsseite', 'it' => 'HTTP 500', 'en' => 'endlose Liste'] as $lang => $case) {
        same($unavailable, $ask($port, $lang), $case);
    }
    [$port, $data] = $relay('/live/haengt.m3u8 /abgerissen /404');
    $began = microtime(true);
    same($unavailable, $ask($port, 'de'), 'mittendrin still');
    ok(microtime(true) - $began < 3, 'nach zeitlimit_sekunden ist Schluss');
    same([$unavailable, $unavailable], [$ask($port, 'it'), $ask($port, 'en')], 'abgerissene Antwort, keine Liste da');
    file_put_contents(dirname($data) . '/konfig/server.ini', "[fernsehen]\naktiv = ja\nstream_de = \"http://127.0.0.1:1/live.m3u8\"\n");
    $began = microtime(true);
    same($unavailable, $ask($port, 'de'), 'niemand da');
    ok(microtime(true) - $began < 1, 'sofort');
    ok(str_contains(file_get_contents(dirname($data) . '/php.txt'), 'Fernsehen über das Relais: Antwort ist keine Wiedergabeliste'), 'der Grund steht im Protokoll');
});

test('Abgeschaltet oder mit Aufzeichnungen: kein Fernsehen', static function () use ($relay, $get): void {
    [$port] = $relay(on: 'nein');
    same(404, $get($port, '/api/fernsehen/de.m3u8')['status']);
    same(503, (new Bench(settings: "[fernsehen]\naktiv = ja\n"))->get('/api/fernsehen/de.m3u8', ['X-Geraeteschluessel' => Site::DEVICE_KEY])->status, 'eine Aufzeichnung ruft nie etwas ab');
});

test('Wiedergabeliste: Adressen in allen Schreibweisen', static function (): void {
    $base = 'https://tv.example/live/hd/a.m3u8?x=1';
    $cases = [
        'b.ts' => 'https://tv.example/live/hd/b.ts', 'b.ts?y=2#z' => 'https://tv.example/live/hd/b.ts?y=2', '/b.ts' => 'https://tv.example/b.ts',
        '../b.ts' => 'https://tv.example/live/b.ts', '../../../../b.ts' => 'https://tv.example/b.ts', './b/./c.ts' => 'https://tv.example/live/hd/b/c.ts',
        '?y=2' => 'https://tv.example/live/hd/a.m3u8?y=2', '//cdn.example/b.ts' => 'https://cdn.example/b.ts', 'http://cdn.example/b.ts' => 'http://cdn.example/b.ts',
        'data:text/plain,x' => 'data:text/plain,x', 'b.ts?u=/../c' => 'https://tv.example/live/hd/b.ts?u=/../c',
    ];
    foreach ($cases as $address => $expected) {
        same($expected, Playlist::resolve($address, $base), $address);
    }
    same('https://tv.example/b.ts', Playlist::resolve('b.ts', 'https://tv.example'));

    $seen = [];
    $note = static function (string $url, bool $isPlaylist) use (&$seen): string {
        $seen[] = [basename($url), $isPlaylist];
        return 'neu' . count($seen);
    };
    $text = "#EXTM3U\r\n#EXT-X-KEY:METHOD=AES-128,URI=\"schluessel.bin\",IV=0x1\r\n#EXT-X-MAP:URI=\"kopf.mp4\"\r\n#EXTINF:12,\r\n  a.m4s  \r\n\r\n#EXT-X-ENDLIST";
    same("#EXTM3U\n#EXT-X-KEY:METHOD=AES-128,URI=\"neu1\",IV=0x1\n#EXT-X-MAP:URI=\"neu2\"\n#EXTINF:12,\nneu3\n\n#EXT-X-ENDLIST", Playlist::rewrite($text, $base, $note));
    same([['schluessel.bin', false], ['kopf.mp4', false], ['a.m4s', false]], $seen);
    $seen = [];
    Playlist::rewrite("#EXTM3U\n#EXT-X-MEDIA:TYPE=AUDIO,URI=\"ton.m3u8\"\n#EXT-X-STREAM-INF:BANDWIDTH=1\nbild.m3u8", $base, $note);
    same([['ton.m3u8', true], ['bild.m3u8', true]], $seen, 'eine Übersicht nennt weitere Listen');
    throws(UnusableAnswer::class, static fn () => Playlist::rewrite('<html>', $base, $note), 'keine Wiedergabeliste');
});
