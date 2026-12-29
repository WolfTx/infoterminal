<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/** Landeswetterbericht mit Bergwetter vom Landeswetterdienst, je Sprache ein eigener Abruf. */
final class Bulletin extends Source
{
    private const URL = 'https://api-weather.services.siag.it/api/v2/bulletinHD?format=json&lang=';

    public function __construct(private readonly string $lang)
    {
    }

    public function name(): string
    {
        return "wetter-bericht-$this->lang";
    }

    public function ttl(): int
    {
        return 1800;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => self::URL . $this->lang];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $bulletin = $answers[$this->name()];
        $issued = Clock::parse(substr($bulletin['date'] ?? '', 0, 10) . 'T' . ($bulletin['hour'] ?? ''));
        $days = $mountains = [];
        foreach (['today', 'tomorrow'] as $key) {
            $day = $bulletin[$key] ?? null;
            $title = Text::line($day['title'] ?? null);
            $text = Text::block($day['weather'] ?? null);
            if ($title !== null && $text !== null) {
                $days[substr($day['date'] ?? '', 0, 10)] = [
                    'titel' => $title,
                    'text' => $text,
                    'lage' => Text::block($day['conditions'] ?? null),
                    'temperaturen' => Text::block($day['temperatures'] ?? null),
                ];
            }
        }
        $parts = array_filter([$bulletin['mountainToday'] ?? null, $bulletin['mountainTomorrow'] ?? null]);
        foreach ($parts as $part) {
            $mountain = self::mountain($part);
            if ($mountain !== null) {
                $mountains[] = $mountain;
            }
        }
        if ($issued === null || $days === []) {
            throw new UnusableAnswer('Bericht ohne Datum oder Text');
        }
        if ($mountains === [] && $parts !== []) {
            throw new UnusableAnswer('Das Bergwetter im Bericht ist nicht lesbar');
        }
        return [
            'ausgegeben' => Clock::iso($issued),
            'tage' => $days,
            'tendenzTitel' => Text::line($bulletin['evolutionTitle'] ?? null),
            'tendenz' => Text::block($bulletin['evolution'] ?? null),
            'berge' => $mountains,
        ];
    }

    /**
     * Wählt die Teile nach ihrem Datum, nicht nach „heute“ und „morgen“ der Quelle: Nach
     * Mitternacht ist bis zum neuen Bericht am Vormittag deren „morgen“ schon heute.
     *
     * @return array{land: array|null, berge: list<array>}
     */
    public function present(array $data, DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        $day = $data['tage'][$today] ?? null;
        return [
            'land' => $day === null ? null : ['ausgegeben' => $data['ausgegeben']] + $day + [
                'tendenzTitel' => $data['tendenzTitel'],
                'tendenz' => $data['tendenz'],
            ],
            'berge' => array_values(array_filter(
                $data['berge'],
                static fn (array $mountain): bool => $mountain['datum'] >= $today,
            )),
        ];
    }

    public function credit(string $lang): array
    {
        return Credits::of('wetterdienst', $lang);
    }

    private static function mountain(array $day): ?array
    {
        $date = Clock::day(substr($day['date'] ?? '', 0, 10));
        $title = Text::line($day['title'] ?? null);
        $text = Text::block($day['weather'] ?? null);
        if ($date === null || $title === null || $text === null) {
            return null;
        }
        // Liste mit keinem, einem oder zwei Werten: [], [1200] oder [800, 1200]
        $snow = array_filter(array_map(Text::number(...), $day['snowLimit'] ?? []), 'is_float');
        return [
            'datum' => $date,
            'titel' => $title,
            'text' => $text,
            'temp1000' => Text::number($day['temp1000'] ?? null),
            'temp2000' => Text::number($day['temp2000'] ?? null),
            'temp3000' => Text::number($day['temp3000'] ?? null),
            'temp4000' => Text::number($day['temp4000'] ?? null),
            'nullgrad' => Text::number($day['zeroLimit'] ?? null),
            'schneefallgrenze' => $snow === [] ? null : ['von' => min($snow), 'bis' => max($snow)],
            'wind' => Text::line($day['wind']['description'] ?? null),
            'sonnenaufgang' => Text::time($day['sunRise'] ?? null),
            'sonnenuntergang' => Text::time($day['sunSet'] ?? null),
        ];
    }
}
