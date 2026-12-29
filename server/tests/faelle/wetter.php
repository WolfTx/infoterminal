<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Source\Avalanches;
use Infoterminal\Source\Bulletin;
use Infoterminal\Source\Forecast;
use Infoterminal\Source\Station;
use Infoterminal\Source\WeatherCodes;

test('Vorhersage: Tageswerte tragen Mitternacht in Weltzeit und landen am richtigen Tag', static function (): void {
    $source = new Forecast();
    $days = $source->present(parsed($source), 'de', recordedNow())['tage'];
    same(5, count($days));
    same([
        'datum' => '2026-12-23', 'min' => -3, 'max' => 3, 'code' => 'c', 'beschreibung' => 'Wolkig',
        'regenProzent' => 5, 'niederschlagMm' => 0, 'sonnenstunden' => 4,
    ], $days[0]);
    same(
        [['2026-12-23', 'c'], ['2026-12-24', 'j'], ['2026-12-25', 'f'], ['2026-12-26', 'b'], ['2026-12-27', 'q']],
        array_map(static fn (array $day): array => [$day['datum'], $day['code']], $days),
    );
    // Im Sommer liegt Mitternacht bei 22:00 Weltzeit.
    $summer = parsed($source, [['ForeCastDaily' => [
        ['Date' => '2026-07-01T22:00:00+00:00', 'MinTemp' => 9, 'MaxTemp' => 21, 'WeatherCode' => 'B', 'WeatherDesc' => 'Heiter'],
    ]]]);
    same(['2026-07-02', 'b', null], [$summer['tage'][0]['datum'], $summer['tage'][0]['code'], $summer['tage'][0]['regenProzent']]);
});

test('Vorhersage: Stunden ab jetzt, Tage ab heute', static function (): void {
    $source = new Forecast();
    $data = parsed($source);
    same(39, count($data['stunden']));
    $hours = $source->present($data, 'de', recordedNow())['stunden'];
    same(37, count($hours));
    same(['2026-12-23T12:00:00+01:00', 'b'], [$hours[0]['zeit'], $hours[0]['code']]);
    same('2026-12-23T12:00:00+01:00', $source->present($data, 'de', moment('2026-12-23T12:00:00+01:00'))['stunden'][0]['zeit']);
    same('2026-12-23T15:00:00+01:00', $source->present($data, 'de', moment('2026-12-23T12:00:01+01:00'))['stunden'][0]['zeit']);

    $midnight = $source->present($data, 'de', moment('2026-12-24T00:00:00+01:00'));
    same(['2026-12-24', 4], [$midnight['tage'][0]['datum'], count($midnight['tage'])]);
    same(['tage' => [], 'stunden' => []], $source->present($data, 'de', moment('2027-01-05')), 'nach Wochen ohne Abruf ist alles vorbei');
});

test('Vorhersage: Beschreibung in jeder Sprache, unbekannte Codes behalten den Text der Quelle', static function (): void {
    $source = new Forecast();
    $data = parsed($source);
    same('Coperto, piogge deboli', $source->present($data, 'it', recordedNow())['tage'][1]['beschreibung']);
    same('Overcast, light rain', $source->present($data, 'en', recordedNow())['tage'][1]['beschreibung']);
    foreach (range('a', 'z') as $code) {
        foreach (['de', 'it', 'en'] as $lang) {
            ok(WeatherCodes::name($code, $lang, 'fehlt') !== 'fehlt', "$code $lang");
        }
    }
    same('Sandsturm', WeatherCodes::name('ß', 'it', 'Sandsturm'));
});

test('Vorhersage: ohne Tage ist die Antwort unbrauchbar', static function (): void {
    foreach ([[], [[]], [['ForeCastDaily' => null]], [['ForeCastDaily' => [['Date' => 'x'], ['Date' => '2026-12-22T23:00:00Z']]]], ['Message' => 'quota']] as $answer) {
        throws(UnusableAnswer::class, static fn () => parsed(new Forecast(), $answer), 'keine Tage');
    }
});

test('Vorhersage: Ohne Stundenwerte bleiben die Tage, unlesbare sind ein Fehler', static function (): void {
    $answer = recording('wetter-vorhersage');
    unset($answer[0]['Forecast3HoursInterval']);
    same([5, 0], array_map('count', array_values(parsed(new Forecast(), $answer))));
    foreach ([['Date' => '2026-12-23T11:00:00Z', 'Temp' => 3], ['Date' => 'x', 'Temperature' => 3], ['Date' => '2026-12-23T11:00:00Z', 'Temperature' => 3]] as $hour) {
        $answer[0]['Forecast3HoursInterval'] = [$hour];
        throws(UnusableAnswer::class, static fn () => parsed(new Forecast(), $answer), 'Stundenwerte');
    }
});

test('Messstation: Werte von 11:40, fehlende als null', static function (): void {
    $source = new Station();
    same([
        'station' => 'Hintermartell', 'hoehe' => 1720, 'gemessen' => '2026-12-23T11:40:00+01:00', 'temperatur' => -0.7,
        'feuchte' => 77, 'windKmh' => 9.4, 'boeenKmh' => 15.5, 'windRichtung' => 'S', 'niederschlagMm' => 0, 'schneehoeheCm' => null,
    ], $source->present(parsed($source), 'de', recordedNow()));
    same('Alta Val Martello', $source->present(parsed($source), 'it', recordedNow())['station']);
});

test('Messstation: Himmelsrichtung in der Schreibweise der Sprache', static function (): void {
    $source = new Station();
    $directions = static function (string $value) use ($source): array {
        $data = parsed($source, ['dd' => $value] + recording('wetter-station'));
        return array_map(static fn (string $lang): ?string => $source->present($data, $lang, recordedNow())['windRichtung'], ['de', 'it', 'en']);
    };
    same(['NO', 'NE', 'NE'], $directions('NE'));
    same(['SW', 'SO', 'SW'], $directions('SW'));
    same(['O', 'E', 'E'], $directions('E'));
    same([null, null, null], $directions('--'));
    same([null, null, null], $directions(''));
    same([null, null, null], $directions('<b>'));
});

test('Messstation: was älter als drei Stunden ist, gilt nicht mehr als „jetzt“', static function (): void {
    $source = new Station();
    $data = parsed($source);
    ok($source->present($data, 'de', moment('2026-12-23T14:40:00+01:00')) !== null, 'nach genau drei Stunden');
    same(null, $source->present($data, 'de', moment('2026-12-23T14:40:01+01:00')));
    throws(UnusableAnswer::class, static fn () => parsed($source, ['t' => '5']), 'Zeitangabe');
    throws(UnusableAnswer::class, static fn () => parsed($source, ['lastUpdated' => '2026-12-23T11:40:00', 't' => '--', 'altitude' => 1720]), 'Messwert');
});

test('Landeswetter: Bericht und Bergwetter von heute und morgen', static function (): void {
    $source = new Bulletin('de');
    $data = $source->present(parsed($source), recordedNow());
    same([
        'ausgegeben', 'titel', 'text', 'lage', 'temperaturen', 'tendenzTitel', 'tendenz',
    ], array_keys($data['land']));
    same(['2026-12-23T11:00:00+01:00', 'Sonne und Wolken', 'Samstag sonnig'], [$data['land']['ausgegeben'], $data['land']['titel'], $data['land']['tendenzTitel']]);
    same(['Sonne und Wolken', 'Teils stürmischer Wind'], array_column($data['berge'], 'titel'));
    $today = $data['berge'][0];
    same(['2026-12-23', '07:56', '16:33', null], [$today['datum'], $today['sonnenaufgang'], $today['sonnenuntergang'], $today['schneefallgrenze']]);
    same([3, -3, -8, -14, 1600], [$today['temp1000'], $today['temp2000'], $today['temp3000'], $today['temp4000'], $today['nullgrad']]);
    foreach (['it', 'en'] as $lang) {
        $other = (new Bulletin($lang));
        ok($other->present(parsed($other), recordedNow())['land']['titel'] !== 'Sonne und Wolken', "eigener Text in $lang");
    }
});

test('Landeswetter: nach Mitternacht wird „morgen“ zu heute', static function (): void {
    $source = new Bulletin('de');
    $data = parsed($source);
    $night = $source->present($data, moment('2026-12-24T00:30:00+01:00'));
    same('Von Norden her zunehmend unbeständig', $night['land']['titel']);
    same(['2026-12-24'], array_column($night['berge'], 'datum'));
    same(['land' => null, 'berge' => []], $source->present($data, moment('2026-12-25T00:30:00+01:00')));
});

test('Landeswetter: Schneefallgrenze als ein Wert, als Bereich oder gar nicht', static function (): void {
    $source = new Bulletin('de');
    $data = parsed($source, recording('sonderfaelle/wetter-bericht-schneefallgrenze'));
    same([['von' => 1200, 'bis' => 1200], ['von' => 800, 'bis' => 1200]], array_column($data['berge'], 'schneefallgrenze'));
});

test('Landeswetter: fehlende Teile lassen den Rest stehen, ein leerer Bericht ist ein Fehler', static function (): void {
    $source = new Bulletin('de');
    $answer = recording('wetter-bericht-de');
    unset($answer['mountainToday'], $answer['evolution'], $answer['tomorrow']['title']);
    $data = $source->present(parsed($source, $answer), recordedNow());
    same(['2026-12-24'], array_column($data['berge'], 'datum'));
    same([null, 'Samstag sonnig'], [$data['land']['tendenz'], $data['land']['tendenzTitel']]);
    unset($answer['mountainTomorrow']);
    same([], parsed($source, $answer)['berge'], 'ganz ohne Bergwetter');
    $answer['mountainTomorrow'] = ['date' => '2026-12-24T00:00:00', 'titel' => 'x'];
    throws(UnusableAnswer::class, static fn () => parsed($source, $answer), 'Bergwetter');
    throws(UnusableAnswer::class, static fn () => parsed($source, []), 'Bericht');
    throws(UnusableAnswer::class, static fn () => parsed($source, ['date' => '2026-12-23T00:00:00', 'hour' => '11:00']), 'Bericht');
});

/** Lawinenbericht mit einer Region je Eintrag: [Kennung, Stufen] */
$avalanches = static function (array ...$regions): array {
    $bulletins = [];
    foreach ($regions as [$id, $ratings]) {
        $bulletins[] = [
            'regions' => [['regionID' => 'AT-07-29-01'], ['regionID' => $id]],
            'validTime' => ['startTime' => '2026-12-22T16:00:00Z', 'endTime' => '2026-12-23T16:00:00Z'],
            'dangerRatings' => $ratings,
        ];
    }
    return ['bulletins' => $bulletins];
};

test('Lawinen: Stufen, Höhen, Probleme und Texte in allen Sprachen', static function (): void {
    $expected = [
        'de' => ['Ortlergruppe', ['Altschnee']],
        'it' => ['Gruppo dell’Ortles', ['Strati deboli persistenti']],
        'en' => ['Ortler Range', ['Persistent weak layers']],
    ];
    foreach ($expected as $lang => [$region, $problems]) {
        $source = new Avalanches($lang);
        $report = $source->present(parsed($source), recordedNow());
        same([3, [
            ['stufe' => 2, 'von' => null, 'bis' => 'waldgrenze'],
            ['stufe' => 3, 'von' => 'waldgrenze', 'bis' => null],
        ]], [$report['hoechste'], $report['stufen']]);
        same([$region, $problems], [$report['gebiet'], $report['probleme']]);
        same(['2026-12-22T17:00:00+01:00', '2026-12-23T17:00:00+01:00'], [$report['gueltigVon'], $report['gueltigBis']]);
        ok(!preg_match('/<|&\w+;|  /', $report['ueberschrift'] . $report['text']), "$lang ohne Tags und Entitäten");
        same(2, count(explode("\n", $report['text'])), 'zwei Absätze');
    }
});

test('Lawinen: Leere Satzbausteine hinterlassen keine Spur', static function () use ($avalanches): void {
    $answer = $avalanches(['IT-32-BZ-14', [['mainValue' => 'low']]], ['IT-32-BZ-15', [['mainValue' => 'low']]]);
    $answer['bulletins'][0]['avalancheActivity'] = [
        'highlights' => 'Neve ventata (--) in quota.',
        'comment' => '<p>Sfavorevoli sono i punti di passaggio da poca a molta neve, (--). Attenzione.</p><p>(--)</p>',
    ];
    $report = parsed(new Avalanches('it'), $answer)['bericht'];
    same(['Neve ventata in quota.', 'Sfavorevoli sono i punti di passaggio da poca a molta neve. Attenzione.'], [$report['ueberschrift'], $report['text']]);

    $answer['bulletins'][0]['avalancheActivity'] = [
        'highlights' => '(--), Vorsicht auch an sehr steilen Schattenhängen,, vor allem im Osten,.',
        'comment' => '<p>Die Gefahr steigt an. (--), oberhalb der Waldgrenze. (--). Achtung: (--) älterer Triebschnee. (--). (--), auch dort.</p>',
    ];
    $report = parsed(new Avalanches('de'), $answer)['bericht'];
    same(['Vorsicht auch an sehr steilen Schattenhängen, vor allem im Osten.', 'Die Gefahr steigt an. Oberhalb der Waldgrenze. Achtung: älterer Triebschnee. Auch dort.'], [$report['ueberschrift'], $report['text']]);
});

test('Lawinen: höhere Stufe der beiden Regionen, bei Gleichstand die Ortlergruppe', static function () use ($avalanches): void {
    $source = new Avalanches('de');
    $region = static fn (array $answer): ?array => parsed($source, $answer)['bericht'];
    $moderate = [['mainValue' => 'moderate']];
    same(['Ultental', 4], [
        ($report = $region($avalanches(['IT-32-BZ-14', $moderate], ['IT-32-BZ-15', [['mainValue' => 'high', 'elevation' => ['lowerBound' => '2200']]]])))['gebiet'],
        $report['hoechste'],
    ]);
    same([['stufe' => 4, 'von' => 2200, 'bis' => null]], $report['stufen']);
    same('Ortlergruppe', $region($avalanches(['IT-32-BZ-15', $moderate], ['IT-32-BZ-14', $moderate]))['gebiet']);
    same('Ultental', $region($avalanches(['IT-32-BZ-14', [['mainValue' => 'no_rating']]], ['IT-32-BZ-15', $moderate]))['gebiet']);
    same(5, $region($avalanches(['IT-32-BZ-14', [['mainValue' => 'very_high']]], ['IT-32-BZ-15', $moderate]))['hoechste']);
});

test('Lawinen: im Frühjahr zählt die Tageshälfte mit der höheren Stufe', static function () use ($avalanches): void {
    $ratings = [
        ['mainValue' => 'low', 'validTimePeriod' => 'earlier'],
        ['mainValue' => 'moderate', 'validTimePeriod' => 'later', 'elevation' => ['upperBound' => 'treeline']],
        ['mainValue' => 'considerable', 'validTimePeriod' => 'later', 'elevation' => ['lowerBound' => 'treeline', 'upperBound' => '3000']],
    ];
    same([
        ['stufe' => 2, 'von' => null, 'bis' => 'waldgrenze'],
        ['stufe' => 3, 'von' => 'waldgrenze', 'bis' => 3000],
    ], parsed(new Avalanches('de'), $avalanches(['IT-32-BZ-14', $ratings], ['IT-32-BZ-15', [['mainValue' => 'no_rating']]]))['bericht']['stufen']);
});

test('Lawinen: Kein Bericht ist im Sommer eine Auskunft, von November bis April ein Ausfall', static function () use ($avalanches): void {
    $source = new Avalanches('de');
    ok($source->acceptsMissing(), '„nicht gefunden“ kommt bis zu parse()');
    $high = [['mainValue' => 'high']];
    $missing = [
        'nicht gefunden' => [null, 'keinen Lawinenbericht'],
        'leer' => [['bulletins' => []], 'keinen Lawinenbericht'],
        'nur fremde Regionen' => [$avalanches(['IT-32-BZ-1', $high]), 'Region Ortlergruppe'],
        'nur eine der beiden eigenen' => [$avalanches(['IT-32-BZ-14', [['mainValue' => 'low']]]), 'Region Ultental'],
    ];
    foreach ($missing as $case => [$answer, $reason]) {
        $parse = static fn (string $day): ?array => $source->parse(['lawinen-de' => $answer], moment("{$day}T12:00:00+01:00"))['bericht'];
        foreach (['2026-11-01', '2026-12-23', '2027-04-30'] as $day) {
            throws(UnusableAnswer::class, static fn () => $parse($day), $reason);
        }
        foreach (['2026-10-31', '2027-05-01'] as $day) {
            same($case === 'nur eine der beiden eigenen' ? 1 : null, $parse($day)['hoechste'] ?? null, "$case am $day");
        }
    }
    throws(UnusableAnswer::class, static fn () => parsed($source, ['wartung' => 'ja'], moment('2027-07-01')), 'ohne Regionen');
});

test('Lawinen: Nicht eingestuft ist eine Auskunft, eine unlesbare Stufe nie', static function () use ($avalanches): void {
    $source = new Avalanches('de');
    $unrated = [['mainValue' => 'no_snow']];
    same(['bericht' => null], parsed($source, $avalanches(['IT-32-BZ-14', $unrated], ['IT-32-BZ-15', [['mainValue' => 'no_rating']]])));
    foreach ([[], [[]], [['mainValue' => 'extreme']], [['mainValue' => 'low'], ['mainValue' => 'extreme']]] as $ratings) {
        // Auch im Sommer: Steht die Region da, muss ihre Stufe lesbar sein.
        throws(UnusableAnswer::class, static fn () => parsed($source, $avalanches(['IT-32-BZ-14', $ratings], ['IT-32-BZ-15', $unrated]), moment('2027-07-01')), 'Gefahrenstufe');
    }
    $answer = $avalanches(['IT-32-BZ-14', $unrated], ['IT-32-BZ-15', $unrated]);
    unset($answer['bulletins'][0]['validTime']['endTime']);
    throws(UnusableAnswer::class, static fn () => parsed($source, $answer), 'wie lange');
});

test('Lawinen: nach Ablauf nichts statt etwas Falschem', static function (): void {
    $source = new Avalanches('de');
    $data = parsed($source);
    ok($source->present($data, moment('2026-12-23T19:00:00+01:00')) !== null, 'zwei Stunden Spielraum');
    same(null, $source->present($data, moment('2026-12-23T19:00:01+01:00')));
});
