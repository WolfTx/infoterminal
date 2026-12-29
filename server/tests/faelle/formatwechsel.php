<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Http\Response;
use Infoterminal\Live\UnusableAnswer;
use Infoterminal\Source\Avalanches;
use Infoterminal\Source\Bulletin;
use Infoterminal\Source\Departures;
use Infoterminal\Source\Forecast;
use Infoterminal\Source\LiftStatus;
use Infoterminal\Source\RegionEvents;
use Infoterminal\Source\Station;
use Infoterminal\Source\Traffic;

/** Benennt ein Feld um, wo immer es in einer Antwort steht. So sieht es aus, wenn eine Quelle ihren Aufbau ändert. */
$renamed = static function (mixed $answer, string $field) use (&$renamed): mixed {
    if (!is_array($answer)) {
        return $answer;
    }
    $changed = [];
    foreach ($answer as $key => $value) {
        $changed[$key === $field ? "neu_$field" : $key] = $renamed($value, $field);
    }
    return $changed;
};

test('Umbenannt: Lässt sich kein Eintrag mehr lesen, ist das keine Auskunft', static function () use ($renamed): void {
    $lifts = new LiftStatus(['st-martin' => 'smgpoi5e2cdb1f3438e8861894c7c5619b56ae']);
    $cases = [
        [new Departures('gand', 'it:22021:3398', 'de'), 'keine lesbare Abfahrt', ['stopEvents', 'departureTimePlanned', 'transportation', 'destination']],
        [new Traffic(), 'Keine Verkehrsmeldung sagt', ['messageGradId', 'messageTypeId', 'messageZoneId', 'beginDate']],
        [new RegionEvents(), 'Keine der Veranstaltungen', ['Id', 'Detail', 'Title', 'EventDate', 'From', 'Begin']],
        [$lifts, 'keiner der Bergbahnen', ['Id', 'IsOpen']],
        [new Forecast(), 'Vorhersage', ['ForeCastDaily', 'Date', 'MinTemp', 'WeatherCode', 'Temperature']],
        [new Station(), 'Messwert', ['lastUpdated']],
        [new Bulletin('de'), 'Bericht', ['date', 'hour', 'title', 'weather']],
        [new Avalanches('de'), 'Lawinenbericht', [
            'bulletins', 'regions', 'regionID', 'dangerRatings', 'mainValue', 'elevation', 'lowerBound', 'upperBound', 'validTime',
        ]],
    ];
    foreach ($cases as [$source, $reason, $fields]) {
        $name = array_key_first($source->requests(recordedNow()));
        parsed($source); // unverändert lesbar
        foreach ($fields as $field) {
            throws(UnusableAnswer::class, static fn () => parsed($source, $renamed(recording($name), $field)), $reason);
        }
    }
});

test('Umbenannt: Der letzte Stand bleibt mit einem Hinweis stehen, und die Statusseite sagt, woran es liegt', static function () use ($renamed): void {
    $bench = new Bench();
    $bench->recordings = Suite::dir();
    foreach (glob(__DIR__ . '/../aufzeichnungen/*.json') as $file) {
        copy($file, "$bench->recordings/" . basename($file));
    }
    $changes = [
        '/api/abfahrten?halt=gand' => ['abfahrten-gand-de', 'departureTimePlanned', 'Abfahrten Gand, Deutsch', 'keine lesbare Abfahrt'],
        '/api/verkehr' => ['verkehr', 'messageGradId', 'Verkehrsmeldungen', 'Keine Verkehrsmeldung sagt, ob gesperrt ist'],
        '/api/veranstaltungen' => ['veranstaltungen-1', 'EventDate', 'Veranstaltungen der Region', 'Keine der Veranstaltungen ist lesbar'],
        '/api/bahnen' => ['bahnen', 'IsOpen', 'Bergbahnen', 'keiner der Bergbahnen'],
        '/api/wetter' => ['lawinen-de', 'mainValue', 'Lawinenbericht, Deutsch', 'Die Gefahrenstufe im Lawinenbericht ist nicht lesbar'],
    ];
    $ask = static fn (string $path): array => json_decode($bench->get($path)->body, true);
    $before = [];
    foreach ($changes as $path => [$name, $field]) {
        $before[$path] = $ask($path);
        same(false, $before[$path]['veraltet'], $path);
        file_put_contents("$bench->recordings/$name.json", json_encode($renamed(recording($name), $field)));
    }
    $bench->wait('5 minutes');
    foreach (array_keys($changes) as $path) {
        same(['veraltet' => true] + $before[$path], ['veraltet' => true] + $ask($path), $path);
        same(true, $ask($path)['veraltet'], $path);
    }

    $page = $bench->login(Bench::STATUS, '/verwaltung/status')->body;
    foreach ($changes as [, , $source, $reason]) {
        ok(preg_match('~<th scope="row">' . preg_quote($source) . '</th>(.*?)</tr>~s', $page, $match) === 1, $source);
        $row = Bench::text(new Response(200, $match[1]));
        ok(str_starts_with($row, '! Achtung') && str_contains($row, 'heute, 11:45 Uhr') && str_contains($row, $reason), "$source: $row");
    }
});
