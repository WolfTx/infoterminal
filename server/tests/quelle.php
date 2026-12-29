<?php

declare(strict_types=1);

/**
 * Nachgestellter fremder Dienst für die Fälle abruf und relais, als Router von "php -S": Jeder Pfad
 * zeigt eine Eigenart, mit der ein echter aufwarten kann. Unter /live/ sendet er Fernsehen, mit
 * Wiedergabelisten, die aufgebaut sind wie die eines Fernsehsenders.
 */

$path = explode('?', $_SERVER['REQUEST_URI'], 2)[0];
error_log("$_SERVER[REQUEST_METHOD] $path"); // liest sourceLog(); der eingebaute Server schweigt dazu
header('Content-Type: ' . match (true) {
    str_ends_with($path, '.m3u8') => 'application/vnd.apple.mpegurl',
    str_ends_with($path, '.ts') => 'video/MP2T',
    default => 'application/json',
});

switch ($path) {
    case '/stand': // kennt bedingte Anfragen
        header('ETag: "v1"');
        header('Last-Modified: Wed, 23 Dec 2026 08:00:00 GMT');
        if (($_SERVER['HTTP_IF_NONE_MATCH'] ?? '') === '"v1"') {
            http_response_code(304);
            break;
        }
        echo '{"zahl":7}';
        break;
    case '/kopf': // zeigt, was der Abruf über sich verrät
        echo json_encode(array_filter($_SERVER, static fn ($name) => str_starts_with((string) $name, 'HTTP_'), ARRAY_FILTER_USE_KEY));
        break;
    case '/gzip':
        if (!str_contains($_SERVER['HTTP_ACCEPT_ENCODING'] ?? '', 'gzip')) {
            http_response_code(406);
            break;
        }
        header('Content-Encoding: gzip');
        echo gzencode('{"zahl":7}');
        break;
    case '/weiter':
        header('ETag: "falsch"');
        header('Location: /stand', true, 302);
        break;
    case '/kreis':
        header('Location: /kreis', true, 302);
        break;
    case '/datei':
        header('Location: file:///etc/hostname', true, 302);
        break;
    case '/langsam':
        usleep((int) ($_GET['ms'] ?? 0) * 1000);
        echo '{"zahl":7}';
        break;
    case '/tropft': // antwortet sofort, wird aber nie fertig
        for ($i = 0; $i < 40 && !connection_aborted(); $i++) {
            echo ' ';
            flush();
            usleep(100_000);
        }
        break;
    case '/riesig': // entpackt 12 MB, übertragen nur 12 KB
        header('Content-Encoding: gzip');
        echo gzencode(str_repeat(' ', 12_000_000));
        break;
    case '/abgerissen':
        header('Content-Length: 5000');
        echo '{"zahl":';
        break;
    case '/live/sender.m3u8': // nennt zuerst nur sich selbst, mit einer Nummer für diesen Zuschauer
        echo "#EXTM3U\n", isset($_GET['hls_ctx'])
            ? "#EXT-X-VERSION:3\n#EXT-X-TARGETDURATION:12\n#EXTINF:12.000, no desc\nsender_1.ts?hls_ctx=$_GET[hls_ctx]\n#EXTINF:12.000, no desc\nsender_2.ts?hls_ctx=$_GET[hls_ctx]\n"
            : "#EXT-X-STREAM-INF:BANDWIDTH=1,AVERAGE-BANDWIDTH=1\n/live/sender.m3u8?hls_ctx=a1b2\n";
        break;
    case '/live/sender_1.ts': // knapp 3 MB, so viel wie zehn Sekunden Fernsehen in kleiner Auflösung
        header('Access-Control-Allow-Origin: *');
        header('Set-Cookie: werbung=1');
        header('Content-Length: 2880000');
        echo str_repeat(hash('sha256', $path, true), 90_000);
        break;
    case '/live/stockt.m3u8':
        echo "#EXTM3U\n#EXTINF:12.000,\nstockt.ts\n#EXTINF:12.000,\nseite.ts\n";
        break;
    case '/live/stockt.ts': // ohne angekündigte Länge, der zweite Teil kommt später
        echo str_repeat('a', 200_000);
        flush();
        usleep(600_000);
        echo str_repeat('b', 200_000);
        break;
    case '/live/seite.ts': // eine Fehlerseite anstelle des Videos
        header('Content-Type: text/html');
        echo '<script>alert(1)</script>';
        break;
    case '/live/fremd.m3u8':
        echo "#EXTM3U\n#EXTINF:12.000,\nhttp://127.0.0.2:$_SERVER[SERVER_PORT]/live/sender_1.ts\n";
        break;
    case '/live/umgeleitet.m3u8':
        header('Location: /live/sender.m3u8', true, 302);
        break;
    case '/live/wartung.m3u8':
        echo '<!doctype html><title>Wartung</title>';
        break;
    case '/live/endlos.m3u8':
        echo "#EXTM3U\n", str_repeat("#EXTINF:12.000,\nx.ts\n", 60_000);
        break;
    case '/live/haengt.m3u8':
        echo "#EXTM3U\n";
        flush();
        sleep(4);
        break;
    default:
        http_response_code((int) substr($path, 1) ?: 404);
        echo '{"fehler":"so nicht"}';
}
