<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Http\Routes;
use Infoterminal\PublicAddress;
use UnexpectedValueException;

/** Pfad und Typ aus web/src/lib/types.ts */
$endpoints = [
    '/api/wetter' => 'Live<Wetter>',
    '/api/veranstaltungen' => 'Live<Veranstaltung[]>',
    '/api/abfahrten?halt=gand' => 'Live<Abfahrten>',
    '/api/abfahrten?halt=goldrain' => 'Live<Abfahrten>',
    '/api/abfahrten?halt=latsch' => 'Live<Abfahrten>',
    '/api/bahnen' => 'Live<BahnStatus[]>',
    '/api/verkehr' => 'Live<Verkehrsmeldung[]>',
    '/api/hinweis' => 'Live<Hinweis | null>',
    '/api/webcam' => 'Live<Webcam>',
    '/api/webcams' => 'Live<OffeneWebcam[]>',
];
/** Was aus dem Haus kommt, nennt keine Quelle und fällt mit dem Internet nicht aus. */
$own = ['/api/hinweis', '/api/webcam'];
$address = static fn (string $path, string $lang): string => $path . (str_contains($path, '?') ? '&' : '?') . "sprache=$lang";
$get = static function (string $path, array $headers = []): array {
    $response = http(Site::router(), $path, $headers);
    return [$response['status'], json_decode($response['body'], true, 512, JSON_THROW_ON_ERROR)];
};

test('Alle Live-Daten in drei Sprachen: Umschlag, Uhr der Aufzeichnung, Quellenangabe', static function () use ($endpoints, $own, $address, $get): void {
    foreach (array_keys($endpoints) as $path) {
        foreach (['de', 'it', 'en'] as $lang) {
            [$status, $live] = $get($address($path, $lang));
            same([200, ['stand', 'veraltet', 'quellen', 'daten']], [$status, array_keys($live)], "$path $lang");
            same(['2026-12-23T11:45:00+01:00', false], [$live['stand'], $live['veraltet']], "$path $lang");
            ok($live['daten'] !== null && $live['daten'] !== [], "$path $lang hat Daten");
            same(match (true) {
                in_array($path, $own, true) => [],
                str_starts_with($path, '/api/abfahrten') => ['name', 'url'], // für die Fahrplanauskunft ist keine Lizenz belegt
                default => ['name', 'url', 'lizenz'],
            }, array_keys($live['quellen'][0] ?? []), "$path $lang");
        }
    }
});

test('Vertrag: alle Antworten passen zu web/src/lib/types.ts', static function () use ($endpoints, $address): void {
    $web = dirname(__DIR__, 3) . '/web';
    $compiler = "$web/node_modules/typescript/bin/tsc";
    $node = trim((string) shell_exec('command -v node'));
    if ($node === '' || !is_file($compiler)) {
        throw new Skipped('Node oder web/node_modules fehlt');
    }
    // Der Übersetzer prüft die Antworten als Werte im Quelltext: Auch ein überzähliges Feld oder
    // ein unbekannter Wert wie "gebiet": "nirgends" fällt so auf.
    $code = "import type * as T from '$web/src/lib/types';\n";
    $count = 0;
    $add = static function (string $type, string $path, array $headers = []) use (&$code, &$count): void {
        $type = preg_replace('/\b(?=[A-Z])/', 'T.', $type);
        $code .= "// $path\nexport const antwort" . $count++ . ": $type = " . http(Site::router(), $path, $headers)['body'] . ";\n";
    };
    foreach ($endpoints as $path => $type) {
        foreach (['de', 'it', 'en'] as $lang) {
            $add($type, $address($path, $lang));
        }
    }
    $add('TerminalConfig', '/api/konfiguration');
    $add('TerminalInhalt[]', '/api/terminal-inhalte?sprache=de', ['X-Geraeteschluessel: ' . Site::DEVICE_KEY]);
    $dir = Suite::dir();
    file_put_contents("$dir/vertrag.ts", $code);
    file_put_contents("$dir/tsconfig.json", '{"compilerOptions":{"noEmit":true,"strict":true,"types":[],"target":"esnext","module":"esnext","moduleResolution":"bundler"},"files":["vertrag.ts"]}');
    $output = (new Process([$node, $compiler, '-p', $dir], ['NODE_DISABLE_COMPILE_CACHE' => '1']))->output();
    same('', trim($output));
    same(32, $count);
});

test('Wetter: alle Teile beisammen, vier Quellen, Englisch ohne eigenen Sonderweg', static function () use ($get): void {
    [, $live] = $get('/api/wetter?sprache=it');
    same(['jetzt', 'tage', 'stunden', 'land', 'berge', 'lawinen'], array_keys($live['daten']));
    same([5, 37, 2, 3], [count($live['daten']['tage']), count($live['daten']['stunden']), count($live['daten']['berge']), $live['daten']['lawinen']['hoechste']]);
    same(['Open Data Hub Alto Adige', 'Servizio meteorologico Alto Adige', 'Servizio Prevenzione Valanghe della Provincia Autonoma di Bolzano'], array_column($live['quellen'], 'name'), 'jede Quelle einmal');
});

test('Veranstaltungen: eigene Termine zwischen denen der Region, nach dem nächsten Termin', static function () use ($get): void {
    [, $live] = $get('/api/veranstaltungen?sprache=de');
    same(354, count($live['daten']));
    $next = array_map(static fn (array $event): string => $event['termine'][0]['datum'] . ' ' . ($event['termine'][0]['von'] ?? ''), $live['daten']);
    $sorted = $next;
    sort($sorted);
    same($sorted, $next);
    $own = array_values(array_filter($live['daten'], static fn (array $event): bool => $event['herkunft'] === 'haus'));
    same([1, 'h-grillabend', 'Grillabend', 12], [count($own), $own[0]['id'], $own[0]['titel'], count($own[0]['termine'])]);
});

test('Hinweis: Rückfall auf Deutsch, Änderungen gelten sofort', static function () use ($get): void {
    same(['text' => 'Heute kein Abendessen', 'textSprache' => 'de', 'bis' => '2026-12-23T21:00:00+01:00'], $get('/api/hinweis?sprache=en')[1]['daten']);
    $file = Site::dir() . '/daten/hinweis.json';
    $before = file_get_contents($file);
    file_put_contents($file, '{"text":{"de":"Neu"},"bis":null}');
    same(['text' => 'Neu', 'textSprache' => 'de', 'bis' => null], $get('/api/hinweis')[1]['daten']);
    file_put_contents($file, '{kaputt');
    same([200, null], [($answer = $get('/api/hinweis'))[0], $answer[1]['daten']]);
    file_put_contents($file, $before);
});

test('Konfiguration: Werte aus server.ini, Obergrenze der Lautstärke, Adresse mit dem Port der Anfrage', static function () use ($get): void {
    [$status, $config] = $get('/api/konfiguration');
    same([200, Site::VERSION, true, 90, 3, 'fernsehen'], [$status, $config['version'], $config['demo'], $config['zeitlimitSekunden'], $config['ruhezustandMinuten'], $config['ruhezustand']]);
    same([0.6, 0.6], [$config['fernsehen']['lautstaerkeStart'], $config['fernsehen']['lautstaerkeHoechstens']], '90 % gewünscht, 60 % erlaubt');
    same(90, $config['fernsehen']['tonSekunden']);
    same(['von' => '06:30', 'bis' => '23:00'], $config['betriebszeiten']);
    same(1, preg_match('~^(http://\d+\.\d+\.\d+\.\d+:' . Site::router() . ')?$~', $config['basisAdresse']), "$config[basisAdresse], ohne Netz leer");
    ok(!str_contains($config['basisAdresse'], '127.0.0.1'), 'dorthin käme kein Handy');
    same('/api/fernsehen/it.m3u8', $config['fernsehen']['relais']['it']);

    $file = Site::dir() . '/konfig/server.ini';
    $before = file_get_contents($file);
    file_put_contents($file, "[allgemein]\noeffentliche_adresse = https://beispiel.it/\ndemo = nein\n[fernsehen]\naktiv = nein\nton_sekunden = 0\n[terminal]\nbetrieb_von =\nbetrieb_bis =\ngroesse = 1.25\nruhezustand = wechsel\n");
    [, $config] = $get('/api/konfiguration');
    file_put_contents($file, $before);
    same(['https://beispiel.it', false, null, 1.25, false], [$config['basisAdresse'], $config['demo'], $config['betriebszeiten'], $config['groesse'], $config['fernsehen']['aktiv']]);
    same(['bilder', 'webcam'], [$config['ruhezustand'], $config['startbild']], 'ohne Fernsehen nichts, was es voraussetzt');
    same(0, $config['fernsehen']['tonSekunden'], 'der Ton bleibt an');
});

test('Adresse im eigenen WLAN des Geräts, aber nur eine, die zu einem Gerät im Haus passt', static function () use ($get): void {
    $file = Site::dir() . '/daten/hausnetz.json';
    $address = static function (string $content) use ($file, $get): string {
        file_put_contents($file, $content);
        return $get('/api/konfiguration')[1]['basisAdresse'];
    };
    $home = $get('/api/konfiguration')[1]['basisAdresse'];
    same('http://10.42.0.1:8085', $address('{"adresse":"http://10.42.0.1:8085","wlan":{"name":"x","passwort":"nicht-weitersagen"}}'));
    foreach (['{"adresse":"https://beispiel.it"}', '{"adresse":"http://10.42.0.1:8085/x\"onload"}', '{"adresse":null}', '{kaputt'] as $content) {
        same($home, $address($content), $content);
    }
    file_put_contents($file, '{"adresse":"http://10.42.0.1:8085","wlan":{"name":"x","passwort":"nicht-weitersagen"}}');
    ok(!str_contains(http(Site::router(), '/api/konfiguration')['body'], 'nicht-weitersagen'), 'das Kennwort des WLANs bleibt hier');
    unlink($file);
});

test('Adresse im Hausnetz ohne Internet: Netzwerkkarte statt Container und Schleife', static function (): void {
    $card = static fn (string $ip, bool $up = true): array => ['up' => $up, 'unicast' => [['flags' => 0], ['family' => 10, 'address' => 'fe80::1'], ['family' => 2, 'address' => $ip]]];
    same('192.168.50.1', PublicAddress::localNetworkIp([
        'lo' => $card('127.0.0.1'), 'docker0' => $card('172.17.0.1'), 'br-1a2b' => $card('172.18.0.1'), 'wg0' => $card('10.8.0.2'),
        'eth0' => $card('192.168.1.5', false), 7 => $card('169.254.3.4'), 'wlan0' => $card('192.168.50.1'),
    ]));
    same(null, PublicAddress::localNetworkIp(['lo' => $card('127.0.0.1'), 'eth0' => ['up' => true]]));
    same(null, PublicAddress::localNetworkIp([]));
});

test('Inhalte nur für das Terminal: ohne Schlüssel kein Zugang', static function () use ($get): void {
    foreach ([[], ['X-Geraeteschluessel: '], ['X-Geraeteschluessel: ' . strrev(Site::DEVICE_KEY)], ['X-Geraeteschluessel: ' . substr(Site::DEVICE_KEY, 0, 63)]] as $headers) {
        same([403, ['fehler' => 'Kein Zugang']], $get('/api/terminal-inhalte', $headers));
    }
    same([403, ['fehler' => 'Kein Zugang']], $get('/api/terminal-inhalte?X-Geraeteschluessel=' . Site::DEVICE_KEY), 'nicht über die Adresse');
    [$status, $items] = $get('/api/terminal-inhalte?sprache=de', ['X-Geraeteschluessel: ' . Site::DEVICE_KEY]);
    same([200, 'nur-im-haus'], [$status, $items[0]['wlan']['passwort']]);
    same([200, []], $get('/api/terminal-inhalte?sprache=it', ['X-Geraeteschluessel: ' . Site::DEVICE_KEY]), 'noch nicht gebaut');

    // Ohne gültigen Schlüssel in geheim.ini kommt niemand hinein, auch nicht mit einem leeren.
    $file = Site::dir() . '/konfig/geheim.ini';
    $before = file_get_contents($file);
    foreach (['', 'geraeteschluessel = ""', 'geraeteschluessel = kurz'] as $content) {
        file_put_contents($file, $content);
        foreach (['', 'kurz', Site::DEVICE_KEY] as $key) {
            same(403, $get('/api/terminal-inhalte', ["X-Geraeteschluessel: $key"])[0], "$content / $key");
        }
    }
    file_put_contents($file, $before);
});

test('Unzulässige Angaben: klare Absage, nichts über das Innere', static function () use ($get): void {
    $unknown = ['fehler' => 'Diese Haltestelle gibt es hier nicht'];
    $language = ['fehler' => 'Sprache ist unbekannt; möglich sind de, it und en'];
    same([400, $language], $get('/api/wetter?sprache=fr'));
    same([400, $language], $get('/api/wetter?sprache=../de'));
    same([400, ['fehler' => 'Angabe sprache ist unzulässig']], $get('/api/wetter?sprache[]=de'));
    same([400, ['fehler' => 'Angabe halt ist unzulässig']], $get('/api/abfahrten?halt[a]=gand'));
    foreach (['', '?halt=', '?halt=bozen', '?halt=../../etc/passwd', '?halt=it:22021:3398', '?halt=0'] as $query) {
        same([404, $unknown], $get("/api/abfahrten$query"), $query);
    }
    same([404, ['fehler' => 'Diese Adresse gibt es nicht']], $get('/api/wetter/heute'));
    $response = http(Site::router(), '/api/wetter', method: 'POST');
    same([405, ['GET'], '{"fehler":"Diese Methode ist hier nicht möglich"}'], [$response['status'], $response['headers']['allow'], $response['body']]);
    same(200, $get('/api/wetter')[0], 'ohne Angabe Deutsch');
});

test('Ausfall: letzter Stand mit „veraltet“, ohne jeden Stand null', static function () use ($get): void {
    $dir = Site::dir() . '/aufzeichnungen';
    $get('/api/verkehr');
    $get('/api/wetter');
    rename("$dir/verkehr.json", "$dir/weg.json");
    rename("$dir/wetter-station.json", "$dir/weg-station.json");
    [$status, $live] = $get('/api/verkehr');
    same([200, true, 47], [$status, $live['veraltet'], count($live['daten'])]);
    [$status, $weather] = $get('/api/wetter');
    same([200, true, -0.7, 5], [$status, $weather['veraltet'], $weather['daten']['jetzt']['temperatur'], count($weather['daten']['tage'])]);

    array_map('unlink', glob(Site::dir() . '/daten/quellen-aufzeichnung/*.json'));
    [$status, $live] = $get('/api/verkehr');
    same([200, null, true, null], [$status, $live['stand'], $live['veraltet'], $live['daten']]);
    ok($live['quellen'] !== [], 'die Quelle steht trotzdem dabei');
    [, $weather] = $get('/api/wetter');
    same([false, null, 5], [$weather['veraltet'], $weather['daten']['jetzt'], count($weather['daten']['tage'])], 'eine fehlende Station macht die Seite nicht veraltet');
    rename("$dir/weg.json", "$dir/verkehr.json");
    rename("$dir/weg-station.json", "$dir/wetter-station.json");
    same(false, $get('/api/verkehr')[1]['veraltet'], 'danach ist alles wieder gut');
});

test('Alles ausgefallen: jede Adresse antwortet mit 200 und null', static function () use ($endpoints, $own, $address, $get): void {
    $dir = Site::dir();
    rename("$dir/aufzeichnungen", "$dir/leer");
    mkdir("$dir/aufzeichnungen");
    copy("$dir/leer/zeitpunkt.txt", "$dir/aufzeichnungen/zeitpunkt.txt");
    array_map('unlink', glob("$dir/daten/quellen-aufzeichnung/*.json"));
    rename("$dir/daten/eigene-termine.json", "$dir/daten/spaeter.json");
    try {
        foreach (array_diff(array_keys($endpoints), $own) as $path) {
            [$status, $live] = $get($address($path, 'en'));
            same([200, null, true, null], [$status, $live['stand'], $live['veraltet'], $live['daten']], $path);
        }
        rename("$dir/daten/spaeter.json", "$dir/daten/eigene-termine.json");
        [, $live] = $get('/api/veranstaltungen');
        same([true, ['Grillabend']], [$live['veraltet'], array_column($live['daten'], 'titel')], 'das Haus zeigt seine eigenen Termine auch ohne Netz');
    } finally {
        unlink("$dir/aufzeichnungen/zeitpunkt.txt");
        rmdir("$dir/aufzeichnungen");
        rename("$dir/leer", "$dir/aufzeichnungen");
    }
});

test('Innerer Fehler: Antwort 500 ohne Einzelheiten, die stehen nur im Protokoll', static function () use ($get): void {
    $template = Site::dir() . '/privat/server.beispiel.ini';
    rename($template, "$template.weg");
    $response = http(Site::router(), '/api/gesund');
    rename("$template.weg", $template);
    same([500, '{"fehler":"Interner Fehler"}'], [$response['status'], $response['body']]);
    ok(str_contains(file_get_contents(Site::dir() . '/php.txt'), 'Vorlage server.beispiel.ini fehlt'), 'Protokoll');
});

test('Antwort: Ein Zeilenumbruch in einer Kopfzeile fällt auf, bevor etwas hinausgeht', static function (): void {
    foreach (["a\nb", "a\r\nb", "a\0", ['a', "b\n"]] as $value) {
        throws(UnexpectedValueException::class, static fn () => new Response(200, '', ['X-Wert' => $value]), 'Kopfzeile X-Wert');
    }
});

test('Gesund: Eine volle Platte fällt auf, obwohl alle Rechte stimmen', static function (): void {
    $dir = Site::dir();
    $code = 'require $argv[1]; $app = Infoterminal\App::fromEnvironment(); Infoterminal\App::throwWarnings();'
        . 'foreach (array_slice($argv, 2) as $path) { $answer = $app->answer(new Infoterminal\Http\Request("GET", $path)); echo "$answer->status $answer->body\n"; }';
    $command = [PHP_BINARY, '-d', 'error_log=/dev/null', '-r', $code, "$dir/privat/pfade.php", '/api/gesund', '/api/verkehr', '/verwaltung/'];
    $environment = ['INFOTERMINAL_KONFIG' => "$dir/konfig", 'INFOTERMINAL_DATEN' => "$dir/daten", 'INFOTERMINAL_AUFZEICHNUNG' => "$dir/aufzeichnungen"];
    $before = scandir("$dir/daten");
    foreach ([true, false] as $isFull) {
        [$health, $traffic, $admin] = explode("\n", (new Process($isFull ? onFullDisk($command) : $command, $environment))->output());
        same($isFull ? '503 {"ok":false,"version":"' . Site::VERSION . '"}' : '200 {"ok":true,"version":"' . Site::VERSION . '"}', $health);
        same([true, '200'], [str_contains($traffic, '"veraltet":false'), substr($admin, 0, 3)], 'die Seiten laufen auch so');
    }
    same([], preg_grep('/^probe/', array_diff(scandir("$dir/daten"), $before)), 'von der Probe bleibt nichts liegen');
});

test('Gesund: ohne beschreibbaren Datenordner 503', static function (): void {
    if (posix_geteuid() === 0) {
        throw new Skipped('root darf überall schreiben');
    }
    $data = Site::dir() . '/daten';
    chmod($data, 0555);
    $response = http(Site::router(), '/api/gesund');
    $traffic = http(Site::router(), '/api/verkehr');
    chmod($data, 0775);
    same([503, '{"ok":false,"version":"' . Site::VERSION . '"}'], [$response['status'], $response['body']]);
    same(200, $traffic['status'], 'die Seiten laufen trotzdem');
    ok(str_contains(file_get_contents(Site::dir() . '/php.txt'), "Im Datenordner lässt sich nichts speichern (Platte voll oder Rechte falsch): $data/"), 'der Grund steht im Protokoll');
});

test('Betriebsart: Uhr und Ordner aus den Umgebungsvariablen', static function (): void {
    $code = 'require $argv[1]; $app = Infoterminal\App::fromEnvironment();'
        . 'echo $app->clock->now()->format("c"), " ", $app->storage->path("x");';
    $run = static fn (array $env): string => (new Process([PHP_BINARY, '-r', $code, __DIR__ . '/../../privat/pfade.php'], $env + [
        'INFOTERMINAL_AUFZEICHNUNG' => '', 'INFOTERMINAL_JETZT' => '', 'INFOTERMINAL_DATEN' => '/a/b/',
    ]))->output();
    same('2026-12-23T11:45:00+01:00 /a/b/x', $run(['INFOTERMINAL_AUFZEICHNUNG' => __DIR__ . '/../aufzeichnungen/']));
    same('2026-07-01T10:00:00+02:00 /a/b/x', $run(['INFOTERMINAL_AUFZEICHNUNG' => __DIR__ . '/../aufzeichnungen', 'INFOTERMINAL_JETZT' => '2026-07-01T08:00:00Z']));
    ok(abs(strtotime(explode(' ', $run([]))[0]) - time()) < 5, 'sonst die echte Uhr');
    same(dirname(__DIR__, 2) . '/daten/x', explode(' ', $run(['INFOTERMINAL_DATEN' => '']))[1], 'ohne Angabe neben privat/');
});

test('Zuordnung von Pfad zu Klasse: Platzhalter und mehrere Methoden', static function (): void {
    $class = new class (new App('/a', '/b', '/c')) implements Handler {
        public function __construct(App $app)
        {
        }

        public function handle(Request $request): Response
        {
            return Response::json([$request->method, $request->param('datei')]);
        }
    };
    $table = [['GET', '/api/bild/{datei}.jpg', $class::class], ['POST', '/api/bild', $class::class], ['GET', '/api/bild', $class::class]];
    $app = new App('/a', '/b', '/c');
    $ask = static fn (string $method, string $path): string => Routes::dispatch($app, new Request($method, $path), $table)->body;
    same('["GET","2026-12-23"]', $ask('GET', '/api/bild/2026-12-23.jpg'));
    same('["HEAD","x"]', $ask('HEAD', '/api/bild/x.jpg'));
    same('["POST",""]', $ask('POST', '/api/bild'));
    throws(HttpError::class, static fn () => $ask('GET', '/api/bild/a/b.jpg'), 'Adresse');
    throws(HttpError::class, static fn () => $ask('GET', '/api/bild/xXjpg'), 'Adresse');
    throws(HttpError::class, static fn () => $ask('DELETE', '/api/bild'), 'Methode');
});
