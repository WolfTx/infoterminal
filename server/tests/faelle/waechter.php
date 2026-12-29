<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Device\Heartbeat;
use Infoterminal\Device\Watchdog;
use Infoterminal\Housekeeping;

/**
 * Lässt die Zeit in Schritten von fünf Minuten bis $until laufen, wie der Zeitplan des Geräts. Bei
 * jedem Schritt meldet sich die Anzeige, wenn $isAlive das sagt; danach sieht der Wächter nach.
 *
 * @param \Closure(string $time): bool $isAlive bekommt Tag und Uhrzeit, z. B. „23. 10:45“
 * @param (\Closure(): bool)|null $server nimmt der Mailserver an? null = Ausfallmeldung abgeschaltet
 * @return list<string> verschickte Mails, z. B. „23. 10:45 Info-Terminal: Anzeige läuft wieder“
 */
$watch = static function (Bench $bench, string $until, \Closure $isAlive, ?\Closure $server): array {
    $mails = [];
    $time = static fn (): string => moment($bench->now)->format('d. H:i');
    $mail = $server === null ? null : static function (string $subject, string $text) use (&$mails, $time, $server): bool {
        $isAccepted = $server();
        if ($isAccepted) {
            $mails[] = "{$time()} $subject";
        }
        return $isAccepted;
    };
    for (; moment($bench->now) <= moment($until); $bench->wait('5 minutes')) {
        if ($isAlive($time())) {
            (new Heartbeat($bench->app()))->record(['pfad' => '/', 'sprache' => 'de', 'zustand' => 'aktiv']);
        }
        (new Watchdog($bench->app(), $mail))->run();
    }
    return $mails;
};
$accepts = static fn (): bool => true;
$lost = 'Info-Terminal: Anzeige meldet sich nicht';
$back = 'Info-Terminal: Anzeige läuft wieder';
$full = 'Info-Terminal: Der Server kann nichts speichern';
/** Ab jetzt lässt sich in diesem Datenordner nichts mehr ablegen, auch kein Lebenszeichen. */
$lock = static function (Bench $bench): void {
    if (posix_geteuid() === 0) {
        throw new Skipped('root darf überall schreiben');
    }
    chmod("$bench->dir/daten", 0555);
};

test('Ein Ausfall am Vormittag: eine Mail nach zwanzig Minuten, eine, wenn es wieder läuft', static function () use ($watch, $accepts, $lost, $back): void {
    $bench = new Bench('2026-12-23T10:00:00+01:00');
    $isAlive = static fn (string $time): bool => $time <= '23. 10:30' || $time >= '23. 12:10' && $time <= '23. 15:00' || $time >= '23. 16:00';
    same(["23. 10:50 $lost", "23. 12:10 $back", "23. 15:20 $lost", "23. 16:00 $back"], $watch($bench, '2026-12-23T18:00:00+01:00', $isAlive, $accepts));
});

test('Eine kurze Pause ist kein Ausfall', static function () use ($watch, $accepts): void {
    $bench = new Bench('2026-12-23T10:00:00+01:00');
    same([], $watch($bench, '2026-12-23T18:00:00+01:00', static fn (string $time): bool => $time <= '23. 10:30' || $time >= '23. 10:50', $accepts));
});

test('Nachts darf das Gerät aus sein; bleibt es morgens stumm, kommt die Mail nach Betriebsbeginn', static function () use ($watch, $accepts, $lost, $back): void {
    $bench = new Bench('2026-12-23T22:00:00+01:00');
    same([], $watch($bench, '2026-12-24T22:55:00+01:00', static fn (string $time): bool => $time < '23. 23:00' || $time >= '24. 06:35', $accepts), 'eine gewöhnliche Nacht');
    $mails = $watch($bench, '2026-12-25T12:00:00+01:00', static fn (string $time): bool => $time >= '25. 09:00', $accepts);
    same(["25. 06:50 $lost", "25. 09:00 $back"], $mails, 'Beginn um 06:30');
});

test('Ein Ausfall über Nacht bleibt ein Ausfall', static function () use ($watch, $accepts, $lost, $back): void {
    $bench = new Bench('2026-12-23T22:00:00+01:00');
    same(["23. 22:45 $lost", "25. 08:00 $back"], $watch($bench, '2026-12-25T10:00:00+01:00', static fn (string $time): bool => $time <= '23. 22:25' || $time >= '25. 08:00', $accepts));
});

test('Rund um die Uhr in Betrieb, Betrieb über Mitternacht, eigene Frist', static function () use ($watch, $accepts, $lost): void {
    $stopsAt = static fn (string $end): \Closure => static fn (string $time): bool => $time <= $end;
    $bench = new Bench('2026-12-23T23:00:00+01:00', "[terminal]\nbetrieb_von =\nbetrieb_bis =\n[ausfallmeldung]\nnach_minuten = 60\n");
    same(["24. 03:00 $lost"], $watch($bench, '2026-12-24T12:00:00+01:00', $stopsAt('24. 02:00'), $accepts));
    $bench = new Bench('2026-12-23T23:00:00+01:00', "[terminal]\nbetrieb_von = 17:00\nbetrieb_bis = 01:00\n");
    same(["24. 00:20 $lost"], $watch($bench, '2026-12-24T12:00:00+01:00', $stopsAt('24. 00:00'), $accepts));
    $bench = new Bench('2026-12-23T23:00:00+01:00', "[terminal]\nbetrieb_von = 17:00\nbetrieb_bis = 01:00\n");
    same(["24. 17:20 $lost"], $watch($bench, '2026-12-24T18:00:00+01:00', $stopsAt('24. 00:45'), $accepts), 'um 01:00 war es noch keine zwanzig Minuten still');
});

test('Vor dem ersten Lebenszeichen gibt es nichts zu vermissen', static function () use ($watch, $accepts): void {
    same([], $watch(new Bench(), '2026-12-23T18:00:00+01:00', static fn (): bool => false, $accepts));
});

test('Nimmt der Mailserver nichts an, bleibt die Meldung liegen, bis er es tut', static function () use ($watch, $lost, $back): void {
    $bench = new Bench('2026-12-23T10:00:00+01:00');
    $isAlive = static fn (string $time): bool => $time <= '23. 10:00' || $time >= '23. 11:00';
    // Fehlt dem ganzen Haus das Internet, kommen später beide Mails, die ältere zuerst.
    $mails = $watch($bench, '2026-12-23T14:00:00+01:00', $isAlive, static fn (): bool => $bench->now >= '2026-12-23T13:00:00');
    same(["23. 13:00 $lost", "23. 13:00 $back"], $mails);
    same(['gesendet', 'gesendet'], array_column($bench->data('waechter.json')['meldungen'], 'mail'));

    $bench = new Bench('2026-12-23T10:00:00+01:00');
    $tries = 0;
    $watch($bench, '2026-12-25T12:00:00+01:00', $isAlive, static function () use (&$tries): bool {
        $tries++;
        return false;
    });
    same(['gescheitert', 'gescheitert'], array_column($bench->data('waechter.json')['meldungen'], 'mail'), 'nach einem Tag gibt er auf');
    same(2 * (24 * 12 + 2), $tries);
});

test('Lässt sich nichts speichern, kommt die Mail trotzdem, aber nur einmal am Tag', static function () use ($watch, $accepts, $lost, $full, $lock): void {
    $never = static fn (): bool => false;
    foreach (['' => ["23. 10:20 $full", "24. 06:50 $full", "25. 06:50 $full"], "[terminal]\nbetrieb_von =\n" => ["23. 10:20 $full", "24. 10:20 $full", "25. 10:20 $full"]] as $settings => $expected) {
        $bench = new Bench('2026-12-23T10:00:00+01:00', $settings);
        same([], $watch($bench, '2026-12-23T10:00:00+01:00', static fn (): bool => true, $accepts));
        $lock($bench);
        same($expected, $watch($bench, '2026-12-25T12:00:00+01:00', $never, $accepts), $settings);
        chmod("$bench->dir/daten", 0775);
        same(["25. 12:05 $lost"], $watch($bench, '2026-12-25T13:00:00+01:00', $never, $accepts), 'geht es wieder, zählt auch die Anzeige wieder');
    }

    // Gleich, wann das letzte Lebenszeichen zwischen zwei Läufe fiel. Auch eine abgelehnte Mail kommt nicht öfter.
    foreach (range(0, 299, 13) as $offset) {
        $bench = new Bench('2026-12-23T10:00:00+01:00');
        $watch($bench, $bench->now, static fn (): bool => true, $accepts);
        $lock($bench);
        $bench->now = '2026-12-23T10:00:00+01:00';
        $bench->wait("$offset seconds");
        $tries = 0;
        $watch($bench, '2026-12-23T18:00:00+01:00', $never, static function () use (&$tries): bool {
            $tries++;
            return false;
        });
        chmod("$bench->dir/daten", 0775);
        same(1, $tries, "Läufe um $offset Sekunden versetzt");
    }
});

test('Lässt sich nichts speichern: Der Text sagt es, eine liegen gebliebene Mail kommt später', static function () use ($watch, $accepts, $lost, $lock): void {
    $bench = new Bench('2026-12-23T10:00:00+01:00', "[allgemein]\noeffentliche_adresse = https://beispiel.it\n");
    $isAlive = static fn (string $time): bool => $time <= '23. 10:00';
    same([], $watch($bench, '2026-12-23T11:00:00+01:00', $isAlive, static fn (): bool => false), 'der Mailserver nimmt nichts an');
    $lock($bench);
    same([], $watch($bench, '2026-12-23T12:00:00+01:00', $isAlive, $accepts), 'sonst ginge sie alle fünf Minuten hinaus');
    $mails = [];
    $bench->now = '2026-12-24T06:50:00+01:00';
    $done = (new Watchdog($bench->app(), static function (string $subject, string $text) use (&$mails): bool {
        $mails[] = $text;
        return false;
    }))->run();
    chmod("$bench->dir/daten", 0775);
    same(['Info-Terminal: Der Server kann nichts speichern', 'Die Mail ließ sich nicht verschicken: Info-Terminal: Der Server kann nichts speichern'], $done);
    same(1, count($mails));
    foreach (['lässt sich nichts speichern', 'vom 23.12.2026, 10:00 Uhr', "\n\nhttps://beispiel.it/api/gesund"] as $part) {
        ok(str_contains($mails[0], $part), $mails[0]);
    }
    same(["24. 06:50 $lost"], $watch($bench, '2026-12-24T07:30:00+01:00', $isAlive, $accepts), 'danach die alte');
});

test('Der Text sagt, was wahrscheinlich fehlt, und führt zur Statusseite', static function () use ($watch): void {
    $text = static function (?string $report, string $settings = '') use ($watch): string {
        $bench = new Bench('2026-12-23T10:00:00+01:00', $settings);
        $watch($bench, '2026-12-23T10:30:00+01:00', static function (string $time) use ($bench, $report): bool {
            if ($report !== null && $time <= $report) {
                $bench->send('/api/meldung', ['geraet' => 'infoterminal']);
            }
            return $time <= '23. 10:00';
        }, null);
        return $bench->data('waechter.json')['meldungen'][0]['text'];
    };
    $begin = "Die Anzeige des Info-Terminals meldet sich nicht mehr, zuletzt 23.12.2026, 10:00 Uhr.\n\n";
    same($begin . 'Das Gerät selbst meldet sich noch, zuletzt 23.12.2026, 10:20 Uhr. Wahrscheinlich hängt nur der Browser.', $text('23. 11:00'));
    same($begin . "Auch das Gerät meldet sich nicht mehr, zuletzt 23.12.2026, 10:05 Uhr. Wahrscheinlich fehlt Strom oder Internet.\n\nhttps://beispiel.it/verwaltung/status", $text('23. 10:05', "[allgemein]\noeffentliche_adresse = https://beispiel.it/\n"));
    same($begin . 'Das Gerät selbst hat sich noch nie gemeldet.', $text(null));
});

test('Abgeschaltet: Statt einer Mail steht der Text auf der Statusseite', static function () use ($watch): void {
    $bench = new Bench('2026-12-23T10:00:00+01:00');
    same([], $watch($bench, '2026-12-23T12:00:00+01:00', static fn (string $time): bool => $time <= '23. 10:00' || $time >= '23. 11:30', null));
    same(['aus', 'aus'], array_column($bench->data('waechter.json')['meldungen'], 'mail'));
    $page = Bench::text($bench->login(Bench::STATUS, '/verwaltung/status'));
    ok(str_contains($page, 'heute, 11:30 Uhr Die Anzeige des Info-Terminals meldet sich wieder, zuletzt 23.12.2026, 11:30 Uhr. Davor war sie still seit 23.12.2026, 10:00 Uhr. heute, 10:20 Uhr Die Anzeige des Info-Terminals meldet sich nicht mehr'), $page);
    // Wer sie später einschaltet, bekommt keine Mails über das, was schon vorbei ist.
    same([], $watch($bench, '2026-12-23T13:00:00+01:00', static fn (): bool => true, static fn (): bool => true));
});

test('Eine echte Mail: Empfänger, Absender, Umlaute', static function (): void {
    $bench = new Bench('2026-12-23T10:00:00+01:00', "[ausfallmeldung]\naktiv = ja\nempfaenger = betreuung@beispiel.it\nabsender = terminal@beispiel.it\n");
    $bench->send('/api/lebenszeichen', ['pfad' => '/']);
    // Steht anstelle von sendmail: schreibt auf, womit es aufgerufen wird und was es bekommt.
    file_put_contents("$bench->dir/sendmail", 'printf "%s\n" "$@" > "' . $bench->dir . '/aufruf.txt"; cat > "' . $bench->dir . '/mail.txt"');
    $run = static fn (string $now, string $sendmail = ''): string => (new Process(
        [PHP_BINARY, '-d', 'sendmail_path=' . ($sendmail ?: "sh $bench->dir/sendmail"), Site::dir() . '/privat/bin/waechter.php'],
        ['INFOTERMINAL_KONFIG' => "$bench->dir/konfig", 'INFOTERMINAL_DATEN' => "$bench->dir/daten", 'INFOTERMINAL_JETZT' => $now, 'INFOTERMINAL_AUFZEICHNUNG' => ''],
    ))->output();
    same('', $run('2026-12-23T10:05:00+01:00'), 'nichts geschehen, nichts zu sagen');
    same("Info-Terminal: Anzeige meldet sich nicht\nDie Mail ließ sich nicht verschicken: Info-Terminal: Anzeige meldet sich nicht\n", $run('2026-12-23T10:30:00+01:00', 'false'));
    same('', $run('2026-12-23T10:35:00+01:00'), 'der zweite Versuch gelingt');
    same("-fterminal@beispiel.it\n", file_get_contents("$bench->dir/aufruf.txt"));
    $mail = file_get_contents("$bench->dir/mail.txt");
    same(0, preg_match('/(?<!\r)\n/', $mail), 'überall dieselben Zeilenenden');
    [$head, $body] = explode("\r\n\r\n", $mail, 2);
    foreach (['To: betreuung@beispiel.it', 'From: terminal@beispiel.it', 'Subject: Info-Terminal: Anzeige meldet sich nicht', 'Content-Type: text/plain; charset=utf-8', 'Auto-Submitted: auto-generated'] as $line) {
        ok(in_array($line, explode("\r\n", $head), true), "$line\n$head");
    }
    same("Die Anzeige des Info-Terminals meldet sich nicht mehr, zuletzt 23.12.2026, 10:00 Uhr.\r\n\r\nDas Gerät selbst hat sich noch nie gemeldet.\r\n", quoted_printable_decode($body));
    ok(max(array_map('strlen', explode("\r\n", $body))) <= 76, 'keine zu langen Zeilen');

    $bench->now = '2026-12-23T10:40:00+01:00';
    $bench->send('/api/lebenszeichen', ['pfad' => '/']);
    same("Info-Terminal: Anzeige läuft wieder\n", $run('2026-12-23T10:41:00+01:00'));
    same(1, preg_match('/^Subject: (.*)\r$/m', file_get_contents("$bench->dir/mail.txt"), $match));
    same('Info-Terminal: Anzeige läuft wieder', mb_decode_mimeheader($match[1]));

    // Solange ein Lauf noch unterwegs ist, tut der nächste nichts.
    $lock = $bench->app()->storage->lock('waechter');
    $before = $bench->data('waechter.json');
    same(['', $before], [$run('2026-12-23T12:00:00+01:00'), $bench->data('waechter.json')]);
    $lock->release();
});

test('Volle Platte: Der Wächter räumt trotzdem auf und endet mit Code 1, ohne jedes Mal etwas auszugeben', static function (): void {
    $bench = new Bench('2026-12-23T22:00:00+01:00');
    $bench->send('/api/lebenszeichen', []);
    foreach (['21:40', '21:50', '22:00'] as $time) {
        $bench->post('/api/webcam', ['aufgenommen' => "2026-12-23T$time:00+01:00", 'fremde_quelle' => '', 'titel' => 'Haus'], ['X-Geraeteschluessel' => Site::DEVICE_KEY], ['bild' => fileWith(jpeg(1920, 1080, $time)), 'klein' => fileWith(jpeg(1280, 720, $time))]);
    }
    file_put_contents("$bench->dir/daten/hinweis.json.0123abcd.neu", 'x');
    touch("$bench->dir/daten/hinweis.json.0123abcd.neu", moment($bench->now)->getTimestamp());
    $pictures = static fn (): int => count(glob("$bench->dir/daten/webcam/*.jpg"));
    same(6, $pictures(), 'drei Bilder, groß und klein');
    $run = static function (string $now, bool $isFull) use ($bench): array {
        $command = [PHP_BINARY, Site::dir() . '/privat/bin/waechter.php'];
        $process = proc_open($isFull ? onFullDisk($command) : $command, [1 => ['pipe', 'w'], 2 => ['pipe', 'w']], $pipes, null, [
            'INFOTERMINAL_KONFIG' => "$bench->dir/konfig", 'INFOTERMINAL_DATEN' => "$bench->dir/daten", 'INFOTERMINAL_JETZT' => $now, 'INFOTERMINAL_AUFZEICHNUNG' => '',
        ] + getenv());
        $output = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
        return [proc_close($process), ...$output];
    };
    same([1, '', ''], $run('2026-12-24T06:35:00+01:00', true));
    same([2, false], [$pictures(), is_file("$bench->dir/daten/hinweis.json.0123abcd.neu")], 'nur das letzte Bild bleibt; der Verlauf und der Rest eines Schreibvorgangs sind weg');
    same([1, "Info-Terminal: Der Server kann nichts speichern\n", ''], $run('2026-12-24T06:50:00+01:00', true));
    same([1, '', ''], $run('2026-12-24T06:56:00+01:00', true));
    same([], glob("$bench->dir/daten/{,webcam/}*.neu", GLOB_BRACE), 'keine Reste');
    same([0, "Info-Terminal: Anzeige meldet sich nicht\n", ''], $run('2026-12-24T07:01:00+01:00', false), 'sobald wieder Platz ist');
});

test('Aufräumen: nur eigene Reste, nichts von anderen Programmen', static function (): void {
    $bench = new Bench();
    $now = moment($bench->now)->getTimestamp();
    $files = [
        'hinweis.json.0123abcd.neu' => [3601, false], 'zaehlung.json.0123abcd.neu' => [3599, true], 'webcam/x.jpg.89abcdef.neu' => [7200, false],
        'quellen/abfahrten-alt-de.json' => [31 * 86_400, false], 'quellen/wetter.json' => [29 * 86_400, true], 'quellen-aufzeichnung/verkehr.json' => [31 * 86_400, false],
        'quellen/wetter.json.sperre' => [90 * 86_400, true],
        'hinweis.json' => [90 * 86_400, true], 'zaehlung.json' => [90 * 86_400, true], 'hausnetz.json' => [90 * 86_400, true],
        'browser/Default/x.json.0123abcd.neu' => [90 * 86_400, true], 'notizen.neu' => [90 * 86_400, true],
    ];
    foreach ($files as $name => [$age]) {
        is_dir(dirname("$bench->dir/daten/$name")) || mkdir(dirname("$bench->dir/daten/$name"), recursive: true);
        file_put_contents("$bench->dir/daten/$name", '{}');
        touch("$bench->dir/daten/$name", $now - $age);
    }
    (new Housekeeping($bench->app()))->run();
    clearstatcache();
    foreach ($files as $name => [, $stays]) {
        same($stays, is_file("$bench->dir/daten/$name"), $name);
    }

    $bench->login();
    $bench->cookies = [];
    $bench->wait('5 hours');
    $bench->login();
    $bench->wait('4 hours');
    (new Housekeeping($bench->app()))->run();
    same(1, count($bench->data('sitzungen.json')), 'abgelaufene Anmeldungen sind weg, laufende bleiben');
});
