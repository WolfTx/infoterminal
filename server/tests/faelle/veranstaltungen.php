<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Clock;
use Infoterminal\Fetch\Answer;
use Infoterminal\House\Notice;
use Infoterminal\House\OwnEvents;
use Infoterminal\Http\Request;
use Infoterminal\Live\LiveCache;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Source\RegionEvents;
use Infoterminal\Storage;

/** Wandelt selbst geschriebene Einträge um und liefert sie wie die Schnittstelle. */
$events = static function (array $items, string $lang = 'de', string $now = '2026-12-23T11:45:00+01:00', int $max = 12, array $known = []): array {
    $source = new RegionEvents();
    foreach ($items as $index => $item) {
        $items[$index] = $item + [
            'Id' => str_pad((string) $index, 32, 'A', STR_PAD_LEFT),
            'Detail' => ['de' => ['Title' => 'Titel']],
            'EventDate' => [['From' => '2026-12-24T00:00:00', 'To' => '2026-12-24T00:00:00', 'Begin' => '10:00:00', 'End' => '12:00:00']],
        ];
    }
    return $source->present(parsed($source, ['Items' => $items], moment($now)), $lang, moment($now), $max, $known);
};
/** Termine eines Eintrags aus seinen EventDate-Angaben, kurz geschrieben */
$dates = static fn (array ...$entries): array => array_map(
    static fn (array $date): string => $date['datum'] . ($date['bisDatum'] === null ? '' : "…$date[bisDatum]")
        . ($date['von'] === null ? '' : " $date[von]") . ($date['bis'] === null ? '' : "–$date[bis]"),
    $events([['EventDate' => $entries]])[0]['termine'] ?? [],
);

/** Nur der Kalender des Tourismusvereins, 23 Einträge, die man einzeln nachlesen kann. Den Umkreis prüfen eigene Fälle. */
function valley(RegionEvents $source): array
{
    return parsed($source, recording('veranstaltungen-1'));
}

test('Aufzeichnung: 23 Veranstaltungen, höchstens zwölf Termine, aufsteigend ab heute', static function (): void {
    $source = new RegionEvents();
    $list = $source->present(valley($source), 'de', recordedNow(), 12);
    same(23, count($list));
    $byId = array_column($list, null, 'id');
    same(23, count($byId), 'Kennungen sind eindeutig');
    foreach ($list as $event) {
        same(1, preg_match('/^[0-9a-f]{8}$/', $event['id']), $event['id']);
        $days = array_column($event['termine'], 'datum');
        $sorted = $days;
        sort($sorted);
        same($sorted, $days, $event['titel']);
        ok($days[0] >= '2026-12-23' && count($days) <= 12, $event['titel']);
        ok($event['titel'] !== '' && $event['gemeinde'] !== null, $event['id']);
    }
    same(['datum' => '2026-12-23', 'von' => '10:00', 'bis' => '15:00', 'bisDatum' => null], $byId['0bb2b28d']['termine'][0]);
    same(12, count($byId['0bb2b28d']['termine']));
    same(['datum' => '2027-02-19', 'von' => null, 'bis' => null, 'bisDatum' => null], $byId['b3e2f06f']['termine'][0], 'ganztägig');
    same(['14:00', null], [$byId['94a12cbe']['termine'][0]['von'], $byId['94a12cbe']['termine'][0]['bis']], '23:59 heißt offenes Ende');
    same('2027-06-10', $byId['28c0e288']['termine'][0]['datum'], 'vergangene Termine fehlen');
});

test('Aufzeichnung: letzter Tag, wenn es mehr als zwölf Termine gibt', static function (): void {
    $source = new RegionEvents();
    $data = valley($source);
    $until = static fn (string $now): array => array_filter(array_column($source->present($data, 'de', moment($now), 12), 'termineBis', 'id'));
    same([
        '0bb2b28d' => '2027-04-01',
        '26ccdef0' => '2027-03-30',
        '28c0e288' => '2027-09-02',
        '367d381d' => '2027-10-28',
        '52093a96' => '2027-07-23',
        'bf63ffc4' => '2027-07-20',
        'd64f9a5c' => '2027-07-23',
    ], $until('2026-12-23T11:45:00+01:00'));
    ok(isset($until('2026-12-29T23:00:00+01:00')['26ccdef0']), 'noch dreizehn');
    ok(!isset($until('2026-12-30T00:00:00+01:00')['26ccdef0']), 'ab hier stehen alle zwölf da');
});

test('Aufzeichnung: Titel, Ort und Verweis je Sprache', static function (): void {
    $source = new RegionEvents();
    $data = valley($source);
    $find = static fn (string $lang): array => array_column($source->present($data, $lang, recordedNow(), 12), null, 'id')['0bb2b28d'];
    same(['Geführte Schneeschuhwanderung im Martelltal', 'Martell', 'de'], [$find('de')['titel'], $find('de')['gemeinde'], $find('de')['textSprache']]);
    same(['Escursione guidata con le ciaspole nella Val Martello', 'Martello', 'it'], [$find('it')['titel'], $find('it')['gemeinde'], $find('it')['textSprache']]);
    same(['Guided snowshoe hiking tour in Martell Valley', 'Martell', 'en'], [$find('en')['titel'], $find('en')['gemeinde'], $find('en')['textSprache']]);
    $page = 'https://mysuedtirol.info/%s?eventid=0BB2B28DEA8F4532B5267D655F3F1795';
    same(
        [sprintf($page, 'de/veranstaltungen'), sprintf($page, 'it/eventi'), sprintf($page, 'en/events')],
        [$find('de')['web'], $find('it')['web'], $find('en')['web']],
        'in der Quelle steht nur die deutsche, und die unter „nl“',
    );
    same(
        ['https://www.latsch-martell.it', 'https://www.venosta.net/it/laces-val-martello.html', 'https://www.vinschgau.net/en/laces-val-martello.html'],
        [$find('de')['veranstalter']['web'], $find('it')['veranstalter']['web'], $find('en')['veranstalter']['web']],
        'auch laces-martello.it führt auf die deutsche Seite',
    );
});

test('Aufzeichnung: Adressen in einer Sprache, auf Englisch die deutschen', static function (): void {
    $source = new RegionEvents();
    $data = valley($source);
    $places = static fn (string $lang): array => array_map(
        static fn (array $event): string => implode(', ', array_filter([$event['ort'], $event['gemeinde']])),
        array_column($source->present($data, $lang, recordedNow(), 12), null, 'id'),
    );
    same($places('de'), $places('en'));
    foreach (['de' => '/\b(via|piazza|laces|martello|coldrano|tarres)\b/i', 'it' => '/latsch|goldrain|tarsch|gasse|platz|weg|straße/i'] as $lang => $foreign) {
        same([], preg_grep($foreign, $places($lang)), $lang);
    }
    same('Obermühlweg 79, Tarsch, Latsch', $places('en')['d4203eaf']);
    same('Lacusplatz, Latsch', $places('en')['d64f9a5c'], 'in der Quelle „Lacusplace (Main square)“');
    same(['Hauptplatz 14, Latsch', 'Piazza Principale 14, Laces'], [$places('de')['13ff1346'], $places('it')['13ff1346']], 'die Quelle nennt die Adresse auch auf Deutsch italienisch');
});

test('Aufzeichnung: Wo die Quelle nur den Ortsteil nennt, steht der bekannte Ort, an dem die Koordinaten liegen', static function (): void {
    $source = new RegionEvents();
    $data = valley($source);
    $places = static fn (string $lang, array $known = Site::PLACES): array => array_map(
        static fn (array $event): string => implode(', ', array_filter([$event['ort'], $event['gemeinde']])),
        array_column($source->present($data, $lang, recordedNow(), 12, $known), null, 'id'),
    );
    $in = static fn (string $id): array => array_map(static fn (string $lang): string => $places($lang)[$id], Request::LANGS);
    same(['Hotel Waldheim, Martell', 'Hotel Waldheim, Martello', 'Hotel Waldheim, Martell'], $in('0bb2b28d'), 'Schneeschuhwanderung');
    same(['Biathlonzentrum Martell', 'Centro biathlon Martello', 'Martell biathlon centre'], $in('26ccdef0'), 'Langlaufkurs');
    same(['0bb2b28d', '26ccdef0', '650cf5f0', '80a6e105', 'b3e2f06f'], array_map(strval(...), array_keys(array_diff_assoc($places('de'), $places('de', [])))), 'alle anderen bleiben, wie sie sind');
    same('Waldberg, Martell', $places('de', [])['0bb2b28d'], 'ohne die Liste der Ortsteil');
});

test('Ort: Adresse der Quelle, dann der nächste bekannte Ort bis 100 Meter, dann der Ortsteil', static function () use ($events): void {
    $known = array_map(static fn (string $name, float $lat): array => ['name' => ['de' => $name, 'it' => "$name (it)", 'en' => "$name (en)"], 'lat' => $lat, 'lon' => 10.7], ['Kirche', 'Gasthof'], [46.5, 46.5004]);
    $at = static function (float $lat, array $more = [], string $lang = 'de') use ($events, $known): array {
        $event = $events([$more + ['Latitude' => $lat, 'Longitude' => 10.7, 'LocationInfo' => [
            'DistrictInfo' => ['Name' => ['de' => 'Waldberg', 'it' => 'Selva']], 'MunicipalityInfo' => ['Name' => ['de' => 'Martell', 'it' => 'Martello']],
        ]]], $lang, known: $known)[0];
        ok(!isset($event['ortsteil']), 'der Ortsteil bleibt am Server');
        return [$event['ort'], $event['gemeinde']];
    };
    same([['Kirche', 'Martell'], ['Kirche (it)', 'Martello'], ['Kirche (en)', 'Martell']], array_map(static fn (string $lang): array => $at(46.5001, lang: $lang), Request::LANGS));
    same('Gasthof', $at(46.5003)[0], 'der nähere von beiden');
    same(['Gasthof', 'Waldberg'], [$at(46.5004 + 98 / 111_195)[0], $at(46.5004 + 102 / 111_195)[0]], 'bis 100 Meter nach Norden');
    same(['Kirche', 'Waldberg'], [$at(46.5, ['Longitude' => 10.7 - 0.00127])[0], $at(46.5, ['Longitude' => 10.7 - 0.00134])[0]], 'und nach Westen, wo ein Grad kürzer ist');
    same(['Waldberg', 'Martell'], $at(0), 'ohne Koordinaten');
    same(['Meiern 1', 'Martell'], $at(46.5, ['ContactInfos' => ['de' => ['Address' => 'Meiern 1', 'City' => 'Martell']]]), 'die Adresse geht vor');
    same(['Saal', 'Martell'], $at(46.5, ['EventAdditionalInfos' => ['de' => ['Location' => 'Saal']]]), 'der genannte Ort auch');
    same(['Kirche', 'Goldrain'], [$at(46.5, ['ContactInfos' => ['de' => ['City' => 'Goldrain']]])[0], $at(46.6, ['ContactInfos' => ['de' => ['City' => 'Goldrain']]])[0]], 'eine Ortschaft allein ist keine Adresse');
});

test('Ort: Steckt die Gemeinde schon darin, steht sie nicht noch einmal da', static function () use ($events): void {
    $with = static fn (string $place): ?string => $events([[
        'EventAdditionalInfos' => ['de' => ['Location' => $place]], 'LocationInfo' => ['MunicipalityInfo' => ['Name' => ['de' => 'Latsch']]],
    ]])[0]['gemeinde'];
    same([null, null, 'Latsch', 'Latsch'], array_map($with, ['Festplatz Latsch', 'Latsch, Hauptplatz', 'Latscher Alm', 'Saal']));
});

test('Ort: Ein Stand aus der Zeit, als Ort und Ortsteil ein Feld waren, wird nicht mehr benutzt', static function (): void {
    $source = new RegionEvents();
    $old = valley($source);
    foreach ($old['veranstaltungen'] as $index => $event) {
        foreach ($event['texte'] as $lang => $texts) {
            $old['veranstaltungen'][$index]['texte'][$lang] = ['ort' => $texts['ort'] ?? $texts['ortsteil']] + array_diff_key($texts, ['ortsteil' => 0]);
        }
    }
    $storage = new Storage(Suite::dir());
    $storage->write('quellen/veranstaltungen.json', ['format' => 2, 'geholt' => '2026-12-23T11:40:00+01:00', 'daten' => $old]);
    $fetcher = new ScriptedFetcher(static fn (string $name): Answer => new Answer(200, json_encode(recording($name))));
    $state = (new LiveCache($storage, $fetcher, Clock::fixed('2026-12-23T11:45:00+01:00')))->load($source)['veranstaltungen'];
    same('Hotel Waldheim', array_column($source->present($state->data, 'de', recordedNow(), 12, Site::PLACES), 'ort', 'id')['0bb2b28d']);
});

test('Aufzeichnung: Auf Englisch heißen die Orte im Titel wie auf den übrigen Seiten', static function (): void {
    $source = new RegionEvents();
    $titles = array_column($source->present(valley($source), 'en', recordedNow(), 12), 'titel', 'id');
    same([], preg_grep('/\b(Laces|Martello|Martelltal|Coldrano|Tarres)\b/', $titles));
    same(['Every Friday weekly market in Latsch', 'Concert from the Goldrain-Morter music group'], [$titles['d64f9a5c'], $titles['41c5ab40']]);
});

test('Aufzeichnung: Seite zum Termin und Adresse des Veranstalters sind zweierlei', static function (): void {
    $source = new RegionEvents();
    $list = $source->present(valley($source), 'it', recordedNow(), 12);
    $pages = array_filter(array_column($list, 'web', 'id'));
    same(8, count($pages));
    foreach ($pages as $id => $url) {
        ok(preg_match('~^https://mysuedtirol\.info/\w+/\w+\?eventid=[0-9A-F]{32}$~', $url) === 1, "$id: $url");
    }
    foreach ($list as $event) {
        ok(!str_contains($event['veranstalter']['web'] ?? '', 'eventid'), $event['id']);
    }
    same('https://www.vinschgaucup.it', array_column($list, null, 'id')['51982234']['veranstalter']['web']);
});

test('Aufzeichnung: Reihen, die jeden Tag am Stück laufen', static function (): void {
    $source = new RegionEvents();
    $data = valley($source);
    $runs = static fn (string $now): array => array_filter(array_column($source->present($data, 'de', moment($now), 12), 'reihe', 'id'));
    // Die übrigen 18 finden an einzelnen Tagen statt.
    same([
        '3f9ad671' => ['von' => '2026-12-29', 'bis' => '2026-12-30'],
        '51982234' => ['von' => '2027-08-27', 'bis' => '2027-08-29'],
        '80a6e105' => ['von' => '2027-01-18', 'bis' => '2027-01-24'],
        'b3e2f06f' => ['von' => '2027-02-19', 'bis' => '2027-02-21'],
        'd4203eaf' => ['von' => '2027-01-15', 'bis' => '2027-01-16'],
    ], $runs('2026-12-23T11:45:00+01:00'));
    same(['von' => '2027-01-18', 'bis' => '2027-01-24'], $runs('2027-01-24T20:00:00+01:00')['80a6e105'], 'am letzten Tag noch dieselbe');
    same(['von' => '2027-03-12', 'bis' => '2027-03-13'], $runs('2027-03-11T08:00:00+01:00')['650cf5f0'], 'nach einem freien Tag die nächste');
});

test('Am Abend und am nächsten Tag: heute bleibt bis Mitternacht', static function (): void {
    $source = new RegionEvents();
    $data = valley($source);
    $first = static fn (string $now): string => array_column($source->present($data, 'de', moment($now), 12), null, 'id')['0bb2b28d']['termine'][0]['datum'];
    same('2026-12-23', $first('2026-12-23T23:59:59+01:00'));
    same('2026-12-25', $first('2026-12-24T00:00:00+01:00'));
});

test('Termine: Einzeltage, Zeiträume, abgesagte und doppelte', static function () use ($dates): void {
    $day = static fn (string $from, ?string $to = null, array $more = []): array =>
        ['From' => "{$from}T00:00:00", 'To' => ($to ?? $from) . 'T00:00:00', 'Begin' => '10:00:00', 'End' => '12:00:00'] + $more;
    same(['2026-12-24 10:00–12:00', '2026-12-26 10:00–12:00'], $dates($day('2026-12-26'), $day('2026-12-24'), $day('2026-12-22')), 'sortiert, ab heute');
    same(['2026-12-26…2026-12-28 10:00–12:00'], $dates($day('2026-12-26', '2026-12-28')), 'läuft durch');
    same(['2026-12-20…2026-12-23 10:00–12:00'], $dates($day('2026-12-20', '2026-12-23')), 'hat begonnen, läuft heute noch');
    same(['2026-12-23 10:00–12:00', '2026-12-24 10:00–12:00'], $dates($day('2026-12-21', '2026-12-24', ['SingleDays' => true])), 'jeder Tag einzeln');
    same(['2026-12-24 10:00–12:00', '2026-12-31 10:00–12:00'], $dates($day('2026-12-01', '2026-12-31', ['EventCalculatedDays' => [
        ['Day' => '2026-12-17T00:00:00'], ['Day' => '2026-12-24T00:00:00'], ['Day' => '2026-12-31T00:00:00'], ['Day' => '2027-01-07T00:00:00'],
    ]])), 'Wochentage innerhalb des Zeitraums');
    same([], $dates($day('2026-12-24', null, ['Cancelled' => '1'])));
    same([], $dates($day('2026-12-24', null, ['IsCancelled' => true])));
    same([], $dates($day('2026-12-24', null, ['Active' => false])));
    same([], $dates($day('2026-12-24'), $day('2026-12-24', null, ['IsCancelled' => true])), 'doppelt, einmal abgesagt');
    same(['2026-12-24 10:00–12:00'], $dates($day('2026-12-24'), $day('2026-12-24', null, ['IsCancelled' => false])), 'doppelt');
    same(['2026-12-24 10:00–12:00', '2026-12-24 16:00–12:00'], $dates($day('2026-12-24'), ['Begin' => '16:00:00'] + $day('2026-12-24')), 'zweimal am Tag');
    same([], $dates(['From' => '0001-01-01T00:00:00', 'Begin' => '10:00:00'], ['From' => 'Unsinn'], ['Begin' => '10:00:00']));
    same(['2026-12-23…2026-12-31 10:00–12:00'], $dates($day('2026-12-23', '2026-12-31')), 'beginnt heute');
    $typo = ['Id' => 'A', 'Detail' => ['de' => ['Title' => 'x']], 'EventDate' => [$day('2026-12-24', '2126-12-24', ['SingleDays' => true])]];
    same(366, count(parsed(new RegionEvents(), ['Items' => [$typo]])['veranstaltungen'][0]['termine']), 'ein Tippfehler im Jahr füllt nicht den Speicher');
});

test('Reihe: erster und letzter Tag am Stück, um den nächsten Termin herum', static function () use ($events): void {
    $day = static fn (string $from, ?string $to = null, array $more = []): array =>
        ['From' => "{$from}T00:00:00", 'To' => ($to ?? $from) . 'T00:00:00', 'Begin' => '10:00:00', 'End' => '18:00:00'] + $more;
    $daily = static function (string $from, string $to, string ...$without) use ($day): array {
        $list = [];
        for ($of = $from; $of <= $to; $of = \Infoterminal\Clock::shiftDay($of, 1)) {
            in_array($of, $without, true) || $list[] = $day($of);
        }
        return $list;
    };
    $run = static function (array $entries, string $now = '2026-12-23T11:45:00+01:00', int $max = 12) use ($events): ?string {
        $run = $events([['EventDate' => $entries]], now: $now, max: $max)[0]['reihe'];
        return $run === null ? null : "$run[von] $run[bis]";
    };
    $market = $daily('2026-11-27', '2027-01-06');
    same('2026-11-27 2027-01-06', $run($market), 'vergangene Tage zählen mit, die Höchstzahl der Termine nicht');
    same('2026-11-27 2027-01-06', $run(array_reverse($market), '2027-01-06T19:00:00+01:00', 1), 'auch am letzten Tag');
    same('2026-12-08 2027-01-06', $run($daily('2026-11-27', '2027-01-06', '2026-12-07')), 'ein freier Tag trennt');
    same('2026-11-27 2026-12-24', $run($daily('2026-11-27', '2027-01-06', '2026-12-25')));
    same('2026-12-26 2027-01-06', $run($daily('2026-11-27', '2027-01-06', '2026-12-25'), '2026-12-25T08:00:00+01:00'), 'gemeint ist der nächste Termin');
    same('2026-11-27 2026-12-24', $run([...$market, $day('2026-12-25', null, ['Cancelled' => '1'])]), 'ein abgesagter Tag trennt auch');
    same('2026-12-01 2027-01-06', $run([$day('2026-12-01', '2027-01-06', ['SingleDays' => true])]), 'jeder Tag eines Zeitraums');
    same('2026-12-20 2027-01-03', $run([$day('2026-12-20', '2027-01-03')]), 'durchgehend eingetragen');
    same('2026-12-20 2027-01-06', $run([$day('2026-12-20', '2026-12-31'), $day('2027-01-01', '2027-01-06')]), 'zwei Zeiträume ohne Lücke');
    same('2026-12-20 2027-01-06', $run([$day('2026-12-20', '2027-01-06'), $day('2026-12-24', '2026-12-26')]), 'einer im anderen');
    same('2026-12-22 2026-12-24', $run([...$daily('2026-12-22', '2026-12-24'), ['Begin' => '20:00:00'] + $day('2026-12-23')]), 'zweimal an einem Tag');
    foreach ([
        'ein Tag' => [$day('2026-12-24')],
        'zweimal an einem Tag' => [$day('2026-12-24'), ['Begin' => '20:00:00'] + $day('2026-12-24')],
        'jede Woche' => [$day('2026-12-16'), $day('2026-12-23'), $day('2026-12-30')],
        'die Reihe kommt erst später' => [$day('2026-12-24'), ...$daily('2027-01-02', '2027-01-20')],
        'die Reihe ist vorbei' => [...$daily('2026-12-01', '2026-12-20'), $day('2026-12-24')],
    ] as $case => $entries) {
        same(null, $run($entries), $case);
    }

    // Läuft etwas schon seit Jahren jeden Tag, reichen die Einzeltage ein Jahr zurück. Verschwinden darf es nicht.
    $old = [$day('2024-05-01', '2028-05-01', ['SingleDays' => true])];
    same('2025-12-23 2027-12-23', $run($old));
    same('2026-12-23', $events([['EventDate' => $old]])[0]['termine'][0]['datum']);
    same('2028-05-02 2028-05-09', $run([$day('2028-05-02', '2028-05-09', ['SingleDays' => true])]), 'erst in mehr als einem Jahr');
});

test('Höchstzahl: Gibt es mehr Termine, steht der letzte Tag dabei', static function () use ($events): void {
    $day = static fn (string $from, ?string $to = null): array => ['From' => "{$from}T00:00:00", 'To' => ($to ?? $from) . 'T00:00:00', 'Begin' => '10:00:00', 'End' => '12:00:00'];
    $until = static function (array $entries, int $max) use ($events): array {
        $event = $events([['EventDate' => $entries]], max: $max)[0];
        return [count($event['termine']), $event['termineBis']];
    };
    $weekly = [$day('2026-12-16'), $day('2026-12-23'), $day('2026-12-30'), $day('2027-01-06')];
    same([3, null], $until($weekly, 3), 'Vergangenes zählt nicht mit');
    same([2, '2027-01-06'], $until($weekly, 2));
    same([1, '2027-01-08'], $until([$day('2026-12-24'), $day('2027-01-05', '2027-01-08'), $day('2027-01-07')], 1), 'der letzte Tag, nicht der letzte Beginn');
});

test('Uhrzeiten: ganztägig, offenes Ende, nach Mitternacht', static function () use ($dates): void {
    $at = static fn (?string $begin, ?string $end): array => $dates(['From' => '2026-12-24T00:00:00', 'To' => '2026-12-24T00:00:00', 'Begin' => $begin, 'End' => $end]);
    same(['2026-12-24'], $at('00:00:00', '23:59:00'));
    same(['2026-12-24'], $at('00:00:00', '00:00:00'));
    same(['2026-12-24'], $at(null, null));
    same(['2026-12-24 20:00'], $at('20:00:00', '23:59:00'));
    same(['2026-12-24 20:00'], $at('20:00:00', '20:00:00'));
    same(['2026-12-24 20:00–02:00'], $at('20:00:00', '02:00:00'));
});

test('Texte: HTML in Absätze, je Feld Rückfall auf Deutsch', static function () use ($events): void {
    $item = [
        'Detail' => [
            'de' => ['Title' => 'Törggelen &amp; Musik', 'BaseText' => '<p>Zum <b>Hof</b>.</p><p>Bitte&nbsp;anmelden&#33;</p>', 'IntroText' => 'Kurz<br>gesagt'],
            'it' => ['Title' => 'Törggelen e musica', 'BaseText' => '<p>&nbsp;</p>'],
            'en' => ['Title' => 'Harvest evening', 'BaseText' => 'To the farm.'],
        ],
        'EventAdditionalInfos' => [
            'de' => ['MeetingPoint' => 'Dorfplatz', 'Location' => 'Saal', 'Registration' => 'bis Mittag'],
            'en' => ['MeetingPoint' => 'Village square'],
        ],
        'EventPrice' => ['de' => ['ShortDesc' => '12 €']],
        'OrganizerInfos' => ['de' => ['CompanyName' => 'Verein', 'Phonenumber' => '+39 0473 000000', 'Email' => 'x@example.org', 'Url' => 'www.example.org/seite']],
        'Latitude' => 46.5, 'Longitude' => 10.7,
    ];
    $german = $events([$item])[0];
    same(['Törggelen & Musik', 'Kurz gesagt', ['Zum Hof.', 'Bitte anmelden!'], 'Saal', 'Dorfplatz', 'bis Mittag', '12 €', 'de', 46.5, 10.7], [
        $german['titel'], $german['kurz'], $german['absaetze'], $german['ort'], $german['treffpunkt'], $german['anmeldung'], $german['preis'],
        $german['textSprache'], $german['lat'], $german['lon'],
    ]);
    same(['name' => 'Verein', 'telefon' => '+39 0473 000000', 'email' => 'x@example.org', 'web' => 'https://www.example.org/seite'], $german['veranstalter']);
    $italian = $events([$item], 'it')[0];
    same(['Törggelen e musica', ['Zum Hof.', 'Bitte anmelden!'], 'de'], [$italian['titel'], $italian['absaetze'], $italian['textSprache']], 'leerer Text zählt nicht');
    $english = $events([$item], 'en')[0];
    same(['Harvest evening', ['To the farm.'], 'Village square', 'Saal', 'en'], [$english['titel'], $english['absaetze'], $english['treffpunkt'], $english['ort'], $english['textSprache']]);
});

test('Texte: unsichere Adressen und fehlende Angaben', static function () use ($events): void {
    $web = static fn (?string $url): ?string => $events([['ContactInfos' => ['de' => ['Url' => $url]]]])[0]['veranstalter']['web'] ?? null;
    same('https://www.example.org', $web('www.example.org'));
    foreach (['javascript:alert(1)', 'example', 'https://', 'http://ohne leerzeichen.it/', '', null] as $url) {
        same(null, $web($url), (string) $url);
    }
    $page = static fn (array ...$urls): ?string => $events([['EventUrls' => array_map(static fn (array $url): array => ['Url' => $url], $urls)]], 'it')[0]['web'];
    same('https://example.org/it', $page(['de' => 'https://example.org/de', 'it' => 'https://example.org/it']));
    same('https://example.org/de', $page(['it' => 'javascript:alert(1)', 'de' => 'https://example.org/de']));
    same('https://example.org/zwei', $page(['de' => ''], ['nl' => 'example.org'], ['en' => 'https://example.org/zwei']), 'der erste brauchbare Verweis');
    same(null, $page(['de' => 'example']));
    $bare = $events([['Latitude' => 0, 'Longitude' => 0]])[0];
    same([null, null, null, null, null, null, []], [$bare['lat'], $bare['ort'], $bare['gemeinde'], $bare['web'], $bare['veranstalter'], $bare['preis'], $bare['absaetze']]);
    foreach (['ohne Titel' => ['Detail' => ['de' => ['Title' => ' ']]], 'ohne Texte' => ['Detail' => null], 'ohne Kennung' => ['Id' => null], 'ohne Tag' => ['EventDate' => null]] as $case => $item) {
        same(['Titel'], array_column($events([$item, []]), 'titel'), "$case nicht anzeigbar, stört die anderen aber nicht");
        throws(UnusableAnswer::class, static fn () => $events([$item, $item]), 'Keine der Veranstaltungen');
    }
});

test('Kennungen: acht Zeichen, bei gleichem Anfang mehr, unabhängig von der Reihenfolge', static function () use ($events): void {
    $a = ['Id' => 'ABCDEF12' . str_repeat('0', 24)];
    $b = ['Id' => 'ABCDEF12' . str_repeat('F', 24)];
    same(['abcdef12', 'abcdef12ffff'], array_column($events([$a, $b]), 'id'));
    same(['abcdef12', 'abcdef12ffff'], array_column($events([$b, $a]), 'id'));
    same(['12345678'], array_column($events([['Id' => '12345678']]), 'id'), 'auch reine Ziffern');
    same(1, count($events([$a, $a])), 'derselbe Eintrag auf zwei Seiten');
});

test('Umkreis: Das Tal fragt der Server ganz ab, die weitere Umgebung für dreißig Tage, beides vom Haus aus gemessen', static function (): void {
    ['veranstaltungen-1' => $valley, 'umkreis-1' => $around] = (new RegionEvents(46.6, 10.9))->requests(recordedNow());
    parse_str(parse_url($valley, PHP_URL_QUERY), $asked);
    same(['tvs522822B051CA11D18F1400A02427D15E', '2026-12-23', '1', false], [$asked['locfilter'], $asked['begindate'], $asked['pagenumber'], isset($asked['enddate'])]);
    parse_str(parse_url($around, PHP_URL_QUERY), $asked);
    same(['46.6000', '10.9000', '40000', '2026-12-23', '2027-01-22'], [$asked['latitude'], $asked['longitude'], $asked['radius'], $asked['begindate'], $asked['enddate']]);
    $built = array_diff(explode(',', $asked['fields']), ['Latitude', 'Longitude']);
    foreach ($built as $field) {
        ok(str_contains(file_get_contents(__DIR__ . '/../../privat/src/Source/RegionEvents.php'), "'$field'"), "$field wird verlangt, aber nicht gelesen");
    }
});

test('Umkreis: Jede Veranstaltung einmal, mit der Entfernung vom Haus', static function () use ($events): void {
    $source = new RegionEvents();
    $list = $source->present(parsed($source), 'de', recordedNow(), 12);
    same(353, count($list), '23 aus dem Tal und 330 aus dem Umkreis');
    same(353, count(array_unique(array_column($list, 'id'))));
    $away = array_column($list, 'entfernung', 'id');
    ok(max($away) === 40 && min(array_filter($away, is_int(...))) >= 0, 'bis 40 Kilometer');
    same(3, $away['0bb2b28d'], 'Schneeschuhwanderung im Martelltal');
    $towns = [];
    foreach ($list as $event) {
        $towns[$event['gemeinde'] ?? ''][] = $event['entfernung'];
    }
    ok(min($towns['Meran']) >= 28 && max($towns['Meran']) <= 34, 'Meran');
    ok(min($towns['Schlanders']) >= 5 && max($towns['Schlanders']) <= 12, 'Schlanders');

    $at = static fn (array $item): ?int => $events([$item])[0]['entfernung'];
    same([0, 11, 8], [$at(['Latitude' => 46.5547, 'Longitude' => 10.7814]), $at(['Latitude' => 46.6547, 'Longitude' => 10.7814]), $at(['Latitude' => 46.5547, 'Longitude' => 10.8814])], 'nach Osten ist ein Grad kürzer');
    same([null, null], [$at([]), $at(['Latitude' => 0, 'Longitude' => 0])], 'ohne Ort keine Entfernung');
});

test('Umkreis: Ist nur eine der beiden Listen nicht mehr lesbar, bleibt der letzte Stand', static function (): void {
    $source = new RegionEvents();
    $good = recording('veranstaltungen-1');
    $bad = ['Items' => [['Kennung' => 'A']]];
    foreach ([['veranstaltungen-1' => $good, 'umkreis-1' => $bad], ['veranstaltungen-1' => $bad, 'umkreis-1' => $good]] as $answers) {
        throws(UnusableAnswer::class, static fn () => $source->parse($answers, recordedNow()), 'Keine der Veranstaltungen');
    }
    same(23, count($source->parse(['veranstaltungen-1' => $good, 'umkreis-1' => ['Items' => []]], recordedNow())['veranstaltungen']), 'eine leere Liste ist kein Fehler');
});

test('Seiten: alle weiteren werden geholt, mit Obergrenze', static function (): void {
    $source = new RegionEvents();
    $now = recordedNow();
    same([], $source->followUps(['veranstaltungen-1' => ['TotalPages' => 1], 'umkreis-1' => ['TotalPages' => 1]], $now));
    $more = $source->followUps(['veranstaltungen-1' => ['TotalPages' => 2], 'umkreis-1' => ['TotalPages' => 3]], $now);
    same(['veranstaltungen-2', 'umkreis-2', 'umkreis-3'], array_keys($more));
    ok(str_contains($more['umkreis-3'], '&radius=40000&') && str_contains($more['umkreis-3'], '&pagenumber=3&'), $more['umkreis-3']);
    same(14, count($source->followUps(['veranstaltungen-1' => ['TotalPages' => 5000], 'umkreis-1' => ['TotalPages' => 5000]], $now)));
    throws(UnusableAnswer::class, static fn () => $source->parse(['veranstaltungen-1' => ['Items' => []], 'veranstaltungen-2' => ['Message' => 'x']], $now), 'Liste');
    same(['veranstaltungen' => []], $source->parse(['veranstaltungen-1' => ['Items' => []]], $now), 'keine Veranstaltung ist kein Fehler');
    $over = ['Id' => 'A', 'Detail' => ['de' => ['Title' => 'x']], 'EventDate' => [
        ['From' => '2026-12-22T00:00:00', 'Begin' => '10:00:00'], ['From' => '2026-12-24T00:00:00', 'Begin' => '10:00:00', 'IsCancelled' => true],
    ]];
    same(['veranstaltungen' => []], $source->parse(['veranstaltungen-1' => ['Items' => [$over]]], $now), 'vorbei und abgesagt auch nicht');
});

/** @return list<string> Termine eines eigenen Eintrags, kurz geschrieben */
$own = static function (array $entry, string $now = '2026-12-23T11:45:00+01:00', int $max = 12): array {
    $events = OwnEvents::present([$entry + ['titel' => ['de' => 'Grillabend']]], 'de', moment($now), $max);
    return array_map(static fn (array $date): string => $date['datum'] . ($date['bisDatum'] === null ? '' : "…$date[bisDatum]"), $events[0]['termine'] ?? []);
};

test('Eigene Termine: einmalig und mehrtägig', static function () use ($own): void {
    same(['2026-12-23'], $own(['datum' => '2026-12-23']), 'heute gilt den ganzen Tag');
    same([], $own(['datum' => '2026-12-22']));
    same(['2026-12-22…2026-12-24'], $own(['datum' => '2026-12-22', 'bisDatum' => '2026-12-24']));
    same(['2026-12-24'], $own(['datum' => '2026-12-24', 'bisDatum' => '2026-12-01']), 'Ende vor dem Anfang wird übergangen');
    same([], $own(['datum' => '24.12.2026']));
    same([], $own(['datum' => '2026-02-30']));
    same([], $own([]));
});

test('Eigene Termine: täglich und wöchentlich', static function () use ($own): void {
    // 23.12.2026 ist ein Mittwoch (3).
    same(['2026-12-23', '2026-12-24', '2026-12-25'], $own(['datum' => '2026-12-01', 'wiederholung' => 'taeglich', 'bisDatum' => '2026-12-25']));
    same(['2026-12-28', '2027-01-04'], $own(['datum' => '2026-12-24', 'wiederholung' => 'woechentlich', 'wochentage' => [1], 'bisDatum' => '2027-01-10']));
    same(['2026-12-23', '2026-12-25', '2026-12-30'], $own(['datum' => '2026-12-01', 'wiederholung' => 'woechentlich', 'wochentage' => [5, 3], 'bisDatum' => '2026-12-31']));
    same(['2026-12-29', '2027-01-05'], $own(['datum' => '2026-12-29', 'wiederholung' => 'woechentlich', 'wochentage' => []], max: 2), 'ohne Angabe der Wochentag des ersten Termins');
    same(['2026-12-24'], $own(['datum' => '2026-12-23', 'wiederholung' => 'woechentlich', 'wochentage' => ['4']], max: 1), 'Zahlen als Text');
    same(12, count($own(['datum' => '2020-01-01', 'wiederholung' => 'taeglich'])));
    same([], $own(['datum' => '2026-12-01', 'wiederholung' => 'woechentlich', 'wochentage' => [9]]), 'unmöglicher Wochentag');
    same([], $own(['datum' => '2026-12-01', 'wiederholung' => 'taeglich', 'bisDatum' => '2026-12-22']), 'Reihe ist zu Ende');
    same(['2027-03-28', '2027-03-29'], $own(['datum' => '2027-03-28', 'wiederholung' => 'taeglich'], max: 2), 'über die Zeitumstellung');
});

test('Eigene Termine: Mehrere Tage mit Uhrzeit heißt an jedem dieser Tage', static function () use ($own): void {
    $chestnuts = ['datum' => '2026-12-25', 'bisDatum' => '2026-12-27', 'von' => '18:00', 'bis' => '22:00'];
    same(['2026-12-25', '2026-12-26', '2026-12-27'], $own($chestnuts));
    same(['2026-12-26', '2026-12-27'], $own($chestnuts, '2026-12-26T12:00:00+01:00'));
    same(['2026-12-27'], $own($chestnuts, '2026-12-27T23:59:00+01:00'), 'auch der letzte bleibt bis Mitternacht');
    same([], $own($chestnuts, '2026-12-28T00:00:00+01:00'));
    same(3, count($own(['bis' => null] + $chestnuts)), 'ohne Ende');
    same(3, count($own(['bis' => '01:00'] + $chestnuts)), 'bis nach Mitternacht');
    same(['2026-12-25…2026-12-27'], $own(['von' => null, 'bis' => null] + $chestnuts), 'ohne Uhrzeit ganztägig über alle Tage');
    same(['2026-12-25'], $own(['bisDatum' => '2026-12-25'] + $chestnuts), 'ein einziger Tag');
    same(['2026-12-25'], $own(['bisDatum' => '2026-12-24'] + $chestnuts), 'Ende vor dem Anfang wird übergangen');

    $event = OwnEvents::present([$chestnuts + ['titel' => ['de' => 'Törggelen']]], 'de', moment('2026-12-26T12:00:00+01:00'), 12)[0];
    same(['datum' => '2026-12-26', 'von' => '18:00', 'bis' => '22:00', 'bisDatum' => null], $event['termine'][0]);
    same(['von' => '2026-12-25', 'bis' => '2026-12-27'], $event['reihe']);
});

test('Eigene Termine: Abgesagte Tage einer Reihe fehlen', static function () use ($own): void {
    $weekly = ['datum' => '2026-12-01', 'wiederholung' => 'woechentlich', 'wochentage' => [2, 4]];
    same(['2026-12-24', '2026-12-31', '2027-01-05'], $own($weekly + ['faelltAus' => ['2026-12-29']], max: 3));
    same(['2027-01-05'], $own($weekly + ['faelltAus' => ['2026-12-31', '2026-12-24', '2026-12-29', '2026-12-24']], max: 1), 'mehrere, auch doppelt und durcheinander');
    $many = array_column(OwnEvents::upcoming($weekly, recordedNow(), 30), 'datum');
    same(12, count($own($weekly + ['faelltAus' => $many])), 'danach stehen immer noch zwölf da');
    same([], $own(['datum' => '2026-12-23', 'bisDatum' => '2026-12-24', 'von' => '18:00', 'faelltAus' => ['2026-12-23', '2026-12-24']]), 'alle');
    foreach ([null, 'x', 5, ['x', 5, null, ['2026-12-24'], '24.12.2026'], ['2026-12-25', '2026-12-22']] as $odd) {
        same(['2026-12-24', '2026-12-29'], $own($weekly + ['faelltAus' => $odd], max: 2), json_encode($odd));
    }
    same(['2026-12-24'], $own(['datum' => '2026-12-24', 'faelltAus' => ['2026-12-24']]), 'gehört nur zu Reihen');

    $kept = OwnEvents::withoutOld([$weekly + ['faelltAus' => ['2026-12-29', '2026-12-22', '2026-12-25', 'x']], $weekly], recordedNow());
    same(['2026-12-29'], $kept[0]['faelltAus'], 'beim Aufräumen bleibt, worauf es noch ankommt');
    same($weekly, $kept[1], 'ohne Absagen ändert sich nichts');
});

test('Eigene Termine: „Das nächste Mal“ ist keines, das heute schon vorbei ist', static function (): void {
    $next = static fn (string $time, array $change = []): ?string => OwnEvents::next(
        $change + ['datum' => '2026-12-01', 'wiederholung' => 'taeglich', 'von' => '09:00', 'bis' => '10:00'],
        moment("2026-12-23T$time:00+01:00"),
    )['datum'] ?? null;
    same(['2026-12-23', '2026-12-24'], [$next('09:59'), $next('10:00')]);
    same(['2026-12-23', '2026-12-24'], [$next('10:59', ['bis' => null]), $next('11:00', ['bis' => null])], 'ohne Ende zwei Stunden');
    same('2026-12-23', $next('23:59', ['von' => '22:00', 'bis' => '01:00']), 'bis nach Mitternacht');
    same('2026-12-23', $next('23:59', ['von' => null, 'bis' => null]), 'ganztägig');
    same(null, $next('10:00', ['bisDatum' => '2026-12-23']), 'der letzte ist vorbei');
    same('2026-12-25', $next('10:00', ['faelltAus' => ['2026-12-24']]), 'morgen fällt er aus');
});

test('Eigene Termine: Geht es nach zwölf weiter, steht der letzte Tag dabei', static function (): void {
    $until = static function (array $entry): array {
        $event = OwnEvents::present([$entry + ['titel' => ['de' => 'Grillabend'], 'datum' => '2026-12-01', 'wiederholung' => 'taeglich']], 'de', recordedNow(), 12)[0];
        return [count($event['termine']), $event['termineBis']];
    };
    same([12, null], $until(['bisDatum' => '2027-01-03']));
    same([12, '2027-01-04'], $until(['bisDatum' => '2027-01-04']));
    $weekly = ['wiederholung' => 'woechentlich', 'wochentage' => [3, 5]];
    same([12, '2027-04-30'], $until(['bisDatum' => '2027-05-04'] + $weekly), 'der letzte Freitag, nicht das Ende der Reihe');
    same([12, 'offen'], $until($weekly), 'ohne Ende');
    same([12, '2027-04-28'], $until(['bisDatum' => '2027-05-04', 'faelltAus' => ['2027-04-30']] + $weekly), 'fällt der letzte aus, der davor');
    same([1, null], $until(['wiederholung' => null, 'bisDatum' => '2027-05-04']));
});

test('Eigene Termine: Reihe nur, wenn sie jeden Tag stattfinden und einen letzten haben', static function (): void {
    $run = static fn (array $entry): ?array => OwnEvents::present([$entry + ['titel' => ['de' => 'Yoga'], 'datum' => '2026-12-01', 'bisDatum' => '2027-01-10']], 'de', recordedNow(), 12)[0]['reihe'];
    $whole = ['von' => '2026-12-01', 'bis' => '2027-01-10'];
    same($whole, $run(['wiederholung' => 'taeglich']));
    same($whole, $run(['wiederholung' => 'woechentlich', 'wochentage' => [7, 1, 2, 3, 4, 5, 6]]), 'jeder Wochentag angekreuzt');
    same($whole, $run([]), 'einmal, über mehrere Tage');
    same(null, $run(['wiederholung' => 'taeglich', 'bisDatum' => null]), 'ohne Ende');
    same(null, $run(['wiederholung' => 'woechentlich', 'wochentage' => [6, 7]]));
    same(null, $run(['wiederholung' => 'taeglich', 'datum' => '2027-01-10']), 'ein einziger Tag');
    same(null, $run(['datum' => '2026-12-24', 'bisDatum' => null]));
    same($whole, $run(['von' => '18:00']), 'mehrere Tage mit Uhrzeit');
    same(null, $run(['wiederholung' => 'taeglich', 'faelltAus' => ['2026-12-31']]), 'solange ein Tag dazwischen fehlt, ist es nicht jeder');
    same($whole, $run(['wiederholung' => 'taeglich', 'faelltAus' => ['2026-12-22', '2027-01-11']]), 'vergangene und fremde Tage zählen nicht');
});

test('Eigene Termine: Texte, Kennung und Form', static function (): void {
    $entry = [
        'id' => 'Grill-1', 'titel' => ['de' => 'Grillabend', 'it' => 'Grigliata', 'en' => ''],
        'text' => ['de' => "Auf der Terrasse.\r\n\r\nBei Regen im Haus.", 'it' => '', 'en' => null],
        'ort' => 'Terrasse', 'datum' => '2026-12-24', 'von' => '18:30', 'bis' => '21:00', 'wiederholung' => null, 'wochentage' => [], 'bisDatum' => null,
    ];
    $show = static fn (array $entry, string $lang): array => OwnEvents::present([$entry], $lang, recordedNow(), 12)[0];
    $german = $show($entry, 'de');
    same(['h-grill-1', 'haus', 'Grillabend', ['Auf der Terrasse.', 'Bei Regen im Haus.'], 'Terrasse', 'de'], [
        $german['id'], $german['herkunft'], $german['titel'], $german['absaetze'], $german['ort'], $german['textSprache'],
    ]);
    same([['datum' => '2026-12-24', 'von' => '18:30', 'bis' => '21:00', 'bisDatum' => null]], $german['termine']);
    same(['Grigliata', 'de'], [$show($entry, 'it')['titel'], $show($entry, 'it')['textSprache']], 'der Text ist deutsch');
    same(['Grillabend', 'de'], [$show($entry, 'en')['titel'], $show($entry, 'en')['textSprache']]);
    same([[], 'it'], [$show(['text' => null] + $entry, 'it')['absaetze'], $show(['text' => null] + $entry, 'it')['textSprache']]);

    $source = new RegionEvents();
    $region = $source->present(valley($source), 'de', recordedNow(), 12)[0];
    $keys = array_keys($german);
    $regionKeys = array_keys($region);
    sort($keys);
    sort($regionKeys);
    same($regionKeys, $keys, 'dieselben Felder wie die Veranstaltungen der Region');

    unset($entry['id']);
    $id = $show($entry, 'de')['id'];
    same(1, preg_match('/^h-[0-9a-f]{8}$/', $id));
    same($id, $show(['ort' => 'Garten', 'von' => '19:00'] + $entry, 'de')['id'], 'bleibt, solange Titel und Tag gleich sind');
    same($id, $show(['id' => '../x'] + $entry, 'de')['id'], 'unzulässige Kennung');
    same([$id, "$id-2", "$id-3"], array_column(OwnEvents::present([$entry, $entry, $entry], 'de', recordedNow(), 12), 'id'), 'kopierte Einträge');
});

test('Eigene Termine: eine kaputte Datei stört niemanden', static function (): void {
    foreach ([null, [], ['x'], [null, 5], ['titel' => 'keine Liste'], [['titel' => 'Text statt Sprachen', 'datum' => '2026-12-24']], [['titel' => ['de' => ['x']], 'datum' => '2026-12-24']]] as $file) {
        same([], OwnEvents::present($file, 'de', recordedNow(), 12));
    }
    $odd = ['titel' => ['de' => 'Fest'], 'datum' => '2026-12-24', 'von' => 18, 'bis' => [], 'ort' => ['x'], 'wiederholung' => ['x'], 'wochentage' => 'x', 'bisDatum' => 5, 'text' => 'x', 'id' => 7];
    same([['datum' => '2026-12-24', 'von' => null, 'bis' => null, 'bisDatum' => null]], OwnEvents::present([$odd], 'de', recordedNow(), 12)[0]['termine']);
    same(1, count(OwnEvents::present([['wochentage' => 'x', 'wiederholung' => 'woechentlich'] + $odd], 'de', recordedNow(), 1)));
});

test('Hinweis: Sprache, Ablauf, Rückfall', static function (): void {
    $show = static fn (?array $file, string $lang = 'de', string $now = '2026-12-23T11:45:00+01:00'): ?array => Notice::present($file, $lang, moment($now));
    $notice = ['text' => ['de' => 'Heute kein Abendessen', 'it' => 'Oggi niente cena', 'en' => ''], 'bis' => '2026-12-23T21:00'];
    same(['text' => 'Heute kein Abendessen', 'textSprache' => 'de', 'bis' => '2026-12-23T21:00:00+01:00'], $show($notice));
    same(['Oggi niente cena', 'it'], array_slice(array_values($show($notice, 'it')), 0, 2));
    same(['Heute kein Abendessen', 'de'], array_slice(array_values($show($notice, 'en')), 0, 2));
    ok($show($notice, 'de', '2026-12-23T20:59:59+01:00') !== null, 'bis zuletzt');
    same(null, $show($notice, 'de', '2026-12-23T21:00:00+01:00'));
    same('2026-12-23T23:59:59+01:00', $show(['bis' => '2026-12-23'] + $notice)['bis'], 'ein Tag gilt bis Mitternacht');
    same(null, $show(['bis' => '2026-12-22'] + $notice));
    same(null, $show(['bis' => null] + $notice)['bis'], 'ohne Ende');
    same(null, $show(['bis' => 'morgen'] + $notice)['bis'], 'unlesbares Ende gilt wie keines');
    foreach ([null, [], ['text' => null], ['text' => 'x'], ['text' => ['de' => ' ']]] as $file) {
        same(null, $show($file));
    }
});
