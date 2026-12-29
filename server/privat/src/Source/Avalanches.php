<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/** Lawinenvorhersage von avalanche.report (CAAML 6), je Sprache ein eigener Abruf. */
final class Avalanches extends Source
{
    private const URL = 'https://avalanche.report/bulletins/latest/EUREGIO_%s_CAAMLv6.json';

    /**
     * Mikroregionen, zu denen das Tal gehört: Ortlergruppe (Gand, Hintermartell, Zufallhütte)
     * und Ultental (Martell Dorf und die Ostseite). Die Grenze läuft mitten durchs Tal, siehe
     * regions.avalanches.org. Sind sie verschieden eingestuft, zählt die höhere Stufe, bei
     * Gleichstand die Ortlergruppe.
     */
    private const REGIONS = [
        'IT-32-BZ-14' => ['de' => 'Ortlergruppe', 'it' => 'Gruppo dell’Ortles', 'en' => 'Ortler Range'],
        'IT-32-BZ-15' => ['de' => 'Ultental', 'it' => 'Val d’Ultimo', 'en' => 'Ulten Valley'],
    ];

    /** 0 heißt ausdrücklich „nicht eingestuft“, z. B. weil kein Schnee liegt. */
    private const LEVELS = ['no_rating' => 0, 'no_snow' => 0, 'low' => 1, 'moderate' => 2, 'considerable' => 3, 'high' => 4, 'very_high' => 5];

    /** In diesen Monaten muss es einen Bericht geben. So rechnet auch die Oberfläche, siehe isWinter() in web/src/lib/weather/avalanche.ts. */
    private const WINTER = [11, 12, 1, 2, 3, 4];

    private const PROBLEMS = [
        'new_snow' => ['de' => 'Neuschnee', 'it' => 'Neve fresca', 'en' => 'New snow'],
        'wind_slab' => ['de' => 'Triebschnee', 'it' => 'Neve ventata', 'en' => 'Wind slab'],
        'persistent_weak_layers' => ['de' => 'Altschnee', 'it' => 'Strati deboli persistenti', 'en' => 'Persistent weak layers'],
        'wet_snow' => ['de' => 'Nassschnee', 'it' => 'Neve bagnata', 'en' => 'Wet snow'],
        'gliding_snow' => ['de' => 'Gleitschnee', 'it' => 'Valanghe di slittamento', 'en' => 'Gliding snow'],
        'cornices' => ['de' => 'Wechten', 'it' => 'Cornici', 'en' => 'Cornices'],
    ];

    public function __construct(private readonly string $lang)
    {
    }

    public function name(): string
    {
        return "lawinen-$this->lang";
    }

    public function ttl(): int
    {
        return 1800;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => sprintf(self::URL, $this->lang)];
    }

    /** Im Sommer gibt es keinen Bericht; das ist kein Ausfall. Ob gerade Sommer ist, prüft parse(). */
    public function acceptsMissing(): bool
    {
        return true;
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $answer = $answers[$this->name()];
        $bulletins = $answer === null ? [] : $answer['bulletins'] ?? null;
        if (!is_array($bulletins)) {
            throw new UnusableAnswer('Lawinenbericht ohne Regionen');
        }
        $isWinter = in_array((int) $now->format('n'), self::WINTER, true);
        if ($bulletins === [] && $isWinter) {
            throw new UnusableAnswer('Es gibt keinen Lawinenbericht. Das ist nur vor dem ersten und nach dem letzten des Winters in Ordnung');
        }
        $worst = null;
        foreach (self::REGIONS as $id => $names) {
            $own = array_filter($bulletins, static fn (array $bulletin): bool =>
                in_array($id, array_column($bulletin['regions'] ?? [], 'regionID'), true));
            if ($own === [] && $isWinter) {
                // Auch eine allein darf nicht fehlen: Sie könnte die mit der höheren Stufe sein.
                throw new UnusableAnswer("Im Lawinenbericht fehlt die Region $names[de]");
            }
            foreach ($own as $bulletin) {
                $report = $this->report($bulletin, $names[$this->lang]);
                if ($report !== null && $report['hoechste'] > ($worst['hoechste'] ?? 0)) {
                    $worst = $report;
                }
            }
        }
        return ['bericht' => $worst];
    }

    /** @return array|null Lawinen; null außerhalb der Saison und wenn der Bericht abgelaufen ist */
    public function present(array $data, DateTimeImmutable $now): ?array
    {
        $report = $data['bericht'];
        // Der neue Bericht erscheint, wenn der alte abläuft. Zwei Stunden Spielraum, damit
        // dazwischen keine Lücke entsteht; danach wäre er eine falsche Auskunft.
        return $report === null || Clock::parse($report['gueltigBis'])->modify('+2 hours') < $now ? null : $report;
    }

    public function credit(string $lang): array
    {
        return Credits::of('lawinen', $lang);
    }

    /** @return array|null Lawinen; null, wenn die Region ausdrücklich nicht eingestuft ist */
    private function report(array $bulletin, string $region): ?array
    {
        $levels = self::levels($bulletin['dangerRatings'] ?? []);
        $from = Clock::parse($bulletin['validTime']['startTime'] ?? null);
        $to = Clock::parse($bulletin['validTime']['endTime'] ?? null);
        if ($from === null || $to === null) {
            throw new UnusableAnswer('Im Lawinenbericht steht nicht, wie lange er gilt');
        }
        if ($levels === []) {
            return null;
        }
        $activity = $bulletin['avalancheActivity'] ?? [];
        $problems = [];
        foreach ($bulletin['avalancheProblems'] ?? [] as $problem) {
            $problems[] = self::PROBLEMS[$problem['problemType'] ?? ''][$this->lang] ?? null;
        }
        return [
            'hoechste' => max(array_column($levels, 'stufe')),
            'stufen' => $levels,
            'gebiet' => $region,
            'ueberschrift' => implode(' ', self::sentences($activity['highlights'] ?? null)) ?: null,
            'text' => implode("\n", self::sentences($activity['comment'] ?? null)) ?: null,
            'probleme' => array_values(array_unique(array_filter($problems))),
            'gueltigVon' => Clock::iso($from),
            'gueltigBis' => Clock::iso($to),
        ];
    }

    /**
     * Die Berichte entstehen aus Satzbausteinen in mehreren Sprachen. Passt einer nicht, steht im Text „(--)“,
     * mitten im Satz mit einem Komma davor, am Anfang mit einem danach. Manchmal bleibt auch nur ein Komma übrig.
     *
     * @return array<string> Absätze
     */
    private static function sentences(mixed $html): array
    {
        $gap = '/(^|[.!?] )(?:\(--\)[,.]?\s*)+(\p{L}?)|[\s,]*\(--\)/u';
        $close = static fn (array $match): string => ($match[1] ?? '') . mb_strtoupper($match[2] ?? '');
        $texts = preg_replace_callback($gap, $close, Text::paragraphs($html));
        return array_filter(array_map(trim(...), preg_replace('/,(?=[,.])/', '', $texts)));
    }

    /**
     * Gefahrenstufen nach Höhe. Im Frühjahr gilt vormittags oft eine niedrigere Stufe als
     * nachmittags; gezeigt wird die Tageshälfte mit der höheren.
     *
     * @return list<array{stufe: int, von: int|string|null, bis: int|string|null}>
     */
    private static function levels(array $ratings): array
    {
        $halves = ['earlier' => [], 'later' => []];
        // Schon eine unlesbare Stufe ist eine zu viel, sie könnte die höchste sein. Gar keine Angabe zählt ebenso.
        foreach ($ratings ?: [[]] as $rating) {
            $level = self::LEVELS[$rating['mainValue'] ?? ''] ?? throw new UnusableAnswer('Die Gefahrenstufe im Lawinenbericht ist nicht lesbar');
            if ($level === 0) {
                continue;
            }
            $entry = [
                'stufe' => $level,
                'von' => self::elevation($rating['elevation']['lowerBound'] ?? null),
                'bis' => self::elevation($rating['elevation']['upperBound'] ?? null),
            ];
            foreach (array_keys($halves) as $half) {
                if (in_array($rating['validTimePeriod'] ?? 'all_day', ['all_day', $half], true)) {
                    $halves[$half][] = $entry;
                }
            }
        }
        $highest = static fn (array $entries): int => max([0, ...array_column($entries, 'stufe')]);
        $shown = $highest($halves['earlier']) > $highest($halves['later']) ? $halves['earlier'] : $halves['later'];
        foreach (['von', 'bis'] as $bound) {
            // Nur die unterste Stufe hat keine Untergrenze und nur die oberste keine Obergrenze. Sonst
            // stünden zwei verschiedene Stufen für dieselbe Höhe da.
            if (count(array_filter(array_column($shown, $bound), is_null(...))) > 1) {
                throw new UnusableAnswer('Im Lawinenbericht steht nicht, in welcher Höhe welche Gefahrenstufe gilt');
            }
        }
        return $shown;
    }

    private static function elevation(mixed $bound): int|string|null
    {
        return $bound === 'treeline' ? 'waldgrenze' : (is_numeric($bound) ? (int) $bound : null);
    }
}
