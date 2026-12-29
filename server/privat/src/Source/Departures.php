<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/**
 * Nächste Abfahrten einer Haltestelle aus der Fahrplanauskunft des Landes (EFA).
 *
 * Für Englisch werden die deutschen Daten benutzt: Die Quelle liefert dort italienische Namen
 * und keine Meldungen, während die englischen Inhalte des Terminals deutsche Ortsnamen tragen,
 * bis auf zwei Städte (ENGLISH).
 */
final class Departures extends Source
{
    private const URL = 'https://efa.sta.bz.it/apb/XML_DM_REQUEST?outputFormat=rapidJSON&type_dm=stop'
        . '&mode=direct&useRealtime=1&limit=12&name_dm=%s&language=%s';

    /** Verkehrsmittel-Klassen der EFA; alles übrige fährt auf der Straße, auch der Ersatzbus (17). */
    private const TRAINS = [0, 1, 2, 3, 4, 13, 14, 15, 16, 18];
    private const CABLE_CAR = 8;

    /**
     * Haltestellen, an denen dieselbe Fahrt zweimal hält, und wohin sie dazwischen fährt: In Gand
     * biegen einzelne Talbusse erst hinauf nach Martell Dorf ab, kommen sieben Minuten später
     * zurück und fahren dann weiter. Die Quelle nennt beide Male das Endziel, am Bildschirm stünde
     * es also zweimal mit verschiedenen Zeiten. Beide Halte braucht aber jemand: Ins Dorf fährt
     * man mit dem ersten, zum Endziel mit dem zweiten.
     */
    private const LOOPS = [
        'it:22021:3398' => ['de' => 'Martell Dorf', 'it' => 'Martello Paese'],
    ];
    private const LOOP_WITHIN = 3600;

    /**
     * So viele Sekunden vor dem Fahrplan fährt höchstens etwas ab. Mitunter nennt die Quelle für einen Zug an
     * mehreren Bahnhöfen dieselbe Minute, eine Viertelstunde zu früh. Wer das liest, geht gar nicht mehr hin.
     */
    private const EARLY = 300;

    /**
     * Haltestellen, an denen das Endziel einer Linie allein in die Irre führt: Wer von Gand zum Zug
     * will, sucht „Goldrain“ und ließe den Bus nach Schlanders vorbeifahren, obwohl er am Bahnhof
     * Goldrain hält.
     */
    private const VIA = [
        'it:22021:3398' => ['262 Schlanders' => 'Schlanders über Goldrain', '262 Silandro' => 'Silandro via Coldrano'],
    ];

    /** Dasselbe Ziel nennt die Quelle einmal mit, einmal ohne das Tal. Mit ihm erkennt es auch, wer in Goldrain umsteigt. */
    private const ONE_NAME = [
        'Enzianhütte' => 'Martell, Enzianhütte', 'Martell - Enzianhütte' => 'Martell, Enzianhütte',
        'Rifugio Genziana' => 'Martello, Rifugio Genziana', 'Martello - Rifugio Genziana' => 'Martello, Rifugio Genziana',
    ];

    /** So nennen auch die englischen Inhalte diese Städte; alle übrigen Orte bleiben deutsch. Das „über“ stammt aus VIA. */
    private const ENGLISH = ['/\bMeran\b/u' => 'Merano', '/\bBozen\b/u' => 'Bolzano', '/ über /u' => ' via '];

    /** Sprache der Abfrage */
    private readonly string $queried;

    /**
     * @param string $stop Kennung der Haltestelle in den Inhalten, z. B. "gand"
     * @param string $efa Kennung in der Fahrplanauskunft, z. B. "it:22021:3398"
     */
    public function __construct(
        private readonly string $stop,
        private readonly string $efa,
        private readonly string $lang,
    ) {
        $this->queried = $lang === 'it' ? 'it' : 'de';
    }

    public function name(): string
    {
        return "abfahrten-$this->stop-$this->queried";
    }

    public function ttl(): int
    {
        return 60;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => sprintf(self::URL, rawurlencode($this->efa), $this->queried)];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $answer = $answers[$this->name()];
        $stop = $answer['locations'][0] ?? throw new UnusableAnswer('Haltestelle nicht gefunden');
        $departures = $notes = [];
        $events = $answer['stopEvents'] ?? [];
        $detour = self::LOOPS[$this->efa][$this->queried] ?? null;
        foreach ($events as $event) {
            $departure = self::departure($event);
            if ($departure === null) {
                continue;
            }
            $departure['ziel'] = $detour !== null && self::comesBack($event, $events)
                ? $detour
                : self::VIA[$this->efa]["$departure[linie] $departure[ziel]"] ?? $departure['ziel'];
            // Ein Verstärkerbus steht doppelt da: gleiche Linie, Zeit und Richtung. Für den Gast ist
            // das eine Abfahrt, und sie fällt nur aus, wenn beide ausfallen.
            $key = "$departure[geplant] $departure[linie] $departure[ziel]";
            if (!isset($departures[$key]) || $departures[$key]['faelltAus']) {
                $departures[$key] = $departure;
            }
            foreach ($event['infos'] ?? [] as $info) {
                foreach ($info['infoLinks'] ?? [] as $link) {
                    // Die Langfassung füllt einen Bildschirm, duzt und besteht zur Hälfte aus Links.
                    $notes[] = Text::line($link['smsText'] ?? null)
                        ?? Text::line($link['wapText'] ?? null)
                        ?? Text::line($link['title'] ?? null);
                }
            }
        }
        if ($departures === []) {
            // Nach der letzten Fahrt nennt die Quelle die ersten des nächsten Tages. Keine einzige heißt
            // also nie „heute fährt nichts mehr“.
            throw new UnusableAnswer('Die Antwort enthält keine lesbare Abfahrt');
        }
        return [
            'name' => self::stopName($stop),
            'abfahrten' => array_values($departures),
            'meldungen' => array_values(array_unique(array_filter($notes))),
        ];
    }

    /** @return array Abfahrten nach web/src/lib/types.ts, ohne solche, die über eine Minute vorbei sind */
    public function present(array $data, DateTimeImmutable $now): array
    {
        $since = $now->modify('-60 seconds');
        $departures = array_values(array_filter(
            $data['abfahrten'],
            static fn (array $departure): bool => Clock::parse($departure['erwartet']) >= $since,
        ));
        if ($this->lang === 'en') {
            $departures = array_map(static fn (array $departure): array => array_replace($departure, [
                'ziel' => preg_replace(array_keys(self::ENGLISH), self::ENGLISH, $departure['ziel']),
            ]), $departures);
        }
        return [
            'halt' => $this->stop,
            'name' => $data['name'],
            'abfahrten' => $departures,
            'meldungen' => $data['meldungen'],
        ];
    }

    public function credit(string $lang): array
    {
        return Credits::of('mobilitaet', $lang);
    }

    private static function departure(array $event): ?array
    {
        $planned = Clock::parse($event['departureTimePlanned'] ?? null);
        $estimated = Clock::parse($event['departureTimeEstimated'] ?? null);
        $line = $event['transportation'] ?? [];
        // Bei Zügen ist "number" die Zugnummer (7026); auf dem Fahrplan steht die Linie (250).
        $number = Text::line($line['disassembledName'] ?? null) ?? Text::line($line['number'] ?? null);
        $destination = Text::line($line['destination']['name'] ?? null);
        if ($planned === null || $number === null || $destination === null) {
            return null;
        }
        $live = ($event['isRealtimeControlled'] ?? false) === true && $estimated !== null
            && $planned->getTimestamp() - $estimated->getTimestamp() <= self::EARLY;
        $expected = $live ? $estimated : $planned;
        $class = $line['product']['class'] ?? null;
        return [
            'linie' => $number,
            'art' => match (true) {
                in_array($class, self::TRAINS, true) => 'bahn',
                $class === self::CABLE_CAR => 'seilbahn',
                default => 'bus',
            },
            'ziel' => self::ONE_NAME[$destination] ?? $destination,
            'geplant' => Clock::iso($planned),
            'erwartet' => Clock::iso($expected),
            // Abgerundet auf ganze Minuten wie die Uhrzeiten selbst: 11:24:18 gilt als 11:24.
            'verspaetung' => (int) floor(($expected->getTimestamp() - $planned->getTimestamp()) / 60),
            'echtzeit' => $live,
            'faelltAus' => self::isCancelled($event),
            // Nur bei Zügen ein Bahnsteig; bei Bussen steht im Feld "platform" eine interne Nummer.
            'steig' => Text::line($event['location']['properties']['platformName'] ?? null),
        ];
    }

    /** Hält dieselbe Fahrt kurz darauf noch einmal an dieser Haltestelle? */
    private static function comesBack(array $event, array $events): bool
    {
        $trip = self::trip($event);
        $planned = Clock::parse($event['departureTimePlanned'] ?? null)?->getTimestamp();
        if ($trip === null || $planned === null) {
            return false;
        }
        foreach ($events as $other) {
            $later = Clock::parse($other['departureTimePlanned'] ?? null)?->getTimestamp() ?? 0;
            // Die Nummer der Fahrt gilt jeden Tag aufs Neue, daher die Grenze.
            if (self::trip($other) === $trip && $later > $planned && $later - $planned <= self::LOOP_WITHIN) {
                return true;
            }
        }
        return false;
    }

    private static function trip(array $event): ?string
    {
        $line = $event['transportation']['id'] ?? null;
        $trip = $event['transportation']['properties']['tripCode'] ?? null;
        return $line === null || $trip === null ? null : "$line $trip";
    }

    private static function isCancelled(array $event): bool
    {
        // ARRIVAL_CANCELLED heißt nur, dass man hier nicht aussteigen kann.
        return ($event['isCancelled'] ?? false) === true
            || array_intersect(['TRIP_CANCELLED', 'DEPARTURE_CANCELLED'], (array) ($event['realtimeStatus'] ?? [])) !== [];
    }

    /** „Bahnhof Goldrain“, aber „Martell, Gand“ */
    private static function stopName(array $stop): string
    {
        $name = Text::line($stop['disassembledName'] ?? null);
        $place = Text::line(preg_replace('/\s*\(.*$/', '', $stop['parent']['name'] ?? ''));
        if ($name === null || $place === null) {
            return Text::line($stop['name'] ?? null) ?? '';
        }
        return str_contains($name, $place) ? $name : "$place, $name";
    }
}
