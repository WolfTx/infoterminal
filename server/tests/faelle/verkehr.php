<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Source\Traffic;

$list = static function (string $lang = 'de', string $now = '2026-12-23T11:45:00+01:00', ?array $items = null): array {
    $source = new Traffic();
    return $source->present(parsed($source, $items), $lang, moment($now));
};
/** Was in jeder Meldung steht: frei befahrbar, Aktuelle Lage, nicht im Vinschgau */
$usual = ['messageGradId' => '5', 'messageTypeId' => '1', 'messageZoneId' => '1', 'beginDate' => '2026-12-20'];
/** Eine Meldung, geändert um $more, neben einer gewöhnlichen; null = sie ist nicht zu sehen */
$one = static fn (array $more, string $lang = 'de'): ?array => array_column($list($lang, items: [
    $more + ['messageId' => '1', 'placeDe' => 'Ort', 'descriptionDe' => 'Text', 'placeIt' => 'Luogo', 'descriptionIt' => 'Testo'] + $usual,
    ['messageId' => '2', 'placeDe' => 'Anderswo'] + $usual,
]), null, 'id')['1'] ?? null;

test('Verkehr: nur, was heute gilt, nach Gebiet geordnet', static function () use ($list): void {
    $messages = $list();
    $areas = array_count_values(array_column($messages, 'gebiet'));
    same(['martell' => 2, 'vinschgau' => 4, 'paesse' => 6, 'weitere' => 35], $areas, 'in dieser Reihenfolge');
    same(['2822812', '3155312'], array_column(array_slice($messages, 0, 2), 'id'));
    foreach ($messages as $message) {
        ok(($message['von'] ?? '0') <= '2026-12-23' && ($message['bis'] ?? '9') >= '2026-12-23', $message['id']);
        ok($message['text'] !== '' && $message['strasse'] !== '', $message['id']);
    }
    same(count($messages), count(array_unique(array_column($messages, 'id'))));
});

test('Verkehr: darin das Schlimmste zuerst, dann das Neueste', static function () use ($list): void {
    $previous = null;
    foreach ($list() as $message) {
        if ($previous !== null && $previous['gebiet'] === $message['gebiet']) {
            ok(
                $previous['schwere'] > $message['schwere']
                || ($previous['schwere'] === $message['schwere'] && $previous['von'] >= $message['von']),
                "$previous[id] vor $message[id]",
            );
        }
        $previous = $message;
    }
});

test('Verkehr: Straßen und Texte je Sprache, Englisch bekommt Deutsch', static function () use ($list): void {
    same(['LS 2 Martelltal', 'SP 2 Val Martello', 'LS 2 Martelltal'], array_map(static fn (string $lang): string => $list($lang)[0]['strasse'], ['de', 'it', 'en']));
    same($list('de'), $list('en'));
    ok($list('it')[0]['text'] !== $list('de')[0]['text'], 'eigener italienischer Text');
});

test('Verkehr: Meldungen beginnen und enden mit ihrem Tag', static function () use ($list): void {
    $ids = static fn (string $now): array => array_column($list('de', $now), 'id');
    ok(in_array('2822812', $ids('2026-12-23T23:59:00+01:00'), true), 'gilt bis Mitternacht');
    same([], array_intersect(['2822812', '3155312'], $ids('2026-12-24T00:01:00+01:00')));
    ok(!in_array('3053312', $ids('2026-12-31T12:00:00+01:00'), true), 'noch nicht');
    ok(in_array('3053312', $ids('2027-01-01T00:01:00+01:00'), true), 'ab Neujahr');
});

test('Verkehr: Einordnung nach Gebiet', static function () use ($one): void {
    $area = static fn (array $more): string => $one($more)['gebiet'];
    same('martell', $area(['messageStreetNr' => 'LS/SP2']));
    same('martell', $area(['placeDe' => 'Zwischen Morter und Martell']));
    same('martell', $area(['messageZoneId' => '2', 'X' => '10.7269', 'Y' => '46.5169']), 'nach Koordinaten');
    same('weitere', $area(['messageStreetNr' => 'LS/SP22']), 'nicht jede 2');
    same('vinschgau', $area(['messageZoneId' => '2']));
    same('vinschgau', $area(['messageTypeId' => '10', 'placeDe' => 'Vinschger Bahn']));
    same('paesse', $area(['messageZoneId' => '2', 'messageTypeId' => '8']));
    foreach (['Stilfser Joch', 'Umbrailpass', 'Ofenpass', 'Reschenpass', 'Gampenpass', 'Timmelsjoch', 'Jaufenpass', 'Penser Joch'] as $pass) {
        same('paesse', $area(['messageStreetInternetDescDe' => $pass]), $pass);
    }
    same('weitere', $area(['messageStreetInternetDescDe' => 'Jaufenpass', 'messageTypeId' => '12']), 'Baustelle an der Zufahrt');
    same('weitere', $area(['messageStreetInternetDescDe' => 'Grödner Joch', 'messageTypeId' => '8']));
    same('weitere', $area([]));
});

test('Verkehr: Art und Schwere', static function () use ($one): void {
    $kind = static fn (array $more): array => [$one($more)['art'], $one($more)['schwere']];
    same(['sperre', 3], $kind(['messageGradId' => '3', 'subTycodeValue' => 'SPERRE']));
    same(['baustelle', 2], $kind(['messageGradId' => '4', 'subTycodeValue' => 'BAUSTELLE']));
    same(['baustelle', 3], $kind(['messageGradId' => '3', 'subTycodeValue' => 'BAUSTELLE']), 'Vollsperre wegen Baustelle');
    same(['veranstaltung', 1], $kind(['subTycodeValue' => 'VERANSTALTUNG']));
    same(['wetter', 2], $kind(['messageGradId' => '4', 'subTycodeValue' => 'SCHNEEFALL']));
    same(['pass', 3], $kind(['messageGradId' => '3', 'messageTypeId' => '8']));
    same(['info', 1], $kind(['messageGradId' => '3', 'subTycodeValue' => 'INFORMATION']), 'ein Hinweis sperrt nichts');
    same(['behinderung', 1], $kind(['subTycodeValue' => 'ETWAS NEUES']));
    same(['radweg', 3], $kind(['messageGradId' => '3', 'messageTypeId' => '13', 'subTycodeValue' => 'RADWEG_SPERRE']));
    same(['radweg', 2], $kind(['messageGradId' => '4', 'messageTypeId' => '13', 'subTycodeValue' => 'VORSICHT']));
});

test('Verkehr: Eine unbekannte Stufe gilt als Hinweis und steht im Protokoll; ist keine bekannt, ist die Antwort unbrauchbar', static function () use ($list): void {
    $items = recording('verkehr');
    $log = Suite::dir() . '/protokoll.txt';
    ini_set('error_log', $log);
    $list(items: $items);
    same(false, is_file($log), 'die Aufzeichnung kennt nur bekannte Stufen');
    $martell = array_search('2822812', array_column($items, 'messageId'), true);
    $changed = $items;
    $changed[$martell]['messageGradId'] = '7';
    unset($changed[$martell === 0 ? 1 : 0]['messageGradId']);
    same(1, array_column($list(items: $changed), 'schwere', 'id')['2822812']);
    ini_restore('error_log');
    $line = trim(preg_replace('/^\[[^\]]*\] /', '', file_get_contents($log)));
    ok(in_array($line, ['Infoterminal: Verkehrsmeldungen mit unbekanntem messageGradId: 7, fehlt', 'Infoterminal: Verkehrsmeldungen mit unbekanntem messageGradId: fehlt, 7'], true), $line);

    foreach ($items as &$item) {
        $item['messageGradId'] = 'Stufe ' . $item['messageGradId'];
    }
    throws(UnusableAnswer::class, static fn () => $list(items: $items), 'ob gesperrt ist');
});

test('Verkehr: Radwege sind keine Straßen', static function () use ($list): void {
    $cycling = array_filter($list(), static fn (array $message): bool => $message['art'] === 'radweg');
    same(11, count($cycling));
    foreach ($cycling as $message) {
        ok(preg_match('/Rad(route|weg)/', $message['strasse'] . $message['text']) === 1, $message['id']);
    }
    same(['3168913'], array_column(array_filter($cycling, static fn (array $message): bool => $message['gebiet'] === 'vinschgau'), 'id'), 'zwischen Vetzan und Goldrain');
});

test('Verkehr: Was keinen Gast angeht, fällt weg', static function () use ($list): void {
    $all = array_column(recording('verkehr'), null, 'messageId');
    $gone = static function (string $now) use ($all, $list): array {
        $day = substr($now, 0, 10);
        $valid = array_filter($all, static fn (array $item): bool => substr($item['beginDate'] ?? '', 0, 10) <= $day && (($item['endDate'] ?? '') === '' || substr($item['endDate'], 0, 10) >= $day));
        // Der Hinweis zu den Passstraßen steht zweimal da, das ist ein anderer Fall.
        return array_values(array_diff(array_map('strval', array_keys($valid)), array_column($list('de', $now), 'id'), ['2722708']));
    };
    $always = [
        '587808', '587908', // Lavazéjoch und Nigerpass: seit 2011 für lange Fahrzeuge verboten
        '572708', // Falzaregopass: nur für Sattelschlepper verboten
        '587308', '573708', '573608', '609508', // „Keine Beschränkungen.“
        '587208', // Pordoijoch: seit 2024 für lange Fahrzeuge verboten
        '685308', // „Keine Beschränkungen.“
        '572811', // Rettungsgasse in Österreich, seit 2011
    ];
    same($always, $gone('2026-12-23T11:45:00+01:00'));
    same(['3161901', ...$always], $gone('2026-12-25T11:45:00+01:00'), 'Feiertag: auf der Brennerautobahn keine Lastwagen nach Österreich');
});

test('Verkehr: Eine Sperre bleibt immer stehen', static function () use ($list, $one): void {
    ok(in_array('573913', array_column($list(), 'id'), true), 'Radroute, seit 2023 nach einem Steinschlag gesperrt');
    $old = ['messageGradId' => '4', 'subTycodeValue' => 'VORSICHT', 'beginDate' => '2020-01-01'];
    $lorries = ['messageGradId' => '3', 'descriptionDe' => 'Fahrverbot für Lkw über 7,5 t.', 'descriptionIt' => 'Divieto di transito per autocarri.'];
    $nothing = ['placeDe' => 'Keine Beschränkungen.', 'descriptionDe' => '', 'placeIt' => 'Nessuna limitazione.', 'descriptionIt' => ''];
    foreach ([
        'alte Regel' => $old,
        'Lastwagen' => ['placeDe' => ''] + $lorries,
        'nichts zu melden' => $nothing,
        'nichts zu melden, nur auf Deutsch' => ['placeIt' => '', 'descriptionIt' => ''] + $nothing,
    ] as $case => $more) {
        same(null, $one($more), $case);
    }
    foreach ([
        'alt, aber gesperrt' => ['messageGradId' => '3', 'subTycodeValue' => 'SPERRE'] + $old,
        'alt, aber mit Ende' => ['endDate' => '2026-12-31'] + $old,
        'alt, mit Nachtsperre' => ['descriptionDe' => 'NACHTSPERRE von 18:00 bis 08:00 Uhr.'] + $old,
        'alt, nur auf Italienisch gesperrt' => ['descriptionIt' => 'CHIUSO per motivi di sicurezza.'] + $old,
        'noch keine zwei Jahre alt' => ['beginDate' => '2024-12-23'] + $old,
        'ohne Beginn' => ['beginDate' => ''] + $old,
        'Lastwagen und Busse' => ['placeDe' => '', 'descriptionDe' => 'Fahrverbot für Lkw und Busse.'] + $lorries,
        'Lastwagen, dazu Ketten für alle' => ['placeDe' => '', 'descriptionDe' => 'Fahrverbot für Lkw über 7,5 t. Schneeketten sind Pflicht.'] + $lorries,
        'Lastwagen, dazu eine Sperre' => ['placeDe' => '', 'descriptionDe' => 'Fahrverbot für Lkw, ab dem Pass GESPERRT.'] + $lorries,
        'Lastwagen, auf Italienisch gesperrt' => ['placeDe' => '', 'descriptionIt' => 'Strada CHIUSA.'] + $lorries,
        'Anhänger' => ['placeDe' => '', 'descriptionDe' => 'Fahrverbot für alle Fahrzeuge mit Anhänger.'] + $lorries,
        'nichts zu melden, aber gesperrt' => ['messageGradId' => '3'] + $nothing,
        'nichts zu melden, aber auf Italienisch doch' => ['placeIt' => 'Obbligo di catene.'] + $nothing,
    ] as $case => $more) {
        ok($one($more) !== null, $case);
    }
});

test('Verkehr: unvollständige und doppelte Meldungen', static function () use ($list, $one, $usual): void {
    same(['Ort', 'Text'], explode("\n", $one([])['text']));
    same('Luogo', $one(['placeDe' => null, 'descriptionDe' => null, 'descriptionIt' => null])['text'], 'nur italienisch vorhanden');
    same('Ort', $one(['descriptionDe' => '', 'placeIt' => null, 'descriptionIt' => null], 'it')['text'], 'nur deutsch vorhanden');
    same(null, $one(['placeDe' => '', 'descriptionDe' => ' ', 'placeIt' => null, 'descriptionIt' => null]));
    same([null, null, null, null, null], array_values(array_intersect_key($one(['beginDate' => 'x', 'X' => '']), array_flip(['von', 'bis', 'gemeldet', 'lat', 'lon']))));
    $message = ['placeDe' => 'A', 'descriptionDe' => 'B'] + $usual;
    same(['1', '3'], array_column($list(items: [
        ['messageId' => '1'] + $message,
        ['messageId' => '2'] + $message,
        ['messageId' => '3', 'beginDate' => '2026-12-19'] + $message,
    ]), 'id'));
    unset($message['placeDe']);
    same(['7', '7-2', 'ohne', 'ohne-2'], array_column($list(items: [
        ['messageId' => '7', 'placeDe' => 'A'] + $message,
        ['messageId' => '7', 'placeDe' => 'B'] + $message,
        ['placeDe' => 'C'] + $message,
        ['messageId' => '', 'placeDe' => 'D'] + $message,
    ]), 'id'), 'Kennungen sind eindeutig');
    throws(UnusableAnswer::class, static fn () => $list(items: []), 'leer');
    throws(UnusableAnswer::class, static fn () => $list(items: ['fehler' => 'x']), 'Liste');
    throws(UnusableAnswer::class, static fn () => $list(items: [$usual, $usual]), 'Text');
});
