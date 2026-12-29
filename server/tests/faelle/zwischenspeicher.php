<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Fetch\Answer;
use Infoterminal\Fetch\Fetcher;
use Infoterminal\Live\LiveCache;
use Infoterminal\Live\LiveState;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Storage;

/** Quelle mit einer Zahl; Frist 100 Sekunden */
class NumberSource extends Source
{
    public function __construct(private readonly string $name = 'zahl')
    {
    }

    public function name(): string
    {
        return $this->name;
    }

    public function ttl(): int
    {
        return 100;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name => "http://quelle.test/$this->name"];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        return ['zahl' => $answers[$this->name]['zahl'] ?? throw new UnusableAnswer('Zahl fehlt')];
    }

    public function credit(string $lang): array
    {
        return ['name' => 'Test', 'url' => 'https://quelle.test', 'lizenz' => 'CC0'];
    }
}

/** Dieselbe Quelle nach einer Änderung der Zwischenform */
final class NewerNumberSource extends NumberSource
{
    public const FORMAT = 2;
}

/** Quelle, die im Sommer nichts liefert */
final class SeasonalSource extends NumberSource
{
    public function acceptsMissing(): bool
    {
        return true;
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        return ['zahl' => $answers[$this->name()]['zahl'] ?? null];
    }
}

/** Quelle mit mehreren Seiten */
final class PagedSource extends NumberSource
{
    public function followUps(array $answers, DateTimeImmutable $now): array
    {
        return ['seite-2' => 'http://quelle.test/2', 'seite-3' => 'http://quelle.test/3'];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        return ['zahl' => array_sum(array_column($answers, 'zahl'))];
    }
}

$json = static fn (mixed $data): Answer => new Answer(200, json_encode($data));
$down = static fn (): Answer => new Answer(0, error: 'Keine Verbindung: Test');
/** Stand einer Quelle zu einer Uhrzeit am 23.12.2026 */
$load = static function (Storage $storage, Fetcher $fetcher, string $time, ?Source $source = null, bool $always = false): LiveState {
    $source ??= new NumberSource();
    $cache = new LiveCache($storage, $fetcher, Clock::fixed("2026-12-23T$time+01:00"), 'quellen', 1.0, $always);
    return $cache->load($source)[$source->name()];
};

test('Frist: innerhalb kein zweiter Abruf, danach genau einer', static function () use ($json, $load): void {
    $storage = new Storage(Suite::dir());
    $number = 0;
    $fetcher = new ScriptedFetcher(static function () use (&$number, $json): Answer {
        return $json(['zahl' => ++$number]);
    });
    $state = $load($storage, $fetcher, '10:00:00');
    same([['zahl' => 1], '2026-12-23T10:00:00+01:00', false], [$state->data, Clock::iso($state->fetched), $state->stale]);
    same(1, $load($storage, $fetcher, '10:01:39')->data['zahl']);
    same(1, count($fetcher->calls));
    same(2, $load($storage, $fetcher, '10:01:40')->data['zahl']);
    same(2, $load($storage, $fetcher, '10:01:41')->data['zahl']);
    same(2, count($fetcher->calls));
});

test('Ausfall: letzter Stand bleibt, Wartezeit 1, 2, 5, 10, 10 Minuten', static function () use ($json, $down, $load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 7]));
    $load($storage, $fetcher, '10:00:00');
    $fetcher->reply = $down;
    $fetcher->calls = [];

    $clock = moment('2026-12-23T10:02:00+01:00');
    foreach ([60, 120, 300, 600, 600] as $failure => $wait) {
        $state = $load($storage, $fetcher, $clock->format('H:i:s'));
        same([['zahl' => 7], true, '10:00:00'], [$state->data, $state->stale, $state->fetched->format('H:i:s')]);
        same($failure + 1, count($fetcher->calls), "Abruf nach $failure Fehlern");
        $load($storage, $fetcher, $clock->modify('+' . ($wait - 1) . ' seconds')->format('H:i:s'));
        same($failure + 1, count($fetcher->calls), "eine Sekunde vor Ablauf von $wait s");
        $clock = $clock->modify("+$wait seconds");
    }

    // Ein Erfolg setzt alles zurück, das Protokoll bleibt.
    $fetcher->reply = static fn (): Answer => $json(['zahl' => 8]);
    $state = $load($storage, $fetcher, $clock->format('H:i:s'));
    same([['zahl' => 8], false], [$state->data, $state->stale]);
    $report = (new LiveCache($storage, $fetcher, Clock::fixed('2026-12-23')))->report();
    same(['zahl'], array_keys($report));
    same(['geholt', 'versuch', 'fehlerInFolge', 'naechsterVersuch', 'fehler'], array_keys($report['zahl']));
    same([0, null, 5], [$report['zahl']['fehlerInFolge'], $report['zahl']['naechsterVersuch'], count($report['zahl']['fehler'])]);
    same(['zeit' => '2026-12-23T10:20:00+01:00', 'meldung' => 'Keine Verbindung: Test'], $report['zahl']['fehler'][0]);
});

test('Ohne Internet: jede Minute ein Versuch, so oft er auch scheitert; danach beginnt das Warten von vorn', static function () use ($json, $down, $load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (): Answer => new Answer(0, error: 'Kein Internet', offline: true));
    for ($minute = 10; $minute < 20; $minute++) {
        $load($storage, $fetcher, "10:$minute:00");
        $load($storage, $fetcher, "10:$minute:59");
    }
    same(10, count($fetcher->calls));
    // Das WLAN ist wieder da, aber die erste Antwort kommt nicht an: zwei Minuten Pause, nicht zehn.
    $fetcher->reply = $down;
    $load($storage, $fetcher, '10:20:00');
    $load($storage, $fetcher, '10:21:59');
    same(11, count($fetcher->calls));
    $fetcher->reply = static fn (): Answer => $json(['zahl' => 7]);
    same(false, $load($storage, $fetcher, '10:22:00')->stale);
});

test('Ausfall ohne früheren Stand: keine Daten, aber auch kein Fehler', static function () use ($down, $load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher($down);
    foreach (['10:00:00', '10:00:59'] as $time) {
        $state = $load($storage, $fetcher, $time);
        same([null, null, true], [$state->data, $state->fetched, $state->stale]);
    }
    same(1, count($fetcher->calls), 'auch ohne Stand gilt die Wartezeit');
});

test('Protokoll: höchstens 20 Einträge, neueste zuerst', static function () use ($down): void {
    $storage = new Storage(Suite::dir());
    $clock = moment('2026-12-23T00:00:00+01:00');
    for ($i = 0; $i < 25; $i++) {
        $cache = new LiveCache($storage, new ScriptedFetcher($down), Clock::fixed($clock->modify("+$i hours")->format('c')));
        $cache->load(new NumberSource());
    }
    $log = $cache->report()['zahl']['fehler'];
    same([20, '2026-12-24T00:00:00+01:00', '2026-12-23T05:00:00+01:00'], [count($log), $log[0]['zeit'], $log[19]['zeit']]);
});

test('Unverändert (304): Kennungen gehen mit, der Stand gilt als frisch', static function () use ($load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (): Answer => new Answer(200, '{"zahl":7}', '"abc"', 'Wed, 23 Dec 2026 08:00:00 GMT'));
    $load($storage, $fetcher, '10:00:00');
    same([null, null], [$fetcher->calls[0]['zahl']->etag, $fetcher->calls[0]['zahl']->lastModified]);

    $fetcher->reply = static fn (): Answer => new Answer(304);
    $state = $load($storage, $fetcher, '10:10:00');
    same(['"abc"', 'Wed, 23 Dec 2026 08:00:00 GMT'], [$fetcher->calls[1]['zahl']->etag, $fetcher->calls[1]['zahl']->lastModified]);
    same([['zahl' => 7], '10:10:00', false], [$state->data, $state->fetched->format('H:i:s'), $state->stale]);

    $load($storage, $fetcher, '10:20:00');
    same('"abc"', $fetcher->calls[2]['zahl']->etag, 'die Kennung bleibt nach 304 erhalten');
});

test('Anderes Programm: „Unverändert“ genügt nicht mehr. Der Stand wird sofort neu geholt, bis dahin bleibt der alte', static function () use ($down, $load): void {
    $storage = new Storage(Suite::dir());
    $answer = static fn (): Answer => new Answer(200, '{"zahl":7}', '"abc"', 'Wed, 23 Dec 2026 08:00:00 GMT');
    $fetcher = new ScriptedFetcher($answer);
    $load($storage, $fetcher, '10:00:00');
    // Eine frühere Fassung hat dieselbe Antwort anders umgewandelt.
    $storage->write('quellen/zahl.json', ['umwandlung' => 'frueher', 'daten' => ['zahl' => -7]] + $storage->read('quellen/zahl.json'));

    $fetcher->reply = $down;
    $state = $load($storage, $fetcher, '10:00:10');
    same([2, ['zahl' => -7], true], [count($fetcher->calls), $state->data, $state->stale]);
    $load($storage, $fetcher, '10:01:09');
    same(2, count($fetcher->calls), 'auch hier gilt die Wartezeit nach einem Fehler');
    // Eine Antwort, die das neue Programm nicht lesen kann, macht den alten Stand nicht zu seinem.
    $fetcher->reply = static fn (): Answer => new Answer(200, '{"anders":7}', '"abc"');
    same(['zahl' => -7], $load($storage, $fetcher, '10:01:10')->data);
    same('frueher', $storage->read('quellen/zahl.json')['umwandlung']);

    $fetcher->reply = $answer;
    same([['zahl' => 7], false], [($state = $load($storage, $fetcher, '10:03:10'))->data, $state->stale]);
    foreach ([1, 2, 3] as $call) {
        same([null, null], [$fetcher->calls[$call]['zahl']->etag, $fetcher->calls[$call]['zahl']->lastModified]);
    }
    $load($storage, $fetcher, '10:03:11');
    same(4, count($fetcher->calls), 'danach gilt wieder die Frist');
    $load($storage, $fetcher, '10:10:00');
    same('"abc"', $fetcher->calls[4]['zahl']->etag);
});

test('„Unverändert“ auf eine Frage ohne Kennung ist ein Fehler: mit Wartezeit, und der letzte Stand bleibt', static function () use ($json, $load): void {
    $storage = new Storage(Suite::dir());
    $source = new SeasonalSource(); // Bei ihr hieße eine leere Antwort „gibt es zurzeit nicht“.
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 7]));
    $load($storage, $fetcher, '10:00:00', $source);
    $storage->write('quellen/zahl.json', ['umwandlung' => 'frueher'] + $storage->read('quellen/zahl.json'));
    $fetcher->reply = static fn (): Answer => new Answer(304);
    foreach (['10:00:10', '10:00:11', '10:01:09'] as $time) {
        $state = $load($storage, $fetcher, $time, $source);
        same([2, ['zahl' => 7], true], [count($fetcher->calls), $state->data, $state->stale], $time);
    }
    $state = $load(new Storage(Suite::dir()), $fetcher, '10:00:00', $source);
    same([null, true], [$state->data, $state->stale], 'ohne früheren Stand');
});

test('Als anderes Programm zählt jede Änderung in src/Source/, Text.php und Clock.php', static function (): void {
    $dir = Suite::dir();
    (new Process(['cp', '-R', dirname(__DIR__, 2) . '/privat/pfade.php', dirname(__DIR__, 2) . '/privat/src', $dir]))->output();
    $sum = static fn (): string => (new Process([
        PHP_BINARY, '-r', 'require $argv[1]; echo (new ReflectionMethod(Infoterminal\Live\LiveCache::class, "conversion"))->invoke(null);', "$dir/pfade.php",
    ]))->output();
    $before = $sum();
    ok(preg_match('/^[0-9a-f]{8}$/', $before) === 1, "Kennung: $before");
    same($before, $sum(), 'zwei Prozesse, dieselbe Kennung');
    touch("$dir/src/Source/Avalanches.php", 1);
    file_put_contents("$dir/src/App.php", "\n// geändert\n", FILE_APPEND);
    same($before, $sum(), 'was nichts umwandelt, zählt nicht, auch keine neue Uhrzeit nach dem Hochladen');
    foreach ([...glob("$dir/src/Source/*.php"), "$dir/src/Text.php", "$dir/src/Clock.php"] as $file) {
        file_put_contents($file, "\n// geändert\n", FILE_APPEND);
        ok($sum() !== $before, basename($file));
        $before = $sum();
    }
});

test('Unbrauchbare Antworten überschreiben den letzten Stand nicht', static function () use ($json, $load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 7]));
    $load($storage, $fetcher, '10:00:00');
    $bad = [
        'Antwort ist kein JSON' => new Answer(200, '<html>Anmeldung im WLAN</html>'),
        'Zahl fehlt' => $json(['wartung' => true]),
        'HTTP 503' => new Answer(503, '{"zahl":1}', error: 'HTTP 503'),
        'HTTP 404' => new Answer(404, '', error: 'HTTP 404'),
        'Antwort ist kein JSON ' => new Answer(200, ''),
    ];
    $hour = 11;
    foreach ($bad as $message => $answer) {
        $fetcher->reply = static fn (): Answer => $answer;
        $state = $load($storage, $fetcher, $hour++ . ':00:00');
        same([['zahl' => 7], true, '10:00:00'], [$state->data, $state->stale, $state->fetched->format('H:i:s')], $message);
        same(trim($message), $storage->read('quellen/zahl.json')['fehler'][0]['meldung']);
    }
});

test('Ein Fehler in der Umwandlung ist ein Ausfall, kein Absturz', static function () use ($json, $load): void {
    $storage = new Storage(Suite::dir());
    $source = new class ('knall') extends NumberSource {
        public function parse(array $answers, DateTimeImmutable $now): array
        {
            return ['zahl' => strlen($answers['knall']['zahl'])]; // Zahl statt Text: TypeError
        }
    };
    $log = ini_set('error_log', '/dev/null');
    $state = $load($storage, new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 7])), '10:00:00', $source);
    ini_set('error_log', (string) $log);
    same([null, true], [$state->data, $state->stale]);
    ok(str_starts_with($storage->read('quellen/knall.json')['fehler'][0]['meldung'], 'Unerwarteter Aufbau der Antwort'), 'Meldung');
});

test('„Nicht gefunden“ ist nur bei Saisonquellen eine gültige Auskunft', static function () use ($load): void {
    $storage = new Storage(Suite::dir());
    $missing = new ScriptedFetcher(static fn (): Answer => new Answer(404, 'weg', error: 'HTTP 404'));
    $state = $load($storage, $missing, '10:00:00', new SeasonalSource('saison'));
    same([['zahl' => null], false], [$state->data, $state->stale]);
});

test('Neue Zwischenform: der alte Stand wird nicht mehr benutzt', static function () use ($json, $down, $load): void {
    $storage = new Storage(Suite::dir());
    $load($storage, new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 7])), '10:00:00');
    same(null, $load($storage, new ScriptedFetcher($down), '10:00:01', new NewerNumberSource())->data);
});

test('Beschädigte Datei im Zwischenspeicher: es geht von vorn los', static function () use ($json, $load): void {
    $dir = Suite::dir();
    $storage = new Storage($dir);
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 7]));
    $log = ini_set('error_log', '/dev/null');
    $broken = [
        '',
        '{"format":1,"daten":{"zahl"',
        '[]',
        '{"format":1,"geholt":"gestern","daten":{"zahl":1}}',
        '{"format":1,"geholt":5,"daten":{"zahl":1},"fehler":"x","etag":[],"versuch":{},"naechsterVersuch":7,"fehlerInFolge":"viele"}',
        '{"format":1,"geholt":"2026-12-22T10:00:00+01:00","daten":{"zahl":1},"fehler":["x",{"zeit":"a","meldung":"b"}],"etag":[1],"fehlerInFolge":-3}',
    ];
    foreach ($broken as $content) {
        is_dir("$dir/quellen") || mkdir("$dir/quellen");
        file_put_contents("$dir/quellen/zahl.json", $content);
        $state = $load($storage, $fetcher, '10:00:00');
        same([['zahl' => 7], false], [$state->data, $state->stale], $content);
    }
    ini_set('error_log', (string) $log);
});

test('Verstellte Uhr: weder ewig alter Stand noch endlose Wartezeit', static function () use ($json, $down, $load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 1]));
    $load($storage, $fetcher, '10:00:00');
    $load($storage, $fetcher, '09:59:30');
    same(1, count($fetcher->calls), 'eine halbe Minute Abweichung ist egal');
    $load($storage, $fetcher, '08:00:00');
    same(2, count($fetcher->calls), 'Stand aus der Zukunft wird neu geholt');

    $fetcher->reply = $down;
    $load($storage, $fetcher, '20:00:00');
    $load($storage, $fetcher, '12:00:00');
    same(4, count($fetcher->calls), 'Wartezeit, die erst abends endete, gilt nicht');
});

test('Veraltet: auch ohne Fehler, wenn der Stand die doppelte Frist überschreitet', static function () use ($json): void {
    $storage = new Storage(Suite::dir());
    $source = new NumberSource();
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 1]));
    (new LiveCache($storage, $fetcher, Clock::fixed('2026-12-23T10:00:00+01:00')))->load($source);
    // Ein anderer Prozess hält die Sperre und wird nicht fertig.
    $lock = $storage->lock('quellen/zahl.json');
    $at = static fn (string $time): LiveState =>
        (new LiveCache($storage, $fetcher, Clock::fixed("2026-12-23T$time+01:00"), 'quellen', 0.2))->load($source)['zahl'];
    $started = microtime(true);
    same(false, $at('10:03:20')->stale, 'genau die doppelte Frist');
    ok(microtime(true) - $started < 0.1, 'der alte Stand kommt sofort');
    same(true, $at('10:03:21')->stale);
    ok(microtime(true) - $started > 0.2, 'ein überholter Stand wartet auf den anderen Prozess');
    ok(microtime(true) - $started < 0.6, 'aber nicht länger als die Geduld');
    $lock->release();
    same(1, count($fetcher->calls));
});

test('Mehrere Seiten: Folgeanfragen gemeinsam, ein Fehler verwirft alles', static function () use ($json, $down, $load): void {
    $storage = new Storage(Suite::dir());
    $source = new PagedSource('seiten');
    $fetcher = new ScriptedFetcher(static fn (string $name): Answer => new Answer(200, $name === 'seiten' ? '{"zahl":1}' : '{"zahl":10}', '"x"'));
    same(['zahl' => 21], $load($storage, $fetcher, '10:00:00', $source)->data);
    same([['seiten'], ['seite-2', 'seite-3']], array_map('array_keys', $fetcher->calls));
    $fetcher->reply = static fn (string $name): Answer => $name === 'seite-3' ? $down() : $json(['zahl' => 5]);
    $state = $load($storage, $fetcher, '11:00:00', $source);
    same([['zahl' => 21], true], [$state->data, $state->stale]);
    same(null, $fetcher->calls[2]['seiten']->etag, 'bei mehreren Seiten sagt „unverändert“ auf Seite 1 nichts');
});

test('Mehrere Quellen: ein gemeinsamer Abruf, ein Ausfall betrifft nur die eine', static function () use ($json, $down): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (string $name): Answer => $name === 'b' ? $down() : $json(['zahl' => 3]));
    $cache = new LiveCache($storage, $fetcher, Clock::fixed('2026-12-23T10:00:00+01:00'));
    $states = $cache->load(new NumberSource('a'), new NumberSource('b'), new NumberSource('c'));
    same([['a', 'b', 'c']], array_map('array_keys', $fetcher->calls));
    same(['a' => false, 'b' => true, 'c' => false], array_map(static fn (LiveState $state): bool => $state->stale, $states));
    same([3, null, 3], [$states['a']->data['zahl'], $states['b']->data, $states['c']->data['zahl']]);
    foreach (['a', 'b', 'c'] as $name) {
        ok($storage->lock("quellen/$name.json") !== null, "Sperre von $name ist wieder frei");
    }
});

test('Betrieb mit Aufzeichnungen: jede Frage holt neu', static function () use ($json, $load): void {
    $storage = new Storage(Suite::dir());
    $fetcher = new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 1]));
    for ($i = 0; $i < 3; $i++) {
        $load($storage, $fetcher, '10:00:00', null, true);
    }
    same(3, count($fetcher->calls));
});

test('Ordner nicht beschreibbar: die Daten kommen trotzdem an', static function () use ($json, $load): void {
    if (posix_geteuid() === 0) {
        throw new Skipped('root darf überall schreiben');
    }
    $dir = Suite::dir();
    chmod($dir, 0555);
    $log = ini_set('error_log', '/dev/null');
    $state = $load(new Storage($dir), new ScriptedFetcher(static fn (): Answer => $json(['zahl' => 1])), '10:00:00');
    ini_set('error_log', (string) $log);
    chmod($dir, 0775);
    same([['zahl' => 1], false], [$state->data, $state->stale]);
});

/**
 * Fragt aus acht Prozessen gleichzeitig. Die Quelle braucht 0,4 s und schreibt jeden Abruf mit.
 *
 * @return array{int, list<array{zahl: int|null, veraltet: bool, dauer: float}>} Zahl der Abrufe und die Antworten
 */
$crowd = static function (string $time, string $dir): array {
    $code = <<<'PHP'
        [, $tests, $dir, $time] = $argv;
        require "$tests/../privat/pfade.php";
        require "$tests/hilfen.php";
        require "$tests/faelle/zwischenspeicher.php";
        use Infoterminal\{Clock, Storage, Fetch\Answer, Live\LiveCache};
        $slow = new Infoterminal\Tests\ScriptedFetcher(static function () use ($dir): Answer {
            file_put_contents("$dir/abrufe.txt", "x\n", FILE_APPEND);
            usleep(400_000);
            return new Answer(200, '{"zahl":7}');
        });
        $cache = new LiveCache(new Storage($dir), $slow, Clock::fixed($time), 'quellen', 5.0);
        // Alle warten auf dasselbe Startzeichen, egal wie lange der einzelne Prozess zum Starten braucht.
        touch("$dir/bereit-" . getmypid());
        while (!file_exists("$dir/los")) {
            usleep(1000);
        }
        $start = microtime(true);
        $state = $cache->load(new Infoterminal\Tests\NumberSource())['zahl'];
        echo json_encode(['zahl' => $state->data['zahl'] ?? null, 'veraltet' => $state->stale, 'dauer' => microtime(true) - $start]);
        PHP;
    file_put_contents("$dir/abrufe.txt", '');
    $workers = [];
    for ($i = 0; $i < 8; $i++) {
        $workers[] = new Process([PHP_BINARY, '-r', $code, dirname(__DIR__), $dir, $time]);
    }
    for ($try = 0; $try < 200 && count(glob("$dir/bereit-*")) < 8; $try++) {
        usleep(20_000);
    }
    touch("$dir/los");
    $answers = array_map(static fn (Process $worker): array => json_decode($worker->output(), true), $workers);
    array_map('unlink', [...glob("$dir/bereit-*"), "$dir/los"]);
    return [substr_count(file_get_contents("$dir/abrufe.txt"), "\n"), $answers];
};

test('Acht Anfragen gleichzeitig: genau ein Abruf, niemand geht leer aus', static function () use ($crowd): void {
    $dir = Suite::dir();
    [$fetches, $answers] = $crowd('2026-12-23T10:00:00+01:00', $dir);
    same(1, $fetches);
    same(array_fill(0, 8, 7), array_column($answers, 'zahl'), 'ohne früheren Stand warten alle auf den einen Abruf');

    // Abgelaufen, aber noch brauchbar: Einer holt, die anderen bekommen sofort den alten Stand.
    $file = "$dir/quellen/zahl.json";
    file_put_contents($file, str_replace('"zahl":7', '"zahl":-5', file_get_contents($file)));
    [$fetches, $answers] = $crowd('2026-12-23T10:02:30+01:00', $dir);
    same(1, $fetches);
    $old = array_filter($answers, static fn (array $answer): bool => $answer['zahl'] === -5);
    same([7, false], [count($old), max(array_column($old, 'veraltet'))]);
    ok(max(array_column($old, 'dauer')) < 0.3, 'ohne zu warten: ' . max(array_column($old, 'dauer')) . ' s');
});

test('Ein abgeschossener Prozess hinterlässt keine Sperre', static function (): void {
    $dir = Suite::dir();
    $code = 'require $argv[1]; $lock = (new Infoterminal\Storage($argv[2]))->lock("x.json"); echo $lock ? "gesperrt\n" : "nein\n"; sleep(20);';
    $log = "$dir/ausgabe.txt";
    $process = new Process([PHP_BINARY, '-r', $code, __DIR__ . '/../../privat/pfade.php', $dir], [], $log);
    for ($try = 0; $try < 60 && !str_contains((string) @file_get_contents($log), "\n"); $try++) {
        usleep(50_000);
    }
    same("gesperrt\n", file_get_contents($log));
    $storage = new Storage($dir);
    same(null, $storage->lock('x.json'), 'solange der Prozess lebt');
    $process->stop(9);
    ok($storage->lock('x.json') !== null, 'danach sofort frei');
});
