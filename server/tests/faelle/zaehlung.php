<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\TopicCounter;

$sums = static fn (Bench $bench): array => (new TopicCounter($bench->app()->storage, $bench->app()->clock))->sums([1, 7, 30]);

test('Zählt je Tag und Thema und hält sonst nichts fest', static function () use ($sums): void {
    $bench = new Bench();
    foreach (['wandern', 'wandern', 'start'] as $topic) {
        same(['{"ok":true}', 200], [($response = $bench->send('/api/zaehlung', ['thema' => $topic, 'name' => 'Rossi', 'adresse' => 'x'], []))->body, $response->status], $topic);
    }
    same(['tage' => ['2026-12-23' => ['wandern' => 2, 'start' => 1]], 'bremse' => ['minute' => '2026-12-23 11:45', 'anzahl' => 3]], $bench->data('zaehlung.json'));
    foreach (['', 'unbekannt', 'Wandern', '../x', 5, null, ['wandern']] as $topic) {
        same(400, $bench->send('/api/zaehlung', ['thema' => $topic], [])->status, json_encode($topic));
    }
    same(400, $bench->send('/api/zaehlung', '{kaputt', [])->status);
    same(405, $bench->get('/api/zaehlung')->status);
    same(['wandern' => [1 => 2, 7 => 2, 30 => 2], 'start' => [1 => 1, 7 => 1, 30 => 1]], $sums($bench));
});

test('Kennt genau die Themen der Oberfläche', static function (): void {
    $source = @file_get_contents(dirname(__DIR__, 3) . '/web/src/lib/route.ts') . @file_get_contents(dirname(__DIR__, 3) . '/web/src/lib/topics.ts');
    if (!preg_match('/TOPIC_INFO[^{]*\{(.*?)\n\};/s', $source, $match)) {
        throw new Skipped('web/src/lib/topics.ts fehlt oder ist anders aufgebaut');
    }
    preg_match_all('/^  (\w+):/m', $match[1], $topics);
    $expected = [...$topics[1], 'start'];
    $known = array_keys(TopicCounter::TOPICS);
    sort($expected);
    sort($known);
    same($expected, $known);
});

test('Bremse: höchstens sechzig Aufrufe in einer Minute, danach geht es weiter', static function (): void {
    $bench = new Bench();
    for ($call = 1; $call <= 60; $call++) {
        same(200, $bench->send('/api/zaehlung', ['thema' => 'wetter'], [])->status, "Aufruf $call");
    }
    $refused = $bench->send('/api/zaehlung', ['thema' => 'wetter'], []);
    same([429, '60'], [$refused->status, $refused->headers['Retry-After']]);
    same(60, $bench->data('zaehlung.json')['tage']['2026-12-23']['wetter']);
    $bench->wait('1 minute');
    same(200, $bench->send('/api/zaehlung', ['thema' => 'wetter'], [])->status);
});

test('Fremde Seiten können weder mitzählen noch die Minute aufbrauchen', static function (): void {
    $bench = new Bench();
    $from = static fn (?string $site): int => $bench->send('/api/zaehlung', ['thema' => 'wetter'], $site === null ? [] : ['Sec-Fetch-Site' => $site])->status;
    foreach (range(1, 100) as $call) {
        same(403, $from($call % 2 ? 'cross-site' : 'same-site'));
    }
    same(null, $bench->data('zaehlung.json'));
    same([200, 200], [$from('same-origin'), $from(null)], 'die eigene Seite und Browser, die nichts dazu sagen');
    same(2, $bench->data('zaehlung.json')['tage']['2026-12-23']['wetter']);
});

test('Abgeschaltet: kein Fehler, aber auch keine Zahl', static function () use ($sums): void {
    $bench = new Bench(settings: "[zaehlung]\naktiv = nein\n");
    same(200, $bench->send('/api/zaehlung', ['thema' => 'wetter'], [])->status);
    same([null, []], [$bench->data('zaehlung.json'), $sums($bench)]);
});

test('Summen über 1, 7 und 30 Tage; nach gut einem Jahr verschwindet ein Tag', static function () use ($sums): void {
    $bench = new Bench('2025-11-18T12:00:00+01:00');
    $bench->send('/api/zaehlung', ['thema' => 'haus'], []);
    foreach (['2026-11-23' => 'zimmer', '2026-11-24' => 'zimmer', '2026-12-16' => 'wetter', '2026-12-17' => 'wetter', '2026-12-22' => 'wetter', '2026-12-23' => 'wetter'] as $day => $topic) {
        $bench->now = $day . 'T00:00:30+01:00';
        $bench->send('/api/zaehlung', ['thema' => $topic], []);
    }
    same(['zimmer' => [1 => 0, 7 => 0, 30 => 1], 'wetter' => [1 => 1, 7 => 3, 30 => 4]], $sums($bench), 'heute zählt als erster Tag');
    same('2026-11-23', array_key_first($bench->data('zaehlung.json')['tage']), 'älter als 400 Tage ist weg');
});

test('Eine beschädigte Zähldatei hält nichts auf und bleibt zur Ansicht liegen', static function () use ($sums): void {
    $bench = new Bench();
    mkdir("$bench->dir/daten");
    file_put_contents("$bench->dir/daten/zaehlung.json", '{"tage":{"2026-');
    ini_set('error_log', '/dev/null');
    same(200, $bench->send('/api/zaehlung', ['thema' => 'wetter'], [])->status);
    ini_restore('error_log');
    same([['wetter' => [1 => 1, 7 => 1, 30 => 1]], '{"tage":{"2026-'], [$sums($bench), file_get_contents("$bench->dir/daten/zaehlung.json.defekt")]);
});
