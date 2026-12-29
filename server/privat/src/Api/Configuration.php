<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\OperatingHours;
use Infoterminal\PublicAddress;

/** GET /api/konfiguration: was die Terminal-Ansicht aus server.ini wissen muss (TerminalConfig). */
final class Configuration implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $settings = $this->app->settings();
        $tv = $settings->flag('fernsehen', 'aktiv');
        $loudest = $settings->number('fernsehen', 'lautstaerke_hoechstens', 0, 100);
        $idle = $settings->choice('terminal', 'ruhezustand', 'fernsehen', 'bilder', 'wechsel');
        $picture = $settings->choice('terminal', 'startbild', 'fernsehen', 'webcam');

        return Response::json([
            'version' => $this->app->version(),
            'basisAdresse' => PublicAddress::of($this->app, $request->port),
            'demo' => $settings->flag('allgemein', 'demo'),
            'markierungen' => $settings->flag('allgemein', 'markierungen'),
            'zeitlimitSekunden' => (int) $settings->number('terminal', 'zeitlimit_sekunden', 10, 3600),
            'ruhezustandMinuten' => $settings->number('terminal', 'ruhezustand_minuten', 0.5, 1440),
            // Ohne Fernsehen gibt es nichts, was laufen könnte.
            'ruhezustand' => $tv ? $idle : 'bilder',
            'startbild' => $tv ? $picture : 'webcam',
            'betriebszeiten' => (new OperatingHours($settings))->toArray(),
            'groesse' => $settings->numberOrAuto('terminal', 'groesse', 0.5, 4),
            'fernsehen' => [
                'aktiv' => $tv,
                'streams' => self::perLang(static fn (string $lang): string => $settings->url('fernsehen', "stream_$lang")),
                'relais' => self::perLang(static fn (string $lang): string => "/api/fernsehen/$lang.m3u8"),
                'lautstaerkeStart' => min($settings->number('fernsehen', 'lautstaerke_start', 0, 100), $loudest) / 100,
                'lautstaerkeHoechstens' => $loudest / 100,
                'zeitlimitMinuten' => $settings->number('fernsehen', 'zeitlimit_minuten', 1, 1440),
                'tonSekunden' => (int) $settings->number('fernsehen', 'ton_sekunden', 0, 3600),
            ],
        ]);
    }

    /** @return array<string, string> */
    private static function perLang(callable $value): array
    {
        return array_combine(Request::LANGS, array_map($value, Request::LANGS));
    }
}
