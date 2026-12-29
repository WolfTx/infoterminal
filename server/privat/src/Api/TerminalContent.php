<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\Device\Hotspot;
use Infoterminal\House\Wifi;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/**
 * GET /api/terminal-inhalte: was nur im Haus zu sehen sein soll, z. B. das WLAN-Passwort.
 *
 * Auf dem öffentlichen Webspace kennt jeder die Adresse, deshalb zählt nur der Schlüssel
 * des Geräts.
 */
final class TerminalContent implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $this->app->requireDevice($request);
        // Zu den Texten aus dem Bau kommen die Zugangsdaten erst hier. Das Vorführ-WLAN geht vor: Nur
        // darin erreichen die Handys das Gerät.
        $wifi = (new Hotspot($this->app))->wifi() ?? Wifi::present($this->app->storage->read(Wifi::FILE));
        $entries = [];
        foreach ($this->app->built("nur-terminal/$lang.json") ?? [] as $entry) {
            if ($entry['id'] !== 'wlan') {
                $entries[] = $entry;
            } elseif ($wifi !== null) {
                // Ohne Zugangsdaten fehlt der Eintrag. Das Terminal nimmt dann den Abschnitt für alle Gäste,
                // der an die Rezeption verweist; ein Code mit Platzhaltern führte in die Irre.
                $entries[] = array_replace($entry, ['wlan' => $wifi]);
            }
        }
        return Response::json($entries);
    }
}
