<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use Infoterminal\App;
use Infoterminal\Http\Request;
use Infoterminal\Live\Source;

/** Alle fremden Quellen, die das Terminal benutzt: für die Statusseite und den Abruf beim Start. */
final class Catalog
{
    /** Falls die Inhalte noch nicht gebaut sind oder eine Haltestelle dort fehlt */
    private const STOPS = [
        'gand' => ['name' => 'Martell, Gand', 'efa' => 'it:22021:3398'],
        'goldrain' => ['name' => 'Goldrain, Bahnhof', 'efa' => 'it:22021:123'],
        'latsch' => ['name' => 'Latsch, Bahnhof', 'efa' => 'it:22021:144'],
    ];

    private const LANGUAGES = ['de' => 'Deutsch', 'it' => 'Italienisch', 'en' => 'Englisch'];

    private readonly array $content;

    public function __construct(App $app)
    {
        $this->content = $app->built('inhalte-server.json') ?? [];
    }

    /** @return array<string, array{name: string, efa: string}> Haltestellen nach Kennung */
    public function stops(): array
    {
        return ($this->content['haltestellen'] ?? []) + self::STOPS;
    }

    /** @return array<string, string> Kennung der Bergbahn → Kennung im Open Data Hub */
    public function lifts(): array
    {
        return $this->content['bahnen'] ?? [];
    }

    /** @return list<string> Namen der fremden Webcams bei foto-webcam.eu */
    public function cameras(): array
    {
        return $this->content['webcams'] ?? [];
    }

    /** @return list<array{name: array<string, string>, lat: float, lon: float}> bekannte Orte mit Namen je Sprache */
    public function places(): array
    {
        return $this->content['orte'] ?? [];
    }

    /** Veranstaltungen rund um das Haus */
    public function events(): RegionEvents
    {
        ['lat' => $lat, 'lon' => $lon] = ($this->content['haus'] ?? []) + ['lat' => null, 'lon' => null];
        return $lat === null || $lon === null ? new RegionEvents() : new RegionEvents($lat, $lon);
    }

    /** @return array<string, Source> nach dem Namen, unter dem die Statusseite sie nennt */
    public function sources(): array
    {
        $sources = [
            'Wettervorhersage' => new Forecast(),
            'Messstation' => new Station(),
        ];
        foreach (Request::LANGS as $lang) {
            $sources['Wetterbericht, ' . self::LANGUAGES[$lang]] = new Bulletin($lang);
        }
        foreach (Request::LANGS as $lang) {
            $sources['Lawinenbericht, ' . self::LANGUAGES[$lang]] = new Avalanches($lang);
        }
        $sources['Veranstaltungen der Region'] = $this->events();
        $sources['Verkehrsmeldungen'] = new Traffic();
        if ($this->lifts() !== []) {
            $sources['Bergbahnen'] = new LiftStatus($this->lifts());
        }
        if ($this->cameras() !== []) {
            $sources['Webcams der Umgebung'] = new PublicCameras($this->cameras());
        }
        foreach ($this->stops() as $stop => $details) {
            // Englisch bekommt die deutschen Abfahrten, siehe Departures.
            foreach (['de', 'it'] as $lang) {
                $sources["Abfahrten $details[name], " . self::LANGUAGES[$lang]] = new Departures($stop, $details['efa'], $lang);
            }
        }
        return $sources;
    }
}
