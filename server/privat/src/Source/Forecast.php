<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/** Vorhersage für die Gemeinde Martell aus dem Open Data Hub: fünf Tage und Drei-Stunden-Werte. */
final class Forecast extends Source
{
    private const URL = 'https://tourism.api.opendatahub.com/v1/Weather/Forecast'
        . '?language=de&locfilter=mun523476D90D1143FFA85D5EDCDE21225F';

    public function name(): string
    {
        return 'wetter-vorhersage';
    }

    public function ttl(): int
    {
        return 1800;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => self::URL];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $forecast = $answers[$this->name()][0] ?? null;
        $days = $hours = [];
        foreach ($forecast['ForeCastDaily'] ?? [] as $day) {
            // Die Tageswerte tragen Mitternacht in Weltzeit, im Winter also 23:00 des Vortags.
            $start = Clock::parse($day['Date'] ?? null);
            $min = Text::number($day['MinTemp'] ?? null);
            $max = Text::number($day['MaxTemp'] ?? null);
            if ($start !== null && $min !== null && $max !== null) {
                $days[] = ['datum' => $start->format('Y-m-d'), 'min' => $min, 'max' => $max]
                    + self::sky($day)
                    + ['sonnenstunden' => Text::number($day['SunshineDuration'] ?? null)];
            }
        }
        foreach ($forecast['Forecast3HoursInterval'] ?? [] as $hour) {
            $time = Clock::parse($hour['Date'] ?? null);
            $temperature = Text::number($hour['Temperature'] ?? null);
            if ($time !== null && $temperature !== null) {
                $hours[] = ['zeit' => Clock::iso($time), 'temperatur' => $temperature] + self::sky($hour);
            }
        }
        if (!self::hasSky($days)) {
            throw new UnusableAnswer('Vorhersage enthält keine Tage mit Angaben zum Wetter');
        }
        if (!self::hasSky($hours) && ($forecast['Forecast3HoursInterval'] ?? []) !== []) {
            throw new UnusableAnswer('Die Stundenwerte der Vorhersage sind nicht lesbar');
        }
        return ['tage' => $days, 'stunden' => $hours];
    }

    /** @return array{tage: list<array>, stunden: list<array>} ab heute bzw. ab jetzt */
    public function present(array $data, string $lang, DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        $named = static fn (array $entry): array => array_replace(
            $entry,
            ['beschreibung' => WeatherCodes::name($entry['code'], $lang, $entry['beschreibung'])],
        );
        return [
            'tage' => array_map($named, array_slice(array_values(array_filter(
                $data['tage'],
                static fn (array $day): bool => $day['datum'] >= $today,
            )), 0, 5)),
            // Ein Wert beschreibt die drei Stunden bis zu seinem Zeitpunkt (nur so ergeben die
            // Regenmengen die Tageswerte). Der erste nach jetzt ist also der laufende Abschnitt.
            'stunden' => array_map($named, array_values(array_filter(
                $data['stunden'],
                static fn (array $hour): bool => Clock::parse($hour['zeit']) >= $now,
            ))),
        ];
    }

    public function credit(string $lang): array
    {
        return Credits::of('opendatahub', $lang);
    }

    /** Sagt wenigstens ein Eintrag, wie das Wetter wird? Ohne Kennung zeigte die Oberfläche überall dieselbe Wolke. */
    private static function hasSky(array $entries): bool
    {
        return array_filter(array_column($entries, 'code')) !== [];
    }

    /** Felder, die Tages- und Stundenwerte gemeinsam haben */
    private static function sky(array $entry): array
    {
        $rain = Text::number($entry['PrecipitationProbability'] ?? null);
        return [
            'code' => strtolower(Text::line($entry['WeatherCode'] ?? null) ?? ''),
            'beschreibung' => Text::line($entry['WeatherDesc'] ?? null) ?? '',
            'regenProzent' => $rain === null ? null : (int) round($rain),
            'niederschlagMm' => Text::number($entry['Precipitation'] ?? null),
        ];
    }
}
