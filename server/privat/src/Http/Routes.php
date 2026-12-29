<?php

declare(strict_types=1);

namespace Infoterminal\Http;

use Infoterminal\Admin;
use Infoterminal\Api;
use Infoterminal\App;

/**
 * Welche Klasse welchen Pfad bedient. Neue Pfade kommen nur hier dazu.
 *
 * {name} steht für ein Stück des Pfads ohne Schrägstrich; die Klasse liest es mit
 * $request->param('name') und muss es selbst prüfen.
 */
final class Routes
{
    /** @var list<array{string, string, class-string<Handler>}> */
    private const TABLE = [
        ['GET', '/api/gesund', Api\Health::class],
        ['GET', '/api/konfiguration', Api\Configuration::class],
        ['GET', '/api/terminal-inhalte', Api\TerminalContent::class],
        ['GET', '/api/hinweis', Api\Notice::class],
        ['GET', '/api/wetter', Api\Weather::class],
        ['GET', '/api/veranstaltungen', Api\Events::class],
        ['GET', '/api/kalender', Api\Calendar::class],
        ['GET', '/api/abfahrten', Api\DepartureBoard::class],
        ['GET', '/api/bahnen', Api\Lifts::class],
        ['GET', '/api/verkehr', Api\Traffic::class],
        ['GET', '/api/webcam', Api\Webcam::class],
        ['POST', '/api/webcam', Api\Webcam::class],
        ['GET', '/api/webcam/bild/{datei}.jpg', Api\WebcamPicture::class],
        ['GET', '/api/webcams', Api\PublicCameras::class],
        ['GET', '/api/webcams/bild/{datei}.jpg', Api\PublicCameraPicture::class],
        ['GET', '/api/fernsehen/{sprache}.m3u8', Api\Television::class],
        ['GET', '/api/fernsehen/{sprache}/{art}', Api\Television::class],
        ['GET', '/api/lebenszeichen', Api\Heartbeat::class],
        ['POST', '/api/lebenszeichen', Api\Heartbeat::class],
        ['POST', '/api/meldung', Api\DeviceReport::class],
        ['POST', '/api/zaehlung', Api\Count::class],
        ['GET', '/verwaltung', Admin\NoticePage::class],
        ['POST', '/verwaltung', Admin\NoticePage::class],
        ['GET', '/verwaltung/termine', Admin\EventsPage::class],
        ['POST', '/verwaltung/termine', Admin\EventsPage::class],
        ['GET', '/verwaltung/termine/{id}', Admin\EventPage::class],
        ['POST', '/verwaltung/termine/{id}', Admin\EventPage::class],
        ['GET', '/verwaltung/wlan', Admin\WifiPage::class],
        ['POST', '/verwaltung/wlan', Admin\WifiPage::class],
        ['GET', '/verwaltung/aufrufe', Admin\CountsPage::class],
        ['GET', '/verwaltung/status', Admin\StatusPage::class],
        ['POST', '/verwaltung/status', Admin\StatusPage::class],
        ['GET', '/verwaltung/anmelden', Admin\LoginPage::class],
        ['POST', '/verwaltung/anmelden', Admin\LoginPage::class],
        ['GET', '/verwaltung/abmelden', Admin\LoginPage::class],
        ['POST', '/verwaltung/abmelden', Admin\Logout::class],
    ];

    /** @param list<array{string, string, class-string<Handler>}> $table */
    public static function dispatch(App $app, Request $request, array $table = self::TABLE): Response
    {
        $method = $request->method === 'HEAD' ? 'GET' : $request->method;
        $path = rtrim($request->path, '/');
        $allowed = [];
        foreach ($table as [$verb, $pattern, $class]) {
            $regex = preg_replace('/\\\\\{(\w+)\\\\\}/', '(?<$1>[^/]+)', preg_quote($pattern, '~'));
            if (!preg_match("~^$regex$~D", $path, $match)) {
                continue;
            }
            if ($verb === $method) {
                $params = array_filter($match, 'is_string', ARRAY_FILTER_USE_KEY);
                return (new $class($app))->handle($request->withParams($params));
            }
            $allowed[] = $verb;
        }
        throw $allowed === []
            ? new HttpError(404, 'Diese Adresse gibt es nicht')
            : new HttpError(405, 'Diese Methode ist hier nicht möglich', ['Allow' => implode(', ', $allowed)]);
    }
}
