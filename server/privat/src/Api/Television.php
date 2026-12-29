<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Fetch\Download;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Television\Playlist;
use Infoterminal\Television\Viewers;

/**
 * GET /api/fernsehen/<sprache>.m3u8: Relais für das Fernsehprogramm, falls das Terminal den Sender nicht
 * direkt erreicht, z. B. weil das Hausnetz ihn sperrt. Nur für das Gerät: Stünde es allen offen,
 * verbreitete das Hotel den Sender weiter, und zwei Fremde belegten beide Plätze.
 *
 * Die Wiedergabelisten werden umgeschrieben, damit auch alles Weitere über diesen Server läuft;
 * Segmente gehen durch, ohne gespeichert zu werden. Damit niemand das Relais für anderes benutzt,
 * trägt jede Adresse in einer Liste eine Unterschrift. Abgerufen werden also nur die eingestellten
 * Streams und was deren Listen selbst nennen, und auch das nur vom Server des Senders.
 */
final class Television implements Handler
{
    private const COOKIE = 'fernsehen';
    private const PLAYLIST = 'liste.m3u8';
    private const MAX_PLAYLIST = 1_000_000;

    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $this->app->requireDevice($request);
        $settings = $this->app->settings();
        $lang = $request->param('sprache');
        $stream = $settings->flag('fernsehen', 'aktiv') && in_array($lang, Request::LANGS, true)
            ? $settings->url('fernsehen', "stream_$lang")
            : '';
        if ($stream === '') {
            throw new HttpError(404, 'Diese Adresse gibt es nicht');
        }
        if ($this->app->isRecorded()) {
            throw new HttpError(503, 'Mit aufgezeichneten Daten gibt es kein Fernsehen');
        }
        $viewers = new Viewers($this->app->storage, $this->app->clock);
        $key = $viewers->key();
        $sign = static fn (string $kind, string $path): string => substr(hash_hmac('sha256', "$stream $kind $path", $key), 0, 32);

        $isStart = $request->param('art') === '';
        $kind = $isStart ? self::PLAYLIST : $request->param('art');
        $path = $request->query('a');
        if (!$isStart && !hash_equals($sign($kind, $path), $request->query('p'))) {
            throw new HttpError(403, 'Diese Adresse stammt nicht aus der Wiedergabeliste');
        }
        $address = $isStart ? $stream : self::origin($stream) . $path;
        $headers = $this->takeSeat($viewers, $request, $isStart);

        $download = new Download($address, $settings->number('quellen', 'zeitlimit_sekunden', 1, 30));
        if ($download->status !== 200) {
            // Ein Segment, das der Sender schon gelöscht hat, überspringt der Spieler von selbst.
            throw !$isStart && in_array($download->status, [404, 410], true)
                ? new HttpError(404, 'Diesen Abschnitt gibt es nicht mehr')
                : self::unavailable($download->status === 0 ? 'nicht erreichbar' : "HTTP $download->status", $headers);
        }
        if ($kind !== self::PLAYLIST) {
            return self::segment($download, $headers);
        }
        try {
            $playlist = Playlist::rewrite(
                $download->text(self::MAX_PLAYLIST) ?? throw new UnusableAnswer('Wiedergabeliste ist unvollständig oder zu groß'),
                $address,
                static function (string $target, bool $isPlaylist) use ($lang, $stream, $sign): string {
                    $origin = self::origin($target);
                    if ($origin !== self::origin($stream)) {
                        throw new UnusableAnswer('Wiedergabeliste verweist auf einen anderen Server');
                    }
                    $kind = $isPlaylist ? self::PLAYLIST : 'teil.ts';
                    $path = substr($target, strlen($origin));
                    return "/api/fernsehen/$lang/$kind?a=" . rawurlencode($path) . '&p=' . $sign($kind, $path);
                },
            );
        } catch (UnusableAnswer $error) {
            throw self::unavailable($error->getMessage(), $headers);
        }
        return new Response(200, $playlist, $headers + ['Content-Type' => 'application/vnd.apple.mpegurl', 'Cache-Control' => 'no-store']);
    }

    /**
     * Platz für diesen Zuschauer. Das Cookie hält nur auseinander, wer zusieht; ein Wechsel der
     * Sprache belegt damit keinen zweiten Platz.
     *
     * @return array<string, string> Kopfzeilen für die Antwort, auch für eine Absage: Ohne das Cookie
     *                               belegte jeder neue Versuch einen weiteren Platz
     */
    private function takeSeat(Viewers $viewers, Request $request, bool $isStart): array
    {
        $viewer = $request->cookie(self::COOKIE);
        $isKnown = preg_match('/^[0-9a-f]{32}$/D', $viewer) === 1;
        if (!$isKnown && !$isStart) {
            // Ohne Cookie sähe jeder Abruf wie ein neuer Zuschauer aus und sperrte die anderen aus.
            throw new HttpError(403, 'Dieser Spieler nimmt keine Cookies an');
        }
        $viewer = $isKnown ? $viewer : bin2hex(random_bytes(16));
        if (!$viewers->admit($viewer)) {
            throw new HttpError(503, 'Es sehen schon zwei Geräte zu', ['Retry-After' => '30']);
        }
        return $isKnown ? [] : [
            'Set-Cookie' => self::COOKIE . "=$viewer; Path=/api/fernsehen; HttpOnly; SameSite=Strict" . ($request->secure ? '; Secure' : ''),
        ];
    }

    /** @param array<string, string> $headers */
    private static function segment(Download $download, array $headers): Response
    {
        return new Response(200, static function () use ($download): void {
            $download->pass(static function (string $chunk): bool {
                echo $chunk;
                flush();
                return !connection_aborted();
            });
        }, $headers + ($download->length === null ? [] : ['Content-Length' => (string) $download->length]) + [
            // Nie einen fremden Typ durchreichen: HTML vom Sender liefe hier unter eigenem Namen.
            'Content-Type' => preg_match('~^(video|audio)/[\w.+-]+$~D', $download->type) ? $download->type : 'application/octet-stream',
            'Cache-Control' => 'no-store',
        ]);
    }

    /** Schema, Name und Port, z. B. https://sender.example */
    private static function origin(string $url): string
    {
        return preg_match('~^https?://[^/?#]+~i', $url, $match) ? strtolower($match[0]) : '';
    }

    /** @param array<string, string> $headers */
    private static function unavailable(string $reason, array $headers): HttpError
    {
        error_log("Infoterminal: Fernsehen über das Relais: $reason");
        return new HttpError(502, 'Der Sender antwortet nicht wie erwartet', $headers);
    }
}
