<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Http\Request;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Text;

/**
 * Veranstaltungen rund um das Haus aus dem Open Data Hub.
 *
 * Gefragt wird zweimal: nach allem im Umkreis, das in den nächsten Wochen stattfindet, und nach dem ganzen
 * Kalender des Tourismusvereins Latsch-Martell, auch weit voraus. Aus dem eigenen Tal ist auch das Fest im Juni
 * interessant, von vierzig Kilometern weiter wären es Hunderte Einträge, die niemand mehr überblickt.
 *
 * Die offenen Daten sind gekürzt ("Reduced"): Titel, Termine und Ort sind da, Beschreibung,
 * Treffpunkt, Preis und Veranstalter fehlen. Sie werden trotzdem gelesen, damit sie
 * erscheinen, sobald sie freigegeben sind.
 */
final class RegionEvents extends Source
{
    public const FORMAT = 4;

    /** So weit (Kilometer Luftlinie) reicht der Kalender. Enger stellt ihn der Gast (web/src/lib/radius.svelte.ts). */
    public const RADIUS = 40;

    /** Nur die Felder, die parse() liest: Ganz wäre jede Seite mehr als doppelt so groß. */
    private const URL = 'https://tourism.api.opendatahub.com/v1/Event'
        . '?%s&sort=upcoming&odhactive=true&removenullvalues=true&pagesize=100&begindate=%s&pagenumber=%d'
        . '&fields=Id,Detail,EventDate,EventAdditionalInfos,EventPrice,EventUrls,ContactInfos,OrganizerInfos,LocationInfo,Latitude,Longitude';

    /** Kennung des Tourismusvereins Latsch-Martell */
    private const TOURIST_AREA = 'locfilter=tvs522822B051CA11D18F1400A02427D15E';

    /** So viele Tage voraus reicht der Umkreis */
    private const AHEAD = 30;

    /** Schutz vor einer Quelle, die immer noch eine Seite nennt. Am 30.12.2026 waren es für den Umkreis drei, für das Tal eine. */
    private const MAX_PAGES = 8;

    /** So nah (Meter) an einem bekannten Ort findet eine Veranstaltung dort statt. */
    private const AT_PLACE = 100;

    /** Englische Texte der Quelle nennen die Orte meist italienisch; hier heißen sie wie auf den übrigen englischen Seiten. */
    private const ENGLISH = [
        '/\b(Val Martello|Martelltal)( Valley)?\b/u' => 'Martell Valley', '/\bMartello\b/u' => 'Martell',
        '/\bLaces\b/u' => 'Latsch', '/\bColdrano\b/u' => 'Goldrain', '/\bTarres\b/u' => 'Tarsch',
        '/\bSilandro\b/u' => 'Schlanders', '/\bGlorenza\b/u' => 'Glurns', '/\bMalles\b/u' => 'Mals', '/\bNaturno\b/u' => 'Naturns',
        '/\bPrato allo Stelvio\b/u' => 'Prad', '/\bLagundo\b/u' => 'Algund',
    ];

    /** Nur die beiden Städte heißen auf den englischen Seiten italienisch, wie im Reiseführer. */
    private const ENGLISH_TOWNS = ['Meran' => 'Merano', 'Bozen' => 'Bolzano'];

    /** Dieselbe Veranstaltung gibt es auf mysuedtirol.info in jeder Sprache, auch wenn die Quelle nur eine davon nennt. */
    private const STATE_PAGES = ['de' => 'de/veranstaltungen', 'it' => 'it/eventi', 'en' => 'en/events'];

    /** Seine kurzen Adressen latsch-martell.it und laces-martello.it führen beide auf die deutsche Seite. */
    private const TOURIST_OFFICE = [
        'it' => 'https://www.venosta.net/it/laces-val-martello.html',
        'en' => 'https://www.vinschgau.net/en/laces-val-martello.html',
    ];

    /** Das Haus, von dem aus gemessen wird. Die Vorgabe gilt nur, solange die Inhalte noch nicht gebaut sind. */
    public function __construct(private readonly float $lat = 46.5547, private readonly float $lon = 10.7814)
    {
    }

    public function name(): string
    {
        return 'veranstaltungen';
    }

    public function ttl(): int
    {
        return 3600;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return ['veranstaltungen-1' => $this->query('veranstaltungen', 1, $now), 'umkreis-1' => $this->query('umkreis', 1, $now)];
    }

    public function followUps(array $answers, DateTimeImmutable $now): array
    {
        $more = [];
        foreach (['veranstaltungen', 'umkreis'] as $list) {
            $pages = min((int) ($answers["$list-1"]['TotalPages'] ?? 1), self::MAX_PAGES);
            for ($page = 2; $page <= $pages; $page++) {
                $more["$list-$page"] = $this->query($list, $page, $now);
            }
        }
        return $more;
    }

    private function query(string $list, int $page, DateTimeImmutable $now): string
    {
        $today = $now->format('Y-m-d');
        $where = $list === 'veranstaltungen'
            ? self::TOURIST_AREA
            : sprintf('latitude=%.4F&longitude=%.4F&radius=%d&enddate=%s', $this->lat, $this->lon, self::RADIUS * 1000, Clock::shiftDay($today, self::AHEAD));
        return sprintf(self::URL, $where, $today, $page);
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $events = [];
        $entries = $readable = [];
        $today = $now->format('Y-m-d');
        foreach ($answers as $name => $page) {
            $list = strstr($name, '-', true);
            foreach ($page['Items'] ?? throw new UnusableAnswer('Antwort ohne Liste') as $item) {
                $id = strtolower(Text::line($item['Id'] ?? null) ?? '');
                $all = self::dates($item['EventDate'] ?? [], $today);
                $dates = self::from($today, $all);
                $texts = array_filter(array_combine(
                    Request::LANGS,
                    array_map(static fn (string $lang): ?array => self::texts($item, $lang), Request::LANGS),
                ));
                $entries[$list] = true;
                if ($id !== '' && $texts !== [] && self::isDated($item)) {
                    $readable[$list] = true;
                }
                if ($id !== '' && $dates !== [] && $texts !== []) {
                    // Nach Kennung, weil das Tal in beiden Listen vorkommt und ein Eintrag beim Blättern auf zwei Seiten geraten kann.
                    $events[$id] = [
                        'termine' => $dates,
                        'reihen' => self::runs($all),
                        'lat' => Text::number($item['Latitude'] ?? null) ?: null,
                        'lon' => Text::number($item['Longitude'] ?? null) ?: null,
                        'texte' => $texts,
                    ];
                }
            }
        }
        // Eine leere Liste kann es außerhalb der Saison wirklich geben. Jede zählt für sich, sonst fehlte das eigene
        // Tal, ohne dass es jemand merkt.
        if (array_diff_key($entries, $readable) !== []) {
            throw new UnusableAnswer('Keine der Veranstaltungen ist lesbar');
        }
        return ['veranstaltungen' => self::shorten(self::inGerman($events))];
    }

    /**
     * @param int $max so viele künftige Termine je Veranstaltung
     * @param list<array{name: array<string, string>, lat: float, lon: float}> $places bekannte Orte aus dem Catalog
     * @return list<array> Veranstaltung[] nach web/src/lib/types.ts
     */
    public function present(array $data, string $lang, DateTimeImmutable $now, int $max, array $places = []): array
    {
        $today = $now->format('Y-m-d');
        $events = [];
        foreach ($data['veranstaltungen'] as $event) {
            $dates = self::from($today, $event['termine']);
            if ($dates !== []) {
                $next = $dates[0]['datum'];
                $run = array_filter($event['reihen'], static fn (array $run): bool => $run['von'] <= $next && $run['bis'] >= $next);
                $events[] = [
                    'id' => $event['id'],
                    'herkunft' => 'region',
                    'termine' => array_slice($dates, 0, $max),
                    'termineBis' => count($dates) > $max ? max(array_map(self::lastDay(...), $dates)) : null,
                    'reihe' => array_values($run)[0] ?? null,
                    'lat' => $event['lat'],
                    'lon' => $event['lon'],
                    'entfernung' => $event['lat'] === null || $event['lon'] === null ? null : (int) round(self::away($event, $this->lat, $this->lon) / 1000),
                ] + self::located($event, $lang, $places);
            }
        }
        return $events;
    }

    public function credit(string $lang): array
    {
        return Credits::of('opendatahub', $lang);
    }

    /**
     * Die Texte einer Sprache, dazu der Ort, wenn die Quelle keinen nennt. Oft verraten ihn die Koordinaten:
     * „Waldberg“ heißt nur der Ortsteil, los geht es beim Hotel Waldheim. Liegt dort nichts Bekanntes, bleibt
     * der Ortsteil.
     */
    private static function located(array $event, string $lang, array $places): array
    {
        ['ortsteil' => $district] = $texts = $event['texte'][$lang];
        unset($texts['ortsteil']);
        $texts['ort'] ??= self::nearest($event, $places)[$lang] ?? $district;
        // „Biathlonzentrum Martell, Martell“ nennt die Gemeinde zweimal.
        if ($texts['gemeinde'] !== null && preg_match('/\b' . preg_quote($texts['gemeinde'], '/') . '\b/u', $texts['ort'] ?? '')) {
            $texts['gemeinde'] = null;
        }
        return $texts;
    }

    /** @return array<string, string>|null Name je Sprache des bekannten Orts, an dem die Veranstaltung liegt */
    private static function nearest(array $event, array $places): ?array
    {
        $name = null;
        $best = self::AT_PLACE;
        foreach ($event['lat'] === null || $event['lon'] === null ? [] : $places as $place) {
            $away = self::away($event, $place['lat'], $place['lon']);
            if ($away <= $best) {
                [$name, $best] = [$place['name'], $away];
            }
        }
        return $name;
    }

    /** Meter Luftlinie; so nah beieinander darf die Erde eben sein */
    private static function away(array $event, float $lat, float $lon): float
    {
        return 111_195 * hypot($event['lat'] - $lat, ($event['lon'] - $lon) * cos(deg2rad($event['lat'])));
    }

    /**
     * Bildet aus EventDate die einzelnen Termine, aufsteigend, auch die vergangenen.
     *
     * Derselbe Tag kommt oft doppelt vor, einmal davon mit Zusatzangaben; ist einer der beiden
     * abgesagt, gilt der Termin als abgesagt.
     *
     * @return list<array{datum: string, von: string|null, bis: string|null, bisDatum: string|null}>
     */
    private static function dates(array $entries, string $today): array
    {
        $dates = $cancelled = [];
        foreach ($entries as $entry) {
            $from = self::day($entry, 'From');
            $to = self::day($entry, 'To') ?? $from;
            if ($from === null || ($entry['Active'] ?? true) === false) {
                continue;
            }
            [$start, $end] = self::hours($entry);
            foreach (self::days($entry, $from, $to, $today) as $day => $until) {
                $key = "$day $start";
                $dates[$key] = ['datum' => $day, 'von' => $start, 'bis' => $end, 'bisDatum' => $until];
                if (($entry['Cancelled'] ?? '0') === '1' || ($entry['IsCancelled'] ?? false) === true) {
                    $cancelled[$key] = true;
                }
            }
        }
        $dates = array_diff_key($dates, $cancelled);
        ksort($dates);
        return array_values($dates);
    }

    /**
     * Steht da, an welchem Tag und um wie viel Uhr? Das gilt auch, wenn der Termin vorbei oder abgesagt ist.
     * Ganztägiges trägt 00:00 als Beginn; ganz ohne das Feld stünde bei allem „ganztägig“.
     */
    private static function isDated(array $item): bool
    {
        return array_filter($item['EventDate'] ?? [], static fn (array $entry): bool =>
            self::day($entry, 'From') !== null && array_key_exists('Begin', $entry)) !== [];
    }

    private static function day(array $entry, string $field): ?string
    {
        return Clock::day(substr($entry[$field] ?? '', 0, 10));
    }

    /** Termine, die an diesem Tag noch nicht vorbei sind */
    private static function from(string $day, array $dates): array
    {
        return array_values(array_filter($dates, static fn (array $date): bool => self::lastDay($date) >= $day));
    }

    private static function lastDay(array $date): string
    {
        return $date['bisDatum'] ?? $date['datum'];
    }

    /**
     * Strecken, in denen die Veranstaltung jeden Tag am Stück läuft, mit erstem und letztem Tag.
     *
     * Dafür braucht es auch die vergangenen Termine: Ein Weihnachtsmarkt sähe sonst in seiner letzten
     * Woche aus wie ein Fest, das zwei Tage dauert.
     *
     * @param list<array> $dates aufsteigend
     * @return list<array{von: string, bis: string}>
     */
    private static function runs(array $dates): array
    {
        $runs = [];
        foreach ($dates as $date) {
            $last = self::lastDay($date);
            $run = count($runs) - 1;
            if ($run >= 0 && $date['datum'] <= Clock::shiftDay($runs[$run]['bis'], 1)) {
                $runs[$run]['bis'] = max($runs[$run]['bis'], $last);
            } else {
                $runs[] = ['von' => $date['datum'], 'bis' => $last];
            }
        }
        return array_values(array_filter($runs, static fn (array $run): bool => $run['von'] < $run['bis']));
    }

    /** @return array<string, string|null> Tag → letzter Tag, falls der Termin über mehrere Tage durchläuft */
    private static function days(array $entry, string $from, string $to, string $today): array
    {
        $days = [];
        foreach ($entry['EventCalculatedDays'] ?? [] as $calculated) {
            $day = self::day($calculated, 'Day');
            if ($day !== null && $day >= $from && $day <= $to) { // ein leeres Feld steht dort als 0001-01-01
                $days[$day] = null;
            }
        }
        if ($days !== [] || $from === $to) {
            return $days ?: [$from => null];
        }
        if (($entry['SingleDays'] ?? false) !== true) {
            return [$from => $to];
        }
        // Jeder Tag des Zeitraums ist ein eigener Termin. Je ein Jahr zurück und voraus genügt, auch
        // wenn sich jemand beim Jahr vertippt hat.
        $last = min($to, Clock::shiftDay(max($from, $today), 365));
        for ($day = max($from, Clock::shiftDay($today, -365)); $day <= $last; $day = Clock::shiftDay($day, 1)) {
            $days[$day] = null;
        }
        return $days;
    }

    /** @return array{string|null, string|null} Beginn und Ende; 23:59 steht in der Quelle für „offen“ */
    private static function hours(array $entry): array
    {
        $start = Text::time($entry['Begin'] ?? null);
        $end = Text::time($entry['End'] ?? null);
        if ($end === '23:59' || $end === $start) {
            $end = null;
        }
        return $start === '00:00' && $end === null ? [null, null] : [$start, $end];
    }

    /** Alle Texte in einer Sprache, mit Rückfall auf Deutsch; null, wenn es nicht einmal einen Titel gibt */
    private static function texts(array $item, string $lang): ?array
    {
        $order = array_unique([$lang, ...Request::LANGS]);
        // Auch bei den Adressen mischt die Quelle auf Englisch beides; dort gelten ebenso die deutschen.
        $places = $lang === 'en' ? Request::LANGS : $order;
        $title = self::find($item, $order, 'Detail', 'Title');
        if ($title === null) {
            return null;
        }
        $line = static fn (string $group, string ...$fields): ?string =>
            implode(' ', self::find($item, $order, $group, ...$fields)[0] ?? []) ?: null;
        $body = self::find($item, $order, 'Detail', 'BaseText');
        $names = $item['LocationInfo']['MunicipalityInfo']['Name'] ?? [];
        [$address, $district] = self::place($item, $places, $names);
        return [
            'titel' => implode(' ', $title[0]),
            'kurz' => $line('Detail', 'IntroText', 'SubHeader'),
            'absaetze' => $body[0] ?? [],
            'ort' => $line('EventAdditionalInfos', 'Location') ?? $address,
            'ortsteil' => $district,
            'gemeinde' => $lang === 'en' ? self::ENGLISH_TOWNS[$names['de'] ?? ''] ?? self::placeName($names, $places) : self::placeName($names, $places),
            'treffpunkt' => $line('EventAdditionalInfos', 'MeetingPoint', 'Mplace'),
            'anmeldung' => $line('EventAdditionalInfos', 'Registration', 'Reg'),
            'preis' => $line('EventPrice', 'ShortDesc', 'Description'),
            'web' => self::page($item, $order),
            'veranstalter' => self::organizer($item, $order),
            'textSprache' => ($body ?? $title)[1],
        ];
    }

    /**
     * Sucht den ersten Text, erst nach Sprache, dann nach Feld.
     *
     * @return array{list<string>, string}|null Absätze und Sprache
     */
    private static function find(array $item, array $order, string $group, string ...$fields): ?array
    {
        foreach ($order as $lang) {
            foreach ($fields as $field) {
                $paragraphs = Text::paragraphs($item[$group][$lang][$field] ?? null);
                if ($paragraphs !== []) {
                    if ($lang === 'en') {
                        $paragraphs = preg_replace(array_keys(self::ENGLISH), self::ENGLISH, $paragraphs);
                    }
                    return [$paragraphs, $lang];
                }
            }
        }
        return null;
    }

    /** @return array{string|null, string|null} Adresse und Ortsteil, beide ohne die Gemeinde zu wiederholen */
    private static function place(array $item, array $order, array $municipality): array
    {
        $contact = self::contact($item, 'ContactInfos', $order);
        $city = Text::line($contact['City'] ?? null);
        foreach (array_filter([$municipality['de'] ?? null, $municipality['it'] ?? null]) as $name) {
            // Auch „Martelltal“ und „Val Martello“ sagen nicht mehr als die Gemeinde.
            if ($city !== null && str_contains($city, $name)) {
                $city = null;
            }
        }
        $street = Text::line($contact['Address'] ?? null);
        $district = $city ?? self::placeName($item['LocationInfo']['DistrictInfo']['Name'] ?? [], $order);
        return [
            $street === null ? null : implode(', ', array_filter([$street, $city])),
            $district === self::placeName($municipality, $order) ? null : $district,
        ];
    }

    /** Ortsname in der ersten Sprache, in der es ihn gibt */
    private static function placeName(array $names, array $order): ?string
    {
        foreach ($order as $lang) {
            $name = Text::line($names[$lang] ?? null);
            if ($name !== null) {
                return $name;
            }
        }
        return null;
    }

    /**
     * Manche deutschen Einträge tragen die italienische Adresse, und mit der Gemeinde stünde dann
     * „Piazza Principale 14, Latsch“ da. Nennt eine andere Veranstaltung dieselbe Adresse auf Deutsch,
     * gilt die.
     *
     * @param array<string, array> $events nach Kennung
     */
    private static function inGerman(array $events): array
    {
        $german = [];
        foreach (['ort', 'ortsteil'] as $field) {
            foreach (array_column($events, 'texte') as ['de' => $de, 'it' => $it]) {
                if ($it[$field] !== null && $it[$field] !== $de[$field]) {
                    $german[$it[$field]] = $de[$field];
                }
            }
            foreach ($events as $id => $event) {
                foreach (['de', 'en'] as $lang) {
                    $place = $event['texte'][$lang][$field];
                    $events[$id]['texte'][$lang][$field] = $german[$place ?? ''] ?? $place;
                }
            }
        }
        return $events;
    }

    /** Seite zu genau dieser Veranstaltung; dort steht die Beschreibung, die in den offenen Daten fehlt. */
    private static function page(array $item, array $order): ?string
    {
        foreach ($item['EventUrls'] ?? [] as $link) {
            $urls = $link['Url'] ?? [];
            // Manchmal steht die deutsche Seite nur unter einer Sprache, die es hier nicht gibt.
            foreach ([...$order, ...array_keys($urls)] as $lang) {
                $url = self::url($urls[$lang] ?? null);
                if ($url !== null) {
                    return self::localized($url, $order[0]);
                }
            }
        }
        return null;
    }

    /** @return array<string, string>|null Kontakt nach web/src/lib/types.ts */
    private static function organizer(array $item, array $order): ?array
    {
        $contact = array_filter(self::contact($item, 'OrganizerInfos', $order))
            + array_filter(self::contact($item, 'ContactInfos', $order));
        return array_filter([
            'name' => Text::line($contact['CompanyName'] ?? null)
                ?? Text::line(($contact['Givenname'] ?? '') . ' ' . ($contact['Surname'] ?? '')),
            'telefon' => Text::line($contact['Phonenumber'] ?? null),
            'email' => Text::line($contact['Email'] ?? null),
            'web' => self::localized(self::url($contact['Url'] ?? null) ?? '', $order[0]),
        ]) ?: null;
    }

    private static function contact(array $item, string $group, array $order): array
    {
        foreach ($order as $lang) {
            if (isset($item[$group][$lang])) {
                return $item[$group][$lang];
            }
        }
        return [];
    }

    /** Die Seite in der Sprache des Gastes, wo die Quelle auf eine andere verweist */
    private static function localized(string $url, string $lang): string
    {
        if (isset(self::TOURIST_OFFICE[$lang]) && preg_match('~^https?://(www\.)?(latsch-martell|laces-martello)\.it/?$~', $url)) {
            return self::TOURIST_OFFICE[$lang];
        }
        return preg_replace('~^https://mysuedtirol\.info/\K\w+/\w+(?=\?eventid=)~', self::STATE_PAGES[$lang], $url);
    }

    /** Manche Adressen stehen ohne https:// in der Quelle; ein QR-Code damit führte ins Leere. */
    private static function url(mixed $url): ?string
    {
        $url = Text::line($url) ?? '';
        $url = preg_match('~^www\.~i', $url) ? "https://$url" : $url;
        return preg_match('~^https?://[^\s/]+\.[^\s]+$~i', $url) ? $url : null;
    }

    /**
     * Kürzt die 32-stelligen Kennungen auf 8 Zeichen, weil sie in der Adresse und im QR-Code
     * stehen. Fangen zwei gleich an, bekommt die spätere so viele mehr, wie sie braucht.
     *
     * @param array<string, array> $events nach Kennung
     * @return list<array>
     */
    private static function shorten(array $events): array
    {
        $taken = [];
        ksort($events, SORT_STRING);
        foreach ($events as $id => $event) {
            $length = 8;
            while (in_array(substr((string) $id, 0, $length), $taken, true)) {
                $length += 4;
            }
            $taken[] = $events[$id]['id'] = substr((string) $id, 0, $length);
        }
        return array_values($events);
    }
}
