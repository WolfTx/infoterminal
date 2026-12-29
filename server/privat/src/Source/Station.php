<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/** Messstation Hintermartell (1720 m), aktuelle Messwerte aus dem Open Data Hub. */
final class Station extends Source
{
    private const URL = 'https://tourism.api.opendatahub.com/v1/Weather/Realtime/1302?language=de';

    private const NAMES = ['de' => 'Hintermartell', 'it' => 'Alta Val Martello', 'en' => 'Hintermartell'];

    /** Messwerte, die älter sind (Stunden), sagen nichts mehr über „jetzt“. */
    private const MAX_AGE = 3;

    /** Die Quelle nennt Himmelsrichtungen englisch, in allen Sprachen: E ist Osten, W ist Westen. */
    private const DIRECTIONS = ['de' => ['E' => 'O'], 'it' => ['W' => 'O'], 'en' => []];

    public function name(): string
    {
        return 'wetter-station';
    }

    public function ttl(): int
    {
        return 600;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => self::URL];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $station = $answers[$this->name()];
        $measured = Clock::parse($station['lastUpdated'] ?? null); // Ortszeit ohne Zusatz
        if ($measured === null) {
            throw new UnusableAnswer('Messwerte ohne Zeitangabe');
        }
        // Fehlende Messwerte liefert die Quelle als "--"; Text::number() macht daraus null.
        $values = [
            'temperatur' => Text::number($station['t'] ?? null),
            'feuchte' => Text::number($station['rh'] ?? null),
            'windKmh' => Text::number($station['ff'] ?? null),
            'boeenKmh' => Text::number($station['wMax'] ?? null),
            'windRichtung' => preg_match('/^(?=.)[NS]?[EW]?$/D', $station['dd'] ?? '') ? $station['dd'] : null,
            'niederschlagMm' => Text::number($station['n'] ?? null),
            'schneehoeheCm' => Text::number($station['hs'] ?? null),
        ];
        if (array_filter($values, static fn (float|string|null $value): bool => $value !== null) === []) {
            throw new UnusableAnswer('Die Station liefert keinen einzigen Messwert');
        }
        return ['hoehe' => (int) (Text::number($station['altitude'] ?? null) ?? 1720), 'gemessen' => Clock::iso($measured)] + $values;
    }

    /** @return array|null WetterJetzt; null, wenn die letzte Messung zu lange her ist */
    public function present(array $data, string $lang, DateTimeImmutable $now): ?array
    {
        if (new DateTimeImmutable($data['gemessen']) < $now->modify('-' . self::MAX_AGE . ' hours')) {
            return null;
        }
        $wind = $data['windRichtung'];
        return ['station' => self::NAMES[$lang]]
            + array_replace($data, ['windRichtung' => $wind === null ? null : strtr($wind, self::DIRECTIONS[$lang])]);
    }

    public function credit(string $lang): array
    {
        return Credits::of('opendatahub', $lang);
    }
}
