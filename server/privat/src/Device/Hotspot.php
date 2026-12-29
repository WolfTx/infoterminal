<?php

declare(strict_types=1);

namespace Infoterminal\Device;

use Infoterminal\App;
use Infoterminal\House\Wifi;

/**
 * Eigenes WLAN des Geräts für die Vorführung. Solange es offen ist, legt das Gerät hausnetz.json ab:
 * {"adresse": "http://10.42.0.1:8085", "wlan": {"name": "…", "passwort": "…"}}
 */
final class Hotspot
{
    private readonly array $file;

    public function __construct(App $app)
    {
        $this->file = $app->storage->read('hausnetz.json') ?? [];
    }

    /** Adresse des Geräts darin. Nur das Gerät weiß, über welche seiner Netzwerkkarten die Handys kommen. */
    public function address(): ?string
    {
        $address = $this->file['adresse'] ?? null;
        return is_string($address) && preg_match('~^http://\d{1,3}(\.\d{1,3}){3}(:\d{1,5})?$~D', $address) ? $address : null;
    }

    /** @return array{name: string, passwort: string, art: string}|null Zugangsdaten, immer mit WPA */
    public function wifi(): ?array
    {
        $wifi = $this->file['wlan'] ?? null;
        return is_array($wifi) ? Wifi::present(['art' => 'WPA'] + $wifi) : null;
    }
}
