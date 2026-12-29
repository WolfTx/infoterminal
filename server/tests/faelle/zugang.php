<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

/** Zugangsschutz der Vorführung: nur in der .htaccess, der Router für das Gerät kennt ihn nicht. */
$asked = static fn (string $path, array $headers = [], string $method = 'GET'): array =>
    http(Site::apache(), $path, ['Host: beispiel.it', 'X-Forwarded-Proto: https', ...$headers], $method);
$header = static fn (array $response, string $name): ?string => isset($response['headers'][$name]) ? implode(' | ', $response['headers'][$name]) : null;
$isClosed = static fn (array $response): bool => $response['status'] === 403 && str_contains($response['body'], '<title>Noch nicht öffentlich</title>');

/** Mit Codes im Ordner zugang/; danach ist er wieder weg, denn die anderen Fälle brauchen freien Zugang. */
$locked = static fn (string $name, \Closure $body) => test($name, static function () use ($body): void {
    $dir = Site::dir() . '/zugang';
    Site::apache();
    mkdir($dir);
    copy(Site::dir() . '/privat/.htaccess', "$dir/.htaccess"); // wie werkzeuge/hochladen.sh
    touch("$dir/abcd-efgh");
    try {
        $body($dir);
    } finally {
        array_map('unlink', [...glob("$dir/*"), "$dir/.htaccess"]);
        rmdir($dir);
    }
});

test('Ohne den Ordner zugang ist alles offen, und es gibt kein Cookie', static function () use ($asked, $header): void {
    foreach (['/', '/?zugang=abcd-efgh', '/de/wetter?q&zugang=abcd-efgh', '/terminal?zugang=abcd-efgh'] as $path) {
        $response = $asked($path, ['Cookie: zugang=abcd-efgh']);
        same([200, null], [$response['status'], $header($response, 'set-cookie')], $path);
    }
});

$locked('Ohne Code bleibt alles zu, was zur Oberfläche gehört', static function () use ($asked, $header, $isClosed): void {
    $paths = [
        '/', '/de', '/de/wandern/zufrittsee?q', '/index.html', '/index.html/', '/terminal', '/terminal/', '/terminal.html', '/terminal?zoll=65',
        '/assets/app-1a2b3c4d.js', '/assets/fehlt.js', '/bilder/haus-1a2b3c4d-480.webp', '/inhalte/de.json', '/karten/tal.pmtiles', '/sw.js', '/sw-terminal.js',
        // Schreibweisen, mit denen sich die Ausnahmen für Schnittstelle und Verwaltung ausnutzen ließen
        '//index.html', '/./index.html', '/api/../index.html', '/api/%2e%2e/index.html', '/api//../index.html', '/verwaltung/../terminal', '/.well-known/../index.html',
        '/API/', '/apiary', '/verwaltungx', '/zugang.html/../index.html', '/zugang.htmlx', '/index.html?/api/', '/%69ndex.html', '/index.html;/api/',
        '/logo', '/logo/', '/logo/logo.svg/', '/logo/logo.svg/../../index.html', '/schriften/OFL-Inter.txt', '/bilder/logo/logo.svg',
    ];
    foreach ($paths as $path) {
        $response = $asked($path);
        ok($isClosed($response), "$path: $response[status]");
        same(['no-cache', null], [$header($response, 'cache-control'), $header($response, 'set-cookie')], $path);
        ok(str_contains((string) $header($response, 'content-security-policy'), "form-action 'self'"), "$path: Content-Security-Policy");
    }
    foreach (['POST', 'OPTIONS', 'PROPFIND'] as $method) {
        ok(!str_contains($asked('/index.html', method: $method)['body'], '<title>Handy'), $method);
    }
    same([403, ''], array_values(array_diff_key($asked('/', method: 'HEAD'), ['headers' => 0])), 'HEAD');
    same(403, $asked('/karten/tal.pmtiles', ['Range: bytes=0-99'])['status'], 'Teilabruf');
    same(403, $asked('/', ['If-None-Match: *'])['status'], 'bedingter Abruf');
});

$locked('Falsche Codes öffnen nichts, auch keine, die auf andere Dateien zeigen', static function (string $dir) use ($asked, $header, $isClosed): void {
    mkdir("$dir/ordner");
    $codes = ['', 'abcd', 'abcd-efgx', 'ABCD-EFGH', 'ordner', '.', '..', '.htaccess', '../konfig/geheim.ini', '..%2fkonfig%2fgeheim.ini', '%2e%2e', 'abcd%00-efgh', 'x%26zugang'];
    foreach ($codes as $code) {
        foreach ([$asked("/?zugang=$code"), $asked('/', ["Cookie: zugang=$code"])] as $i => $response) {
            ok($isClosed($response), ($i ? 'Cookie ' : 'Adresse ') . $code);
            same(null, $header($response, 'set-cookie'), $code);
        }
    }
    ok($isClosed($asked('/?xzugang=abcd-efgh')) && $isClosed($asked('/', ['Cookie: xzugang=abcd-efgh'])), 'nur der ganze Name');
    ok($isClosed($asked('/', ['ZUGANG: ja', 'X-Zugang: abcd-efgh'])), 'Kopfzeilen zählen nicht');
    rmdir("$dir/ordner");
});

$locked('Frisch hochgeladen, noch ohne Code, ist für alle zu', static function (string $dir) use ($asked, $isClosed): void {
    unlink("$dir/abcd-efgh");
    foreach (['/', '/terminal', '/?zugang=abcd-efgh', '/?zugang=', '/?zugang=.htaccess'] as $path) {
        ok($isClosed($asked($path, ['Cookie: zugang=abcd-efgh'])), $path);
    }
});

$locked('Zeigt eine Domain auf den falschen Ordner, hilft dort auch kein Code, und keiner ist zu sehen', static function (): void {
    foreach (['oeffentlich/index.html', 'oeffentlich/?zugang=abcd-efgh', 'oeffentlich/terminal?zugang=abcd-efgh', 'oeffentlich/zugang.html', 'zugang/', 'zugang/abcd-efgh', 'zugang/fehlt'] as $path) {
        $response = http(Site::apache(), "/$path", ['Host: falscher-ordner.it', 'X-Forwarded-Proto: https', 'Cookie: zugang=abcd-efgh']);
        same([403, false], [$response['status'], isset($response['headers']['set-cookie'])], $path);
    }
});

$locked('Der Code öffnet die verlangte Seite sofort, danach genügt das Cookie', static function (string $dir) use ($asked, $header, $isClosed): void {
    foreach (['/de/wandern/zufrittsee?q&zugang=abcd-efgh' => 'Handy', '/?zugang=abcd-efgh' => 'Handy', '/terminal?zugang=abcd-efgh&zoll=65' => 'Terminal'] as $path => $title) {
        $response = $asked($path);
        same([200, "<!doctype html><title>$title</title>"], [$response['status'], $response['body']], $path);
        same(1, preg_match('/^zugang=abcd-efgh; path=\/; domain=beispiel\.it; expires=([^;]+); secure; HttpOnly; SameSite=lax$/Di', (string) $header($response, 'set-cookie'), $match), (string) $header($response, 'set-cookie'));
        ok(abs(strtotime($match[1]) - time() - 365 * 86400) < 60, "gilt ein Jahr: $match[1]");
    }
    foreach (['zugang=abcd-efgh', 'a=1; zugang=abcd-efgh; b=2'] as $cookie) {
        foreach (['/' => 200, '/terminal' => 200, '/assets/app-1a2b3c4d.js' => 200, '/karten/tal.pmtiles' => 200, '/sw.js' => 200, '/fehlt.js' => 404, '/.env' => 403] as $path => $status) {
            $response = $asked($path, ["Cookie: $cookie"]);
            same([$status, null], [$response['status'], $header($response, 'set-cookie')], "$path mit $cookie");
        }
    }
    $part = $asked('/karten/tal.pmtiles', ['Cookie: zugang=abcd-efgh', 'Range: bytes=0-99']);
    same([206, 'no-cache'], [$part['status'], $header($part, 'cache-control')], 'Teilabrufe der Karte');
    same('public, max-age=31536000, immutable', $header($asked('/assets/app-1a2b3c4d.js', ['Cookie: zugang=abcd-efgh']), 'cache-control'));

    touch("$dir/zwei-gast");
    same(200, $asked('/?zugang=zwei-gast', ['Cookie: zugang=alt'])['status'], 'mehrere Codes; ein neuer löst den alten ab');
    unlink("$dir/abcd-efgh");
    ok($isClosed($asked('/', ['Cookie: zugang=abcd-efgh'])), 'ein gelöschter Code gilt sofort nicht mehr');
});

$locked('Die Bilder der Webcam gibt es nur mit Code, hochladen darf das Gerät ohne', static function () use ($asked, $header, $isClosed): void {
    $picture = '/api/webcam/bild/20261223T104500Z-00000000-gross.jpg';
    foreach ([
        '/api/webcam', '/api/webcam/', '/api/webcam?sprache=de', $picture, '/api//webcam', '//api/webcam', '/api/./webcam', '/api/x/../webcam', '/api/%77ebcam',
        '/verwaltung/../api/webcam', '/api/webcam/../webcam',
    ] as $path) {
        ok($isClosed($asked($path)), $path);
    }
    foreach (['/api/index.php/webcam', "/api/index.php$picture", '/api/index.php?/api/webcam'] as $path) {
        ok(!str_contains($asked($path)['body'], 'Webcam Berghotel Muster'), $path);
    }
    foreach (['HEAD', 'PUT', 'OPTIONS'] as $method) {
        ok(in_array($asked('/api/webcam', method: $method)['status'], [403, 405], true), $method);
    }
    $foreign = '/api/webcams/bild/meran-20261223T1030Z-klein.jpg';
    foreach (['/api/webcams', '/api/webcams/', $foreign, '/api//webcams', '/api/%77ebcams'] as $path) {
        ok($isClosed($asked($path)), "$path: Bilder anderer sind auch nicht für alle da");
    }
    foreach (['/api/webcams' => 'application/json', $foreign => 'image/jpeg'] as $path => $type) {
        $response = $asked($path, ['Cookie: zugang=abcd-efgh']);
        same([200, true], [$response['status'], str_starts_with($header($response, 'content-type'), $type)], $path);
    }
    foreach (['/api/webcam?zugang=abcd-efgh' => [], '/api/webcam' => ['Cookie: zugang=abcd-efgh']] as $path => $headers) {
        ok(str_contains(($response = $asked($path, $headers))['body'], 'Webcam Berghotel Muster'), "$path: $response[status]");
    }
    $post = $asked('/api/webcam', method: 'POST');
    same([403, '{"fehler":"Kein Zugang"}'], [$post['status'], $post['body']], 'ohne Geräteschlüssel lehnt die Schnittstelle selbst ab');
    same(400, $asked('/api/webcam', ['X-Geraeteschluessel: ' . Site::DEVICE_KEY], 'POST')['status'], 'das Gerät kommt durch; hier fehlen nur die Bilder');
});

$locked('Schnittstelle, Verwaltung und Zertifikat bleiben erreichbar', static function () use ($asked, $header): void {
    foreach (['/api/gesund', '/verwaltung/', '/verwaltung/status', '/verwaltung/verwaltung.css', '/.well-known/acme-challenge/nachweis', '/zugang.html', '/logo/logo.svg', '/schriften/inter.woff2'] as $path) {
        same(200, $asked($path)['status'], $path);
    }
    $sources = file_get_contents(__DIR__ . '/../../privat/vorlagen/seite.php') . file_get_contents(__DIR__ . '/../../oeffentlich/verwaltung/verwaltung.css');
    ok(preg_match_all('~["\'(](/(?!verwaltung)[a-z-]+/[^"\')<]+)~', $sources, $files) >= 4, 'Dateien, die die Verwaltung von außerhalb holt');
    foreach ($files[1] as $path) {
        ok($asked($path)['status'] !== 403, "$path fehlt der Verwaltung");
    }
    same([301, 'https://beispiel.it/verwaltung/'], [($folder = $asked('/verwaltung'))['status'], str_replace('http:', 'https:', (string) $header($folder, 'location'))]);
    same([403, '{"fehler":"Kein Zugang"}'], array_values(array_diff_key($asked('/api/terminal-inhalte'), ['headers' => 0])), 'eigene Absagen der Schnittstelle bleiben, wie sie sind');
    same(200, $asked('/api/lebenszeichen', ['X-Geraeteschluessel: ' . Site::DEVICE_KEY])['status'], 'das Gerät braucht keinen Code');
});

test('Die geschlossene Seite kommt ohne andere Dateien aus', static function (): void {
    $page = file_get_contents(__DIR__ . '/../../oeffentlich/zugang.html');
    same(0, preg_match('/\s(src|href)="(?!data:)|url\(|@import/', $page), 'nichts, was der Server ohne Code verweigert');
    same(1, preg_match('/<form>.*<input [^>]*name="zugang"/s', $page));
});
