<?php

declare(strict_types=1);

namespace Infoterminal\Http;

/** Eine Anfrage an den eigenen Server. */
final class Request
{
    public const LANGS = ['de', 'it', 'en'];

    /** Mehr braucht keine JSON-Meldung an diesen Server. */
    private const MAX_JSON = 65_536;

    /**
     * @param array<string, mixed> $query
     * @param array<string, string> $headers Namen in Kleinbuchstaben
     * @param array<string, string> $params Platzhalter aus dem Pfad, siehe Routes
     * @param array<string, mixed> $form Felder eines abgeschickten Formulars
     * @param array<string, array> $files wie $_FILES
     * @param array<string, mixed> $cookies
     * @param string|null $body Inhalt einer JSON-Meldung; null = aus der laufenden Anfrage lesen
     */
    public function __construct(
        public readonly string $method,
        public readonly string $path,
        private readonly array $query = [],
        private readonly array $headers = [],
        private array $params = [],
        public readonly int $port = 80,
        private readonly array $form = [],
        private readonly array $files = [],
        private readonly array $cookies = [],
        public readonly string $ip = '',
        public readonly bool $secure = false,
        private readonly ?string $body = null,
    ) {
    }

    public static function fromGlobals(): self
    {
        $headers = [];
        foreach ($_SERVER as $name => $value) {
            if (is_string($name) && str_starts_with($name, 'HTTP_')) {
                $headers[strtr(strtolower(substr($name, 5)), '_', '-')] = (string) $value;
            }
        }
        // Diese Kopfzeile reicht der Webserver ohne die Vorsilbe HTTP_ durch.
        $headers['content-length'] = (string) ($_SERVER['CONTENT_LENGTH'] ?? '');
        // Nicht parse_url(): Das scheitert an Pfaden wie "//api" oder "/api:80".
        $path = rawurldecode(explode('?', $_SERVER['REQUEST_URI'] ?? '/', 2)[0]);
        return new self(
            $_SERVER['REQUEST_METHOD'] ?? 'GET',
            $path,
            $_GET,
            $headers,
            [],
            (int) ($_SERVER['SERVER_PORT'] ?? 80),
            $_POST,
            $_FILES,
            $_COOKIE,
            $_SERVER['REMOTE_ADDR'] ?? '',
            !in_array(strtolower($_SERVER['HTTPS'] ?? ''), ['', 'off'], true)
                || strtolower($headers['x-forwarded-proto'] ?? '') === 'https',
        );
    }

    /** @param array<string, string> $params */
    public function withParams(array $params): self
    {
        $copy = clone $this;
        $copy->params = $params;
        return $copy;
    }

    public function param(string $name): string
    {
        return $this->params[$name] ?? '';
    }

    public function header(string $name): string
    {
        return $this->headers[strtolower($name)] ?? '';
    }

    /** Kommt die Anfrage von einer Seite unter fremder Adresse? Sehr alte Browser sagen es nicht dazu. */
    public function isForeign(): bool
    {
        return in_array($this->header('Sec-Fetch-Site'), ['cross-site', 'same-site'], true);
    }

    /** Angabe aus der Adresse; '' wenn sie fehlt. Listen (?a[]=1) sind nirgends vorgesehen. */
    public function query(string $name): string
    {
        return self::text($this->query, $name);
    }

    public function cookie(string $name): string
    {
        // Ein fremdes Cookie, das PHP als Liste liest, ist kein Grund für eine Absage.
        $value = $this->cookies[$name] ?? '';
        return is_string($value) ? $value : '';
    }

    /** Feld eines Formulars; '' wenn es fehlt */
    public function field(string $name): string
    {
        return self::text($this->form, $name);
    }

    /** @return array<string, string|list<string>> alle Felder des Formulars, auch angekreuzte Listen */
    public function fields(): array
    {
        $fields = [];
        foreach ($this->form as $name => $value) {
            $fields[$name] = is_array($value)
                ? array_values(array_map(self::clean(...), array_filter($value, 'is_string')))
                : self::clean($value);
        }
        return $fields;
    }

    public function file(string $name): Upload
    {
        $file = $this->files[$name] ?? ['error' => UPLOAD_ERR_NO_FILE];
        if (!is_int($file['error'])) {
            throw new HttpError(400, "Angabe $name ist unzulässig");
        }
        return new Upload($file['tmp_name'] ?? '', $file['size'] ?? 0, $file['error']);
    }

    /** Kam ein Formular an, dessen Inhalt PHP verworfen hat, weil es größer ist als post_max_size? */
    public function isTruncated(): bool
    {
        return $this->form === [] && $this->files === [] && (int) $this->header('Content-Length') > 0;
    }

    /** Inhalt einer JSON-Meldung */
    public function json(): array
    {
        $text = $this->body ?? (string) file_get_contents('php://input', false, null, 0, self::MAX_JSON + 1);
        if (strlen($text) > self::MAX_JSON) {
            throw new HttpError(413, 'Die Meldung ist zu groß');
        }
        $data = json_decode($text, true, 16);
        return is_array($data) ? $data : throw new HttpError(400, 'Die Meldung ist kein gültiges JSON');
    }

    public function lang(): string
    {
        $lang = $this->query('sprache') ?: 'de';
        if (!in_array($lang, self::LANGS, true)) {
            throw new HttpError(400, 'Sprache ist unbekannt; möglich sind de, it und en');
        }
        return $lang;
    }

    private static function text(array $values, string $name): string
    {
        $value = $values[$name] ?? '';
        if (!is_string($value)) {
            throw new HttpError(400, "Angabe $name ist unzulässig");
        }
        return self::clean($value);
    }

    /** Ohne Steuerzeichen und kaputtes UTF-8, an dem reguläre Ausdrücke und JSON scheitern würden */
    private static function clean(string $value): string
    {
        return preg_replace('/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/', '', mb_scrub($value, 'UTF-8'));
    }
}
