<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Closure;
use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Fetch\Answer;
use Infoterminal\Fetch\Fetcher;
use Infoterminal\Live\Source;
use RuntimeException;

final class Mismatch extends RuntimeException
{
    /** Stelle im Testfall, nicht in den Hilfen */
    public function place(): string
    {
        foreach ($this->getTrace() as $step) {
            if (str_contains($step['file'] ?? '', '/faelle/')) {
                return basename($step['file']) . ':' . $step['line'];
            }
        }
        return basename($this->getFile()) . ':' . $this->getLine();
    }
}

final class Skipped extends RuntimeException
{
}

final class Suite
{
    /** @var list<array{string, string, Closure}> */
    public static array $cases = [];
    public static string $group = '';
    public static int $checks = 0;
    private static ?string $dir = null;
    /** @var list<Process> */
    public static array $processes = [];

    /** Frischer leerer Ordner; alle werden am Ende gelöscht. */
    public static function dir(): string
    {
        self::$dir ??= sys_get_temp_dir() . '/infoterminal-test-' . getmypid();
        $dir = self::$dir . '/' . bin2hex(random_bytes(4));
        mkdir($dir, 0775, true);
        return $dir;
    }

    public static function cleanUp(): void
    {
        foreach (self::$processes as $process) {
            $process->stop();
        }
        if (self::$dir !== null) {
            self::remove(self::$dir);
            self::$dir = null;
        }
    }

    private static function remove(string $path): void
    {
        if (is_dir($path) && !is_link($path)) {
            chmod($path, 0775);
            foreach (array_diff(scandir($path), ['.', '..']) as $name) {
                self::remove("$path/$name");
            }
            rmdir($path);
        } else {
            unlink($path);
        }
    }
}

function test(string $name, Closure $body): void
{
    Suite::$cases[] = [Suite::$group, $name, $body];
}

function same(mixed $expected, mixed $actual, string $what = ''): void
{
    Suite::$checks++;
    if ($expected !== $actual) {
        $show = static fn (mixed $value): string => mb_strimwidth(
            json_encode($value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_PARTIAL_OUTPUT_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION),
            0,
            900,
            '…',
        );
        throw new Mismatch(($what === '' ? '' : "$what\n") . 'erwartet ' . $show($expected) . "\nbekommen " . $show($actual));
    }
}

function ok(bool $condition, string $what): void
{
    Suite::$checks++;
    if (!$condition) {
        throw new Mismatch("trifft nicht zu: $what");
    }
}

/** @param class-string<\Throwable> $class */
function throws(string $class, Closure $body, string $contains = ''): void
{
    Suite::$checks++;
    try {
        $body();
    } catch (\Throwable $error) {
        if ($error instanceof $class && str_contains($error->getMessage(), $contains)) {
            return;
        }
        throw new Mismatch("falsche Ausnahme: $error");
    }
    throw new Mismatch("keine Ausnahme, erwartet war $class");
}

function moment(string $iso): DateTimeImmutable
{
    return Clock::fixed($iso)->now();
}

/** Zeitpunkt der Aufzeichnungen */
function recordedNow(): DateTimeImmutable
{
    return moment('2026-12-23T11:45:00+01:00');
}

/** Aufgezeichnete Antwort, entpackt */
function recording(string $name): array
{
    return json_decode(file_get_contents(__DIR__ . "/aufzeichnungen/$name.json"), true, 512, JSON_THROW_ON_ERROR);
}

/** Wandelt eine Quelle mit aufgezeichneten oder übergebenen Antworten um, wie es LiveCache täte. */
function parsed(Source $source, ?array $answer = null, ?DateTimeImmutable $now = null): array
{
    $now ??= recordedNow();
    $answers = [];
    foreach (array_keys($source->requests($now)) as $name) {
        $answers[$name] = $answer ?? recording($name);
    }
    $data = $source->parse($answers, $now);
    // Der Umweg über JSON wie in der Ablage deckt auf, was sich nicht speichern ließe.
    return json_decode(json_encode($data, JSON_THROW_ON_ERROR), true);
}

/** Abruf mit vorbereiteten Antworten; zählt mit, was angefragt wurde. */
final class ScriptedFetcher implements Fetcher
{
    /** @var list<array<string, \Infoterminal\Fetch\Query>> */
    public array $calls = [];

    /** @param Closure(string, \Infoterminal\Fetch\Query): Answer $reply */
    public function __construct(public Closure $reply)
    {
    }

    public function fetch(array $queries): array
    {
        $this->calls[] = $queries;
        $answers = [];
        foreach ($queries as $name => $query) {
            $answers[$name] = ($this->reply)($name, $query);
        }
        return $answers;
    }
}

/**
 * Befehl wie auf einer vollen Platte: Dateien anlegen und löschen geht, hineinschreiben nicht.
 *
 * @param list<string> $command
 * @return list<string>
 */
function onFullDisk(array $command): array
{
    return ['sh', '-c', 'trap "" XFSZ; ulimit -f 0; exec "$@"', 'sh', ...$command];
}

/** Prozess, der im Hintergrund läuft und sicher wieder endet. */
final class Process
{
    /** @var resource|null */
    private mixed $handle;
    /** @var array<int, resource> */
    private array $pipes = [];

    /** @param list<string> $command */
    public function __construct(array $command, array $env = [], private readonly ?string $log = null)
    {
        $output = $log === null ? ['pipe', 'w'] : ['file', $log, 'a'];
        $this->handle = proc_open(
            $command,
            [['file', '/dev/null', 'r'], $output, $log === null ? ['file', '/dev/null', 'w'] : $output],
            $this->pipes,
            null,
            $env + getenv(),
        );
        Suite::$processes[] = $this;
    }

    /** Wartet auf das Ende und gibt die Ausgabe zurück. */
    public function output(): string
    {
        $text = stream_get_contents($this->pipes[1]);
        $this->stop();
        return $text;
    }

    public function stop(int $signal = 15): void
    {
        if ($this->handle === null) {
            return;
        }
        // Zusätzliche Arbeitsprozesse des PHP-Servers überleben ihren Elternprozess je nach Version.
        $pid = proc_get_status($this->handle)['pid'];
        $children = array_filter(explode(' ', trim((string) @file_get_contents("/proc/$pid/task/$pid/children"))));
        proc_terminate($this->handle, $signal);
        proc_close($this->handle);
        foreach ($children as $child) {
            @posix_kill((int) $child, 9);
        }
        $this->handle = null;
    }

    public function waitForPort(int $port): void
    {
        for ($try = 0; $try < 100; $try++) {
            $socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.2);
            if ($socket !== false) {
                fclose($socket);
                return;
            }
            usleep(50_000);
        }
        throw new RuntimeException("Auf Port $port antwortet niemand" . ($this->log ? ":\n" . file_get_contents($this->log) : ''));
    }
}

function port(int $offset): int
{
    return (int) (getenv('INFOTERMINAL_TESTPORT') ?: 8101) + $offset;
}

/** Belegt ein anderer Dienst den Port, würden die Tests gegen den falschen laufen. */
function requireFreePort(int $port): void
{
    $socket = @fsockopen('127.0.0.1', $port, $code, $message, 0.2);
    if ($socket !== false) {
        fclose($socket);
        throw new RuntimeException("Port $port ist belegt; anderer Anfang mit INFOTERMINAL_TESTPORT=…");
    }
}

/** Nachgestellter fremder Dienst, siehe quelle.php; läuft vom ersten Gebrauch bis zum Ende. */
function source(): string
{
    static $started = false;
    $port = port(1);
    if (!$started) {
        requireFreePort($port);
        (new Process([PHP_BINARY, '-S', "127.0.0.1:$port", __DIR__ . '/quelle.php'], ['PHP_CLI_SERVER_WORKERS' => '6'], sourceLog()))->waitForPort($port);
        $started = true;
    }
    return "http://127.0.0.1:$port";
}

/** Protokoll dieses Dienstes, eine Zeile je Anfrage: Was hat der Server wirklich abgerufen? */
function sourceLog(): string
{
    static $file = null;
    return $file ??= Suite::dir() . '/quelle.txt';
}

/**
 * Anfrage an einen Testdienst.
 *
 * @param list<string> $headers
 * @param string|array<string, mixed>|null $body Text, oder Felder eines Formulars mit Dateien (CURLFile)
 * @return array{status: int, headers: array<string, list<string>>, body: string}
 */
function http(int $port, string $path, array $headers = [], string $method = 'GET', string|array|null $body = null): array
{
    $received = [];
    $handle = curl_init();
    curl_setopt_array($handle, [
        CURLOPT_URL => "http://127.0.0.1:$port$path",
        CURLOPT_PATH_AS_IS => true, // sonst löst curl "/../" schon selbst auf
        CURLOPT_CUSTOMREQUEST => $method,
        CURLOPT_NOBODY => $method === 'HEAD',
        CURLOPT_HTTPHEADER => $headers,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT => 20,
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$received): int {
            if (str_contains($line, ':')) {
                [$name, $value] = explode(':', $line, 2);
                $received[strtolower($name)][] = trim($value);
            }
            return strlen($line);
        },
    ] + ($body === null ? [] : [CURLOPT_POSTFIELDS => $body]));
    $answer = curl_exec($handle);
    if ($answer === false) {
        throw new RuntimeException("Anfrage $path: " . curl_error($handle));
    }
    return ['status' => curl_getinfo($handle, CURLINFO_RESPONSE_CODE), 'headers' => $received, 'body' => (string) $answer];
}
