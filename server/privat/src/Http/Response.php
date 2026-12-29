<?php

declare(strict_types=1);

namespace Infoterminal\Http;

use Closure;
use DateTimeImmutable;
use Infoterminal\Clock;
use UnexpectedValueException;

/** Antwort des eigenen Servers. */
final class Response
{
    private const JSON = JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE | JSON_THROW_ON_ERROR;

    /**
     * @param string|Closure(): void $body Text, oder eine Funktion, die den Inhalt selbst stückweise
     *                                     ausgibt; dann gehört die Länge, falls bekannt, in $headers
     * @param array<string, string|list<string>> $headers Liste = Kopfzeile, die mehrmals vorkommt
     */
    public function __construct(
        public readonly int $status,
        public readonly string|Closure $body,
        public readonly array $headers = [],
    ) {
        foreach ($headers as $name => $value) {
            if (preg_grep('/[\r\n\0]/', (array) $value) !== []) {
                // PHP lehnt so etwas erst beim Senden ab, und im Browser käme eine leere Antwort an.
                throw new UnexpectedValueException("Zeilenumbruch in der Kopfzeile $name");
            }
        }
    }

    /** @param array<string, string> $headers */
    public static function json(mixed $data, int $status = 200, array $headers = []): self
    {
        return new self($status, json_encode($data, self::JSON), $headers + [
            'Content-Type' => 'application/json; charset=utf-8',
            // Aufgehoben wird im Server und in der Oberfläche, nicht dazwischen.
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * Umschlag Live<T> für alle Live-Daten, siehe web/src/lib/types.ts.
     *
     * @param list<array{name: string, url: string, lizenz?: string}> $credits
     */
    public static function live(mixed $data, ?DateTimeImmutable $fetched, bool $stale, array $credits = []): self
    {
        return self::json([
            'stand' => $fetched === null ? null : Clock::iso($fetched),
            'veraltet' => $stale,
            'quellen' => array_values(array_unique($credits, SORT_REGULAR)),
            'daten' => $data,
        ]);
    }

    /** @param array<string, string> $headers */
    public static function error(int $status, string $message, array $headers = []): self
    {
        return self::json(['fehler' => $message], $status, $headers);
    }

    /** Bild aus der Ablage, z. B. von der Webcam. Der Name muss sich mit dem Inhalt ändern. */
    public static function jpeg(string $path): self
    {
        $handle = @fopen($path, 'rb') ?: throw new HttpError(404, 'Dieses Bild gibt es nicht mehr');
        return new self(200, static function () use ($handle): void {
            fpassthru($handle);
        }, [
            'Content-Type' => 'image/jpeg',
            'Content-Length' => (string) fstat($handle)['size'],
            // Derselbe Wert wie in .htaccess: Apache setzt ihn bei jeder Adresse, die auf .jpg endet.
            'Cache-Control' => 'public, max-age=86400',
        ]);
    }

    /**
     * Weiter zu einer eigenen Seite. 303, damit der Browser sie mit GET holt: Neu laden schickt
     * dann kein Formular ein zweites Mal ab.
     *
     * @param array<string, string|list<string>> $headers
     */
    public static function redirect(string $path, array $headers = []): self
    {
        return new self(303, '', ['Location' => $path, 'Cache-Control' => 'no-store'] + $headers);
    }

    public function send(bool $withBody = true): void
    {
        if ($this->body instanceof Closure) {
            // Bilder und Video sind schon gepackt, und gesammelt werden sollen sie auch nicht.
            @ini_set('zlib.output_compression', '0');
            while (ob_get_level() > 0) {
                ob_end_clean();
            }
        }
        http_response_code($this->status);
        foreach ($this->headers as $name => $value) {
            foreach ((array) $value as $index => $line) {
                header("$name: $line", $index === 0);
            }
        }
        if (is_string($this->body) && !ini_get('zlib.output_compression')) {
            header('Content-Length: ' . strlen($this->body));
        }
        if (!$withBody) {
            return;
        }
        if (is_string($this->body)) {
            echo $this->body;
        } else {
            ($this->body)();
        }
    }
}
