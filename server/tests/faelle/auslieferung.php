<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\App;
use Infoterminal\SecretsFile;

/** Dieselben Fragen an den Router und an einen echten Apache mit der .htaccess des Webspace. */
$both = static function (string $name, \Closure $body): void {
    test("Router: $name", static fn () => $body(Site::router()));
    test("Apache: $name", static fn () => $body(Site::apache()));
};
$header = static fn (array $response, string $name): ?string => isset($response['headers'][$name]) ? implode(' | ', $response['headers'][$name]) : null;

$both('Seitenadressen führen zur richtigen Ansicht', static function (int $port) use ($header): void {
    $pages = [
        '/' => 'Handy', '/index.html' => 'Handy', '/de' => 'Handy', '/de/' => 'Handy', '/de/wandern/zufrittsee?q' => 'Handy',
        '/it/veranstaltungen/0bb2b28d' => 'Handy', '/terminalx' => 'Handy', '/en/h%C3%BCtte' => 'Handy',
        '/terminal' => 'Terminal', '/terminal/' => 'Terminal', '/terminal?x=1' => 'Terminal', '/terminal.html' => 'Terminal',
    ];
    foreach ($pages as $path => $title) {
        $response = http($port, $path);
        same([200, "<!doctype html><title>$title</title>"], [$response['status'], $response['body']], $path);
        same('text/html; charset=utf-8', strtolower($header($response, 'content-type')), $path);
        same('no-cache', $header($response, 'cache-control'), $path);
        ok(str_starts_with((string) $header($response, 'content-security-policy'), "default-src 'self'; connect-src 'self' https://sender.example; "), "$path: Content-Security-Policy");
    }
});

$both('Dateien mit richtigem Typ und passender Zwischenspeicherung', static function (int $port) use ($header): void {
    $forever = 'public, max-age=31536000, immutable';
    $day = 'public, max-age=86400';
    $files = [
        '/assets/app-1a2b3c4d.js' => ['text/javascript; charset=utf-8', $forever],
        '/assets/stil-1a2b3c4d.css?v=1' => ['text/css; charset=utf-8', $forever],
        '/bilder/haus-1a2b3c4d-480.webp' => ['image/webp', $forever],
        '/schriften/inter.woff2' => ['font/woff2', $day],
        '/logo/logo.svg' => ['image/svg+xml; charset=utf-8', $day],
        '/inhalte/de.json' => ['application/json; charset=utf-8', 'no-cache'],
        '/touren/tal.gpx' => ['application/gpx+xml', 'no-cache'],
        '/sw.js' => ['text/javascript; charset=utf-8', 'no-cache'],
        '/sw-terminal.js' => ['text/javascript; charset=utf-8', 'no-cache'],
        '/app.webmanifest' => ['application/manifest+json; charset=utf-8', 'no-cache'],
        '/karten/tal.pmtiles' => ['application/vnd.pmtiles', 'no-cache'],
        '/karten/schrift/noto/0-255.pbf' => ['application/x-protobuf', $day],
        '/verwaltung/verwaltung.css' => ['text/css; charset=utf-8', 'no-cache'],
        '/verwaltung/verwaltung.js' => ['text/javascript; charset=utf-8', 'no-cache'],
    ];
    foreach ($files as $path => [$type, $cache]) {
        $response = http($port, $path);
        same([200, $type, $cache], [$response['status'], strtolower((string) $header($response, 'content-type')), $header($response, 'cache-control')], $path);
        same(null, $header($response, 'content-security-policy'), $path);
        same(1, preg_match('/^"[^"]+"$/', (string) $header($response, 'etag')), "$path: starke Kennung");
    }
});

$both('Fehlende Dateien sind ein Fehler, nicht die Startseite', static function (int $port): void {
    foreach (['/assets/app-alt.js', '/bilder/weg.webp', '/karten/weg.pmtiles', '/favicon.ico', '/wp-login.php', '/assets/app-1a2b3c4d.js.map'] as $path) {
        $response = http($port, $path);
        same(404, $response['status'], $path);
        ok(!str_contains($response['body'], '<title>Handy'), $path);
    }
});

$both('Verstecktes und Pfade außerhalb bleiben verborgen', static function (int $port): void {
    $paths = [
        '/.env', '/.htaccess', '/api/.user.ini', '/verwaltung/.user.ini', '/assets/.versteckt', '/index.html.bak', '/../privat/version.txt', '/%2e%2e/privat/version.txt',
        '/assets/../../privat/version.txt', '/assets/..%2f..%2fprivat%2fversion.txt', '/..%5cprivat%5cversion.txt', '//privat/version.txt',
        '/index.html%00.txt', '/privat/server.beispiel.ini', '/konfig/geheim.ini',
    ];
    foreach ($paths as $path) {
        $response = http($port, $path);
        ok($response['status'] >= 400 || str_contains($response['body'], '<title>Handy'), "$path: $response[status]");
        foreach (['VERSTECKT', Site::VERSION, 'RewriteEngine', Site::DEVICE_KEY, 'zeitlimit_sekunden', 'display_errors'] as $secret) {
            ok(!str_contains($response['body'], $secret), "$path verrät $secret");
        }
    }
});

$both('Schnittstelle und Verwaltung erreichen ihre PHP-Datei', static function (int $port) use ($header): void {
    foreach (['/api/gesund', '/api/gesund/', '/api/gesund?x=1'] as $path) {
        $response = http($port, $path);
        same([200, '{"ok":true,"version":"' . Site::VERSION . '"}'], [$response['status'], $response['body']], $path);
    }
    same(403, http($port, '/api/terminal-inhalte')['status']);
    same(200, http($port, '/api/terminal-inhalte', ['X-Geraeteschluessel: ' . Site::DEVICE_KEY])['status'], 'die Kopfzeile kommt bei PHP an');
    foreach (['/api/', '/api/index.php', '/api/gibt/es/nicht', '/api/bild.jpg'] as $path) {
        $response = http($port, $path);
        same([404, '{"fehler":"Diese Adresse gibt es nicht"}'], [$response['status'], $response['body']], $path);
    }
    $pages = [
        '/verwaltung/' => [200, 'Hinweise, Termine, WLAN und Aufrufe'], '/verwaltung/status?tag=heute' => [200, 'Status des Terminals'],
        '/verwaltung/datei.jpg' => [404, 'Diese Seite gibt es nicht'], '/verwaltung/index.php' => [404, 'Diese Seite gibt es nicht'],
    ];
    foreach ($pages as $path => [$status, $title]) {
        $response = http($port, $path);
        same([$status, 'text/html; charset=utf-8', true], [$response['status'], strtolower((string) $header($response, 'content-type')), str_contains($response['body'], "<h1>$title</h1>")], $path);
    }
    same(200, http($port, '/verwaltung/', method: 'POST')['status']);
    $folder = http($port, '/verwaltung?a=1');
    same([301, '/verwaltung/?a=1'], [$folder['status'], preg_replace('~^http://[^/]+~', '', (string) $header($folder, 'location'))]);
    same([200, '<!doctype html><title>Handy</title>'], array_values(array_diff_key(http($port, '/apiary'), ['headers' => 0])), 'nur ganze Namen');
});

$both('Sicherheitskopfzeilen überall genau einmal', static function (int $port) use ($header): void {
    foreach (['/', '/terminal', '/assets/app-1a2b3c4d.js', '/fehlt.js', '/api/gesund', '/api/fehlt', '/verwaltung/'] as $path) {
        $response = http($port, $path);
        same(['nosniff', 'no-referrer'], [$header($response, 'x-content-type-options'), $header($response, 'referrer-policy')], $path);
        same(null, $header($response, 'x-powered-by'), "$path nennt die PHP-Version nicht");
    }
    same("default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        $header(http($port, '/verwaltung/'), 'content-security-policy'), 'die Verwaltung erlaubt weniger als die Oberfläche');
    same('no-store', $header(http($port, '/api/gesund'), 'cache-control'));
});

$both('Teilabrufe für die Karte', static function (int $port) use ($header): void {
    $map = Site::map();
    $size = strlen($map);
    $whole = http($port, '/karten/tal.pmtiles');
    same([200, 'bytes', (string) $size], [$whole['status'], $header($whole, 'accept-ranges'), $header($whole, 'content-length')]);
    ok($whole['body'] === $map, 'ganze Datei');
    $etag = $header($whole, 'etag');

    $ranges = [
        'bytes=0-0' => [0, 1], 'bytes=0-16383' => [0, 16_384], 'bytes=40000-40099' => [40_000, 100],
        'bytes=102300-' => [102_300, 100], 'bytes=102300-999999' => [102_300, 100], 'bytes=-500' => [$size - 500, 500],
    ];
    foreach ($ranges as $range => [$start, $length]) {
        $part = http($port, '/karten/tal.pmtiles', ["Range: $range"]);
        same([206, sprintf('bytes %d-%d/%d', $start, $start + $length - 1, $size), (string) $length, $etag], [
            $part['status'], $header($part, 'content-range'), $header($part, 'content-length'), $header($part, 'etag'),
        ], $range);
        ok($part['body'] === substr($map, $start, $length), "$range: Inhalt");
    }
    same(416, http($port, '/karten/tal.pmtiles', ['Range: bytes=102400-'])['status'], 'hinter dem Ende');
    same(206, http($port, '/karten/tal.pmtiles', ['Range: bytes=0-9', "If-Range: $etag"])['status']);
    same(200, http($port, '/karten/tal.pmtiles', ['Range: bytes=0-9', 'If-Range: "alt"'])['status'], 'Karte wurde ausgetauscht');
    same(200, http($port, '/karten/tal.pmtiles', ['Range: seiten=1-2'])['status'], 'unbekannte Einheit');
});

$both('Unverändertes kommt nicht noch einmal', static function (int $port) use ($header): void {
    // Jeder Browser nimmt gepackte Antworten an; bei Apache trägt die Kennung dann einen Zusatz.
    foreach (['Accept-Encoding: gzip', 'Accept-Encoding: gzip, deflate, br, zstd'] as $packed) {
        foreach (['/karten/tal.pmtiles', '/schriften/inter.woff2', '/terminal', '/inhalte/de.json', '/verwaltung/verwaltung.css'] as $path) {
            $first = http($port, $path, [$packed]);
            foreach (['If-None-Match: ' . $header($first, 'etag'), 'If-None-Match: "x", ' . $header($first, 'etag'), 'If-Modified-Since: ' . $header($first, 'last-modified')] as $condition) {
                $second = http($port, $path, [$packed, $condition]);
                same([304, ''], [$second['status'], $second['body']], "$path $packed $condition");
            }
            same(200, http($port, $path, [$packed, 'If-None-Match: "anders"', 'If-Modified-Since: ' . $header($first, 'last-modified')])['status'], $path);
        }
    }
});

$both('HEAD liefert nur die Kopfzeilen', static function (int $port) use ($header): void {
    foreach (['/', '/karten/tal.pmtiles', '/api/gesund'] as $path) {
        $get = http($port, $path);
        $head = http($port, $path, method: 'HEAD');
        same([200, ''], [$head['status'], $head['body']], $path);
        same($header($get, 'content-type'), $header($head, 'content-type'), $path);
    }
    same('102400', $header(http($port, '/karten/tal.pmtiles', method: 'HEAD'), 'content-length'));
});

$both('Anmelden, Hinweis schreiben und abmelden', static function (int $port) use ($header): void {
    $dir = Site::dir();
    $before = array_map('file_get_contents', $files = ["$dir/konfig/geheim.ini", "$dir/daten/hinweis.json"]);
    (new SecretsFile($files[0]))->set('verwaltung_kennwort', password_hash('kennwort-rezeption', PASSWORD_BCRYPT, ['cost' => 4]));
    $form = static fn (array $fields): string => http_build_query($fields);
    try {
        $refused = http($port, '/verwaltung/anmelden', method: 'POST', body: $form(['kennwort' => 'falsch']));
        same([403, null], [$refused['status'], $header($refused, 'set-cookie')]);
        $login = http($port, '/verwaltung/anmelden', ['X-Forwarded-Proto: https'], 'POST', $form(['kennwort' => 'kennwort-rezeption', 'weiter' => '/verwaltung/']));
        same([303, '/verwaltung/'], [$login['status'], $header($login, 'location')]);
        same(1, preg_match('/^(verwaltung=[0-9a-f]{64}); Path=\/verwaltung; HttpOnly; SameSite=Strict; Secure \| verwaltung-geraet=[0-9a-f.]+; Path=\/verwaltung; HttpOnly; SameSite=Strict; Max-Age=31536000; Secure$/D', (string) $header($login, 'set-cookie'), $match), (string) $header($login, 'set-cookie'));
        $cookie = "Cookie: $match[1]";
        $page = http($port, '/verwaltung/', [$cookie]);
        same(1, preg_match('/name="schutz" value="([0-9a-f]{64})"/', $page['body'], $token));
        $saved = http($port, '/verwaltung/', [$cookie], 'POST', $form(['schutz' => $token[1], 'aktion' => 'speichern', 'text_de' => 'Über Apache & Router', 'dauer' => 'heute']));
        same([303, '/verwaltung/'], [$saved['status'], $header($saved, 'location')]);
        same('Über Apache & Router', json_decode(http($port, '/api/hinweis')['body'], true)['daten']['text']);
        ok(str_contains(http($port, '/verwaltung/', [$cookie])['body'], 'Der Hinweis steht jetzt am Terminal.'), 'Bestätigung');
        $logout = http($port, '/verwaltung/abmelden', [$cookie], 'POST', '');
        same([303, 'verwaltung=; Path=/verwaltung; HttpOnly; SameSite=Strict; Max-Age=0'], [$logout['status'], $header($logout, 'set-cookie')]);
        ok(str_contains(http($port, '/verwaltung/', [$cookie])['body'], 'Kennwort'), 'das alte Cookie öffnet nichts mehr');
    } finally {
        array_map('file_put_contents', $files, $before);
    }
});

$both('Webcam: Bilder hochladen und abholen', static function (int $port) use ($header): void {
    $current = Site::dir() . '/daten/webcam/aktuell.json';
    $before = file_get_contents($current);
    $key = ['X-Geraeteschluessel: ' . Site::DEVICE_KEY];
    $send = static fn (array $files, array $headers): array => http($port, '/api/webcam', $headers, 'POST', $files + ['aufgenommen' => '2026-12-23T11:40:00+01:00', 'fremde_quelle' => '', 'titel' => "Port $port"]);
    // So groß wie ein echtes Bild mit 4K, damit es in mehreren Stücken kommt.
    $big = jpeg(3840, 2160, str_repeat((string) $port, 13_000));
    $files = static fn (): array => ['bild' => upload($big), 'klein' => upload(jpeg(1280, 720))];
    same(403, $send($files(), [])['status']);
    $answer = $send($files(), $key);
    same([200, '{"ok":true}'], [$answer['status'], $answer['body']]);
    $camera = json_decode(http($port, '/api/webcam')['body'], true)['daten'];
    same(["Port $port", 3840], [$camera['titel'], $camera['gross']['breite']]);
    $picture = http($port, $camera['gross']['url'], ['Accept-Encoding: gzip']);
    same([200, 'image/jpeg', (string) strlen($big), 'public, max-age=86400', null], [
        $picture['status'], $header($picture, 'content-type'), $header($picture, 'content-length'), $header($picture, 'cache-control'), $header($picture, 'content-encoding'),
    ]);
    ok($picture['body'] === $big, 'Inhalt');

    $refusals = [
        'ein Text' => [upload('Kein Bild', 'image/jpeg'), 400, 'kein lesbares JPEG'],
        '9 MB' => [upload($big . str_repeat("\0", 9_000_000)), 413, 'zu groß'],
        'mehr als upload_max_filesize' => [upload(str_repeat("\0", 17_000_000)), 413, 'zu groß'],
        'mehr als post_max_size' => [upload(str_repeat("\0", 35_700_000)), 413, 'post_max_size = 34M'],
    ];
    foreach ($refusals as $case => [$file, $status, $text]) {
        $answer = $send(['bild' => $file, 'klein' => upload(jpeg())], $key);
        same([$status, true], [$answer['status'], str_contains(json_decode($answer['body'], true)['fehler'] ?? '', $text)], "$case: $answer[body]");
    }
    same($camera, json_decode(http($port, '/api/webcam')['body'], true)['daten'], 'alles beim Alten');
    file_put_contents($current, $before);
});

$both('Verwaltung: Auch über ein viel zu großes Formular steht nichts von PHP in der Antwort', static function (int $port) use ($header): void {
    $page = http($port, '/verwaltung/', method: 'POST', body: ['text_de' => upload(str_repeat("\0", 35_700_000))]);
    same([200, 0, true], [$page['status'], strpos($page['body'], '<!doctype html>'), $header($page, 'content-security-policy') !== null], substr($page['body'], 0, 300));
});

$both('Ohne Kennwort sagt die Verwaltung, wer es einrichtet; den Befehl nennt sie nur am Gerät', static function (int $port): void {
    foreach (['/verwaltung/' => './infoterminal kennwort', '/verwaltung/status' => './infoterminal kennwort status'] as $path => $command) {
        $page = http($port, $path)['body'];
        ok(str_contains($page, 'Für diese Seite ist noch kein Kennwort eingerichtet.') && str_contains($page, 'Eines bekommen Sie von'), $path);
        same($port === Site::router(), str_contains($page, "<code>$command</code>"), $path);
    }
});

test('Der Befehl steht so da, wie man ihn am Gerät eingibt', static function (): void {
    $command = static fn (string $privateDir, string $configDir): string => (new App($privateDir, $configDir, '/daten'))->command();
    [$package, $home] = ['/usr/share/infoterminal/dist/privat', '/home/hotel/.config/infoterminal'];
    same('sudo infoterminal', $command($package, '/etc/infoterminal'), 'eingerichtet');
    same('infoterminal', $command($package, $home), 'Paket ohne Einrichtung, für die Vorführung');
    same('./infoterminal', $command('/home/hotel/infoterminal/dist/privat', $home), 'aus dem Projektordner');
});

test('Router: fremde Methoden und Verweise aus dem Ordner hinaus', static function (): void {
    $port = Site::router();
    same(405, http($port, '/de', method: 'POST')['status']);
    same(405, http($port, '/karten/tal.pmtiles', method: 'DELETE')['status']);
    symlink(Site::dir() . '/konfig/geheim.ini', Site::dir() . '/oeffentlich/verweis.txt');
    same(404, http($port, '/verweis.txt')['status']);
});

test('Router: Kopfzeile Content-Security-Policy ist dieselbe wie in der .htaccess', static function () use ($header): void {
    same(1, preg_match('/Content-Security-Policy "([^"]+)"/', file_get_contents(__DIR__ . '/../../oeffentlich/.htaccess'), $match));
    same($match[1], $header(http(Site::router(), '/'), 'content-security-policy'));
    foreach (["default-src 'self'", "connect-src 'self' https://sender.example", "media-src 'self' blob: https://sender.example", "img-src 'self' data: blob:", "worker-src 'self' blob:", "style-src 'self' 'unsafe-inline'", "frame-ancestors 'none'"] as $rule) {
        ok(in_array($rule, explode('; ', $match[1]), true), $rule);
    }
});

test('Router: beim Entwickeln genügt ein Ordner ohne api/, auch als relativer Pfad', static function (): void {
    $dir = Suite::dir();
    mkdir("$dir/web");
    file_put_contents("$dir/web/index.html", '<title>Entwurf</title>');
    $port = port(3);
    requireFreePort($port);
    $root = str_repeat('../', substr_count(getcwd(), '/')) . ltrim("$dir/web", '/');
    $server = new Process(
        [PHP_BINARY, '-S', "127.0.0.1:$port", '-t', $root, __DIR__ . '/../../entwicklung/router.php'],
        ['INFOTERMINAL_KONFIG' => $dir, 'INFOTERMINAL_DATEN' => "$dir/daten", 'INFOTERMINAL_AUFZEICHNUNG' => __DIR__ . '/../aufzeichnungen'],
        "$dir/php.txt",
    );
    $server->waitForPort($port);
    same('<title>Entwurf</title>', http($port, '/de/wetter')['body']);
    same(true, json_decode(http($port, '/api/gesund')['body'], true)['ok']);
    ok(str_contains(http($port, '/verwaltung/')['body'], '<h1>Hinweise, Termine, WLAN und Aufrufe</h1>'), 'Verwaltung aus dem Quellbaum');
    same(200, http($port, '/verwaltung/verwaltung.css')['status']);
    $server->stop();
});

test('Apache: nur verschlüsselt und ohne www', static function () use ($header): void {
    $port = Site::apache();
    $location = static fn (string ...$headers): array => [($response = http($port, '/de/wetter?q', $headers))['status'], $header($response, 'location')];
    same([301, 'https://beispiel.it/de/wetter?q'], $location('Host: beispiel.it'));
    same([301, 'https://beispiel.it/de/wetter?q'], $location('Host: www.beispiel.it', 'X-Forwarded-Proto: https'));
    same([200, null], $location('Host: beispiel.it', 'X-Forwarded-Proto: https'));
    same([200, null], $location('Host: 192.168.1.20:8085'), 'Adressen im eigenen Netz bleiben');
    same(301, http($port, '/api/gesund', ['Host: beispiel.it'])['status']);
    same([200, 'Nachweis für das Zertifikat'], array_values(array_diff_key(http($port, '/.well-known/acme-challenge/nachweis', ['Host: beispiel.it']), ['headers' => 0])), 'ohne Umleitung');
});

test('Apache: Strict-Transport-Security nur über HTTPS, dann überall', static function () use ($header): void {
    $port = Site::apache();
    $duration = $header(http($port, '/', ['X-Forwarded-Proto: https']), 'strict-transport-security');
    ok(in_array($duration, ['max-age=2592000', 'max-age=31536000'], true), "30 Tage, später ein Jahr: $duration");
    foreach (['/', '/terminal', '/assets/app-1a2b3c4d.js', '/fehlt.js', '/api/gesund', '/api/fehlt', '/verwaltung/'] as $path) {
        $secure = http($port, $path, ['X-Forwarded-Proto: https']);
        same($duration, $header($secure, 'strict-transport-security'), $path);
        ok(!str_contains((string) $header($secure, 'vary'), 'X-Forwarded-Proto'), "$path: für Zwischenspeicher bleibt es dieselbe Antwort");
        same(null, $header(http($port, $path), 'strict-transport-security'), "$path im eigenen Netz, ohne HTTPS");
    }
    same($duration, $header(http($port, '/de', ['Host: www.beispiel.it', 'X-Forwarded-Proto: https']), 'strict-transport-security'), 'auch bei der Umleitung');
});

test('Apache: Texte kommen gepackt, die Karte nicht', static function () use ($header): void {
    $port = Site::apache();
    $encodings = [
        '/api/verkehr' => 'gzip', '/inhalte/de.json' => 'gzip', '/app.webmanifest' => 'gzip', '/karten/schrift/noto/0-255.pbf' => 'gzip',
        '/karten/tal.pmtiles' => null, '/bilder/haus-1a2b3c4d-480.webp' => null,
    ];
    foreach ($encodings as $path => $encoding) {
        same($encoding, $header(http($port, $path, ['Accept-Encoding: gzip']), 'content-encoding'), $path);
    }
    if (is_file('/usr/lib/apache2/modules/mod_brotli.so')) {
        same('br', $header(http($port, '/inhalte/de.json', ['Accept-Encoding: gzip, deflate, br, zstd']), 'content-encoding'), 'Brotli, wie auf dem Webspace');
    }
});

test('Apache: Kopfzeilen von PHP über FastCGI wie auf dem Webspace kommen einmal und unverändert an', static function (): void {
    $port = Site::apache();
    $script = Site::dir() . '/oeffentlich/api/probe.cgi';
    try {
        foreach (['no-store', 'public, max-age=86400', ''] as $own) {
            file_put_contents($script, "#!/bin/sh\nprintf 'Content-Type: image/jpeg\\r\\nX-Content-Type-Options: nosniff\\r\\nReferrer-Policy: no-referrer\\r\\n" . ($own === '' ? '' : "Cache-Control: $own\\r\\n") . "\\r\\nBild'\n");
            chmod($script, 0755);
            $response = http($port, '/api/probe.cgi');
            same([200, 'Bild'], [$response['status'], $response['body']]);
            foreach (['cache-control' => $own ?: 'no-cache', 'x-content-type-options' => 'nosniff', 'referrer-policy' => 'no-referrer'] as $name => $value) {
                same([$value], $response['headers'][$name] ?? null, "$name bei „{$own}“");
            }
        }
    } finally {
        unlink($script);
    }
});

test('Apache: zeigt eine Domain auf den falschen Ordner, bleibt dort alles zu', static function (): void {
    $port = Site::apache();
    $dir = Site::dir();
    $asked = static fn (string $path): array => http($port, "/$path", ['Host: falscher-ordner.it', 'X-Forwarded-Proto: https']);
    same(200, $asked('aufzeichnungen/' . basename(glob("$dir/aufzeichnungen/*.json")[0]))['status'], 'der Ordner ist wirklich zu erreichen');
    foreach (['privat/version.txt', 'privat/nur-terminal/de.json', 'konfig/geheim.ini', 'konfig/server.ini', 'daten/wlan.json', 'daten/hinweis.json', 'oeffentlich/index.html', 'oeffentlich/assets/app-1a2b3c4d.js', 'oeffentlich/api/index.php', 'oeffentlich/verwaltung/verwaltung.css'] as $path) {
        ok(is_file("$dir/$path"), $path);
        same(403, $asked($path)['status'], $path);
    }
    foreach (['oeffentlich/', 'oeffentlich/de/wetter', 'oeffentlich/terminal', 'oeffentlich/api/gesund', 'oeffentlich/verwaltung/', 'oeffentlich/oeffentlich/index.html', 'oeffentlich/.well-known/acme-challenge/nachweis'] as $path) {
        same(403, $asked($path)['status'], $path);
    }
});
