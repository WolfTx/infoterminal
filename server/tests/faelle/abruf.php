<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Clock;
use Infoterminal\Fetch\Answer;
use Infoterminal\Fetch\HttpFetcher;
use Infoterminal\Fetch\Query;
use Infoterminal\Live\LiveCache;
use Infoterminal\Storage;

$fetch = static fn (string $path, float $timeout = 3.0): Answer =>
    (new HttpFetcher('http://localhost/', $timeout))->fetch(['a' => new Query(source() . $path)])['a'];

test('Abruf: Antwort mit Kennungen, danach „unverändert“', static function () use ($fetch): void {
    $answer = $fetch('/stand');
    same([200, '{"zahl":7}', '"v1"', 'Wed, 23 Dec 2026 08:00:00 GMT', null, false], array_values((array) $answer));
    $again = (new HttpFetcher('', 3.0))->fetch(['a' => new Query(source() . '/stand', $answer->etag, $answer->lastModified)])['a'];
    same([304, '', null], [$again->status, $again->body, $again->error]);
});

test('Abruf: verrät nur den neutralen Namen des Programms', static function () use ($fetch): void {
    $seen = json_decode($fetch('/kopf')->body, true);
    ksort($seen);
    same(['HTTP_ACCEPT', 'HTTP_ACCEPT_ENCODING', 'HTTP_HOST', 'HTTP_REFERER', 'HTTP_USER_AGENT'], array_keys($seen));
    same(['application/json', 'http://localhost/', 'Infoterminal/0.1'], [$seen['HTTP_ACCEPT'], $seen['HTTP_REFERER'], $seen['HTTP_USER_AGENT']]);
});

test('Abruf: gepackte Antworten und Weiterleitungen', static function () use ($fetch): void {
    same('{"zahl":7}', $fetch('/gzip')->body);
    $answer = $fetch('/weiter');
    same([200, '{"zahl":7}', '"v1"', null], [$answer->status, $answer->body, $answer->etag, $answer->error], 'Kopfzeilen der letzten Antwort');
    ok(str_starts_with($fetch('/kreis')->error, 'Keine Verbindung'), 'Weiterleitung im Kreis');
    ok(str_starts_with($fetch('/datei')->error, 'Keine Verbindung'), 'keine Weiterleitung auf Dateien des Servers');
});

test('Abruf: Fehler der Quelle stehen in der Antwort', static function () use ($fetch): void {
    foreach ([404, 429, 500, 503] as $status) {
        $answer = $fetch("/$status");
        same([$status, "HTTP $status"], [$answer->status, $answer->error]);
    }
    ok(str_starts_with($fetch('/abgerissen')->error, 'Keine Verbindung'), 'abgerissene Antwort');
    $free = port(3);
    requireFreePort($free);
    $refused = (new HttpFetcher('', 3.0))->fetch(['a' => new Query("http://127.0.0.1:$free/")])['a'];
    same(0, $refused->status);
    ok(str_starts_with($refused->error, 'Keine Verbindung') && !$refused->offline, $refused->error);
    // Ein Name, den schon das eigene Gerät ablehnt: So braucht der Test kein DNS. Beim Wetter fragen zwei
    // Quellen zugleich denselben Rechner, das fehlende Netz müssen beide erkennen.
    $unknown = 'http://' . str_repeat('x', 64) . '.test/';
    foreach ((new HttpFetcher('', 3.0))->fetch(['a' => new Query($unknown), 'b' => new Query("$unknown?b")]) as $answer) {
        same([0, 'Kein Internet oder Adresse unbekannt', true], [$answer->status, $answer->error, $answer->offline]);
    }
});

test('Abruf: Auch wenn der Namensdienst schweigt, fehlt das Internet, und das Zeitlimit gilt', static function (): void {
    // In einem eigenen Netz, in dem es nur diesen Namensdienst gibt: Er hört zu und antwortet nie.
    $code = <<<'PHP'
        exec('ip link set lo up');
        preg_match_all('/^nameserver\s+(\S+)/m', (string) file_get_contents('/etc/resolv.conf'), $match);
        foreach ($match[1] as $address) {
            exec('ip address add ' . escapeshellarg($address) . ' dev lo 2>/dev/null');
            $silent[] = stream_socket_server('udp://' . (str_contains($address, ':') ? "[$address]" : $address) . ':53', $code, $message, STREAM_SERVER_BIND);
        }
        require $argv[1];
        $started = microtime(true);
        $answer = (new Infoterminal\Fetch\HttpFetcher('', 0.5))->fetch(['a' => new Infoterminal\Fetch\Query('http://quelle.test/')])['a'];
        $seconds = microtime(true) - $started;
        if ($answer->offline && $seconds < 0.4) {
            exit; // Das kam zu schnell: Hier hat kein Namensdienst geschwiegen, etwa weil „ip“ fehlt.
        }
        echo json_encode([$answer->error, $answer->offline, $seconds < 1.0]);
        PHP;
    // Gestartet über die Shell, damit die Ausgabe auch dann nur leer ist, wenn „unshare“ fehlt.
    $text = (new Process(['sh', '-c', 'exec unshare -Urn "$@"', 'sh', PHP_BINARY, '-r', $code, dirname(__DIR__, 2) . '/privat/pfade.php'], ['RES_OPTIONS' => 'timeout:2 attempts:1']))->output();
    if ($text === '') {
        throw new Skipped('ein eigenes Netz mit einem stummen Namensdienst geht hier nicht');
    }
    same(['Kein Internet oder Adresse unbekannt', true, true], json_decode($text, true));
});

test('Abruf: Zeitlimit gilt für die ganze Antwort, nicht nur für den Anfang', static function () use ($fetch): void {
    foreach (['/langsam?ms=2000', '/tropft'] as $path) {
        $started = microtime(true);
        same('Keine vollständige Antwort innerhalb von 0.5 s', $fetch($path, 0.5)->error);
        ok(microtime(true) - $started < 0.9, "$path endet rechtzeitig");
    }
});

test('Abruf: eine riesige Antwort füllt nicht den Speicher', static function () use ($fetch): void {
    $answer = $fetch('/riesig');
    ok(str_starts_with((string) $answer->error, 'Antwort zu groß'), (string) $answer->error);
    ok(strlen($answer->body) <= 10_000_000, 'abgebrochen bei ' . strlen($answer->body));
});

test('Abruf: mehrere Adressen gleichzeitig, jede mit eigenem Ergebnis', static function (): void {
    // Dieser Dienst antwortet erst, wenn drei Anfragen zugleich offen sind. Nacheinander gestellt
    // liefe schon die erste ins Zeitlimit.
    $port = port(2);
    requireFreePort($port);
    $code = <<<'PHP'
        $server = stream_socket_server("tcp://127.0.0.1:$argv[1]");
        echo "bereit\n";
        for ($open = []; count($open) < 3; ) {
            $open[] = stream_socket_accept($server, 10);
        }
        foreach ($open as $connection) {
            preg_match('~^GET /(\w+)~', fread($connection, 4096), $path);
            fwrite($connection, "HTTP/1.1 200 OK\r\nContent-Length: 5\r\nConnection: close\r\n\r\n[\"$path[1]\"]");
        }
        PHP;
    $log = Suite::dir() . '/gleichzeitig.txt';
    $service = new Process([PHP_BINARY, '-r', $code, (string) $port], [], $log);
    for ($try = 0; $try < 60 && file_get_contents($log) === ''; $try++) {
        usleep(50_000);
    }
    $answers = (new HttpFetcher('', 3.0))->fetch([
        'x' => new Query("http://127.0.0.1:$port/x"),
        'y' => new Query("http://127.0.0.1:$port/y"),
        'fehler' => new Query(source() . '/500'),
        'z' => new Query("http://127.0.0.1:$port/z"),
    ]);
    $service->stop();
    same(['x' => null, 'y' => null, 'fehler' => 'HTTP 500', 'z' => null], array_map(static fn (Answer $answer): ?string => $answer->error, $answers));
    same(['["x"]', '["y"]', '["z"]'], [$answers['x']->body, $answers['y']->body, $answers['z']->body]);
});

test('Abruf und Zwischenspeicher zusammen: „unverändert“ frischt den Stand auf', static function (): void {
    $storage = new Storage(Suite::dir());
    $address = source() . '/stand';
    $number = new class ($address) extends \Infoterminal\Live\Source {
        public function __construct(private readonly string $address)
        {
        }

        public function name(): string
        {
            return 'echt';
        }

        public function ttl(): int
        {
            return 60;
        }

        public function requests(\DateTimeImmutable $now): array
        {
            return ['echt' => $this->address];
        }

        public function parse(array $answers, \DateTimeImmutable $now): array
        {
            return $answers['echt'] + ['umgewandelt' => $now->format('H:i')];
        }

        public function credit(string $lang): array
        {
            return [];
        }
    };
    foreach (['10:00', '10:05'] as $time) {
        $state = (new LiveCache($storage, new HttpFetcher('', 3.0), Clock::fixed("2026-12-23T$time:00+01:00")))->load($number)['echt'];
        same([['zahl' => 7, 'umgewandelt' => '10:00'], $time, false], [$state->data, $state->fetched->format('H:i'), $state->stale]);
    }
});
