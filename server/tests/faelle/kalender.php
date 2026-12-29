<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\CalendarFile;
use Infoterminal\Http\Response;

/** Kalenderdatei mit einem Termin, geändert um $change */
$file = static fn (array $change = []): string => CalendarFile::of([$change + [
    'id' => '0bb2b28d_2026-12-25_1000',
    'titel' => 'Geführte Schneeschuhwanderung',
    'termin' => ['datum' => '2026-12-25', 'von' => '10:00', 'bis' => '15:00', 'bisDatum' => null],
    'text' => 'Anmeldung am Vortag',
    'ort' => 'Martell',
    'url' => 'https://berghotel-muster.example/de/veranstaltungen/0bb2b28d_2026-12-25_1000',
    'lat' => null,
    'lon' => null,
]], moment('2026-12-23T12:15:00+01:00'), 'berghotel-muster.example');
/** So liest ein Kalender die Datei: gefaltete Zeilen wieder zusammengesetzt */
$lines = static fn (string $file): array => explode("\r\n", str_replace("\r\n ", '', $file));
/** Beginn und Ende eines Termins, ohne die Zeitzone */
$period = static function (string $file) use ($lines): array {
    preg_match_all('/^DT(?:START|END);(?:TZID=Europe\/Rome|VALUE=DATE):(\S+)$/m', implode("\n", $lines($file)), $match);
    return $match[1];
};

test('Kalenderdatei: Aufbau nach RFC 5545', static function () use ($file, $lines): void {
    $all = $lines($file());
    same(['BEGIN:VCALENDAR', 'VERSION:2.0', 'PRODID:-//T-Wolf.it//Infoterminal//DE'], array_slice($all, 0, 3));
    same([
        'BEGIN:VEVENT',
        'UID:0bb2b28d_2026-12-25_1000@berghotel-muster.example',
        'DTSTAMP:20261223T111500Z',
        'DTSTART;TZID=Europe/Rome:20261225T100000',
        'DTEND;TZID=Europe/Rome:20261225T150000',
        'SUMMARY:Geführte Schneeschuhwanderung',
        'DESCRIPTION:Anmeldung am Vortag',
        'LOCATION:Martell',
        'URL:https://berghotel-muster.example/de/veranstaltungen/0bb2b28d_2026-12-25_1000',
        'END:VEVENT',
        'END:VCALENDAR',
        '',
    ], array_slice($all, array_search('END:VTIMEZONE', $all, true) + 1));
    foreach (['TZID:Europe/Rome', 'RRULE:FREQ=YEARLY;BYMONTH=3;BYDAY=-1SU', 'RRULE:FREQ=YEARLY;BYMONTH=10;BYDAY=-1SU'] as $rule) {
        ok(in_array($rule, $all, true), "Regeln der Zeitzone: $rule");
    }
    ok(in_array('GEO:46.5423;10.7891', $lines($file(['lat' => 46.5423, 'lon' => 10.7891])), true), 'die Lage, wenn sie bekannt ist');
});

test('Kalenderdatei: ganztägig, mehrtägig, über Mitternacht, ohne Ende', static function () use ($file, $period): void {
    $of = static fn (string $day, ?string $from, ?string $to, ?string $last = null): array => $period($file(['termin' => ['datum' => $day, 'von' => $from, 'bis' => $to, 'bisDatum' => $last]]));
    same(['20261231', '20270101'], $of('2026-12-31', null, null), 'ganztägig endet am Tag danach');
    same(['20270226', '20270301'], $of('2027-02-26', null, null, '2027-02-28'));
    same(['20261225T180000', '20261227T230000'], $of('2026-12-25', '18:00', '23:00', '2026-12-27'));
    same(['20261225T180000', '20261227T020000'], $of('2026-12-25', '18:00', '02:00', '2026-12-27'), 'mit letztem Tag gilt die Uhrzeit dort');
    same(['20261225T180000', '20261228T000000'], $of('2026-12-25', '18:00', null, '2026-12-27'));
    same(['20261231T200000', '20270101T020000'], $of('2026-12-31', '20:00', '02:00'));
    same(['20261224T140000', '20261224T160000'], $of('2026-12-24', '14:00', null), 'ohne Ende zwei Stunden, nicht null');
    same(['20261231T230000', '20270101T010000'], $of('2026-12-31', '23:00', null));
});

test('Kalenderdatei: Sonderzeichen und lange Zeilen', static function () use ($file, $lines): void {
    $all = $lines($file(['titel' => 'Musik, Tanz; Tombola', 'text' => "Pfad C:\\Fest\r\nZeile zwei\nZeile drei: „Schluss“"]));
    ok(in_array('SUMMARY:Musik\\, Tanz\\; Tombola', $all, true), 'Titel');
    ok(in_array('DESCRIPTION:Pfad C:\\\\Fest\\nZeile zwei\\nZeile drei: „Schluss“', $all, true), 'Text');

    $title = str_repeat('Überbringung der Neujahrsgrüße 🎺 durch die Bürger- und Musikkapellen Süd­tirols – ', 6);
    $text = $file(['titel' => $title]);
    same(0, preg_match('/[\r\n]/', str_replace("\r\n", '', $text)), 'nur ganze Zeilenenden');
    ok(str_ends_with($text, "END:VCALENDAR\r\n"), 'auch am Schluss');
    foreach (explode("\r\n", $text) as $line) {
        ok(strlen($line) <= 75 && mb_check_encoding($line, 'UTF-8'), $line);
    }
    ok(in_array("SUMMARY:$title", $lines($text), true), 'wieder zusammengesetzt');
    foreach (range(60, 80) as $length) {
        ok(in_array('SUMMARY:' . str_repeat('x', $length), $lines($file(['titel' => str_repeat('x', $length)])), true), "$length Zeichen");
    }
});

test('Kalender: ein Termin der Region als Datei, ohne Schlüssel und ohne Zählung', static function () use ($lines): void {
    $bench = new Bench(settings: "[allgemein]\noeffentliche_adresse = https://berghotel-muster.example\n");
    $response = $bench->get('/api/kalender?id=0bb2b28d&tag=2026-12-25&sprache=it');
    same([200, 'text/calendar; charset=utf-8', 'inline; filename="evento-2026-12-25.ics"'], [$response->status, $response->headers['Content-Type'], $response->headers['Content-Disposition']]);
    $all = $lines($response->body);
    foreach ([
        'UID:0bb2b28d_2026-12-25_1000@berghotel-muster.example',
        'DTSTART;TZID=Europe/Rome:20261225T100000',
        'SUMMARY:Escursione guidata con le ciaspole nella Val Martello',
        'LOCATION:Hotel Waldheim\\, Martello',
        'URL:https://berghotel-muster.example/it/veranstaltungen/0bb2b28d_2026-12-25_1000',
    ] as $line) {
        ok(in_array($line, $all, true), "$line\n$response->body");
    }
    same(null, $bench->data('zaehlung.json'));
    same(['inline; filename="termin-2026-12-25.ics"', 'inline; filename="event-2026-12-25.ics"'], array_map(
        static fn (string $query): string => $bench->get("/api/kalender?id=0bb2b28d&tag=2026-12-25$query")->headers['Content-Disposition'],
        ['', '&sprache=en'],
    ), 'ohne Angabe Deutsch');
    ok(str_contains($bench->get('/api/kalender?id=0bb2b28d&tag=2026-12-25')->body, "\r\nGEO:46."), 'Lage aus der Quelle');
    ok(in_array('LOCATION:Biathlonzentrum Martell', $lines($bench->get('/api/kalender?id=26ccdef0&tag=2026-12-29')->body), true), 'die Gemeinde nicht zweimal');
});

test('Kalender: nur Veranstaltungen und Tage, die der Server kennt', static function (): void {
    $bench = new Bench();
    foreach ([
        '', 'id=0bb2b28d', 'tag=2026-12-25', 'id=&tag=', 'id=00000000&tag=2026-12-25', 'id=0BB2B28D&tag=2026-12-25', 'id=0bb2b28d&tag=2026-12-24',
        'id=0bb2b28d&tag=2026-12-22', 'id=0bb2b28d&tag=25.12.2026', 'id=0bb2b28d&tag=2026-12-25%0d%0aX:1', 'id=https://example.org/x.ics&tag=2026-12-25',
        'id=../hinweis&tag=2026-12-25',
    ] as $query) {
        $response = $bench->get("/api/kalender?$query");
        same([404, ['fehler' => 'Diesen Termin gibt es hier nicht']], [$response->status, json_decode($response->body, true)], $query);
    }
    same(400, $bench->get('/api/kalender?id=0bb2b28d&tag=2026-12-25&sprache=fr')->status);
    same(400, $bench->get('/api/kalender?id[]=0bb2b28d&tag=2026-12-25')->status);
    same(405, $bench->post('/api/kalender')->status);
});

test('Kalender: eigene Termine mit Haus und Text', static function () use ($lines, $period): void {
    $bench = new Bench(settings: "[allgemein]\noeffentliche_adresse = https://berghotel-muster.example\n");
    $own = static function (array $entry, string $day, string $lang = 'de') use ($bench): Response {
        $bench->app()->storage->write('eigene-termine.json', [$entry + ['id' => 'grill', 'titel' => ['de' => 'Grillabend'], 'datum' => '2026-12-23']]);
        return $bench->get("/api/kalender?id=h-grill&tag=$day&sprache=$lang");
    };
    $description = static fn (Response $response): string => preg_replace('/^DESCRIPTION:/', '', current(preg_grep('/^DESCRIPTION:/', $lines($response->body))));
    $evening = ['text' => ['de' => "Auf der Terrasse, bei Regen im Haus.\nBitte bis 16 Uhr anmelden."], 'ort' => 'Terrasse', 'von' => '18:30', 'wiederholung' => 'woechentlich', 'wochentage' => [3]];
    $response = $own($evening, '2026-12-30');
    ok(in_array('LOCATION:Terrasse\\, Berghotel Muster\\, Musterweg 1\\, 39020 Martell', $lines($response->body), true), $response->body);
    same(['20261230T183000', '20261230T203000'], $period($response->body));
    same('Auf der Terrasse\\, bei Regen im Haus.\\nBitte bis 16 Uhr anmelden.\\nhttps://berghotel-muster.example/de/veranstaltungen/h-grill_2026-12-30_1830', $description($response));

    $daily = ['wiederholung' => 'taeglich', 'bisDatum' => '2027-01-06'];
    same('Letzter Tag: 6.1.2027\\nhttps://berghotel-muster.example/de/veranstaltungen/h-grill_2026-12-28', $description($own($daily, '2026-12-28')));
    same('Ultimo giorno: 6/1/2027\\nhttps://berghotel-muster.example/it/veranstaltungen/h-grill_2026-12-28', $description($own($daily, '2026-12-28', 'it')));
    same('Last day: 6 January 2027\\nhttps://berghotel-muster.example/en/veranstaltungen/h-grill_2026-12-28', $description($own($daily, '2026-12-28', 'en')));

    $festival = ['bisDatum' => '2026-12-29'];
    same(['20261223', '20261230'], $period($own($festival, '2026-12-26')->body), 'bis zu einer Woche im Ganzen');
    foreach (['%0a', '%0d%0a', '%0aX-Fremd:%201', '%09', '%20'] as $more) {
        same(404, $own($festival, "2026-12-26$more")->status, "2026-12-26$more");
    }
    ok(!str_contains($own($festival, '2026-12-26')->body, 'Letzter Tag'), 'das Ende steht schon im Kalender');
    $market = ['bisDatum' => '2026-12-30'] + $festival;
    same(['20261226', '20261227'], $period($own($market, '2026-12-26')->body), 'was länger läuft, nur am gewählten Tag');
    ok(str_contains($own($market, '2026-12-26')->body, 'UID:h-grill_2026-12-26@'), 'mit eigener Kennung je Tag');
    ok(str_contains($own($market, '2026-12-26')->body, 'Letzter Tag: 30.12.2026'), 'dafür mit dem letzten Tag');

    // Mit Uhrzeit ist es jeden Abend ein eigener Termin, kein Balken über Nacht.
    $evenings = ['bisDatum' => '2026-12-25', 'von' => '18:00', 'bis' => '22:00'];
    foreach (['20261223', '20261224', '20261225'] as $day) {
        $tag = moment($day)->format('Y-m-d');
        same(["{$day}T180000", "{$day}T220000"], $period($own($evenings, $tag)->body), $tag);
        same($day !== '20261225', str_contains($own($evenings, $tag)->body, 'Letzter Tag: 25.12.2026'), "$tag: letzter Tag");
    }
    same(['20261225T220000', '20261226T010000'], $period($own(['von' => '22:00', 'bis' => '01:00'] + $evenings, '2026-12-25')->body), 'über Mitternacht');
    $cancelled = ['faelltAus' => ['2026-12-24']] + $evenings;
    same([200, 404, 200], array_map(static fn (string $day): int => $own($cancelled, $day)->status, ['2026-12-23', '2026-12-24', '2026-12-25']), 'fällt aus');
    ok(!str_contains($own($cancelled, '2026-12-23')->body, 'Letzter Tag'), 'klänge nach jedem Tag');
});

test('Kalender: zweimal an einem Tag ergibt zwei Einträge', static function () use ($period): void {
    $bench = new Bench(now: '2026-08-20T10:00:00+02:00');
    $body = $bench->get('/api/kalender?id=51982234&tag=2026-08-23')->body;
    same(['20260823T140000', '20260823T160000', '20260823T180000', '20260823T200000'], $period($body));
    same(2, count(array_unique(preg_match_all('/^UID:\S+/m', $body, $match) ? $match[0] : [])));
});
