<?php

declare(strict_types=1);

namespace Infoterminal;

use ErrorException;
use Infoterminal\Admin\View;
use Infoterminal\Fetch\Fetcher;
use Infoterminal\Fetch\HttpFetcher;
use Infoterminal\Fetch\RecordedFetcher;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Http\Routes;
use Infoterminal\Live\LiveCache;
use Throwable;

/**
 * Hält zusammen, was eine Anfrage braucht: Ordner, Uhr, Einstellungen, Ablage, Zwischenspeicher.
 *
 * Ordner und Betriebsart kommen aus Umgebungsvariablen, nie aus der Anfrage:
 *   INFOTERMINAL_KONFIG       server.ini und geheim.ini (sonst konfig/ neben privat/)
 *   INFOTERMINAL_DATEN        Laufzeitdaten (sonst daten/ neben privat/)
 *   INFOTERMINAL_AUFZEICHNUNG Ordner mit aufgezeichneten Antworten statt der echten Quellen
 *   INFOTERMINAL_JETZT        stellt die Uhr des Servers fest, z. B. 2026-12-23T11:45:00+01:00
 */
final class App
{
    public readonly Clock $clock;
    public readonly Storage $storage;
    private ?Settings $settings = null;
    private ?LiveCache $live = null;

    /**
     * @param string|null $recordings Ordner mit Aufzeichnungen; null = echte Quellen
     * @param Fetcher|null $fetcher vorbereitete Antworten für Tests
     */
    public function __construct(
        private readonly string $privateDir,
        private readonly string $configDir,
        string $dataDir,
        ?Clock $clock = null,
        private readonly ?string $recordings = null,
        private readonly ?Fetcher $fetcher = null,
    ) {
        $this->clock = $clock ?? Clock::real();
        $this->storage = new Storage($dataDir);
    }

    public static function fromEnvironment(): self
    {
        $private = dirname(__DIR__);
        $recordings = self::env('INFOTERMINAL_AUFZEICHNUNG');
        $moment = self::env('INFOTERMINAL_JETZT');
        if ($moment === null && $recordings !== null) {
            // Jede Aufzeichnung kennt ihren Zeitpunkt; ohne ihn wären alle Abfahrten vorbei.
            $moment = trim((string) @file_get_contents("$recordings/zeitpunkt.txt")) ?: null;
        }
        return new self(
            $private,
            self::env('INFOTERMINAL_KONFIG') ?? dirname($private) . '/konfig',
            self::env('INFOTERMINAL_DATEN') ?? dirname($private) . '/daten',
            $moment === null ? Clock::real() : Clock::fixed($moment),
            $recordings,
        );
    }

    /** Für die Befehle in privat/bin/: Fehler gehen an die Fehlerausgabe und beenden den Befehl. */
    public static function forCommand(): self
    {
        if (PHP_SAPI !== 'cli') {
            http_response_code(403);
            exit;
        }
        ini_set('display_errors', 'stderr');
        ini_set('log_errors', '0');
        ini_set('zend.exception_ignore_args', '1');
        self::throwWarnings();
        return self::fromEnvironment();
    }

    /** Beantwortet die laufende Anfrage. Nach außen gehen nie Pfade oder Fehlermeldungen von PHP. */
    public static function run(): void
    {
        ini_set('display_errors', '0');
        ini_set('log_errors', '1');
        ini_set('zend.exception_ignore_args', '1'); // keine Schlüssel oder Kennwörter im Protokoll
        ini_set('serialize_precision', '-1'); // sonst stünde 5.3 als 5.2999999999999998 im JSON
        self::throwWarnings();
        header_remove('X-Powered-By');
        // Geht ein Gast weiter, während eine Quelle antwortet, soll der Stand trotzdem in den
        // Zwischenspeicher: Der nächste wartet dann nicht noch einmal.
        ignore_user_abort(true);

        $request = Request::fromGlobals();
        self::fromEnvironment()->answer($request)->send($request->method !== 'HEAD');
    }

    /** Antwort auf eine Anfrage, auch wenn etwas schiefgeht */
    public function answer(Request $request): Response
    {
        // Wer die Verwaltung im Browser offen hat, soll auch eine Absage lesen können.
        $refuse = str_starts_with($request->path, '/verwaltung') ? View::error(...) : Response::error(...);
        try {
            return Routes::dispatch($this, $request);
        } catch (HttpError $error) {
            return $refuse($error->status, $error->getMessage(), $error->headers);
        } catch (Throwable $error) {
            error_log("Infoterminal: $error");
            return $refuse(500, 'Interner Fehler');
        }
    }

    /** Macht aus Warnungen Ausnahmen, damit kein halbes Ergebnis weiterverarbeitet wird. */
    public static function throwWarnings(): void
    {
        set_error_handler(static function (int $level, string $message, string $file, int $line): bool {
            if (!(error_reporting() & $level)) {
                return true; // mit @ bewusst unterdrückt
            }
            if ($level === E_DEPRECATED || $level === E_USER_DEPRECATED) {
                return false; // nur ins Protokoll: Eine neue PHP-Version darf nichts anhalten
            }
            throw new ErrorException($message, 0, $level, $file, $line);
        });
    }

    public function settings(): Settings
    {
        // Im Quellbaum liegt die Vorlage neben privat/, nach dem Gesamtbau darin.
        $built = $this->privateDir . '/server.beispiel.ini';
        return $this->settings ??= Settings::load(
            is_file($built) ? $built : dirname($this->privateDir) . '/server.beispiel.ini',
            $this->configDir,
        );
    }

    /**
     * Was an den Einstellungen nicht stimmt. Ein unzulässiger Wert fällt erst auf, wenn ihn jemand liest;
     * deshalb kommt hier jeder einmal dran.
     *
     * @return list<string>
     */
    public function settingsProblems(): array
    {
        $request = new Request('GET', '/');
        (new Api\Configuration($this))->handle($request);
        $this->live(); // [quellen]
        $settings = $this->settings();
        $settings->contact('allgemein', 'betreuung');
        $settings->flag('webcam', 'verlauf');
        $settings->number('webcam', 'alt_nach_minuten', 1, 1440);
        $settings->flag('ausfallmeldung', 'aktiv');
        $settings->flag('zaehlung', 'aktiv');
        (new Device\Heartbeat($this))->patience();
        $problems = $settings->problems();
        if ($this->deviceKey() === '') {
            $problems[] = 'geheim.ini: "geraeteschluessel" fehlt oder ist unbrauchbar (64 Zeichen, 0 bis 9 und a bis f), das Gerät kann sich nicht ausweisen';
        }
        return $problems;
    }

    /**
     * So ruft man den Befehl infoterminal am Gerät auf. Am eingerichteten liegen die Einstellungen in /etc,
     * und er braucht sudo. Ohne das Paket gibt es ihn nur im Projektordner.
     */
    public function command(): string
    {
        return match (true) {
            str_starts_with($this->configDir, '/etc/') => 'sudo infoterminal',
            str_starts_with($this->privateDir, '/usr/') => 'infoterminal',
            default => './infoterminal',
        };
    }

    public function secretsPath(): string
    {
        return $this->configDir . '/geheim.ini';
    }

    public function live(): LiveCache
    {
        return $this->live ??= $this->cache($this->isRecorded());
    }

    /** Zwischenspeicher, der bei jeder Frage neu holt, auch während einer Wartezeit nach Fehlern */
    public function freshLive(): LiveCache
    {
        return $this->cache(true);
    }

    /** Laufen Aufzeichnungen statt der echten Quellen? Dann darf keine Anfrage das Haus verlassen. */
    public function isRecorded(): bool
    {
        return $this->recordings !== null;
    }

    /**
     * Lässt nur das Gerät durch: Es weist sich mit der Kopfzeile X-Geraeteschluessel aus.
     *
     * @throws HttpError
     */
    public function requireDevice(Request $request): void
    {
        $key = $this->deviceKey();
        if ($key === '' || !hash_equals($key, strtolower($request->header('X-Geraeteschluessel')))) {
            throw new HttpError(403, 'Kein Zugang');
        }
    }

    /** Schlüssel des Geräts; '' = keiner oder ein verstümmelter, damit darf niemand hinein. */
    private function deviceKey(): string
    {
        $key = strtolower($this->settings()->secret('geraeteschluessel'));
        return preg_match('/^[0-9a-f]{64}$/D', $key) === 1 ? $key : '';
    }

    /** Vom Bau erzeugte Datei in privat/, z. B. inhalte-server.json; null, wenn es sie nicht gibt. */
    public function built(string $name): ?array
    {
        return (new Storage($this->privateDir))->read($name);
    }

    public function version(): string
    {
        return trim((string) @file_get_contents($this->privateDir . '/version.txt')) ?: '0.1.0';
    }

    /** Holt fremde Antworten, die nicht in den Zwischenspeicher gehören, z. B. Bilder. */
    public function fetcher(): Fetcher
    {
        $referer = $this->settings()->url('quellen', 'referer');
        return $this->fetcher ?? ($this->isRecorded()
            ? new RecordedFetcher($this->recordings)
            : new HttpFetcher($referer === '' ? '' : "$referer/", $this->patience()));
    }

    /** So viele Sekunden darf eine Quelle brauchen. */
    private function patience(): float
    {
        return $this->settings()->number('quellen', 'zeitlimit_sekunden', 1, 30);
    }

    private function cache(bool $always): LiveCache
    {
        return new LiveCache(
            $this->storage,
            $this->fetcher(),
            $this->clock,
            // Eigener Ordner, damit nie Aufzeichnungen als echte Daten erscheinen.
            $this->isRecorded() ? 'quellen-aufzeichnung' : 'quellen',
            $this->patience() + 4,
            $always,
        );
    }

    private static function env(string $name): ?string
    {
        // Apache reicht SetEnv je nach Betriebsart nur über $_SERVER durch.
        $value = getenv($name);
        $value = $value === false ? ($_SERVER[$name] ?? '') : $value;
        return $value === '' ? null : rtrim($value, '/');
    }
}
