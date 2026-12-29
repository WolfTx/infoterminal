<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Source\Departures;
use Infoterminal\Source\LiftStatus;

$stop = static fn (string $id, string $lang): Departures =>
    new Departures($id, ['gand' => 'it:22021:3398', 'goldrain' => 'it:22021:123', 'latsch' => 'it:22021:144'][$id], $lang);
$show = static fn (string $id, string $lang, string $now = '2026-12-23T11:45:00+01:00'): array =>
    $stop($id, $lang)->present(parsed($stop($id, $lang)), moment($now));

test('Abfahrten: Namen der Haltestellen je Sprache', static function () use ($show): void {
    same(['Martell, Gand', 'Martello, Gand', 'Martell, Gand'], [$show('gand', 'de')['name'], $show('gand', 'it')['name'], $show('gand', 'en')['name']]);
    same(['Bahnhof Goldrain', 'goldrain'], [$show('goldrain', 'de')['name'], $show('goldrain', 'de')['halt']]);
});

test('Abfahrten: Ortszeit, Echtzeit und Verspätung', static function () use ($show): void {
    $list = $show('goldrain', 'de')['abfahrten'];
    same(12, count($list));
    same([
        'linie' => 'B250', 'art' => 'bus', 'ziel' => 'Meran Express', 'geplant' => '2026-12-23T11:50:00+01:00', 'erwartet' => '2026-12-23T11:50:30+01:00',
        'verspaetung' => 0, 'echtzeit' => true, 'faelltAus' => false, 'steig' => null,
    ], $list[0]);
    $late = array_values(array_filter($list, static fn (array $departure): bool => $departure['verspaetung'] === 10))[0];
    same(['Mals Express', '2026-12-23T12:08:00+01:00', '2026-12-23T12:18:00+01:00'], [$late['ziel'], $late['geplant'], $late['erwartet']]);
    $train = array_values(array_filter($list, static fn (array $departure): bool => $departure['art'] === 'bahn'))[0];
    same(['250', '1'], [$train['linie'], $train['steig']], 'Linie statt Zugnummer, Bahnsteig nur bei Zügen');
    same(['262'], array_values(array_unique(array_column($show('gand', 'de')['abfahrten'], 'linie'))));
});

test('Abfahrten: Meldungen kurz, ohne Tags und ohne Wiederholung', static function () use ($show): void {
    same(['Züge verkehren zwischen Meran und Mals im Stundentakt – direkt und umsteigefrei.'], $show('goldrain', 'de')['meldungen']);
    same([], $show('gand', 'de')['meldungen']);
});

test('Abfahrten: Englisch teilt sich Abruf und Namen mit Deutsch', static function () use ($stop): void {
    same(['abfahrten-gand-de', 'abfahrten-gand-it', 'abfahrten-gand-de'], array_map(static fn (string $lang): string => $stop('gand', $lang)->name(), ['de', 'it', 'en']));
    same(1, preg_match('/name_dm=it%3A22021%3A3398&language=de$/', $stop('gand', 'en')->requests(recordedNow())['abfahrten-gand-de']));
});

test('Abfahrten: auf Englisch heißen Meran und Bozen wie in den Inhalten', static function () use ($stop, $show): void {
    $destinations = static fn (string $lang): array => array_values(array_unique(array_column($show('goldrain', $lang)['abfahrten'], 'ziel')));
    same(['Meran Express', 'Martell Dorf', 'Mals Express', 'Meran', 'Mals', 'Schlanders'], $destinations('de'));
    same(['Merano Express', 'Martell Dorf', 'Mals Express', 'Merano', 'Mals', 'Schlanders'], $destinations('en'), 'übrige Orte bleiben deutsch');
    same(['Merano Express', 'Martello Paese', 'Malles Express', 'Merano', 'Malles', 'Silandro'], $destinations('it'));

    $names = static function (string ...$names) use ($stop): array {
        $events = array_map(static fn (int $hour, string $name): array => [
            'departureTimePlanned' => "2026-12-23T$hour:00:00Z",
            'transportation' => ['number' => '1', 'destination' => ['name' => $name]],
        ], range(11, 10 + count($names)), $names);
        $source = $stop('goldrain', 'en');
        return array_column($source->present(parsed($source, ['locations' => [['name' => 'Goldrain']], 'stopEvents' => $events]), recordedNow())['abfahrten'], 'ziel');
    };
    same(['Bolzano, Bahnhof', 'Bahnhof Merano', 'Meraner Höhe', 'Merano'], $names('Bozen, Bahnhof', 'Bahnhof Meran', 'Meraner Höhe', 'Merano'));
});

test('Abfahrten: Der Bus nach Schlanders hält auch in Goldrain, und in Gand steht das dabei', static function () use ($stop, $show): void {
    $destinations = static fn (string $id, string $lang): array => array_values(array_unique(array_column($show($id, $lang)['abfahrten'], 'ziel')));
    same(['Martell Dorf', 'Schlanders über Goldrain', 'Goldrain'], $destinations('gand', 'de'));
    same(['Martello Paese', 'Silandro via Coldrano', 'Coldrano'], $destinations('gand', 'it'));
    same(['Martell Dorf', 'Schlanders via Goldrain', 'Goldrain'], $destinations('gand', 'en'));
    same(true, in_array('Schlanders', $destinations('goldrain', 'de'), true), 'in Goldrain selbst bleibt es beim Endziel');

    // Fährt ein solcher Bus erst ins Dorf, heißt der erste Halt wie bei den übrigen. Eine andere Linie
    // muss nicht in Goldrain halten.
    $loop = recording('sonderfaelle/abfahrten-gand-schleife');
    foreach ($loop['stopEvents'] as &$event) {
        $event['transportation']['destination']['name'] = 'Schlanders';
    }
    unset($event);
    $loop['stopEvents'][2]['transportation']['disassembledName'] = '261';
    same(['Schlanders über Goldrain', 'Martell Dorf', 'Schlanders', 'Schlanders über Goldrain'], array_slice(array_column(parsed($stop('gand', 'de'), $loop)['abfahrten'], 'ziel'), 0, 4));
});

test('Abfahrten: der Bus, der in Gand erst ins Dorf und dann weiterfährt, steht mit beiden Zielen da', static function () use ($stop): void {
    $loop = recording('sonderfaelle/abfahrten-gand-schleife');
    $board = static function (string $id, string $lang, array $answer) use ($stop): array {
        $data = parsed($stop($id, $lang), $answer)['abfahrten'];
        return array_map(static fn (array $departure): string => substr($departure['geplant'], 11, 5) . " $departure[ziel]", $data);
    };
    same([
        '09:24 Martell Dorf', '09:28 Martell Dorf', '09:31 Goldrain', '09:35 Martell, Enzianhütte',
        '16:24 Martell Dorf', '16:29 Martell Dorf', '16:31 Goldrain', '16:36 Latsch Bahnhof',
    ], $board('gand', 'de', $loop));
    same('09:28 Martello Paese', $board('gand', 'it', $loop)[1]);
    same('09:28 Martell, Enzianhütte', $board('latsch', 'de', $loop)[1], 'nur, wo der Umweg bekannt ist');

    // Ist der erste Halt vorbei, liefert die Quelle nur noch den zweiten, und der behält sein Ziel.
    $only = static fn (int ...$keep): array => ['stopEvents' => array_values(array_intersect_key($loop['stopEvents'], array_flip($keep)))] + $loop;
    same(['09:31 Goldrain', '09:35 Martell, Enzianhütte'], $board('gand', 'de', $only(2, 3)));

    // Dieselbe Fahrt am nächsten Tag ist kein zweiter Halt.
    $tomorrow = $only(3);
    $tomorrow['stopEvents'][] = ['departureTimePlanned' => '2026-12-25T08:35:00Z'] + $tomorrow['stopEvents'][0];
    same(['09:35 Martell, Enzianhütte', '09:35 Martell, Enzianhütte'], $board('gand', 'de', $tomorrow));
});

test('Abfahrten: was länger als eine Minute vorbei ist, fehlt; Verspätetes bleibt', static function () use ($show): void {
    $first = static fn (string $now): array => $show('goldrain', 'de', $now)['abfahrten'][0];
    same('2026-12-23T11:50:00+01:00', $first('2026-12-23T11:51:30+01:00')['geplant'], 'erwartet 11:50:30, eine Minute später noch da');
    same('2026-12-23T12:08:00+01:00', $first('2026-12-23T11:51:31+01:00')['geplant']);
    $late = $first('2026-12-23T12:15:00+01:00');
    same(['2026-12-23T12:08:00+01:00', 10], [$late['geplant'], $late['verspaetung']], 'der verspätete Bus kommt noch');
    same([], $show('goldrain', 'de', '2026-12-24T12:00:00+01:00')['abfahrten']);
});

/** Eine Abfahrt um 12:00, geändert um $more, neben einer gewöhnlichen; null = nicht lesbar */
$one = static function (array $more) use ($stop): ?array {
    $bus = static fn (string $line): array => [
        'departureTimePlanned' => '2026-12-23T11:00:00Z',
        'transportation' => ['number' => $line, 'destination' => ['name' => 'Goldrain'], 'product' => ['class' => 6]],
    ];
    $answer = ['locations' => [['name' => 'Gand']], 'stopEvents' => [array_replace_recursive($bus('262'), $more), $bus('999')]];
    return array_column(parsed($stop('gand', 'de'), $answer)['abfahrten'], null, 'linie')['262'] ?? null;
};

test('Abfahrten: ohne Echtzeit gilt der Fahrplan', static function () use ($one): void {
    $departure = $one([]);
    same([false, 0, '2026-12-23T12:00:00+01:00', false], [$departure['echtzeit'], $departure['verspaetung'], $departure['erwartet'], $departure['faelltAus']]);
    $ignored = $one(['departureTimeEstimated' => '2026-12-23T11:09:00Z']);
    same([false, '2026-12-23T12:00:00+01:00'], [$ignored['echtzeit'], $ignored['erwartet']], 'nicht überwacht heißt keine Echtzeit');
    $early = $one(['departureTimeEstimated' => '2026-12-23T10:58:30Z', 'isRealtimeControlled' => true]);
    same([true, -2], [$early['echtzeit'], $early['verspaetung']], 'zu früh');
    $impossible = $one(['departureTimeEstimated' => '2026-12-23T10:42:30Z', 'isRealtimeControlled' => true]);
    same([false, 0, '2026-12-23T12:00:00+01:00'], [$impossible['echtzeit'], $impossible['verspaetung'], $impossible['erwartet']], 'eine Viertelstunde zu früh gibt es nicht');
});

test('Abfahrten: Die Enzianhütte heißt immer gleich, auch wenn die Quelle zwei Namen dafür hat', static function () use ($one): void {
    $name = static fn (string $source): string => $one(['transportation' => ['destination' => ['name' => $source]]])['ziel'];
    same(['Martell, Enzianhütte', 'Martell, Enzianhütte'], array_map($name, ['Enzianhütte', 'Martell - Enzianhütte']));
    same(['Martello, Rifugio Genziana', 'Martello, Rifugio Genziana'], array_map($name, ['Rifugio Genziana', 'Martello - Rifugio Genziana']));
    same('Martell Dorf', $name('Martell Dorf'));
});

test('Abfahrten: Ausfälle und Verkehrsmittel', static function () use ($one): void {
    foreach (['TRIP_CANCELLED' => true, 'DEPARTURE_CANCELLED' => true, 'ARRIVAL_CANCELLED' => false, 'MONITORED' => false] as $status => $cancelled) {
        same($cancelled, $one(['realtimeStatus' => [$status]])['faelltAus'], $status);
    }
    same(true, $one(['isCancelled' => true])['faelltAus']);
    foreach ([0 => 'bahn', 13 => 'bahn', 8 => 'seilbahn', 6 => 'bus', 17 => 'bus', 99 => 'bus'] as $class => $kind) {
        same($kind, $one(['transportation' => ['product' => ['class' => $class]]])['art'], "Klasse $class");
    }
    same(null, $one(['transportation' => ['destination' => ['name' => '']]]), 'ohne Ziel unbrauchbar');
    same(null, $one(['departureTimePlanned' => 'bald']));
});

test('Abfahrten: ein Verstärkerbus ist keine zweite Abfahrt', static function () use ($stop): void {
    $bus = static fn (string $time, array $more = []): array => $more + [
        'departureTimePlanned' => "2026-12-23T$time:00Z",
        'transportation' => ['number' => '262', 'destination' => ['name' => 'Goldrain'], 'product' => ['class' => 6]],
    ];
    $list = static fn (array ...$events): array => array_map(
        static fn (array $departure): string => substr($departure['geplant'], 11, 5) . ($departure['faelltAus'] ? ' fällt aus' : ''),
        parsed($stop('gand', 'de'), ['locations' => [['name' => 'Gand']], 'stopEvents' => $events])['abfahrten'],
    );
    $cancelled = ['isCancelled' => true];
    same(['12:00', '13:00'], $list($bus('11:00'), $bus('11:00'), $bus('12:00')));
    same(['12:00', '13:00'], $list($bus('11:00', $cancelled), $bus('11:00'), $bus('12:00')), 'einer fährt');
    same(['12:00'], $list($bus('11:00'), $bus('11:00', $cancelled)));
    same(['12:00 fällt aus'], $list($bus('11:00', $cancelled), $bus('11:00', $cancelled)));
});

test('Abfahrten: Ganz ohne Abfahrten stimmt etwas nicht, denn nachts stehen schon die von morgen da', static function () use ($stop): void {
    $source = $stop('gand', 'de');
    $tomorrow = [['departureTimePlanned' => '2026-12-24T05:24:00Z', 'transportation' => ['number' => '262', 'destination' => ['name' => 'Goldrain']]]];
    $night = parsed($source, ['locations' => [['name' => 'Gand']], 'stopEvents' => $tomorrow]);
    same(['2026-12-24T06:24:00+01:00'], array_column($source->present($night, moment('2026-12-23T23:30:00+01:00'))['abfahrten'], 'geplant'));
    foreach ([[], ['stopEvents' => []]] as $none) {
        throws(UnusableAnswer::class, static fn () => parsed($source, ['locations' => [['name' => 'Gand']]] + $none), 'keine lesbare Abfahrt');
    }
    throws(UnusableAnswer::class, static fn () => parsed($source, ['locations' => []]), 'Haltestelle');
    throws(UnusableAnswer::class, static fn () => parsed($source, ['systemMessages' => [['code' => -8011]]]), 'Haltestelle');
});

test('Bergbahnen: offen, geschlossen, unbekannt', static function (): void {
    $ids = [
        'st-martin' => 'smgpoi5e2cdb1f3438e8861894c7c5619b56ae',
        'tarscher-alm' => 'smgpoi9c6d7b88aac1b6639a63d7e07e0f0052',
        'gibt-es-nicht' => 'smgpoi00000000000000000000000000000000',
    ];
    $source = new LiftStatus($ids);
    same(1, preg_match('/idlist=smgpoi5e2cdb1f3438e8861894c7c5619b56ae,smgpoi9c6d7b88aac1b6639a63d7e07e0f0052,/', $source->requests(recordedNow())['bahnen']));
    same([
        ['id' => 'st-martin', 'offen' => true],
        ['id' => 'tarscher-alm', 'offen' => false],
        ['id' => 'gibt-es-nicht', 'offen' => null],
    ], $source->present(parsed($source)));

    $status = static fn (array $item): ?bool => (new LiftStatus(['a' => 'x']))->present(parsed(new LiftStatus(['a' => 'x']), ['Items' => [['Id' => 'x'] + $item]]))[0]['offen'];
    same(null, $status(['IsOpen' => null]), 'nichts eingetragen');
    same(null, $status(['IsOpen' => 'true']), 'nur echte Wahrheitswerte');
    same(null, $status(['IsOpen' => true, 'Active' => false]), 'stillgelegt');
    throws(UnusableAnswer::class, static fn () => parsed($source, ['Message' => 'quota']), 'Liste');
    throws(UnusableAnswer::class, static fn () => parsed($source, ['Items' => []]), 'keiner der Bergbahnen');
});

test('Bergbahnen: eine neue Bahn in den Inhalten braucht keinen neuen Abruf der Form', static function (): void {
    $data = parsed(new LiftStatus(['alt' => 'x']), ['Items' => [['Id' => 'x', 'IsOpen' => true]]]);
    same([['id' => 'neu', 'offen' => null], ['id' => 'umbenannt', 'offen' => true]], (new LiftStatus(['neu' => 'y', 'umbenannt' => 'x']))->present($data));
});
