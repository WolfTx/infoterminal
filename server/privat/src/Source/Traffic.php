<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/**
 * Verkehrsmeldungen der Landesverkehrsmeldezentrale, eine Datei für das ganze Land.
 *
 * Laut Felddokumentation des Dienstes (August 2026) gilt:
 * - "messageStatus": 1 heißt nur „soeben aktualisiert“. Beide Baustellen im Martelltal hatten
 *   am 23.12.2026 den Wert 0; als Filter taugt das Feld also nicht, es zählen nur die Daten.
 * - "publishDateTime" ist der Zeitpunkt der Datei, nicht der Meldung. Wann eine Meldung
 *   entstand, ist nicht zu erfahren, deshalb bleibt "gemeldet" leer.
 * - Texte gibt es auf Deutsch und Italienisch; Englisch bekommt den deutschen.
 */
final class Traffic extends Source
{
    private const URL = 'https://static-verkehr.provinz.bz.it/publications/traffic/traffic.json';

    private const AREAS = ['martell', 'vinschgau', 'paesse', 'weitere'];

    private const ZONE_VINSCHGAU = '2';

    // messageTypeId
    private const PASSES = '8';
    private const TRANSPORT = '10';
    private const ROADWORKS = '12';
    private const CYCLE_ROUTES = '13';

    /** messageGradId → Schwere in der Schnittstelle: Sperre, Behinderung, frei befahrbar */
    private const GRADES = ['3' => 3, '4' => 2, '5' => 1];

    /**
     * Fehlt eines dieser Felder in allen Meldungen, hat die Quelle ihren Aufbau geändert. Eine Sperre ab
     * nächster Woche gälte dann schon heute, ein Radweg als Straße, und beim Vinschgau stünde „Keine Meldung“.
     */
    private const ESSENTIAL = ['beginDate' => 'ab wann sie gilt', 'messageTypeId' => 'was sie betrifft', 'messageZoneId' => 'wo sie gilt'];

    /** Pässe, über die man von Martell aus ausflugsweise fährt. Die Dolomitenpässe zählen zu „weitere“. */
    private const NEAR_PASSES = '~Stilfser ?joch|Umbrail|Ofenpass|Reschenpass|Gampen(pass|joch)|Timmelsjoch|Jaufenpass|Penser ?joch|Passstraßen~iu';

    /** So steht in den Texten, dass jemand nicht durchkommt: gesperrt, Wintersperre, chiuso, chiusura. */
    private const CLOSED = '~sperr|geschlossen|unterbrochen|chius|interrott~iu';

    /** So heißt es bei Pässen, auf denen nichts zu melden ist. */
    private const NOTHING = ['Keine Beschränkungen.', 'Nessuna limitazione.'];

    public function name(): string
    {
        return 'verkehr';
    }

    public function ttl(): int
    {
        return 300;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => self::URL];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $items = $answers[$this->name()];
        // Irgendwo im Land ist immer etwas gesperrt: Eine leere Liste heißt nicht „freie Fahrt“.
        if (!array_is_list($items) || $items === []) {
            throw new UnusableAnswer('Antwort ist leer oder keine Liste von Meldungen');
        }
        self::requireMeaning($items);
        $messages = $known = [];
        foreach ($items as $item) {
            $text = Text::block(($item['placeDe'] ?? '') . "\n" . ($item['descriptionDe'] ?? ''));
            $textIt = Text::block(($item['placeIt'] ?? '') . "\n" . ($item['descriptionIt'] ?? ''));
            if ($text === null && $textIt === null) {
                continue;
            }
            $area = self::area($item);
            $kind = self::kind($item, $area);
            $message = [
                'gebiet' => $area,
                'art' => $kind,
                'schwere' => $kind === 'info' ? 1 : self::GRADES[$item['messageGradId'] ?? ''] ?? 1,
                'strasse' => ['de' => self::road($item, 'De'), 'it' => self::road($item, 'It')],
                'text' => ['de' => $text ?? $textIt, 'it' => $textIt ?? $text],
                'von' => Clock::day($item['beginDate'] ?? null),
                'bis' => Clock::day($item['endDate'] ?? null),
                'gemeldet' => null,
                'lat' => Text::number($item['Y'] ?? null),
                'lon' => Text::number($item['X'] ?? null),
            ];
            // Allgemeine Hinweise stehen oft zweimal da: unter „Aktuelle Lage“ und unter „Pässe“.
            $content = "{$message['strasse']['de']} {$message['text']['de']} {$message['von']}";
            if (isset($known[$content])) {
                continue;
            }
            $known[$content] = true;
            // Die Oberfläche braucht eindeutige Kennungen, was immer die Quelle liefert.
            $number = Text::line($item['messageId'] ?? null) ?? 'ohne';
            for ($id = $number, $count = 2; isset($messages[$id]); $count++) {
                $id = "$number-$count";
            }
            $messages[$id] = ['id' => $id] + $message;
        }
        if ($messages === []) {
            throw new UnusableAnswer('Keine Verkehrsmeldung enthält einen Text');
        }
        return ['meldungen' => array_values($messages)];
    }

    /** @return list<array> Verkehrsmeldung[] nach web/src/lib/types.ts, nur solche, die heute gelten und Gäste angehen */
    public function present(array $data, string $lang, DateTimeImmutable $now): array
    {
        $today = $now->format('Y-m-d');
        $textLang = $lang === 'it' ? 'it' : 'de';
        $messages = array_filter(
            $data['meldungen'],
            static fn (array $message): bool => ($message['von'] ?? $today) <= $today && ($message['bis'] ?? $today) >= $today
                && self::concernsGuests($message, $now),
        );
        // Nach Gebiet, darin das Schlimmste zuerst, darin das Neueste.
        usort($messages, static fn (array $a, array $b): int =>
            [array_search($a['gebiet'], self::AREAS, true), -$a['schwere'], $b['von'] ?? '']
            <=> [array_search($b['gebiet'], self::AREAS, true), -$b['schwere'], $a['von'] ?? '']);
        return array_map(static fn (array $message): array => array_replace($message, [
            'strasse' => $message['strasse'][$textLang],
            'text' => $message['text'][$textLang],
        ]), $messages);
    }

    public function credit(string $lang): array
    {
        return Credits::of('verkehr', $lang);
    }

    /**
     * Lässt nur Meldungen durch, aus denen hervorgeht, was sie bedeuten.
     *
     * @throws UnusableAnswer
     */
    private static function requireMeaning(array $items): void
    {
        $unknown = array_filter($items, static fn (array $item): bool => !isset(self::GRADES[$item['messageGradId'] ?? '']));
        if (count($unknown) === count($items)) {
            throw new UnusableAnswer('Keine Verkehrsmeldung sagt, ob gesperrt ist (Feld messageGradId)');
        }
        if ($unknown !== []) {
            // Einzelne gelten als Hinweis. Kommt eine neue Stufe dazu, soll sie aber jemand bemerken.
            error_log('Infoterminal: Verkehrsmeldungen mit unbekanntem messageGradId: ' . implode(', ', array_unique(
                array_map(static fn (array $item): string => (string) ($item['messageGradId'] ?? 'fehlt'), $unknown),
            )));
        }
        foreach (self::ESSENTIAL as $field => $what) {
            if (array_filter(array_column($items, $field)) === []) {
                throw new UnusableAnswer("Keine Verkehrsmeldung sagt, $what (Feld $field)");
            }
        }
    }

    /**
     * Drei Arten von Meldungen gehen keinen Gast etwas an und stehen das ganze Jahr zwischen den anderen.
     * Sie sind eng gefasst, denn eine Meldung zu viel ist besser als eine Sperre zu wenig: Wo irgendetwas
     * gesperrt ist, bleibt die Meldung. Dafür zählen beide Sprachen, die Texte sagen nicht immer dasselbe.
     */
    private static function concernsGuests(array $message, DateTimeImmutable $now): bool
    {
        $isLasting = $message['bis'] === null && ($message['von'] ?? $now->format('Y-m-d')) < $now->modify('-2 years')->format('Y-m-d');
        return match (true) {
            preg_match(self::CLOSED, implode("\n", $message['text'])) === 1 => true,
            // Sonst stünde die Brennerautobahn an jedem Feiertag, an dem in Österreich keine Lastwagen fahren, als gesperrt da.
            self::isAboutLorries($message['text']['de']) => false,
            $message['schwere'] === 3 => true,
            array_diff($message['text'], self::NOTHING) === [] => false,
            // Ohne Ende und seit Jahren unverändert: keine Meldung, sondern eine Regel wie „über 12 m Länge
            // verboten“. Die ältesten sind von 2011.
            default => !$isLasting,
        };
    }

    /** Fahrverbot nur für Lastwagen: Jeder Satz handelt von ihnen, und andere Fahrzeuge kommen nicht vor. */
    private static function isAboutLorries(string $text): bool
    {
        return preg_match('~\bFahrverbot (nur )?für (Lkw|Sattelschlepper)\b~iu', $text) === 1
            && preg_match('~\b(Pkw|Autos?|Bus|Busse|Fahrzeuge|Motorräder|Wohn\w+)\b~iu', $text) === 0
            && preg_grep('~\b(Lkw|Sattelschlepper)\b~u', preg_split('~(?<=\.)\s+~', $text), PREG_GREP_INVERT) === [];
    }

    private static function area(array $item): string
    {
        $type = $item['messageTypeId'] ?? '';
        $inVinschgau = ($item['messageZoneId'] ?? '') === self::ZONE_VINSCHGAU;
        $words = ($item['messageStreetInternetDescDe'] ?? '') . ' ' . ($item['placeDe'] ?? '');
        return match (true) {
            preg_match('~^LS/SP\s*2$~', trim($item['messageStreetNr'] ?? '')) === 1,
            str_contains($words, 'Martell'),
            $inVinschgau && self::isInValley($item) => 'martell',
            $type === self::PASSES && $inVinschgau => 'paesse',
            // Straßen heißen oft nach dem Pass, zu dem sie führen: Eine Baustelle an der
            // „Mendelpass“-Straße bei Bozen sagt nichts über den Pass.
            !in_array($type, [self::ROADWORKS, self::CYCLE_ROUTES], true) && preg_match(self::NEAR_PASSES, $words) === 1 => 'paesse',
            $inVinschgau,
            $type === self::TRANSPORT && str_contains($words, 'Vinschg') => 'vinschgau', // Vinschger Bahn
            default => 'weitere',
        };
    }

    /** Rechteck um das Martelltal südlich von Morter; westlich und östlich davon gibt es keine Straßen. */
    private static function isInValley(array $item): bool
    {
        $lat = Text::number($item['Y'] ?? null);
        $lon = Text::number($item['X'] ?? null);
        return $lat > 46.44 && $lat < 46.595 && $lon > 10.65 && $lon < 10.82;
    }

    private static function kind(array $item, string $area): string
    {
        $type = $item['messageTypeId'] ?? '';
        $subtype = $item['subTycodeValue'] ?? '';
        return match (true) {
            // Zuerst: „Radroute gesperrt“ soll niemand für eine gesperrte Straße halten.
            $type === self::CYCLE_ROUTES => 'radweg',
            $subtype === 'SCHNEEFALL' => 'wetter',
            $area === 'paesse', $type === self::PASSES => 'pass',
            $subtype === 'BAUSTELLE' => 'baustelle',
            $subtype === 'VERANSTALTUNG' => 'veranstaltung',
            in_array($subtype, ['INFORMATION', 'VORSICHT', 'FREI BEFAHRBAR'], true) => 'info',
            ($item['messageGradId'] ?? '') === '3' => 'sperre',
            default => 'behinderung',
        };
    }

    /** „LS 2 Martelltal“ bzw. „SP 2 Val Martello“; in der Quelle steht „LS/SP2“. */
    private static function road(array $item, string $suffix): string
    {
        $number = Text::line($item['messageStreetNr'] ?? null) ?? '';
        $number = preg_replace(
            ['~^LS/SP\s*~', '~^SS\s*~', '~(\d)bis$~i'],
            [$suffix === 'It' ? 'SP ' : 'LS ', 'SS ', '$1 bis'],
            $number,
        );
        $name = Text::line($item["messageStreetInternetDesc$suffix"] ?? null)
            ?? Text::line($item["messageZoneDesc$suffix"] ?? null) ?? '';
        return trim($number . ' ' . rtrim($name, ': '));
    }
}
