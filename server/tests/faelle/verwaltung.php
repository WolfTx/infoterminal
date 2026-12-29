<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Admin\LoginBrake;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** Meldung oben auf der Seite, z. B. die Bestätigung nach dem Speichern */
$message = static fn (Response $page): string => preg_match('~<div class="meldung[^"]*" role="\w+">(.*?)</div>~s', $page->body, $match)
    ? Bench::text(new Response(200, $match[1])) : '';
/** Fehlertexte bei den Feldern */
$errors = static function (Response $page): array {
    preg_match_all('~<p class="fehlertext"[^>]*>(.*?)</p>~s', $page->body, $match);
    return array_map(static fn (string $text): string => html_entity_decode($text, ENT_QUOTES | ENT_HTML5), $match[1]);
};
$isLogin = static fn (Response $page): bool => str_contains($page->body, 'name="kennwort"');
$notice = static fn (Bench $bench, string $lang = 'de'): ?array => json_decode($bench->get("/api/hinweis?sprache=$lang")->body, true)['daten'];
/** Die ersten Tage des eigenen Termins, wie sie Terminal und Handy zeigen */
$days = static function (Bench $bench): array {
    $events = json_decode($bench->get('/api/veranstaltungen')->body, true)['daten'];
    return array_slice(array_column(array_column($events, 'termine', 'herkunft')['haus'] ?? [], 'datum'), 0, 3);
};

test('Anmeldung: nur mit dem Kennwort, und danach auf die gewünschte Seite', static function () use ($message, $isLogin): void {
    $bench = new Bench();
    $page = $bench->get('/verwaltung/termine');
    same([200, true, '', null], [$page->status, $isLogin($page), $message($page), $page->headers['Set-Cookie'] ?? null]);
    foreach (['', 'falsch', Bench::STAFF . ' ', strtoupper(Bench::STAFF), "' OR 1=1"] as $password) {
        $bench->ip = '198.51.100.' . strlen($password);
        $page = $bench->login($password);
        same([403, true, 'Das Kennwort stimmt nicht. Bitte versuchen Sie es noch einmal.', []], [$page->status, $isLogin($page), $message($page), $bench->cookies], $password);
    }
    same(null, $bench->data('sitzungen.json'));

    $response = $bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF, 'weiter' => '/verwaltung/termine']);
    same([303, '/verwaltung/termine', ''], [$response->status, $response->headers['Location'], $response->body]);
    same(1, preg_match('~^verwaltung=[0-9a-f]{64}; Path=/verwaltung; HttpOnly; SameSite=Strict$~D', $response->headers['Set-Cookie'][0]), $response->headers['Set-Cookie'][0]);
    $page = $bench->follow($response);
    same([200, false], [$page->status, $isLogin($page)]);
    ok(str_contains(Bench::text($page), 'Sie sind bis 19:45 Uhr angemeldet.'), 'acht Stunden ab 11:45');
    $file = json_encode($bench->data('sitzungen.json'));
    ok(!str_contains($file, $bench->cookies['verwaltung']) && !str_contains($file, Bench::STAFF), 'aus der Ablage lässt sich keine Anmeldung nachbauen');

    $bench->secure = true;
    foreach ($bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF])->headers['Set-Cookie'] as $cookie) {
        ok(str_ends_with($cookie, '; Secure'), 'verschlüsselt nur verschlüsselt');
    }
});

test('Die Rezeption sieht den Status nicht, die Betreuung sieht beides', static function () use ($message, $isLogin): void {
    $bench = new Bench();
    $tabs = static fn (Response $page): array => preg_match_all('~<a href="(/verwaltung/[a-z]*)"~', $page->body, $match) ? $match[1] : [];
    same(['/verwaltung/', '/verwaltung/termine', '/verwaltung/wlan', '/verwaltung/aufrufe'], $tabs($bench->login()));
    $refusal = 'Sie sind mit dem Kennwort der Rezeption angemeldet. Es öffnet nur Hinweise, Termine, WLAN und Aufrufe, für diese Seite gibt es ein eigenes.';
    foreach (['schon angemeldet' => $bench->get('/verwaltung/status'), 'eben angemeldet' => $bench->login(path: '/verwaltung/status')] as $case => $page) {
        same([true, $refusal], [$isLogin($page), $message($page)], $case);
        same([true, false], [str_contains($page->body, 'Status des Terminals'), str_contains($page->body, 'Datenquellen')], $case);
    }
    $bench->post('/verwaltung/status', ['schutz' => Bench::token($bench->get('/verwaltung/')), 'aktion' => 'holen']);
    same([], $bench->app()->live()->report(), 'auch der Knopf bleibt ihr verschlossen');

    $page = $bench->login(Bench::STATUS, '/verwaltung/status');
    same(['/verwaltung/', '/verwaltung/termine', '/verwaltung/wlan', '/verwaltung/aufrufe', '/verwaltung/status', '/verwaltung/status'], $tabs($page));
    ok(str_contains($page->body, 'Datenquellen'), 'Status');
    same(false, $isLogin($bench->get('/verwaltung/')));

    // Wer beide Kennwörter gleich wählt, soll sich damit nicht aussperren.
    $bench->protect('dasselbe-kennwort', 'dasselbe-kennwort');
    ok(str_contains($bench->login('dasselbe-kennwort', '/verwaltung/status')->body, 'Datenquellen'), 'gleiches Kennwort');
});

test('Ohne eingerichtetes Kennwort kommt niemand hinein', static function () use ($isLogin): void {
    $bench = new Bench();
    $bench->protect('', '');
    foreach (['/verwaltung/', '/verwaltung/status'] as $path) {
        $page = Bench::text($bench->get($path));
        // Den Befehl nennt nur der Server am Gerät, siehe auslieferung.php.
        ok(str_contains($page, 'noch kein Kennwort eingerichtet.') && str_contains($page, 'Eines bekommen Sie von T-Wolf.it.'), $page);
        ok(!str_contains($page, 'infoterminal kennwort') && !str_contains($page, 'vergessen'), $page);
    }
    foreach (['', '0', 'x'] as $password) {
        same([403, []], [$bench->login($password)->status, $bench->cookies], $password);
    }
    file_put_contents("$bench->dir/konfig/geheim.ini", "verwaltung_kennwort = kennwort-rezeption\nstatus_kennwort = \"\"\n");
    same(403, $bench->login()->status, 'ein Kennwort im Klartext statt der Prüfsumme gilt nicht');
    unlink("$bench->dir/konfig/geheim.ini");
    same(403, $bench->login()->status, 'ohne geheim.ini');

    $bench->protect('', Bench::STATUS);
    $bench->ip = '192.0.2.11';
    ok($isLogin($bench->get('/verwaltung/')) && !$isLogin($bench->login(Bench::STATUS)), 'das andere Kennwort genügt für das Formular');
});

test('Kennwort vergessen: Unter der Anmeldung steht, wer hilft', static function (): void {
    $bench = new Bench();
    // Vor und nach jedem Versuch derselbe Satz, er verrät also nichts.
    $pages = ['zuerst' => $bench->get('/verwaltung/'), 'Statusseite' => $bench->get('/verwaltung/status')];
    foreach (range(1, 6) as $try) {
        $pages["Versuch $try"] = $bench->login('falsch');
    }
    $pages['richtiges Kennwort, aber zu viele Versuche'] = $bench->login();
    same(429, $pages['richtiges Kennwort, aber zu viele Versuche']->status);
    foreach ($pages as $case => $page) {
        same(1, substr_count(Bench::text($page), 'Anmelden Kennwort vergessen? Ein neues bekommen Sie von T-Wolf.it. '), $case);
    }

    $bench->configure("[allgemein]\nbetreuung = \"T-Wolf.it, Telefon 0473 000000\"\n");
    ok(str_contains(Bench::text($bench->get('/verwaltung/')), 'Ein neues bekommen Sie von T-Wolf.it, Telefon 0473 000000.'), 'mit Telefonnummer');
    foreach (['', '0473 000000', str_repeat('x', 81)] as $wrong) {
        $bench->configure("[allgemein]\nbetreuung = \"$wrong\"\n");
        ok(str_contains(Bench::text($bench->get('/verwaltung/')), 'Ein neues bekommen Sie von T-Wolf.it.'), "unzulässig: $wrong");
    }
    $bench->ip = '192.0.2.11';
    ok(str_contains(Bench::text($bench->login(Bench::STATUS, '/verwaltung/status')), 'ist für "betreuung" im Abschnitt [allgemein] nicht zulässig'), 'und auf der Statusseite steht es');
});

test('Abmeldung: nach acht Stunden, auf Knopfdruck, mit einem neuen Kennwort', static function () use ($message, $isLogin): void {
    $bench = new Bench();
    $bench->login();
    $bench->wait('479 minutes');
    same(false, $isLogin($bench->get('/verwaltung/')), 'nach 7:59 Stunden');
    $bench->wait('1 minute');
    $page = $bench->get('/verwaltung/');
    same([true, 'Ihre Anmeldung ist abgelaufen. Bitte melden Sie sich noch einmal an.'], [$isLogin($page), $message($page)]);

    $bench->login();
    $cookies = $bench->cookies;
    same(303, $bench->get('/verwaltung/abmelden')->status);
    same(false, $isLogin($bench->get('/verwaltung/')), 'ein Verweis allein meldet nicht ab');
    $response = $bench->post('/verwaltung/abmelden');
    same('verwaltung=; Path=/verwaltung; HttpOnly; SameSite=Strict; Max-Age=0', $response->headers['Set-Cookie']);
    same('Sie sind abgemeldet.', $message($bench->follow($response)));
    $bench->cookies = $cookies;
    same(true, $isLogin($bench->get('/verwaltung/')), 'auch das aufgehobene Cookie gilt nicht mehr');
    $bench->cookies = [];
    same([303, null], [($response = $bench->post('/verwaltung/abmelden'))->status, $response->headers['Set-Cookie'] ?? null], 'noch einmal abmelden schadet nicht');

    $bench->login();
    $staff = $bench->cookies;
    $bench->cookies = [];
    $bench->login(Bench::STATUS);
    file_put_contents($file = "$bench->dir/konfig/geheim.ini", preg_replace_callback('/^verwaltung_kennwort.*$/m', static fn (): string => 'verwaltung_kennwort = "' . password_hash('neues-kennwort', PASSWORD_BCRYPT, ['cost' => 4]) . '"', file_get_contents($file)));
    same(false, $isLogin($bench->get('/verwaltung/')), 'das andere Kennwort ist nicht betroffen');
    $bench->cookies = $staff;
    same(true, $isLogin($bench->get('/verwaltung/')), 'mit dem alten Kennwort angemeldet');
});

test('CSRF: Ohne den Nachweis aus dem Formular ändert sich nichts', static function () use ($message, $notice): void {
    $bench = new Bench();
    $bench->login(Bench::STATUS);
    $foreign = Bench::token($bench->get('/verwaltung/'));
    $bench->cookies = [];
    $bench->login(Bench::STATUS);
    $bench->submit('/verwaltung/', ['text_de' => 'Bleibt', 'dauer' => 'heute']);
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Bleibt', 'art' => 'tag', 'kennung' => '0123456789ab']);
    $bench->submit('/verwaltung/termine', ['aktion' => 'absagen', 'termin' => '0123456789ab', 'tag' => '2026-12-23']);
    $bench->submit('/verwaltung/wlan', ['name' => 'Bleibt', 'passwort' => 'bleibt-auch', 'art' => 'WPA']);
    $state = static fn (): array => [$bench->data('hinweis.json'), $bench->data('eigene-termine.json'), $bench->data('wlan.json'), $bench->app()->live()->report()];
    $before = $state();
    same('Bleibt', $before[2]['name']);

    $attacks = [
        '/verwaltung/' => [['aktion' => 'speichern', 'text_de' => 'Fremd', 'dauer' => 'heute'], ['aktion' => 'loeschen']],
        '/verwaltung/termine' => [['aktion' => 'absagen', 'termin' => '0123456789ab', 'tag' => '2026-12-24'], ['aktion' => 'zuruecknehmen', 'termin' => '0123456789ab', 'tag' => '2026-12-23']],
        '/verwaltung/termine/neu' => [['aktion' => 'speichern', 'titel_de' => 'Fremd', 'art' => 'tag']],
        '/verwaltung/termine/0123456789ab' => [['aktion' => 'speichern', 'titel_de' => 'Fremd', 'art' => 'tag'], ['aktion' => 'loeschen']],
        '/verwaltung/wlan' => [['aktion' => 'speichern', 'name' => 'Fremd', 'passwort' => 'Fremd-Fremd', 'art' => 'WPA'], ['aktion' => 'loeschen']],
        '/verwaltung/status' => [['aktion' => 'holen']],
    ];
    foreach ($attacks as $path => $forms) {
        foreach ($forms as $form) {
            foreach (['', 'x', $foreign, strtoupper(Bench::token($bench->get($path)) ?: 'x')] as $token) {
                $response = $bench->post($path, $form + ['schutz' => $token], ['Sec-Fetch-Site' => 'cross-site']);
                same([303, $path], [$response->status, $response->headers['Location']], "$path $token");
                $page = $bench->follow($response);
                same('Das Formular war veraltet, es ist nichts gespeichert. Bitte versuchen Sie es noch einmal.', $message($page), $path);
                ok(!str_contains($page->body, 'Fremd'), "$path: auch nicht als Vorschlag im Formular");
            }
        }
    }
    same($before, $state());
    same('Bleibt', $notice($bench)['text']);

    // Dasselbe von der eigenen Seite, nach einer neuen Anmeldung in einem zweiten Fenster: Nichts geht verloren.
    $page = $bench->follow($bench->post('/verwaltung/', ['aktion' => 'speichern', 'text_de' => 'Mein Text', 'dauer' => 'woche', 'schutz' => $foreign], ['Sec-Fetch-Site' => 'same-origin']));
    same(['Das Formular war veraltet, es ist nichts gespeichert. Ihre Eingaben sind noch da. Bitte speichern Sie noch einmal.', 'Mein Text'], [$message($page), Bench::input($page, 'text_de')]);
    same('Bleibt', $notice($bench)['text']);
});

test('CSRF: Eine fremde Seite verbraucht keine Fehlversuche und legt keinen Text zurecht', static function () use ($isLogin): void {
    $bench = new Bench();
    foreach (range(1, 8) as $ignored) {
        $response = $bench->post('/verwaltung/anmelden', ['kennwort' => 'x', 'entwurf' => '{"text_de":"Fremd"}'], ['Sec-Fetch-Site' => 'cross-site']);
        same([303, '/verwaltung/'], [$response->status, $response->headers['Location']]);
    }
    same(null, $bench->data('anmeldeversuche.json'));
    $page = $bench->post('/verwaltung/', ['aktion' => 'speichern', 'text_de' => 'Fremd'], ['Sec-Fetch-Site' => 'cross-site']);
    same([true, false], [$isLogin($page), str_contains($page->body, 'Fremd')]);
});

test('Läuft die Anmeldung beim Schreiben ab, geht nichts verloren', static function () use ($message, $isLogin, $notice): void {
    $forms = [
        '/verwaltung/' => ['text_de' => "Heute \"Törggelen\" & Musik", 'text_it' => 'Castagnata', 'dauer' => 'datum', 'datum' => '2027-01-06'],
        '/verwaltung/termine/neu' => ['titel_de' => 'Fünf Tibeter', 'art' => 'woche', 'wochentage' => ['2', '5'], 'von' => '7:30', 'kennung' => 'abcdefabcdef'],
        '/verwaltung/wlan' => ['name' => 'Gäste  "Halle"', 'art' => 'WPA', 'passwort' => 'Berg & <Tal>  7'],
    ];
    foreach ($forms as $path => $form) {
        $bench = new Bench();
        $bench->login();
        $token = Bench::token($bench->get($path));
        $bench->wait('9 hours');
        $page = $bench->post($path, $form + ['schutz' => $token, 'aktion' => 'speichern']);
        same([200, true, 'Ihre Anmeldung ist abgelaufen, aber Ihre Eingaben sind noch da. Bitte melden Sie sich an, und speichern Sie dann noch einmal.'], [$page->status, $isLogin($page), $message($page)]);

        // Auch ein Tippfehler beim Kennwort darf den Text nicht kosten.
        $login = static fn (string $password, Response $from): Response => $bench->post('/verwaltung/anmelden', [
            'kennwort' => $password, 'weiter' => Bench::input($from, 'weiter'), 'rolle' => Bench::input($from, 'rolle'), 'entwurf' => Bench::input($from, 'entwurf'),
        ]);
        $page = $bench->follow($login(Bench::STAFF, $login('vertippt', $page)));
        same('Dieses Formular ist noch nicht gespeichert. Es wurde abgeschickt, als die Anmeldung nicht mehr galt. Soll es ans Terminal, speichern Sie bitte noch einmal.', $message($page), $path);
        foreach (array_diff_key($form, ['wochentage' => 0, 'art' => 0, 'dauer' => 0]) as $field => $value) {
            same($value, Bench::input($page, $field), "$path $field");
        }
        foreach ([...($form['wochentage'] ?? []), $form['art'] ?? $form['dauer']] as $choice) {
            ok(str_contains($page->body, "value=\"$choice\" checked"), "$path: $choice angekreuzt");
        }
        $saved = static fn (): array => array_filter(['hinweis.json', 'eigene-termine.json', 'wlan.json'], static fn (string $name): bool => $bench->data($name) !== null);
        same([], $saved(), 'noch nichts gespeichert');
        same(303, $bench->submit($path, $form)->status);
        same(1, count($saved()), 'jetzt gespeichert');
    }
});

test('Läuft die Anmeldung vor dem Absagen ab, geht es danach bei den Terminen weiter', static function () use ($message, $isLogin, $days): void {
    $bench = new Bench();
    $bench->login();
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Fünf Tibeter', 'art' => 'tag', 'kennung' => '0123456789ab']);
    $form = ['aktion' => 'absagen', 'termin' => '0123456789ab', 'tag' => '2026-12-24', 'schutz' => Bench::token($bench->get('/verwaltung/termine'))];
    $bench->wait('9 hours');
    $page = $bench->post('/verwaltung/termine', $form);
    same([true, 'Ihre Anmeldung ist abgelaufen. Bitte melden Sie sich noch einmal an.', ''], [$isLogin($page), $message($page), Bench::input($page, 'entwurf')]);
    $page = $bench->follow($bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF, 'weiter' => Bench::input($page, 'weiter')]));
    ok(str_contains(Bench::text($page), 'Das nächste Mal: heute'), Bench::text($page));
    same('', $message($page), 'ohne Eingaben keine Meldung');
    same(['2026-12-23', '2026-12-24', '2026-12-25'], $days($bench), 'abgesagt ist noch nichts');
});

test('Nach dem Anmelden führt kein Weg auf eine fremde Seite', static function (): void {
    $bench = new Bench();
    foreach (['', 'https://boese.example/', '//boese.example/', '/\boese.example', '/verwaltung/../api/gesund', '/verwaltung//boese.example', '/verwaltungen', "/verwaltung/\n", '/api/gesund', 'javascript:alert(1)'] as $path) {
        same('/verwaltung/', $bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF, 'weiter' => $path])->headers['Location'], $path);
    }
    same('/verwaltung/termine/neu', $bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF, 'weiter' => '/verwaltung/termine/neu'])->headers['Location']);
});

test('Bremse: fünf Fehlversuche, dann immer längere Pausen', static function () use ($message): void {
    $bench = new Bench();
    $forget = static fn (): array => $bench->cookies = []; // sonst wäre es nach der ersten Anmeldung ein bekanntes Gerät
    foreach (range(1, 5) as $try) {
        same(403, $bench->login('falsch')->status, "Versuch $try");
    }
    foreach ([60 => 'eine Minute', 300 => '5 Minuten', 900 => '15 Minuten', 3600 => 'eine Stunde', 3601 => 'eine Stunde'] as $wait => $words) {
        $wait = min($wait, 3600);
        $page = $bench->login(); // auch das richtige Kennwort muss warten, sonst verriete die Antwort es
        same([429, (string) $wait, "Das waren zu viele Fehlversuche. Bitte warten Sie noch $words."], [$page->status, $page->headers['Retry-After'], $message($page)]);
        $bench->wait($wait - 1 . ' seconds');
        same([429, '1'], [($page = $bench->login('falsch'))->status, $page->headers['Retry-After']], 'eine Sekunde zu früh; das zählt nicht als Versuch');
        $bench->wait('1 second');
        same(403, $bench->login('falsch')->status);
    }
    $bench->ip = '192.0.2.11';
    same(200, $bench->login()->status, 'ein anderer Anschluss ist nicht betroffen');

    $forget();
    $bench->ip = '192.0.2.10';
    $bench->wait('1 hour');
    same(200, $bench->login()->status);
    $forget();
    foreach (range(1, 5) as $try) {
        same(403, $bench->login('falsch')->status, 'nach einer richtigen Anmeldung beginnt die Zählung von vorn');
    }
    same(429, $bench->login()->status);
    $bench->wait('1 day');
    foreach (range(1, 5) as $try) {
        same(403, $bench->login('falsch')->status, 'nach einem Tag ist alles vergessen');
    }
});

test('Bremse: Wer sich hier schon einmal angemeldet hat, wird vom Nachbarn im selben Netz nicht ausgesperrt', static function (): void {
    $bench = new Bench();
    $as = static function (array $cookies, string $password, string $role = 'verwaltung') use ($bench): int {
        $bench->cookies = $cookies;
        return $bench->post('/verwaltung/anmelden', ['kennwort' => $password, 'rolle' => $role])->status;
    };
    $response = $bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF]);
    [, $line] = $response->headers['Set-Cookie'];
    same(1, preg_match('~^verwaltung-geraet=[0-9a-f]{32}\.[0-9a-f]{64}; Path=/verwaltung; HttpOnly; SameSite=Strict; Max-Age=31536000$~D', $line), $line);
    $desk = ['verwaltung-geraet' => $bench->cookies['verwaltung-geraet']];
    $bench->cookies = $desk;
    ok(str_contains($bench->get('/verwaltung/')->body, 'name="kennwort"'), 'das Cookie allein öffnet nichts');

    same([403, 403, 403, 403, 403, 429], array_map(static fn (): int => $as([], 'falsch'), range(1, 6)), 'ein Gast probiert');
    same([429, 303, 303], [$as([], Bench::STAFF), $as($desk, Bench::STAFF), $as($desk, Bench::STATUS, 'status')], 'die Rezeption kommt hinein');
    same($desk['verwaltung-geraet'], $bench->cookies['verwaltung-geraet'], 'und behält ihre Nummer');
    same(429, $as([], Bench::STAFF), 'für den Gast ändert das nichts');

    same([403, 403, 403, 403, 403, 429, 429], array_map(static fn (int $try): int => $as($desk, $try === 7 ? Bench::STAFF : 'falsch'), range(1, 7)), 'auch ein bekanntes Gerät darf nicht endlos probieren');
    $bench->ip = '192.0.2.99';
    same(429, $as($desk, Bench::STAFF), 'gleich, über welchen Anschluss');
    same(303, $as([], Bench::STAFF), 'andere Geräte sind davon nicht betroffen');
    $other = ['verwaltung-geraet' => $bench->cookies['verwaltung-geraet']];
    ok($other !== $desk, 'jedes Gerät hat seine Nummer');

    // Erfundene und abgewandelte Cookies zählen beim Anschluss mit, ebenso alle nach einem neuen Kennwort.
    $bench->ip = '192.0.2.50';
    [$number, $signature] = explode('.', $other['verwaltung-geraet']);
    $invented = ['', 'x', "$number.", ".$signature", strrev($number) . ".$signature"];
    foreach ($invented as $value) {
        same(403, $as(['verwaltung-geraet' => $value], 'falsch'), $value);
    }
    same([429, 303], [$as(['verwaltung-geraet' => $invented[4]], Bench::STAFF), $as($other, Bench::STAFF)]);
    $bench->protect('neues-kennwort', Bench::STATUS);
    same(429, $as($other, 'neues-kennwort'), 'nach dem Wechsel wieder unbekannt');
});

test('Bremse: keine IP-Adressen in der Ablage, ein IPv6-Anschluss ist einer', static function (): void {
    $bench = new Bench();
    $brake = static fn (): LoginBrake => new LoginBrake($bench->app()->storage, $bench->app()->clock);
    foreach (['2001:db8:1:1::1', '2001:db8:1:2::2', '2001:db8:1:ffff:1:2:3:4', '2001:db8:1::', '2001:db8:1:3::9'] as $ip) {
        same(0, $brake()->enter($ip), $ip);
    }
    same([60, 0], [$brake()->enter('2001:db8:1:4::5'), $brake()->enter('2001:db8:2::1')], 'der sechste vom selben Anschluss, der erste vom Nachbarn');
    foreach (['192.0.2.7', '::ffff:192.0.2.7', '192.0.2.7', '::FFFF:192.0.2.7', '192.0.2.7'] as $ip) {
        same(0, $brake()->enter($ip), $ip);
    }
    same([60, 60, 0], [$brake()->enter('192.0.2.7'), $brake()->enter('::ffff:192.0.2.7'), $brake()->enter('192.0.2.8')]);

    $file = file_get_contents("$bench->dir/daten/anmeldeversuche.json");
    foreach (['192.0.2', '2001:db8', substr(hash('sha256', '192.0.2.7'), 0, 16), bin2hex(inet_pton('192.0.2.7'))] as $trace) {
        ok(!str_contains($file, $trace), "$trace steht nicht in der Datei");
    }
    $bench->wait('25 hours');
    $brake()->cleanUp();
    same([], $bench->data('anmeldeversuche.json')['versuche']);
});

test('Hinweis: speichern, ändern, löschen', static function () use ($message, $notice): void {
    $bench = new Bench();
    $bench->login();
    $response = $bench->submit('/verwaltung/', ['text_de' => "  Heute  kein\r\nAbendessen ", 'text_it' => '', 'text_en' => 'No dinner today', 'dauer' => 'heute']);
    same([303, '/verwaltung/'], [$response->status, $response->headers['Location']]);
    $page = $bench->follow($response);
    same('Der Hinweis steht jetzt am Terminal. Es kann eine Minute dauern, bis er zu sehen ist. Er bleibt dort heute bis Mitternacht und verschwindet dann von selbst.', $message($page));
    ok(str_contains(Bench::text($page), 'Das steht gerade am Terminal Hinweis des Hauses Heute kein Abendessen Er steht dort heute bis Mitternacht.'), 'Anzeige des geltenden Hinweises');
    same('', $message($bench->get('/verwaltung/')), 'die Bestätigung kommt nur einmal');
    same(['text' => 'Heute kein Abendessen', 'textSprache' => 'de', 'bis' => '2026-12-23T23:59:59+01:00'], $notice($bench, 'it'));
    same(['No dinner today', 'en'], array_values(array_slice($notice($bench, 'en'), 0, 2)));

    $page = $bench->get('/verwaltung/');
    same(['Heute kein Abendessen', 'No dinner today', ''], [Bench::input($page, 'text_de'), Bench::input($page, 'text_en'), Bench::input($page, 'datum')]);
    ok(str_contains($page->body, 'value="heute" checked'), 'die Dauer ist noch gewählt');
    $ends = ['morgen' => ['2026-12-24', 'bis einschließlich morgen'], 'woche' => ['2026-12-30', 'bis einschließlich Mittwoch, 30. Dezember'], 'datum' => ['2027-01-06', 'bis einschließlich Mittwoch, 6. Jänner 2027']];
    foreach ($ends as $choice => [$day, $words]) {
        $page = $bench->follow($bench->submit('/verwaltung/', ['text_de' => 'Neu', 'dauer' => $choice, 'datum' => '2027-01-06']));
        same("{$day}T23:59:59+01:00", $notice($bench)['bis'], $choice);
        ok(str_contains($message($page), "Er bleibt dort $words und"), $message($page));
        ok(str_contains($page->body, "value=\"$choice\" checked"), "$choice ist wieder gewählt");
    }
    $bench->now = '2027-01-06T23:59:58+01:00';
    ok($notice($bench) !== null, 'am letzten Tag noch bis Mitternacht');
    $bench->wait('1 second');
    same(null, $notice($bench));

    $bench->now = '2026-12-23T12:00:00+01:00';
    $bench->submit('/verwaltung/', ['text_de' => 'Weg damit', 'dauer' => 'woche']);
    $page = $bench->follow($bench->submit('/verwaltung/', ['aktion' => 'loeschen']));
    same('Der Hinweis ist gelöscht. Spätestens in einer Minute ist er auch am Terminal verschwunden.', $message($page));
    same([null, false, ''], [$notice($bench), str_contains($page->body, 'Das steht gerade'), Bench::input($page, 'text_de')]);
    same(303, $bench->submit('/verwaltung/', ['aktion' => 'loeschen'])->status, 'zweimal getippt');
});

test('Hinweis: Fehler werden erklärt, die Eingaben bleiben stehen', static function () use ($errors, $notice): void {
    $bench = new Bench();
    $bench->login();
    $bench->submit('/verwaltung/', ['text_de' => 'Vorher', 'dauer' => 'heute']);
    $day = static fn (string $value): array => ['text_de' => 'Mit Datum', 'dauer' => 'datum', 'datum' => $value];
    $wrong = [
        'Bitte schreiben Sie den Hinweis auf Deutsch. Ohne diesen Text kann er nicht erscheinen.' => ['text_de' => " \n ", 'text_it' => 'Solo italiano', 'dauer' => 'heute'],
        'Der Text ist 1 Zeichen zu lang. Bitte kürzen Sie ihn auf höchstens 220 Zeichen.' => ['text_de' => str_repeat('ü', 221), 'dauer' => 'heute'],
        'Der Text ist 80 Zeichen zu lang. Bitte kürzen Sie ihn auf höchstens 220 Zeichen.' => ['text_de' => 'Kurz', 'text_en' => str_repeat('x', 300), 'dauer' => 'heute'],
        'Bitte wählen Sie, wie lange der Hinweis stehen soll.' => ['text_de' => 'Ohne Dauer'],
        'Bitte geben Sie den Tag an, bis zu dem der Hinweis stehen soll.' => $day(''),
        'Dieser Tag ist schon vorbei. Bitte wählen Sie heute oder einen späteren.' => $day('2026-12-22'),
        'Dieses Datum gibt es nicht. Bitte schreiben Sie es so: 23.12.2026' => $day('30.2.2027'),
        'Dieser Tag liegt mehr als zwei Jahre in der Zukunft. Stimmt das Jahr?' => $day('2062-12-24'),
    ];
    foreach ($wrong as $text => $form) {
        $page = $bench->submit('/verwaltung/', $form);
        same([422, [$text]], [$page->status, $errors($page)], $text);
        ok(str_contains($page->body, 'Es ist noch nichts gespeichert.'), $text);
        foreach (array_diff_key($form, ['dauer' => 0]) as $field => $value) {
            same($value, Bench::input($page, $field), "$text: $field");
        }
        same('Vorher', $notice($bench)['text'], $text);
    }
    // Gezählt werden Zeichen, wie es auch der Zähler im Browser tut, nicht Bytes.
    foreach ([str_repeat('ü', 220), str_repeat('🙂', 220), 'x ' . str_repeat(' ', 300) . 'y'] as $text) {
        same(303, $bench->submit('/verwaltung/', ['text_de' => $text, 'dauer' => 'heute'])->status, mb_substr($text, 0, 5));
    }
    foreach (['24.12.2026' => '2026-12-24', '24.12.' => '2026-12-24', ' 6. 1. ' => '2027-01-06', '2026-12-23' => '2026-12-23'] as $typed => $expected) {
        same(303, $bench->submit('/verwaltung/', $day($typed))->status, $typed);
        same($expected, $bench->data('hinweis.json')['bis'], "getippt: $typed");
    }
    same(400, $bench->submit('/verwaltung/', ['aktion' => ['speichern']])->status, 'eine Liste statt eines Texts');
    same(422, $bench->submit('/verwaltung/', ['text_de' => ['a', 'b'], 'dauer' => 'heute'])->status);
});

test('Hinweis: Ist nur der deutsche Text neu, fragt die Seite nach den Übersetzungen', static function () use ($errors, $notice): void {
    $ask = static fn (string $language): string => "Der $language Text ist noch der alte. Passt er noch? Dann speichern Sie noch einmal. Sonst ändern oder leeren Sie ihn.";
    $old = ['text_de' => 'Heute kein Abendessen', 'text_it' => 'Oggi niente cena', 'text_en' => 'No dinner today', 'dauer' => 'woche'];
    $start = static function () use ($old): Bench {
        $bench = new Bench();
        $bench->login();
        same(303, $bench->submit('/verwaltung/', $old)->status, 'ein neuer Hinweis braucht keine Rückfrage');
        return $bench;
    };

    $bench = $start();
    $new = ['text_de' => 'Die Sauna ist heute geschlossen'] + $old;
    $page = $bench->submit('/verwaltung/', $new);
    same([422, [$ask('italienische'), $ask('englische')]], [$page->status, $errors($page)]);
    ok(str_contains(Bench::text($page), 'Es ist noch nichts gespeichert.') && str_contains($page->body, '<details class="mehr" open>'), 'die Übersetzungen sind aufgeklappt');
    same(['Die Sauna ist heute geschlossen', 'Oggi niente cena'], [Bench::input($page, 'text_de'), Bench::input($page, 'text_it')]);
    same('Heute kein Abendessen', $notice($bench)['text'], 'bis dahin gilt der alte');
    same(303, $bench->submit('/verwaltung/', ['gefragt' => Bench::input($page, 'gefragt')] + $new)->status, 'beim zweiten Mal gilt es');
    same(['Die Sauna ist heute geschlossen', 'Oggi niente cena'], [$notice($bench)['text'], $notice($bench, 'it')['text']]);

    $page = $start()->submit('/verwaltung/', ['text_it' => 'Sauna chiusa'] + $new);
    same([422, [$ask('englische')]], [$page->status, $errors($page)], 'nur nach der, die noch die alte ist');
    $page = $start()->submit('/verwaltung/', ['aktion' => 'vorschau'] + $new);
    same([200, []], [$page->status, $errors($page)], 'die Vorschau fragt nicht');
    $detours = [
        'alle geändert' => ['text_it' => 'Sauna chiusa', 'text_en' => 'The sauna is closed'] + $new,
        'Übersetzungen geleert' => ['text_it' => '', 'text_en' => ' '] + $new,
        'nur die Dauer geändert' => ['dauer' => 'heute'] + $old,
        'nur ein Leerzeichen mehr' => ['text_de' => 'Heute  kein Abendessen '] + $old,
        'nur die Übersetzung geändert' => ['text_it' => 'Stasera niente cena'] + $old,
    ];
    foreach ($detours as $case => $form) {
        same(303, $start()->submit('/verwaltung/', $form)->status, $case);
    }
    $bench = $start();
    $bench->wait('8 days');
    $bench->login();
    same(303, $bench->submit('/verwaltung/', $new)->status, 'der alte Hinweis galt nicht mehr');
});

test('Hinweis: Was jemand anderer inzwischen geschrieben hat, geht nur auf Nachfrage verloren', static function () use ($message, $errors, $notice): void {
    $bench = new Bench();
    $bench->login();
    $open = static fn (): array => ['stand' => Bench::input($bench->get('/verwaltung/'), 'stand')];
    $write = static fn (string $text, array $form): Response => $bench->submit('/verwaltung/', $form + ['text_de' => $text, 'dauer' => 'heute']);
    $asks = static fn (Response $page): bool => str_contains(Bench::text($page), 'Am Terminal steht inzwischen ein anderer Hinweis. Speichern Sie noch einmal, ersetzt ihn dieser hier.');

    $first = $second = $open();
    same(303, $write('Heute kein Abendessen', $first)->status);
    same(303, $write('Heute kein Abendessen', $first)->status, 'zweimal getippt ist keine fremde Änderung');
    $page = $write('Straße gesperrt', $second);
    same([422, true, [], 'Straße gesperrt', 'Heute kein Abendessen'], [$page->status, $asks($page), $errors($page), Bench::input($page, 'text_de'), $notice($bench)['text']]);
    ok(str_contains(Bench::text($page), 'Das steht gerade am Terminal Hinweis des Hauses Heute kein Abendessen'), 'der andere steht darüber');
    $again = $second + ['gefragt' => Bench::input($page, 'gefragt')];
    $page = $write('', $again);
    same([422, true, 1], [$page->status, $asks($page), count($errors($page))], 'mit einem Fehler dazu bleibt es stehen');
    same([303, 'Straße gesperrt'], [$write('Straße gesperrt', $again)->status, $notice($bench)['text']], 'beim zweiten Mal gilt es');

    $mine = $open();
    $write('Straße wieder offen', $open());
    $page = $write('Zur Probe', ['aktion' => 'vorschau'] + $mine);
    same([200, false], [$page->status, $asks($page)], 'die Vorschau fragt nicht');
    $delete = static fn (array $form): string => $message($bench->follow($bench->submit('/verwaltung/', ['aktion' => 'loeschen'] + $form)));
    same('Es ist nichts gelöscht: Am Terminal steht inzwischen ein anderer Hinweis. Soll auch dieser weg, tippen Sie noch einmal auf „Hinweis jetzt löschen“.', $delete($mine));
    same('Straße wieder offen', $notice($bench)['text']);
    ok(str_starts_with($delete($open()), 'Der Hinweis ist gelöscht.') && $notice($bench) === null, 'den gezeigten löscht der Knopf sofort');
    same(303, $write('Neu', $mine)->status, 'wo keiner mehr steht, geht nichts verloren');
    $mine = $open();
    $bench->wait('1 day');
    $bench->login();
    same(303, $write('Morgen', $mine)->status, 'ein abgelaufener ist keiner');
});

test('Hinweis: Vorschau ohne JavaScript speichert nichts', static function () use ($notice): void {
    $bench = new Bench();
    $bench->login();
    $page = $bench->submit('/verwaltung/', ['aktion' => 'vorschau', 'text_de' => 'Zur Probe', 'text_en' => 'A trial', 'dauer' => 'woche']);
    same([200, null, 'Zur Probe'], [$page->status, $notice($bench), Bench::input($page, 'text_de')]);
    preg_match_all('~<div class="zettel" lang="(\w+)" data-vorschau="text_\w+"( hidden)?>\s*<h4>([^<]+)</h4>\s*<p>([^<]*)</p>~', $page->body, $match, PREG_SET_ORDER);
    same([['de', '', 'Hinweis des Hauses', 'Zur Probe'], ['it', ' hidden', 'Avviso dell’hotel', 'Hier erscheint Ihr Text.'], ['en', '', 'A note from the hotel', 'A trial']], array_map(static fn (array $of): array => array_slice($of, 1), $match));
});

test('Steht das Terminal still, erfährt es das Personal beim Speichern', static function () use ($message): void {
    $bench = new Bench();
    $bench->send('/api/lebenszeichen', ['pfad' => '/', 'sprache' => 'de', 'zustand' => 'aktiv']);
    $bench->wait('5 minutes');
    $bench->login();
    $say = static fn (string $path, array $form): string => $message($bench->follow($bench->submit($path, $form)));
    $note = ['text_de' => 'Neu', 'dauer' => 'heute'];
    $event = ['titel_de' => 'Fünf Tibeter', 'art' => 'tag', 'kennung' => '0123456789ab'];
    $tomorrow = ['termin' => '0123456789ab', 'tag' => '2026-12-24'];
    ok(str_starts_with($say('/verwaltung/', $note), 'Der Hinweis steht jetzt am Terminal.'), 'fünf Minuten sind noch kein Ausfall');
    ok(str_starts_with($say('/verwaltung/termine/neu', $event), 'Der Termin „Fünf Tibeter“ ist gespeichert. Spätestens in zwei Minuten'), 'auch beim Termin');
    $bench->wait('1 minute');
    $cases = [
        ['Der Hinweis ist gespeichert', 'steht der Hinweis dort', '/verwaltung/', $note],
        ['Der Hinweis ist gelöscht', 'verschwindet er auch dort', '/verwaltung/', ['aktion' => 'loeschen']],
        ['Das WLAN ist gespeichert', 'steht das WLAN dort', '/verwaltung/wlan', ['name' => 'Gast', 'art' => 'offen']],
        ['Die Zugangsdaten sind gelöscht', 'verschwinden sie auch dort', '/verwaltung/wlan', ['aktion' => 'loeschen']],
        ['Der Termin „Fünf Tibeter“ ist gespeichert', 'steht der Termin dort', '/verwaltung/termine/0123456789ab', $event],
        ['„Fünf Tibeter“ fällt am Donnerstag, 24. Dezember aus', 'verschwindet dieser Tag auch dort', '/verwaltung/termine', ['aktion' => 'absagen'] + $tomorrow],
        ['„Fünf Tibeter“ findet am Donnerstag, 24. Dezember doch statt', 'steht dieser Tag wieder dort', '/verwaltung/termine', ['aktion' => 'zuruecknehmen'] + $tomorrow],
        ['Der Termin ist gelöscht', 'verschwindet er auch dort', '/verwaltung/termine/0123456789ab', ['aktion' => 'loeschen']],
    ];
    foreach ($cases as [$done, $then, $path, $form]) {
        same("$done, aber das Terminal läuft anscheinend nicht. Es hat sich zuletzt heute, 11:45 Uhr gemeldet. Sobald es wieder läuft, $then.", $say($path, $form));
    }
});

test('Was jemand eintippt, bleibt Text', static function () use ($notice): void {
    $bench = new Bench();
    $bench->login();
    $evil = '<script>alert(1)</script>"\'&amp;</textarea>';
    $bench->submit('/verwaltung/', ['text_de' => $evil, 'text_it' => $evil, 'text_en' => $evil, 'dauer' => 'heute']);
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => $evil, 'text_de' => $evil, 'ort' => $evil, 'art' => 'tag', 'kennung' => '0123456789ab']);
    same(303, $bench->submit('/verwaltung/wlan', ['name' => '<script>alert(1)</script>', 'passwort' => $evil, 'art' => 'WPA'])->status);
    $pages = [
        $bench->get('/verwaltung/termine'), $bench->get('/verwaltung/termine/0123456789ab'), $page = $bench->get('/verwaltung/'), $bench->get('/verwaltung/wlan'),
        $bench->submit('/verwaltung/', ['text_de' => $evil, 'datum' => $evil, 'dauer' => $evil]),
        $bench->submit('/verwaltung/termine/neu', ['titel_de' => $evil, 'von' => $evil, 'datum' => $evil, 'art' => $evil, 'kennung' => $evil]),
        $bench->submit('/verwaltung/wlan', ['name' => $evil, 'passwort' => $evil, 'art' => $evil]),
        $bench->post('/verwaltung/anmelden', ['kennwort' => $evil, 'weiter' => $evil, 'rolle' => $evil, 'entwurf' => json_encode(['text_de' => $evil])]),
        $bench->get('/verwaltung/termine/<script>alert(1)'),
    ];
    foreach ($pages as $number => $of) {
        ok(!str_contains($of->body, '<script>alert') && !str_contains($of->body, '&amp;</textarea>"'), "Seite $number");
        ok(str_contains($of->headers['Content-Security-Policy'], "default-src 'none'; script-src 'self'"), "Seite $number: Skripte nur aus eigenen Dateien");
    }
    same([$evil, $evil], [Bench::input($page, 'text_de'), $notice($bench)['text']], 'und kommt unverändert an');
});

test('Termine: anlegen, ändern, löschen', static function () use ($message): void {
    $bench = new Bench();
    $bench->login();
    $regional = json_decode($bench->get('/api/veranstaltungen')->body, true)['daten'];
    $house = static fn (string $lang = 'de'): array => array_values(array_filter(
        json_decode($bench->get("/api/veranstaltungen?sprache=$lang")->body, true)['daten'],
        static fn (array $event): bool => $event['herkunft'] === 'haus',
    ));
    ok(str_contains(Bench::text($bench->get('/verwaltung/termine')), 'Zurzeit ist kein eigener Termin eingetragen.'), 'leere Liste');
    ok($regional !== [], 'die Region hat eigene');

    $new = $bench->get('/verwaltung/termine/neu');
    $grill = ['titel_de' => 'Grillabend', 'titel_en' => 'Barbecue', 'text_de' => "Mit Musik.\n\nBitte bis 16 Uhr anmelden.", 'ort' => 'Terrasse', 'art' => 'woche', 'wochentage' => ['3', '6', '9', 'x'], 'datum' => '', 'von' => '18:30', 'bis' => '22.00', 'kennung' => Bench::input($new, 'kennung')];
    $page = $bench->follow($bench->submit('/verwaltung/termine/neu', $grill));
    same('Der Termin „Grillabend“ ist gespeichert. Spätestens in zwei Minuten steht er am Terminal unter „Veranstaltungen“.', $message($page));
    ok(str_contains(Bench::text($page), 'Grillabend Jeden Mittwoch und Samstag, 18:30 bis 22:00 Uhr Terrasse Das nächste Mal: heute'), Bench::text($page));
    $bench->submit('/verwaltung/termine/neu', $grill);
    same(1, count($bench->data('eigene-termine.json')), 'zweimal auf „Speichern“ getippt');
    $entry = $bench->data('eigene-termine.json')[0];
    same([Bench::input($new, 'kennung'), '2026-12-23', null, 'woechentlich', [3, 6], '18:30', '22:00'], [$entry['id'], $entry['datum'], $entry['bisDatum'], $entry['wiederholung'], $entry['wochentage'], $entry['von'], $entry['bis']]);
    [$event] = $house('en');
    same(['Barbecue', ['Mit Musik.', 'Bitte bis 16 Uhr anmelden.'], 'de', 'Terrasse'], [$event['titel'], $event['absaetze'], $event['textSprache'], $event['ort']]);

    $path = "/verwaltung/termine/$entry[id]";
    $page = $bench->get($path);
    same(['Grillabend', 'Barbecue', 'Terrasse', '18:30', '2026-12-23', "Mit Musik.\nBitte bis 16 Uhr anmelden."], array_map(static fn (string $field): ?string => Bench::input($page, $field), ['titel_de', 'titel_en', 'ort', 'von', 'datum', 'text_de']));
    preg_match_all('/name="wochentage\[\]" value="(\d)" checked/', $page->body, $match);
    same(['3', '6'], $match[1]);
    $page = $bench->follow($bench->submit($path, ['titel_de' => 'Sonnwendfeuer', 'art' => 'einmal', 'datum' => '2026-12-27', 'bis_datum' => '2026-12-28', 'wochentage' => ['1']]));
    ok(str_contains(Bench::text($page), 'Sonnwendfeuer Sonntag, 27. Dezember bis Montag, 28. Dezember'), Bench::text($page));
    same([1, 'h-' . $entry['id'], [['datum' => '2026-12-27', 'von' => null, 'bis' => null, 'bisDatum' => '2026-12-28']]], [count($house()), $house()[0]['id'], $house()[0]['termine']], 'geändert, nicht verdoppelt; die Adresse bleibt');

    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Fünf Tibeter', 'art' => 'tag', 'von' => '7']);
    $names = static fn (Response $page): array => preg_match_all('~<h3>([^<]*)</h3>~', $page->body, $match) ? $match[1] : [];
    same(['Fünf Tibeter', 'Sonnwendfeuer'], $names($bench->get('/verwaltung/termine')), 'der nächste zuerst');

    $page = $bench->follow($bench->submit($path, ['aktion' => 'loeschen']));
    same(['Der Termin ist gelöscht. Spätestens in zwei Minuten ist er auch am Terminal verschwunden.', ['Fünf Tibeter']], [$message($page), $names($page)]);
    same([404, 'Diese Seite gibt es nicht Vielleicht ist der Termin inzwischen gelöscht, oder die Adresse ist unvollständig. Zur Verwaltung'], [
        ($page = $bench->get($path))->status, trim(str_replace('Powered by', '', Bench::text($page))),
    ]);
    same(303, $bench->post($path, ['aktion' => 'loeschen', 'schutz' => Bench::token($bench->get('/verwaltung/'))])->status, 'schon gelöscht ist auch gelöscht');
    same(1, count($bench->data('eigene-termine.json')));
});

test('Termine: mehrere Tage mit Uhrzeit, an jedem zur selben Zeit', static function (): void {
    $bench = new Bench();
    $bench->login();
    ok(str_contains(Bench::text($bench->get('/verwaltung/termine/neu')), 'Die Uhrzeit gilt für jeden dieser Tage.'), 'das Formular sagt es vorher');
    $page = $bench->follow($bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Törggelen im Haus', 'art' => 'einmal', 'datum' => '2026-12-25', 'bis_datum' => '2026-12-27', 'von' => '18', 'bis' => '22', 'kennung' => '0123456789ab']));
    $words = 'Törggelen im Haus Jeden Tag von Freitag, 25. Dezember bis Sonntag, 27. Dezember, 18:00 bis 22:00 Uhr Das nächste Mal: Freitag, 25. Dezember Dieses Mal fällt aus';
    ok(str_contains(Bench::text($page), $words), Bench::text($page));
    foreach (['2026-12-26' => 2, '2026-12-27' => 1] as $day => $left) {
        $bench->now = "{$day}T12:00:00+01:00";
        $event = array_column(json_decode($bench->get('/api/veranstaltungen')->body, true)['daten'], null, 'herkunft')['haus'];
        same([$left, ['datum' => $day, 'von' => '18:00', 'bis' => '22:00', 'bisDatum' => null]], [count($event['termine']), $event['termine'][0]], $day);
    }
});

test('Termine: einen Tag einer Reihe absagen, auch mehrere, und es zurücknehmen', static function () use ($message, $days): void {
    $bench = new Bench();
    $bench->login();
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Fünf Tibeter', 'art' => 'woche', 'wochentage' => ['2', '4'], 'bis_datum' => '2027-01-05', 'von' => '7:30', 'kennung' => '0123456789ab']);
    $list = static fn (): string => Bench::text($bench->get('/verwaltung/termine'));
    $press = static fn (string $action, string $day): string => $message($bench->follow($bench->submit('/verwaltung/termine', ['aktion' => $action, 'termin' => '0123456789ab', 'tag' => $day])));
    $page = $bench->get('/verwaltung/termine');
    same(['0123456789ab', '2026-12-24'], [Bench::input($page, 'termin'), Bench::input($page, 'tag')], 'das Formular nennt den Tag');
    ok(str_contains(Bench::text($page), 'Das nächste Mal: morgen Dieses Mal fällt aus : Fünf Tibeter, Donnerstag, 24. Dezember Ändern'), Bench::text($page));

    same('„Fünf Tibeter“ fällt am Donnerstag, 24. Dezember aus. Spätestens in zwei Minuten ist dieser Tag auch am Terminal verschwunden.', $press('absagen', '2026-12-24'));
    ok(str_contains($list(), 'Das nächste Mal: Dienstag, 29. Dezember Dieses Mal fällt aus : Fünf Tibeter, Dienstag, 29. Dezember Fällt aus: morgen Doch nicht : Fünf Tibeter, Donnerstag, 24. Dezember Ändern'), $list());
    same(['2026-12-29', '2026-12-31', '2027-01-05'], $days($bench));
    $press('absagen', '2026-12-29');
    same([['2026-12-24', '2026-12-29'], ['2026-12-31', '2027-01-05']], [$bench->data('eigene-termine.json')[0]['faelltAus'], $days($bench)]);
    same('„Fünf Tibeter“ findet am Donnerstag, 24. Dezember doch statt. Spätestens in zwei Minuten steht dieser Tag wieder am Terminal.', $press('zuruecknehmen', '2026-12-24'));
    same(['2026-12-24', '2026-12-31', '2027-01-05'], $days($bench));

    // Fallen alle aus, bleibt die Karte stehen, sonst ließe es sich nicht zurücknehmen.
    array_map(static fn (string $day): string => $press('absagen', $day), $days($bench));
    same([], $days($bench));
    ok(str_contains($list(), 'Am Terminal zu sehen Fünf Tibeter') && str_contains($list(), 'Alle übrigen Termine fallen aus, am Terminal steht keiner mehr. Fällt aus: morgen Doch nicht'), $list());
    $page = $bench->follow($bench->submit('/verwaltung/termine/0123456789ab', ['titel_de' => 'Yoga', 'art' => 'woche', 'wochentage' => ['2', '4'], 'bis_datum' => '2027-01-05', 'von' => '7:30']));
    same('Der Termin „Yoga“ ist gespeichert. Am Terminal steht er nicht, weil alle übrigen Termine ausfallen.', $message($page));
    $press('zuruecknehmen', '2027-01-05');
    same(['2027-01-05'], $days($bench));
});

test('Termine: Abgesagt wird nur der Tag, den das Formular nennt', static function () use ($message, $days): void {
    $bench = new Bench();
    $bench->login();
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Fünf Tibeter', 'art' => 'woche', 'wochentage' => ['2', '4'], 'von' => '7:30', 'kennung' => '0123456789ab']);
    $form = ['aktion' => 'absagen', 'termin' => '0123456789ab', 'tag' => '2026-12-24', 'schutz' => Bench::token($bench->get('/verwaltung/termine'))];
    $press = static fn (array $change = []): string => $message($bench->follow($bench->post('/verwaltung/termine', $change + $form)));
    same([$press(), ['2026-12-24']], [$press(), $bench->data('eigene-termine.json')[0]['faelltAus']], 'zweimal getippt, oder ein Fenster von vorhin');

    $before = $bench->data('eigene-termine.json');
    $gone = 'Diesen Termin gibt es nicht mehr, es ist nichts geändert. Er ist vorbei, oder jemand hat ihn inzwischen geändert oder gelöscht.';
    foreach (['vorbei' => '2026-12-22', 'kein Tag der Reihe' => '2026-12-25', 'kein Tag' => '2027-02-30', 'nichts' => '', 'Text' => 'morgen'] as $case => $day) {
        same([$gone, $gone, $before], [$press(['tag' => $day]), $press(['tag' => $day, 'aktion' => 'zuruecknehmen']), $bench->data('eigene-termine.json')], $case);
    }
    same([$gone, $before], [$press(['termin' => 'unbekannt']), $bench->data('eigene-termine.json')]);
    same(['', $before], [$press(['aktion' => 'speichern']), $bench->data('eigene-termine.json')], 'ein anderer Knopf ändert nichts');

    // Der Dienstag gehört nach dieser Änderung nicht mehr dazu.
    $bench->submit('/verwaltung/termine/0123456789ab', ['titel_de' => 'Fünf Tibeter', 'art' => 'woche', 'wochentage' => ['4'], 'von' => '7:30']);
    same($gone, $press(['tag' => '2026-12-29']));
    $bench->submit('/verwaltung/termine/0123456789ab', ['aktion' => 'loeschen']);
    same([$gone, []], [$press(['tag' => '2026-12-31']), $bench->data('eigene-termine.json')], 'gelöscht bleibt gelöscht');

    // Ein einzelner Termin lässt sich löschen, aber nicht absagen; die Karte bietet es nicht an.
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Grillabend', 'art' => 'einmal', 'datum' => '2026-12-24', 'kennung' => '0123456789ab']);
    ok(!str_contains($bench->get('/verwaltung/termine')->body, 'absagen'), 'einmal');
    same([$gone, ['2026-12-24']], [$press(), $days($bench)]);
});

test('Termine: Ändern behält die abgesagten Tage, soweit sie noch zur Reihe gehören', static function () use ($days): void {
    $bench = new Bench();
    $bench->login();
    $path = '/verwaltung/termine/0123456789ab';
    $form = ['titel_de' => 'Fünf Tibeter', 'art' => 'woche', 'wochentage' => ['2', '4'], 'datum' => '2026-12-01', 'von' => '7:30'];
    $bench->submit('/verwaltung/termine/neu', ['kennung' => '0123456789ab'] + $form);
    foreach (['2026-12-24', '2026-12-29', '2026-12-31'] as $day) {
        $bench->submit('/verwaltung/termine', ['aktion' => 'absagen', 'termin' => '0123456789ab', 'tag' => $day]);
    }
    $kept = static function (array $change) use ($bench, $path, $form): array {
        same(303, $bench->submit($path, $change + $form)->status);
        return $bench->data('eigene-termine.json')[0]['faelltAus'];
    };
    same(['2026-12-24', '2026-12-29', '2026-12-31'], $kept(['titel_de' => 'Yoga', 'von' => '8:00']));
    same(['2026-12-24', '2026-12-31'], $kept(['wochentage' => ['4']]), 'dienstags findet er nicht mehr statt');
    $bench->now = '2026-12-25T12:00:00+01:00';
    $bench->login();
    same(['2026-12-31'], $kept(['wochentage' => ['4']]), 'vergangene verschwinden beim Speichern');
    same(['2027-01-07', '2027-01-14', '2027-01-21'], $days($bench));
    same([], $kept(['art' => 'einmal', 'datum' => '2026-12-31']), 'aus der Reihe wird ein einzelner Termin');
    same(['2026-12-31'], $days($bench));
});

test('Termine: Die Frage vor dem Löschen sagt bei Reihen, dass alle Termine verschwinden', static function (): void {
    $bench = new Bench();
    $bench->login();
    $days = ['datum' => '2026-12-25', 'bis_datum' => '2026-12-27'];
    $cases = [
        ['Grillabend', ['art' => 'einmal', 'datum' => '2026-12-25', 'von' => '18:00'], false],
        ['Flohmarkt', ['art' => 'einmal'] + $days, false],
        ['Törggelen', ['art' => 'einmal', 'von' => '18:00'] + $days, true],
        ['Yoga', ['art' => 'tag'], true],
        ['Fünf Tibeter', ['art' => 'woche', 'wochentage' => ['2', '4']], true],
    ];
    foreach ($cases as [$name, $form, $isSeries]) {
        $page = Bench::text($bench->follow($bench->submit('/verwaltung/termine/neu', ['titel_de' => $name, 'kennung' => '0123456789ab'] + $form)));
        $question = $isSeries ? 'Alle Termine dieser Reihe verschwinden, nicht nur der nächste.' : 'Der Termin verschwindet auch vom Terminal.';
        ok(str_contains($page, "Löschen : $name $question Ja, löschen"), $page);
        same($isSeries, str_contains($page, 'Dieses Mal fällt aus'), $name);
    }
});

test('Termine: Ist nur der deutsche Name oder Text neu, fragt die Seite nach den Übersetzungen', static function () use ($errors): void {
    $ask = static fn (string $what): string => "Der $what ist noch der alte. Passt er noch? Dann speichern Sie noch einmal. Sonst ändern oder leeren Sie ihn.";
    $path = '/verwaltung/termine/0123456789ab';
    $old = ['titel_de' => 'Grillabend', 'titel_it' => 'Grigliata', 'titel_en' => 'Barbecue', 'text_de' => 'Mit Musik', 'text_it' => 'Con musica', 'art' => 'tag', 'von' => '18:30'];
    $bench = new Bench();
    $bench->login();
    same(303, $bench->submit('/verwaltung/termine/neu', ['kennung' => '0123456789ab'] + $old)->status, 'ein neuer Termin braucht keine Rückfrage');
    foreach (['nur die Uhrzeit geändert' => ['von' => '19:00'], 'alles geändert oder leer' => ['titel_de' => 'Fest', 'titel_it' => 'Festa', 'titel_en' => '']] as $case => $change) {
        same(303, $bench->submit($path, $change + $old)->status, $case);
        $bench->submit($path, $old);
    }

    $new = ['titel_de' => 'Sommerfest', 'text_de' => 'Mit Tanz'] + $old;
    $page = $bench->submit($path, ['text_de' => 'Mit Musik'] + $new);
    same([$ask('italienische Name'), $ask('englische Name')], $errors($page));
    $page = $bench->submit($path, ['gefragt' => Bench::input($page, 'gefragt')] + $new);
    same([422, [$ask('italienische Text')]], [$page->status, $errors($page)], 'nach dem Text ist noch nicht gefragt');

    $page = $bench->submit($path, $new);
    same([422, [$ask('italienische Name'), $ask('italienische Text'), $ask('englische Name')]], [$page->status, $errors($page)]);
    same(['Sommerfest', 'Grigliata', 'Grillabend'], [Bench::input($page, 'titel_de'), Bench::input($page, 'titel_it'), $bench->data('eigene-termine.json')[0]['titel']['de']]);
    same(303, $bench->submit($path, ['gefragt' => Bench::input($page, 'gefragt')] + $new)->status, 'beim zweiten Mal gilt es');
    same(['de' => 'Sommerfest', 'it' => 'Grigliata', 'en' => 'Barbecue'], $bench->data('eigene-termine.json')[0]['titel']);
});

test('Termine: Ein inzwischen gelöschter entsteht erst auf Nachfrage neu', static function () use ($message, $errors): void {
    $bench = new Bench();
    $bench->login();
    $path = '/verwaltung/termine/0123456789ab';
    $form = ['titel_de' => 'Grillabend', 'art' => 'tag', 'von' => '18:30', 'aktion' => 'speichern'];
    $bench->submit('/verwaltung/termine/neu', ['kennung' => '0123456789ab'] + $form);
    $form += ['schutz' => Bench::token($bench->get($path))]; // das Formular steht offen, während jemand anderer löscht
    $bench->submit($path, ['aktion' => 'loeschen']);

    $page = $bench->post($path, ['von' => 'abends'] + $form);
    same([422, 1, []], [$page->status, count($errors($page)), $bench->data('eigene-termine.json')], 'ein Fehler kommt dazu');
    $page = $bench->post($path, $form);
    ok(str_contains(Bench::text($page), 'Dieser Termin wurde inzwischen gelöscht. Wollen Sie ihn neu anlegen, speichern Sie noch einmal.'), Bench::text($page));
    same([422, 'Grillabend', '18:30', [], []], [$page->status, Bench::input($page, 'titel_de'), Bench::input($page, 'von'), $errors($page), $bench->data('eigene-termine.json')]);
    $page = $bench->follow($bench->post($path, ['gefragt' => Bench::input($page, 'gefragt')] + $form));
    ok(str_starts_with($message($page), 'Der Termin „Grillabend“ ist gespeichert.'), $message($page));
    same(['0123456789ab'], array_column($bench->data('eigene-termine.json'), 'id'));
    same(303, $bench->post($path, $form)->status, 'solange es ihn gibt, ohne Rückfrage');
});

test('Termine: Was jemand anderer inzwischen geändert hat, geht nur auf Nachfrage verloren', static function () use ($errors): void {
    $bench = new Bench();
    $bench->login();
    $path = '/verwaltung/termine/0123456789ab';
    $form = ['titel_de' => 'Yoga', 'art' => 'tag', 'datum' => '2026-12-01', 'von' => '7:30'];
    $bench->submit('/verwaltung/termine/neu', ['kennung' => '0123456789ab'] + $form);
    $open = static fn (): array => ['stand' => Bench::input($bench->get($path), 'stand')];
    $asks = static fn (Response $page): bool => str_contains(Bench::text($page), 'Dieser Termin wurde inzwischen geändert. Speichern Sie noch einmal, gilt, was hier steht. Die andere Fassung öffnen');
    $start = static fn (): string => $bench->data('eigene-termine.json')[0]['von'];

    $mine = $open();
    $bench->submit('/verwaltung/termine', ['aktion' => 'absagen', 'termin' => '0123456789ab', 'tag' => '2026-12-24']);
    same(303, $bench->submit($path, ['von' => '8:00'] + $mine + $form)->status, 'ein abgesagter Tag bleibt ohnehin erhalten');
    same(303, $bench->submit($path, ['von' => '8:00'] + $mine + $form)->status, 'zweimal getippt ist keine fremde Änderung');
    $page = $bench->submit($path, ['von' => '9:00'] + $mine + $form);
    same([422, true, [], '9:00', '08:00'], [$page->status, $asks($page), $errors($page), Bench::input($page, 'von'), $start()]);
    ok(str_contains($page->body, "<a href=\"$path\">Die andere Fassung öffnen</a>"), 'dorthin geht es mit einem Tipp');
    $again = $mine + ['gefragt' => Bench::input($page, 'gefragt')];
    $page = $bench->submit($path, ['von' => 'früh'] + $again + $form);
    same([422, true, 1], [$page->status, $asks($page), count($errors($page))], 'mit einem Fehler dazu bleibt es stehen');
    same([303, '09:00', ['2026-12-24']], [$bench->submit($path, ['von' => '9:00'] + $again + $form)->status, $start(), $bench->data('eigene-termine.json')[0]['faelltAus']], 'beim zweiten Mal gilt es');
    same(303, $bench->submit($path, ['von' => '10:00'] + $open() + $form)->status, 'wer den neuen Stand vor sich hat, wird nicht gefragt');
});

test('Termine: Denselben noch einmal anzulegen, braucht eine Bestätigung', static function () use ($errors): void {
    $bench = new Bench();
    $bench->login();
    $grill = ['titel_de' => 'Grillabend', 'art' => 'einmal', 'datum' => '2026-12-27', 'von' => '18:30'];
    $save = static fn (array $form): Response => $bench->submit('/verwaltung/termine/neu', $form + $grill);
    $dates = static fn (): array => array_column($bench->data('eigene-termine.json'), 'datum');
    $save(['kennung' => 'aaaaaaaaaaaa']);

    // „Zurück“ im Browser füllt das Formular wieder aus, die Seite ist aber neu geladen.
    $page = $save(['kennung' => 'bbbbbbbbbbbb']);
    ok(str_contains(Bench::text($page), 'Genau diesen Termin gibt es schon. Wollen Sie ihn ein zweites Mal anlegen, speichern Sie noch einmal.'), Bench::text($page));
    same([422, [], 'Grillabend', ['2026-12-27']], [$page->status, $errors($page), Bench::input($page, 'titel_de'), $dates()]);
    same([303, ['2026-12-27', '2026-12-28']], [$save(['kennung' => 'bbbbbbbbbbbb', 'datum' => '2026-12-28'])->status, $dates()], 'ein anderer Tag ist ein anderer Termin');
    same([303, 3], [$save(['kennung' => 'cccccccccccc', 'gefragt' => Bench::input($page, 'gefragt')])->status, count($dates())], 'beim zweiten Mal gilt es');

    // Manche Browser zeigen dabei die alte Seite. Dann ist auch die Kennung noch die alte.
    $other = ['kennung' => 'aaaaaaaaaaaa', 'datum' => '2026-12-29'];
    $four = ['2026-12-27', '2026-12-28', '2026-12-27', '2026-12-29'];
    same([303, $four], [$save($other)->status, $dates()], 'der erste bleibt, wie er ist');
    same([303, $four], [$save($other)->status, $dates()], 'zweimal getippt');
    $ids = array_column($bench->data('eigene-termine.json'), 'id');
    same(4, count(array_unique($ids)));

    // Auch ein Termin, der so entstanden und seither geändert ist, wird nicht überschrieben.
    same(303, $bench->submit("/verwaltung/termine/$ids[3]", ['von' => '19:00'] + $other + $grill)->status);
    same([303, [...$four, '2026-12-29']], [$save($other)->status, $dates()]);
    same(['18:30', '18:30', '18:30', '19:00', '18:30'], array_column($bench->data('eigene-termine.json'), 'von'));
});

test('Termine: Fehler werden erklärt, die Eingaben bleiben stehen', static function () use ($errors): void {
    $bench = new Bench();
    $bench->login();
    $form = static fn (array $change): array => $change + ['titel_de' => 'Konzert', 'art' => 'einmal', 'datum' => '2026-12-27', 'kennung' => '0123456789ab'];
    $wrong = [
        [['titel_de' => ' '], ['Bitte geben Sie dem Termin einen Namen, zum Beispiel „Grillabend“.']],
        [['titel_de' => str_repeat('x', 81)], ['Der Text ist 1 Zeichen zu lang. Bitte kürzen Sie ihn auf höchstens 80 Zeichen.']],
        [['text_it' => str_repeat('x', 401)], ['Der Text ist 1 Zeichen zu lang. Bitte kürzen Sie ihn auf höchstens 400 Zeichen.']],
        [['art' => ''], ['Bitte wählen Sie, wie oft der Termin stattfindet.']],
        [['art' => 'woche', 'datum' => ''], ['Bitte wählen Sie mindestens einen Wochentag.']],
        [['datum' => ''], ['Bitte geben Sie an, an welchem Tag der Termin stattfindet.']],
        [['datum' => '2026-12-22'], ['Dieser Tag ist schon vorbei. Bitte wählen Sie heute oder einen späteren.']],
        [['datum' => 'morgen'], ['Dieses Datum gibt es nicht. Bitte schreiben Sie es so: 23.12.2026']],
        [['bis_datum' => '2026-12-26'], ['Der letzte Tag liegt vor dem ersten.']],
        [['art' => 'woche', 'wochentage' => ['1'], 'bis_datum' => '2026-12-27'], ['Bis zu diesem Tag kommt keiner der gewählten Wochentage mehr vor.']],
        [['art' => 'tag', 'datum' => '2026-12-01', 'bis_datum' => '2026-12-22'], ['Dieser Tag ist schon vorbei. Bitte wählen Sie heute oder einen späteren.']],
        [['von' => '25:00'], ['Diese Uhrzeit gibt es nicht. Bitte schreiben Sie sie so: 18:30']],
        [['bis' => '22:00'], ['Bitte geben Sie auch an, wann der Termin beginnt.']],
        [['von' => '20:00', 'bis' => '18:00'], ['Das Ende liegt nicht nach dem Beginn.']],
        [['von' => '20:00', 'bis' => '20:00'], ['Das Ende liegt nicht nach dem Beginn.']],
        [['datum' => '2026-12-23', 'von' => '9:00', 'bis' => '11:45'], ['Um diese Zeit ist der Termin heute schon vorbei. Stimmen Tag und Uhrzeit?']],
        [['datum' => '2026-12-23', 'von' => '9:45'], ['Ohne Ende gilt der Termin zwei Stunden nach dem Beginn als vorbei, also heute schon. Stimmt der Beginn? Dann geben Sie bitte auch das Ende an.']],
        [['art' => 'tag', 'datum' => '', 'bis_datum' => '2026-12-23', 'von' => '9:00', 'bis' => '10:00'], ['Um diese Zeit ist der Termin heute schon vorbei. Stimmen Tag und Uhrzeit?']],
        [['titel_de' => '', 'datum' => '', 'von' => 'abends'], ['Bitte geben Sie dem Termin einen Namen, zum Beispiel „Grillabend“.', 'Bitte geben Sie an, an welchem Tag der Termin stattfindet.', 'Diese Uhrzeit gibt es nicht. Bitte schreiben Sie sie so: 18:30']],
    ];
    foreach ($wrong as [$change, $texts]) {
        $page = $bench->submit('/verwaltung/termine/neu', $form($change));
        $case = json_encode($change);
        same([422, $texts], [$page->status, $errors($page)], $case);
        foreach (array_diff_key($form($change), ['art' => 0, 'wochentage' => 0]) as $field => $value) {
            same($value, Bench::input($page, $field), "$case: $field");
        }
    }
    same(null, $bench->data('eigene-termine.json'));
    $today = ['datum' => '2026-12-23'];
    foreach ([['18.30 Uhr', '23 uhr', '18:30', '23:00'], ['20:00', '01:00', '20:00', '01:00'], ['9', '', '09:00', null], ['9:46', '', '09:46', null, $today], ['9', '11.46', '09:00', '11:46', $today]] as $case) {
        [$from, $to, $start, $end] = $case;
        same(303, $bench->submit('/verwaltung/termine/neu', $form(['von' => $from, 'bis' => $to] + ($case[4] ?? [])))->status, "$from bis $to");
        $entry = array_slice($bench->data('eigene-termine.json'), -1)[0];
        same([$start, $end], [$entry['von'], $entry['bis']]);
    }
});

test('Termine: Was heute schon vorbei ist, steht nicht mehr unter „Am Terminal zu sehen“', static function (): void {
    $bench = new Bench();
    $bench->login();
    foreach (['Frühkonzert' => ['17:00', '19:00'], 'Grillabend' => ['18:00', ''], 'Weihnachtsfeier' => ['', '']] as $title => [$from, $to]) {
        $bench->submit('/verwaltung/termine/neu', ['titel_de' => $title, 'art' => 'einmal', 'datum' => '2026-12-23', 'von' => $from, 'bis' => $to]);
    }
    $lists = static function () use ($bench): array {
        $parts = explode('Vergangene Termine', $bench->get('/verwaltung/termine')->body);
        return array_map(static fn (string $part): string => implode(', ', preg_match_all('~<h3>([^<]*)</h3>~', $part, $match) ? $match[1] : []), $parts);
    };
    foreach (['18:59' => ['Weihnachtsfeier, Frühkonzert, Grillabend'], '19:00' => ['Weihnachtsfeier, Grillabend', 'Frühkonzert'], '20:00' => ['Weihnachtsfeier', 'Frühkonzert, Grillabend']] as $time => $expected) {
        $bench->now = "2026-12-23T$time:00+01:00";
        $bench->login();
        same($expected, $lists(), $time);
    }
});

test('Termine: Vergangenes verschwindet am Terminal sofort, in der Verwaltung nach 30 Tagen', static function (): void {
    $bench = new Bench();
    $bench->login();
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Weihnachtsfeier', 'art' => 'einmal', 'datum' => '2026-12-24', 'kennung' => 'aaaaaaaaaaaa']);
    $bench->submit('/verwaltung/termine/neu', ['titel_de' => 'Yoga', 'art' => 'tag', 'kennung' => 'bbbbbbbbbbbb']);
    $titles = static fn (): array => array_column(array_filter(json_decode($bench->get('/api/veranstaltungen')->body, true)['daten'], static fn (array $event): bool => $event['herkunft'] === 'haus'), 'titel');
    $bench->now = '2026-12-24T23:59:00+01:00';
    same(['Weihnachtsfeier', 'Yoga'], $titles());
    $bench->wait('1 minute');
    same(['Yoga'], $titles());
    $bench->login();
    ok(str_contains(Bench::text($bench->get('/verwaltung/termine')), 'Vergangene Termine (1)'), 'noch einsehbar');

    $bench->now = '2027-01-23T12:00:00+01:00';
    (new \Infoterminal\Housekeeping($bench->app()))->run();
    same(['aaaaaaaaaaaa', 'bbbbbbbbbbbb'], array_column($bench->data('eigene-termine.json'), 'id'), 'am 30. Tag noch da');
    $bench->wait('1 day');
    (new \Infoterminal\Housekeeping($bench->app()))->run();
    same(['bbbbbbbbbbbb'], array_column($bench->data('eigene-termine.json'), 'id'));
});

test('Status: Ampel mit Worten, von „keine Angabe“ bis „Störung“', static function (): void {
    $bench = new Bench();
    $bench->login(Bench::STATUS);
    $status = static fn (): string => Bench::text($bench->get('/verwaltung/status'));
    $card = static function (string $name) use ($status): string {
        return preg_match("/ $name ([–✓!×] .*?)(?= (?:Anzeige|Gerät|Webcam|Ausfallmeldung|Server|Datenquellen) [–✓!×]| Datenquellen Alle)/u", $status(), $match) ? $match[1] : '';
    };
    ok(str_contains($status(), '– Keine Angabe Keine Störung bekannt, aber keine Angabe zu: Anzeige, Gerät, Webcam, Ausfallmeldung, Datenquellen.'), $status());

    $bench->send('/api/lebenszeichen', ['pfad' => '/de/wetter', 'sprache' => 'de', 'zustand' => 'aktiv']);
    $report = ['geraet' => 'infoterminal', 'version' => '9.8.7', 'laufzeitSekunden' => 93_600, 'last' => [0.42], 'speicherFreiMb' => 2310, 'platteFreiMb' => 41_200, 'temperatur' => 54.5, 'adressen' => ['192.168.1.61'], 'fernseher' => 'an', 'fehler' => []];
    $bench->send('/api/meldung', $report);
    $bench->post('/api/webcam', ['aufgenommen' => $bench->now, 'fremde_quelle' => '', 'titel' => 'Webcam Berghotel Muster'], ['X-Geraeteschluessel' => Site::DEVICE_KEY], ['bild' => fileWith(jpeg(1920, 1080)), 'klein' => fileWith(jpeg(1280, 720))]);
    (new \Infoterminal\Device\Watchdog($bench->app(), null))->run();
    $page = $bench->follow($bench->submit('/verwaltung/status', ['aktion' => 'holen']));
    ok(str_contains(Bench::text($page), '✓ In Ordnung Alles läuft, wie es soll. Stand 23.12.2026, 11:45 Uhr.'), Bench::text($page));
    ok(str_starts_with($card('Anzeige'), '✓ In Ordnung Läuft und meldet sich. Letztes Lebenszeichen heute, 11:45 Uhr (gerade eben) Zeigt /de/wetter'), $card('Anzeige'));
    foreach (['Adresse im Hausnetz 192.168.1.61', 'Version 9.8.7 Läuft', 'Läuft ohne Neustart seit 1 Tag 2 Stunden', 'Arbeitsspeicher frei 2.310 MB', 'Speicherplatz frei 41,2 GB', 'Temperatur 54,5 °C', 'Fernseher an'] as $part) {
        ok(str_contains($card('Gerät'), $part), "$part: {$card('Gerät')}");
    }
    ok(str_contains($card('Webcam'), 'Liefert Bilder. Letztes Bild heute, 11:45 Uhr (gerade eben) Kamera Webcam Berghotel Muster Größe 1920 × 1080'), $card('Webcam'));

    $bench->wait('4 minutes');
    ok(str_contains($card('Anzeige'), '! Achtung Meldet sich gerade nicht.'), 'vier Minuten Stille');
    ok(str_contains($status(), '! Achtung Betrifft: Anzeige.'), $status());
    $bench->wait('16 minutes');
    ok(str_contains($card('Anzeige'), '× Störung Meldet sich nicht mehr.') && str_contains($card('Anzeige'), '(vor 20 Minuten)'), $card('Anzeige'));
    ok(str_contains($card('Gerät'), '! Achtung Meldet sich gerade nicht.'), $card('Gerät'));
    $bench->wait('26 minutes');
    ok(str_contains($card('Webcam'), '! Achtung Das letzte Bild ist älter als 45 Minuten.'), $card('Webcam'));

    // Um halb zwölf nachts ist Stille planmäßig, morgens um sieben nicht mehr.
    $bench->now = '2026-12-23T23:30:00+01:00';
    $bench->login(Bench::STATUS);
    ok(str_contains($card('Anzeige'), '– Keine Angabe Betriebspause, das Gerät darf jetzt aus sein.'), $card('Anzeige'));
    $bench->now = '2026-12-24T07:00:00+01:00';
    ok(str_contains($card('Anzeige'), '× Störung'), $card('Anzeige'));

    $bench->send('/api/meldung', ['temperatur' => 96.0, 'platteFreiMb' => 1500, 'speicherFreiMb' => 90, 'fernseher' => 'aus', 'fehler' => ['Kamera antwortet nicht']] + $report);
    foreach (['× Störung Läuft und meldet sich, aber bitte sehen Sie sich die markierten Angaben an. Kamera antwortet nicht', 'frei 90 MB × Störung', 'frei 1,5 GB ! Achtung', '96,0 °C × Störung', 'Fernseher aus ! Achtung'] as $part) {
        ok(str_contains($card('Gerät'), $part), "$part: {$card('Gerät')}");
    }
});

test('Status: ein Beispielbild ist keine Kamera, die läuft', static function (): void {
    $bench = new Bench();
    $bench->login(Bench::STATUS);
    $send = static fn (array $form): Response => $bench->post(
        '/api/webcam',
        $form + ['aufgenommen' => $bench->now, 'fremde_quelle' => '', 'titel' => 'Zufrittsee, Foto: Erika Muster'],
        ['X-Geraeteschluessel' => Site::DEVICE_KEY],
        ['bild' => fileWith(jpeg(1920, 1080)), 'klein' => fileWith(jpeg(1280, 720))],
    );
    $status = static fn (): string => Bench::text($bench->get('/verwaltung/status'));
    $send(['beispiel' => '1']);
    $words = 'Webcam – Keine Angabe Beispielbild, noch keine Kamera eingerichtet. Letztes Bild heute, 11:45 Uhr (gerade eben) Titel Zufrittsee, Foto: Erika Muster Größe';
    ok(str_contains($status(), $words), $status());
    $bench->wait('2 hours');
    ok(str_contains($status(), 'Beispielbild, noch keine Kamera eingerichtet.') && !str_contains($status(), 'Das letzte Bild ist älter'), $status());
    $send(['titel' => 'Berghotel Muster']);
    ok(str_contains($status(), 'Liefert Bilder. Letztes Bild heute, 13:45 Uhr (gerade eben) Kamera Berghotel Muster'), $status());

    // Eingebettet: Ein Abruf für sich käme auf einer verschlossenen Seite ohne Zugangscode nicht durch.
    $pictures = static fn (): array => preg_match_all('/<img class="webcam" src="([^"]*)"/', $bench->get('/verwaltung/status')->body, $found) ? $found[1] : [];
    same(['data:image/jpeg;base64,' . base64_encode(jpeg(1280, 720))], $pictures(), 'das kleine Bild');
    array_map('unlink', glob("$bench->dir/daten/webcam/*-klein.jpg"));
    same([[], true], [$pictures(), str_contains($status(), 'Liefert Bilder.')], 'Bild gerade weggeräumt');
});

test('Status: Einstellungen und Ablage, die nicht stimmen, stehen da', static function (): void {
    $bench = new Bench(settings: "[terminal]\nzeitlimit_sekunden = viele\nzeitlimt = 5\n[ausfallmeldung]\naktiv = ja\nempfaenger = kein\nnach_minuten = 0\n");
    $page = $bench->login(Bench::STATUS, '/verwaltung/status');
    foreach (['server.ini: Schlüssel "zeitlimt" im Abschnitt [terminal] ist unbekannt', 'server.ini: "viele" ist für "zeitlimit_sekunden" im Abschnitt [terminal] nicht zulässig, es gilt der Standardwert', 'server.ini: "0" ist für "nach_minuten"', 'Eingeschaltet, aber in server.ini fehlt eine gültige Adresse bei empfaenger oder absender.'] as $part) {
        ok(str_contains(Bench::text($page), $part), $part);
    }
});

test('Status: Das Fernsehen steht da, im Betrieb mit der Erinnerung an die Vereinbarung, aber nie als Störung', static function (): void {
    $cases = [
        "[fernsehen]\naktiv = ja\n" => 'Fernsehen eingeschaltet für die Vorführung Datenquellen',
        "[allgemein]\ndemo = nein\n[fernsehen]\naktiv = ja\n" => 'Fernsehen eingeschaltet; vor Gästen nur mit schriftlicher Vereinbarung mit dem Sender Datenquellen',
        '' => 'Fernsehen ausgeschaltet Datenquellen',
    ];
    foreach ($cases as $settings => $words) {
        $page = Bench::text((new Bench(settings: $settings))->login(Bench::STATUS, '/verwaltung/status'));
        ok(str_contains($page, $words) && str_contains($page, 'Server ✓ In Ordnung'), $page);
    }
});

test('Status: Quellen mit letztem Fehler und nächstem Versuch, Knopf „Alle Quellen neu holen“', static function () use ($message): void {
    $bench = new Bench();
    $bench->login(Bench::STATUS);
    $press = static fn (): string => $message($bench->follow($bench->submit('/verwaltung/status', ['aktion' => 'holen'])));
    $row = static fn (string $name): string => preg_match("~<th scope=\"row\">$name</th>(.*?)</tr>~s", $bench->get('/verwaltung/status')->body, $match)
        ? Bench::text(new Response(200, $match[1])) : '';
    same('– noch nicht gebraucht – – –', $row('Verkehrsmeldungen'));
    $count = count((new \Infoterminal\Source\Catalog($bench->app()))->sources());
    same("$count Quellen sind neu geholt.", $press());
    same('✓ In Ordnung heute, 11:45 Uhr (gerade eben) ab heute, 11:50 Uhr –', $row('Verkehrsmeldungen'));
    same('Alle Quellen sind gerade erst abgefragt worden. Bitte warten Sie eine Minute.', $press());

    // Eine Aufzeichnung fehlt: Die Quelle „antwortet“ nicht.
    $bench->wait('2 minutes');
    $file = "$bench->dir/daten/quellen-aufzeichnung/verkehr.json";
    $broken = json_decode(file_get_contents($file), true);
    $broken = ['fehlerInFolge' => 2, 'versuch' => $bench->now, 'naechsterVersuch' => '2026-12-23T11:49:00+01:00', 'fehler' => [['zeit' => $bench->now, 'meldung' => 'HTTP 503 <b>']]] + $broken;
    file_put_contents($file, json_encode($broken));
    same('! Achtung 2 Versuche gescheitert heute, 11:45 Uhr (vor 2 Minuten) ab heute, 11:49 Uhr heute, 11:47 Uhr: HTTP 503 <b>', $row('Verkehrsmeldungen'));
    ok(str_contains($bench->get('/verwaltung/status')->body, "<tbody>\n            <tr>\n        <th scope=\"row\">Verkehrsmeldungen"), 'Störungen stehen oben');
    // Ohne Internet zählt jeder Versuch als erster. Nach Stunden stünde hier sonst „ein Versuch“.
    file_put_contents($file, json_encode(['fehlerInFolge' => 1] + $broken));
    ok(str_starts_with($row('Verkehrsmeldungen'), '! Achtung letzter Versuch gescheitert heute, 11:45 Uhr'), $row('Verkehrsmeldungen'));
    $bench->wait('4 hours');
    ok(str_starts_with($row('Verkehrsmeldungen'), '× Störung'), 'nach drei Stunden trägt der alte Stand nicht mehr');
});

test('Aufrufe: Was die Gäste über die QR-Codes öffnen, sieht auch die Rezeption', static function (): void {
    $bench = new Bench();
    $page = Bench::text($bench->login(path: '/verwaltung/aufrufe'));
    ok(str_contains($page, 'Gezählt wird, wenn ein Gast eine Seite über den QR-Code am Terminal öffnet') && str_contains($page, 'Nicht dabei sind der Code für das WLAN und alles, was am Terminal selbst angetippt'), $page);
    $none = 'In den letzten 30 Tagen hat niemand eine Seite über den QR-Code geöffnet.';
    ok(str_contains($page, $none), 'noch keine');
    $bench->configure("[zaehlung]\naktiv = nein\n");
    $page = Bench::text($bench->get('/verwaltung/aufrufe'));
    ok(str_contains($page, 'Die Zählung ist ausgeschaltet. Neue Aufrufe kommen nicht dazu.') && !str_contains($page, $none), 'ungezählt heißt nicht, dass niemand kam');
    $bench->configure('');
    foreach (['2026-12-20' => ['wandern' => 3, 'start' => 1], '2026-12-23' => ['wandern' => 1, 'wetter' => 2]] as $day => $topics) {
        $bench->now = "{$day}T11:45:00+01:00";
        foreach ($topics as $topic => $number) {
            for (; $number > 0; $number--) {
                $bench->send('/api/zaehlung', ['thema' => $topic], []);
            }
        }
    }
    $page = $bench->get('/verwaltung/aufrufe');
    preg_match('~<table class="zaehlung">.*?<tbody>(.*?)</tbody>~s', $page->body, $table);
    same('Wandern 1 4 4 Wetter & Webcam 2 2 2 Startseite 0 1 1', Bench::text(new Response(200, $table[1])));
    same(['50%', '100%', '100%', '100%', '50%', '50%', '25%', '25%'], preg_match_all('/<rect width="([\d.]+%)" height/', $table[1], $match) ? $match[1] : []);
    ok(!str_contains($page->body, 'style='), 'keine eingebetteten Stile, die Richtlinie verbietet sie');

    $bench->configure("[zaehlung]\naktiv = nein\n");
    ok(str_contains(Bench::text($bench->get('/verwaltung/aufrufe')), 'Die Zählung ist ausgeschaltet. Neue Aufrufe kommen nicht dazu. Thema'), 'die bisherigen bleiben stehen');
    $status = $bench->login(Bench::STATUS, '/verwaltung/status');
    ok(str_contains($status->body, 'Datenquellen') && !str_contains($status->body, 'QR-Code'), 'auf der Statusseite steht das nicht noch einmal');
    ok(str_contains($bench->get('/verwaltung/aufrufe')->body, 'class="zaehlung"'), 'das andere Kennwort öffnet sie auch');
});

test('Adressen, die es nicht gibt, und innere Fehler: eine lesbare Seite ohne Einzelheiten', static function (): void {
    $bench = new Bench();
    $bench->login();
    foreach (['/verwaltung/gibt-es-nicht', '/verwaltung/termine/', '/verwaltung/termine/UNBEKANNT', '/verwaltung/termine/x/y', '/verwaltung/termine/unbekannt'] as $path) {
        $page = $bench->get($path);
        $expected = $path === '/verwaltung/termine/' ? 200 : 404;
        same([$expected, 'text/html; charset=utf-8', 'no-store'], [$page->status, $page->headers['Content-Type'], $page->headers['Cache-Control']], $path);
    }
    $page = $bench->post('/verwaltung/aufrufe');
    same([405, 'GET', true], [$page->status, $page->headers['Allow'], str_contains($page->body, 'Diese Methode ist hier nicht möglich.')]);

    ini_set('error_log', "$bench->dir/protokoll.txt");
    $app = new \Infoterminal\App("$bench->dir/nirgends/privat", "$bench->dir/konfig", "$bench->dir/daten");
    $page = $app->answer(new Request('GET', '/verwaltung/'));
    ini_restore('error_log');
    same([500, true, false], [$page->status, str_contains($page->body, 'Auf dem Server ist ein Fehler aufgetreten.'), str_contains($page->body, 'server.beispiel.ini')]);
    ok(str_contains(file_get_contents("$bench->dir/protokoll.txt"), 'Vorlage server.beispiel.ini fehlt'), 'der Grund steht im Protokoll');
});
