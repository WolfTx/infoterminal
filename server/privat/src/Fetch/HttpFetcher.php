<?php

declare(strict_types=1);

namespace Infoterminal\Fetch;

use CurlHandle;

/** Abruf über das Netz mit curl, alle Anfragen gleichzeitig. */
final class HttpFetcher implements Fetcher
{
    /** Bewusst ohne Hinweis auf Haus oder Betreiber */
    public const USER_AGENT = 'Infoterminal/0.1';

    /** Obergrenze einer entpackten Antwort. Die größte echte Antwort hat unter 1 MB. */
    private const MAX_BYTES = 10_000_000;

    public function __construct(
        private readonly string $referer,
        private readonly float $timeout,
    ) {
    }

    public function fetch(array $queries): array
    {
        $multi = curl_multi_init();
        $handles = [];
        $bodies = [];
        $headers = [];
        foreach ($queries as $name => $query) {
            $bodies[$name] = '';
            $headers[$name] = [];
            $handles[$name] = $this->handle($query, $bodies[$name], $headers[$name]);
            curl_multi_add_handle($multi, $handles[$name]);
        }

        do {
            $state = curl_multi_exec($multi, $running);
            if ($running > 0 && curl_multi_select($multi, 1.0) === -1) {
                usleep(20_000); // curl nennt noch keinen Kanal; ohne Pause liefe die Schleife heiß
            }
        } while ($running > 0 && $state === CURLM_OK);

        // Bei gleichzeitigen Abrufen steht das Ergebnis nur hier, curl_errno() bleibt leer.
        $codes = [];
        while ($done = curl_multi_info_read($multi)) {
            $codes[array_search($done['handle'], $handles, true)] = $done['result'];
        }

        $answers = [];
        foreach ($handles as $name => $handle) {
            $code = $codes[$name] ?? CURLE_GOT_NOTHING;
            if ($code === CURLE_OPERATION_TIMEDOUT && curl_getinfo($handle, CURLINFO_NAMELOOKUP_TIME_T) === 0) {
                $code = CURLE_COULDNT_RESOLVE_HOST; // Der Namensdienst schweigt: Der Router läuft, aber das Internet fehlt.
            }
            $status = (int) curl_getinfo($handle, CURLINFO_RESPONSE_CODE);
            $answers[$name] = new Answer(
                $status,
                $bodies[$name],
                $headers[$name]['etag'] ?? null,
                $headers[$name]['last-modified'] ?? null,
                $this->error($code, $status, strlen($bodies[$name])),
                $code === CURLE_COULDNT_RESOLVE_HOST,
            );
            curl_multi_remove_handle($multi, $handle);
        }
        return $answers;
    }

    /** @param array<string, string> $headers */
    private function handle(Query $query, string &$body, array &$headers): CurlHandle
    {
        $send = ['Accept: application/json'];
        if ($query->etag !== null) {
            $send[] = 'If-None-Match: ' . $query->etag;
        }
        if ($query->lastModified !== null) {
            $send[] = 'If-Modified-Since: ' . $query->lastModified;
        }
        $handle = curl_init($query->url);
        if (defined('CURLOPT_QUICK_EXIT')) { // fehlt in älterem PHP
            // Sonst wartet curl beim Aufräumen noch eine Viertelminute auf einen Namensdienst, der schweigt.
            curl_setopt($handle, CURLOPT_QUICK_EXIT, true);
        }
        curl_setopt_array($handle, [
            CURLOPT_USERAGENT => self::USER_AGENT,
            CURLOPT_REFERER => $this->referer,
            CURLOPT_HTTPHEADER => $send,
            CURLOPT_ENCODING => '', // alles, was curl entpacken kann
            CURLOPT_FOLLOWLOCATION => true,
            CURLOPT_MAXREDIRS => 5,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_REDIR_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT_MS => (int) min($this->timeout * 1000, 5000),
            CURLOPT_TIMEOUT_MS => (int) ($this->timeout * 1000),
            CURLOPT_NOSIGNAL => true,
            // Sonst merkt sich curl, dass es einen Namen nicht auflösen konnte, und meldet dem zweiten Abruf
            // am selben Rechner nur „keine Verbindung“. Dass das Internet fehlt, wüsste dann nur der erste.
            CURLOPT_DNS_CACHE_TIMEOUT => 0,
            CURLOPT_HEADERFUNCTION => static function (CurlHandle $handle, string $line) use (&$headers): int {
                if (str_starts_with($line, 'HTTP/')) {
                    $headers = []; // nach einer Weiterleitung zählt nur die letzte Antwort
                } elseif (str_contains($line, ':')) {
                    [$name, $value] = explode(':', $line, 2);
                    $headers[strtolower($name)] = trim($value);
                }
                return strlen($line);
            },
            CURLOPT_WRITEFUNCTION => static function (CurlHandle $handle, string $chunk) use (&$body): int {
                if (strlen($body) + strlen($chunk) > self::MAX_BYTES) {
                    return 0; // bricht den Abruf ab
                }
                $body .= $chunk;
                return strlen($chunk);
            },
        ]);
        return $handle;
    }

    private function error(int $code, int $status, int $bytes): ?string
    {
        return match (true) {
            $code === CURLE_OPERATION_TIMEDOUT => 'Keine vollständige Antwort innerhalb von ' . $this->timeout . ' s',
            $code === CURLE_WRITE_ERROR => 'Antwort zu groß oder beschädigt, abgebrochen nach ' . $bytes . ' Bytes',
            $code === CURLE_COULDNT_RESOLVE_HOST => 'Kein Internet oder Adresse unbekannt',
            $code !== CURLE_OK => 'Keine Verbindung: ' . curl_strerror($code),
            $status !== 200 && $status !== 304 => 'HTTP ' . $status,
            default => null,
        };
    }
}
