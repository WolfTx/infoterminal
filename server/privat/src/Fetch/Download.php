<?php

declare(strict_types=1);

namespace Infoterminal\Fetch;

use CurlHandle;
use CurlMultiHandle;

/**
 * Abruf, dessen Inhalt sich stückweise weiterreichen lässt, z. B. ein Videosegment von mehreren MB.
 *
 * Der Konstruktor kehrt zurück, sobald das erste Stück da ist oder feststeht, dass keines kommt.
 * Dann ist bekannt, ob die Antwort taugt, und erst dann kann die eigene beginnen.
 */
final class Download
{
    /** So lange (Sekunden) darf ein Abruf insgesamt dauern, solange noch etwas ankommt. */
    private const TOTAL = 60;

    public readonly int $status;
    /** Inhaltstyp in Kleinbuchstaben, ohne Zusätze */
    public readonly string $type;
    /** angekündigte Länge; null = unbekannt */
    public readonly ?int $length;

    private readonly CurlMultiHandle $multi;
    private readonly CurlHandle $handle;
    private string $chunk = '';
    private bool $running = true;
    private ?int $result = null;

    /** @param float $timeout Sekunden bis zur ersten Antwort und höchste Dauer eines Stillstands */
    public function __construct(string $url, float $timeout)
    {
        $this->handle = curl_init($url);
        curl_setopt_array($this->handle, [
            CURLOPT_USERAGENT => HttpFetcher::USER_AGENT,
            // Keine Weiterleitungen: Die Adresse ist geprüft, das Ziel einer Weiterleitung nicht.
            CURLOPT_FOLLOWLOCATION => false,
            CURLOPT_PROTOCOLS => CURLPROTO_HTTP | CURLPROTO_HTTPS,
            CURLOPT_CONNECTTIMEOUT_MS => (int) ($timeout * 1000),
            CURLOPT_TIMEOUT => self::TOTAL,
            CURLOPT_LOW_SPEED_LIMIT => 1000,
            CURLOPT_LOW_SPEED_TIME => (int) ceil($timeout),
            CURLOPT_NOSIGNAL => true,
            CURLOPT_WRITEFUNCTION => function (CurlHandle $handle, string $chunk): int {
                $this->chunk .= $chunk;
                return strlen($chunk);
            },
        ]);
        $this->multi = curl_multi_init();
        curl_multi_add_handle($this->multi, $this->handle);
        while ($this->running && $this->chunk === '') {
            $this->step();
        }
        $this->status = $this->failed() ? 0 : (int) curl_getinfo($this->handle, CURLINFO_RESPONSE_CODE);
        $this->type = strtolower(trim(explode(';', (string) curl_getinfo($this->handle, CURLINFO_CONTENT_TYPE))[0]));
        $length = (int) curl_getinfo($this->handle, CURLINFO_CONTENT_LENGTH_DOWNLOAD_T);
        $this->length = $length >= 0 ? $length : null;
    }

    /**
     * Gibt den Inhalt Stück für Stück an $out, bis er zu Ende ist oder $out false zurückgibt.
     *
     * @param callable(string): bool $out
     */
    public function pass(callable $out): void
    {
        do {
            $chunk = $this->chunk;
            $this->chunk = '';
            if ($chunk !== '' && !$out($chunk)) {
                return;
            }
            if ($this->running) {
                $this->step();
            }
        } while ($this->running || $this->chunk !== '');
    }

    /** Ganzer Inhalt; null, wenn er unvollständig oder größer als $limit Bytes ist */
    public function text(int $limit): ?string
    {
        $text = '';
        $this->pass(static function (string $chunk) use (&$text, $limit): bool {
            $text .= $chunk;
            return strlen($text) <= $limit;
        });
        return $this->failed() || strlen($text) > $limit ? null : $text;
    }

    private function failed(): bool
    {
        return $this->result !== null && $this->result !== CURLE_OK;
    }

    private function step(): void
    {
        $state = curl_multi_exec($this->multi, $running);
        $this->running = $running > 0 && $state === CURLM_OK;
        if ($this->running) {
            if ($this->chunk === '' && curl_multi_select($this->multi, 1.0) === -1) {
                usleep(20_000); // curl nennt noch keinen Kanal; ohne Pause liefe die Schleife heiß
            }
            return;
        }
        // Bei curl_multi steht das Ergebnis nur hier, curl_errno() bleibt leer.
        $this->result = curl_multi_info_read($this->multi)['result'] ?? CURLE_GOT_NOTHING;
    }
}
