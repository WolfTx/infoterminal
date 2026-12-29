<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use CURLFile;
use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/**
 * Server im selben Prozess: eigener Datenordner, gestellte Uhr, Cookies wie in einem Browser.
 *
 * So vergehen acht Stunden in einer Millisekunde. Den Weg über einen echten Webserver prüfen
 * auslieferung.php und schnittstelle.php.
 */
final class Bench
{
    public const STAFF = 'kennwort-rezeption';
    public const STATUS = 'kennwort-status';

    public readonly string $dir;
    public string $ip = '192.0.2.10';
    public bool $secure = false;
    /** Ordner mit den Antworten der Quellen */
    public string $recordings = __DIR__ . '/aufzeichnungen';
    /** Vorbereitete Antworten statt der Aufzeichnungen, wo es auf die Anfragen ankommt */
    public ?ScriptedFetcher $fetcher = null;
    /** @var array<string, string> */
    public array $cookies = [];

    /** @param string $settings Inhalt der server.ini */
    public function __construct(public string $now = '2026-12-23T11:45:00+01:00', string $settings = '')
    {
        $this->dir = Suite::dir();
        mkdir("$this->dir/konfig");
        $this->configure($settings);
        $this->protect(self::STAFF, self::STATUS);
    }

    public function configure(string $settings): void
    {
        file_put_contents("$this->dir/konfig/server.ini", $settings);
    }

    /** Setzt die Kennwörter; '' = keines */
    public function protect(string $staff, string $status): void
    {
        $hash = static fn (string $password): string => $password === '' ? '' : password_hash($password, PASSWORD_BCRYPT, ['cost' => 4]);
        file_put_contents("$this->dir/konfig/geheim.ini", 'geraeteschluessel = "' . Site::DEVICE_KEY . "\"\n"
            . "verwaltung_kennwort = \"{$hash($staff)}\"\nstatus_kennwort = \"{$hash($status)}\"\n");
    }

    public function app(): App
    {
        return new App(Site::dir() . '/privat', "$this->dir/konfig", "$this->dir/daten", Clock::fixed($this->now), $this->recordings, $this->fetcher);
    }

    /** Lässt Zeit vergehen, z. B. '90 minutes'. */
    public function wait(string $span): void
    {
        $this->now = Clock::iso(moment($this->now)->modify("+$span"));
    }

    public function data(string $name): ?array
    {
        return $this->app()->storage->read($name);
    }

    /** @param array<string, string> $headers */
    public function get(string $path, array $headers = []): Response
    {
        return $this->ask('GET', $path, $headers);
    }

    /**
     * Schickt ein Formular ab; $files sind Pfade nach Feld.
     *
     * @param array<string, mixed> $form
     * @param array<string, string> $headers
     */
    public function post(string $path, array $form = [], array $headers = [], array $files = []): Response
    {
        return $this->ask('POST', $path, $headers, $form, array_map(static fn (string $file): array => [
            'name' => basename($file), 'tmp_name' => $file, 'size' => filesize($file), 'error' => UPLOAD_ERR_OK,
        ], $files));
    }

    /** Schickt eine JSON-Meldung, wie Anzeige und Gerät es tun. */
    public function send(string $path, mixed $message, array $headers = ['X-Geraeteschluessel' => Site::DEVICE_KEY]): Response
    {
        return $this->ask('POST', $path, $headers, body: is_string($message) ? $message : json_encode($message));
    }

    /** Meldet sich an und gibt die Seite zurück, zu der das führt. */
    public function login(string $password = self::STAFF, string $path = '/verwaltung/'): Response
    {
        return $this->follow($this->post('/verwaltung/anmelden', ['kennwort' => $password, 'weiter' => $path]));
    }

    /** Füllt das Formular auf der Seite $page aus und schickt es ab; ohne Antwortseite, siehe follow(). */
    public function submit(string $page, array $form): Response
    {
        return $this->post($page, $form + ['schutz' => self::token($this->get($page)), 'aktion' => 'speichern']);
    }

    /** Wohin eine Weiterleitung führt; jede andere Antwort bleibt, wie sie ist. */
    public function follow(Response $response): Response
    {
        return $response->status === 303 ? $this->get($response->headers['Location']) : $response;
    }

    public static function token(Response $page): string
    {
        return preg_match('/name="schutz" value="([0-9a-f]{64})"/', $page->body, $match) ? $match[1] : '';
    }

    /** Was auf einer Seite zu lesen ist */
    public static function text(Response $page): string
    {
        // Was in zwei Elementen steht, sind auch auf dem Bildschirm zwei Angaben.
        $text = strip_tags(str_replace('<', ' <', preg_replace('/<head>.*?<\/head>/s', '', $page->body)));
        return trim(preg_replace('/[\s\x{A0}]+/u', ' ', html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8')));
    }

    /** Wert eines Eingabefelds, wie er im Formular steht */
    public static function input(Response $page, string $name): ?string
    {
        $name = preg_quote($name, '/');
        return preg_match("/<textarea[^>]*\\bname=\"$name\"[^>]*>\\n?(.*?)<\\/textarea>/s", $page->body, $match)
            || preg_match("/<input\\b(?=[^>]*\\bname=\"$name\")[^>]*\\bvalue=\"([^\"]*)\"/", $page->body, $match)
            ? html_entity_decode($match[1], ENT_QUOTES | ENT_HTML5, 'UTF-8')
            : null;
    }

    private function ask(string $method, string $path, array $headers, array $form = [], array $files = [], ?string $body = null): Response
    {
        [$path, $query] = explode('?', $path, 2) + ['', ''];
        parse_str($query, $query);
        $response = $this->app()->answer(new Request(
            $method, $path, $query, array_change_key_case($headers), [], 8085, $form, $files, $this->cookies, $this->ip, $this->secure, $body ?? '',
        ));
        foreach ((array) ($response->headers['Set-Cookie'] ?? []) as $cookie) {
            [$name, $value] = explode('=', explode(';', $cookie)[0], 2);
            $this->cookies[$name] = $value;
        }
        return $response;
    }
}

/**
 * Winziges, aber gültiges JPEG. $mark ändert den Inhalt, ohne das Bild zu ändern; $head steht als
 * eigener Abschnitt vor den Bilddaten, z. B. für ein eingebettetes Vorschaubild.
 */
function jpeg(int $width = 64, int $height = 36, string $mark = '', string $head = ''): string
{
    $section = static fn (string $marker, string $content): string => $content === '' ? '' : "\xFF$marker" . pack('n', strlen($content) + 2) . $content;
    $bytes = file_get_contents(__DIR__ . '/bild.jpg');
    // Die Größe steht im Abschnitt SOF0: Länge, Farbtiefe, Höhe, Breite.
    $bytes = substr_replace($bytes, pack('nn', $height, $width), strpos($bytes, "\xFF\xC0") + 5, 4);
    return substr($bytes, 0, 2) . $section("\xE1", $head) . $section("\xFE", $mark) . substr($bytes, 2);
}

/** Datei mit diesem Inhalt, die am Ende des Testlaufs verschwindet */
function fileWith(string $content): string
{
    $path = Suite::dir() . '/datei';
    file_put_contents($path, $content);
    return $path;
}

/** Datei für ein Formular, das über einen echten Webserver geht */
function upload(string $content, string $type = 'image/jpeg'): CURLFile
{
    return new CURLFile(fileWith($content), $type, 'bild.jpg');
}
