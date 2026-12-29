<?php

declare(strict_types=1);

namespace Infoterminal\Source;

/**
 * Quellenangaben. Der Landeswetterdienst und der Lawinenbericht (CC BY) verlangen sie. Die Namen sind
 * dieselben wie auf der Seite „Quellen“ (inhalte/recht.yaml). Ohne Lizenz steht da, wo keine belegt ist.
 */
final class Credits
{
    private const ALL = [
        'opendatahub' => [
            'de' => ['Open Data Hub Südtirol', 'https://opendatahub.com', 'CC0'],
            'it' => ['Open Data Hub Alto Adige', 'https://opendatahub.com', 'CC0'],
            'en' => ['Open Data Hub South Tyrol', 'https://opendatahub.com', 'CC0'],
        ],
        'wetterdienst' => [
            'de' => ['Landeswetterdienst Südtirol', 'https://wetter.provinz.bz.it', 'CC BY'],
            'it' => ['Servizio meteorologico Alto Adige', 'https://meteo.provincia.bz.it', 'CC BY'],
            'en' => ['South Tyrol weather service', 'https://weather.province.bz.it', 'CC BY'],
        ],
        'lawinen' => [
            'de' => ['Lawinenwarndienst der Autonomen Provinz Bozen', 'https://lawinen.report', 'CC BY'],
            'it' => ['Servizio Prevenzione Valanghe della Provincia Autonoma di Bolzano', 'https://valanghe.report', 'CC BY'],
            'en' => ['Avalanche Warning Service of the Autonomous Province of Bolzano', 'https://avalanche.report', 'CC BY'],
        ],
        'mobilitaet' => [
            'de' => ['südtirolmobil', 'https://www.suedtirolmobil.info/de', null],
            'it' => ['altoadigemobilità', 'https://www.suedtirolmobil.info/it', null],
            'en' => ['südtirolmobil', 'https://www.suedtirolmobil.info/en', null],
        ],
        'verkehr' => [
            'de' => ['Verkehrsmeldezentrale Südtirol', 'https://verkehr.provinz.bz.it', 'CC0'],
            'it' => ['Centrale viabilità provinciale', 'https://traffico.provincia.bz.it', 'CC0'],
            'en' => ['South Tyrol Traffic Reporting Centre', 'https://verkehr.provinz.bz.it/en', 'CC0'],
        ],
        'webcams' => [
            'de' => ['foto-webcam.eu', 'https://www.foto-webcam.eu', '© foto-webcam.eu'],
            'it' => ['foto-webcam.eu', 'https://www.foto-webcam.eu', '© foto-webcam.eu'],
            'en' => ['foto-webcam.eu', 'https://www.foto-webcam.eu', '© foto-webcam.eu'],
        ],
    ];

    /** @return array{name: string, url: string, lizenz?: string} */
    public static function of(string $key, string $lang): array
    {
        [$name, $url, $license] = self::ALL[$key][$lang];
        return ['name' => $name, 'url' => $url] + ($license === null ? [] : ['lizenz' => $license]);
    }
}
