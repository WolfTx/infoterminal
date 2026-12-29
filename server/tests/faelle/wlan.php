<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\Http\Response;

const WIFI = '/verwaltung/wlan';

$message = static fn (Response $page): string => preg_match('~<div class="meldung[^"]*" role="\w+">(.*?)</div>~s', $page->body, $match)
    ? Bench::text(new Response(200, $match[1])) : '';
/** Zugangsdaten, wie sie das Terminal bekommt; null, wenn der Eintrag fehlt */
$shown = static function (Bench $bench, string $lang = 'de'): ?array {
    $response = $bench->get("/api/terminal-inhalte?sprache=$lang", ['X-Geraeteschluessel' => Site::DEVICE_KEY]);
    same(200, $response->status);
    return array_column(json_decode($response->body, true), 'wlan', 'id')['wlan'] ?? null;
};
/** Legt eine Datei in den Datenordner, wie es das Gerät mit hausnetz.json tut. */
$put = static function (Bench $bench, string $name, ?string $content): void {
    is_dir("$bench->dir/daten") || mkdir("$bench->dir/daten");
    $content === null ? unlink("$bench->dir/daten/$name") : file_put_contents("$bench->dir/daten/$name", $content);
};
$hotspot = '{"adresse":"http://10.42.0.1:8085","wlan":{"name":"Infoterminal","passwort":"vorfuehrung-24"}}';

test('WLAN: eintragen, ändern, vom Bildschirm nehmen', static function () use ($message, $shown): void {
    $bench = new Bench();
    $page = $bench->login(path: WIFI);
    ok(str_contains(Bench::text($page), 'WLAN eintragen') && !str_contains($page->body, 'Das steht gerade'), 'noch nichts eingetragen');
    ok(str_contains($page->body, 'value="WPA" checked'), 'der übliche Fall ist schon gewählt');
    same(null, $shown($bench));

    $response = $bench->submit(WIFI, ['name' => ' Berghotel Muster  Gäste ', 'art' => 'WPA', 'passwort' => " Zirbe, \"Lärche\"; 24\t"]);
    same(422, $response->status, 'ein Umlaut im Passwort');
    $response = $bench->submit(WIFI, ['name' => ' Berghotel Muster  Gäste ', 'art' => 'WPA', 'passwort' => " Zirbe, \"Fichte\"; 24\t"]);
    same([303, WIFI], [$response->status, $response->headers['Location']]);
    $page = $bench->follow($response);
    same('Das WLAN ist gespeichert. Bitte prüfen Sie es gleich: Öffnen Sie am Terminal „Unser Haus & Zimmer“, WLAN, scannen Sie den Code mit Ihrem Handy, und verbinden Sie sich.', $message($page));
    $wifi = ['name' => 'Berghotel Muster  Gäste', 'passwort' => 'Zirbe, "Fichte"; 24', 'art' => 'WPA'];
    same([$wifi, $wifi], [$bench->data('wlan.json'), $shown($bench)], 'nur der Leerraum am Rand fällt weg');
    ok(str_contains($page->body, '<dd class="genau">Berghotel Muster  Gäste</dd>') && str_contains($page->body, '<dd class="genau">Zirbe, &quot;Fichte&quot;; 24</dd>'), 'Das steht gerade am Terminal');
    same([$wifi['name'], $wifi['passwort']], [Bench::input($page, 'name'), Bench::input($page, 'passwort')], 'zum Ändern');
    same('', $message($bench->get(WIFI)), 'die Bestätigung kommt nur einmal');

    $page = $bench->follow($bench->submit(WIFI, ['name' => 'Offen', 'art' => 'offen', 'passwort' => 'noch-vom-alten']));
    same(['name' => 'Offen', 'passwort' => '', 'art' => 'offen'], $shown($bench), 'ein offenes WLAN behält kein altes Passwort');
    ok(str_contains(Bench::text($page), 'Netz Offen Das WLAN ist offen, es braucht kein Passwort. Vom Bildschirm nehmen'), Bench::text($page));
    ok(str_contains($page->body, 'value="offen" checked'), 'offen ist wieder gewählt');

    $page = $bench->follow($bench->submit(WIFI, ['aktion' => 'loeschen']));
    same('Die Zugangsdaten sind gelöscht. Wer jetzt am Terminal „Unser Haus & Zimmer“ öffnet, liest dort nur noch, dass es das Passwort an der Rezeption gibt.', $message($page));
    same([null, null, ''], [$bench->data('wlan.json'), $shown($bench), Bench::input($page, 'name')]);
    same(303, $bench->submit(WIFI, ['aktion' => 'loeschen'])->status, 'zweimal getippt');
});

test('WLAN: Fehler werden erklärt, die Eingaben bleiben stehen', static function (): void {
    $bench = new Bench();
    $bench->login();
    $bench->submit(WIFI, ['name' => 'Vorher', 'art' => 'offen']);
    $form = static fn (array $change): array => $change + ['name' => 'Gast', 'art' => 'WPA', 'passwort' => 'langgenug'];
    $wrong = [
        [['name' => ' '], ['Bitte geben Sie den Namen des WLANs an, so wie er am Handy in der Liste steht.']],
        [['name' => str_repeat('ü', 16) . 'x'], ['So lang kann der Name eines WLANs nicht sein. Es sind höchstens 32 Zeichen, Umlaute zählen doppelt.']],
        [['art' => ''], ['Bitte wählen Sie, ob das WLAN ein Passwort hat.']],
        [['art' => 'WEP'], ['Bitte wählen Sie, ob das WLAN ein Passwort hat.']],
        [['passwort' => ''], ['Bitte geben Sie das Passwort an. Hat das WLAN keines, wählen Sie oben „Nein“.']],
        [['passwort' => 'siebenx'], ['Das sind nur 7 Zeichen. Ein WLAN-Passwort hat mindestens 8.']],
        [['passwort' => str_repeat('x', 64)], ['Das sind 64 Zeichen. Ein WLAN-Passwort hat höchstens 63.']],
        [['passwort' => 'Gemütlich'], ['Umlaute und Zeichen wie ß oder € gibt es in einem WLAN-Passwort nicht. Bitte sehen Sie noch einmal nach.']],
        [['name' => '', 'passwort' => 'kurz'], ['Bitte geben Sie den Namen des WLANs an, so wie er am Handy in der Liste steht.', 'Das sind nur 4 Zeichen. Ein WLAN-Passwort hat mindestens 8.']],
    ];
    foreach ($wrong as [$change, $texts]) {
        $page = $bench->submit(WIFI, $form($change));
        $case = json_encode($change, JSON_UNESCAPED_UNICODE);
        preg_match_all('~<p class="fehlertext"[^>]*>(.*?)</p>~s', $page->body, $match);
        same([422, $texts], [$page->status, array_map(static fn (string $text): string => html_entity_decode($text, ENT_QUOTES | ENT_HTML5), $match[1])], $case);
        ok(str_contains($page->body, 'Es ist noch nichts gespeichert.'), $case);
        same([$form($change)['name'], $form($change)['passwort']], [Bench::input($page, 'name'), Bench::input($page, 'passwort')], $case);
        same('Vorher', $bench->data('wlan.json')['name'], $case);
    }
    foreach ([['name' => str_repeat('ü', 16)], ['passwort' => str_repeat('x', 63)], ['passwort' => '8 Zeich.'], ['passwort' => '~!"#$%&\'()*+,-./:;<=>?@[\\]^_`{|}']] as $change) {
        same(303, $bench->submit(WIFI, $form($change))->status, json_encode($change));
        same([$form($change)['name'], $form($change)['passwort']], array_slice(array_values($bench->data('wlan.json')), 0, 2));
    }
});

test('WLAN: Solange das Vorführ-WLAN läuft, steht am Terminal dieses', static function () use ($message, $shown, $put, $hotspot): void {
    $bench = new Bench();
    $bench->login();
    $put($bench, 'hausnetz.json', $hotspot);
    $demo = ['name' => 'Infoterminal', 'passwort' => 'vorfuehrung-24', 'art' => 'WPA'];
    same($demo, $shown($bench));
    $text = Bench::text($page = $bench->get(WIFI));
    ok(str_contains($text, 'Netz Infoterminal Passwort vorfuehrung-24 Das ist das Vorführ-WLAN , das dieses Gerät selbst aufgebaut hat. Solange es läuft, geht es vor. Danach steht hier das WLAN, das Sie unten eintragen. WLAN eintragen'), $text);
    same(['', false], [Bench::input($page, 'name'), str_contains($page->body, 'value="loeschen"')], 'das Vorführ-WLAN ist weder zu ändern noch zu löschen');

    $page = $bench->follow($bench->submit(WIFI, ['name' => 'Gast', 'art' => 'WPA', 'passwort' => 'im-winter-26']));
    same('Das WLAN ist gespeichert. Am Terminal steht im Moment noch das Vorführ-WLAN. Sobald es ausgeschaltet ist, steht dort dieses.', $message($page));
    ok(str_contains(Bench::text($page), 'Danach steht hier wieder „Gast“. „Gast“ löschen'), Bench::text($page));
    same([$demo, 'Gast'], [$shown($bench), Bench::input($page, 'name')]);
    $put($bench, 'hausnetz.json', null);
    same('im-winter-26', $shown($bench)['passwort']);

    $put($bench, 'hausnetz.json', $hotspot);
    same('Die Zugangsdaten sind gelöscht. Am Terminal steht im Moment das Vorführ-WLAN.', $message($bench->follow($bench->submit(WIFI, ['aktion' => 'loeschen']))));
    same([$demo, null], [$shown($bench), $bench->data('wlan.json')]);
});

test('WLAN am Terminal: ohne brauchbare Zugangsdaten fehlt der Eintrag', static function () use ($shown, $put, $hotspot): void {
    $bench = new Bench();
    $own = ['name' => 'Gast', 'passwort' => 'nur-im-haus', 'art' => 'WPA'];
    $demo = ['name' => 'Infoterminal', 'passwort' => 'vorfuehrung-24', 'art' => 'WPA'];
    $file = json_encode($own);
    $cases = [
        'nichts eingetragen' => [null, null, null],
        'wlan.json' => [null, $file, $own],
        'hausnetz.json' => [$hotspot, null, $demo],
        'beides' => [$hotspot, $file, $demo],
        'hausnetz.json ohne WLAN' => ['{"adresse":"http://192.168.1.20:8085"}', $file, $own],
        'hausnetz.json beschädigt' => ['{"adresse":"http://10.42.0.1:8085","wl', $file, $own],
        'hausnetz.json ohne Passwort' => ['{"wlan":{"name":"Infoterminal"}}', $file, $own],
        'hausnetz.json, art gilt nicht' => ['{"wlan":{"name":"Infoterminal","passwort":"vorfuehrung-24","art":"offen"}}', null, $demo],
        'beide beschädigt' => ['[', '{"name":"Gast"', null],
        'wlan.json leer' => [null, '', null],
        'kein Name' => [null, '{"name":"","passwort":"nur-im-haus","art":"WPA"}', null],
        'Passwort zu kurz' => [null, '{"name":"Gast","passwort":"kurz","art":"WPA"}', null],
        'falsche Art' => [null, '{"name":"Gast","passwort":"nur-im-haus","art":"WEP"}', null],
        'falsche Typen' => [null, '{"name":["Gast"],"passwort":12345678,"art":"WPA"}', null],
        'offen' => [null, '{"name":"Gast","art":"offen","passwort":"vergessen"}', ['name' => 'Gast', 'passwort' => '', 'art' => 'offen']],
    ];
    foreach ($cases as $case => [$house, $ours, $expected]) {
        foreach (['hausnetz.json' => $house, 'wlan.json' => $ours] as $name => $content) {
            if ($content !== null || is_file("$bench->dir/daten/$name")) {
                $put($bench, $name, $content);
            }
        }
        same($expected, $shown($bench), $case);
    }
});

test('WLAN am Terminal: Texte aus dem Bau, Zugangsdaten nie von dort', static function (): void {
    $bench = new Bench();
    mkdir("$bench->dir/privat");
    foreach (['src', 'vorlagen', 'server.beispiel.ini'] as $name) {
        symlink(Site::dir() . "/privat/$name", "$bench->dir/privat/$name");
    }
    $entry = static fn (string $id, array $more = []): array => ['id' => $id, 'symbol' => 'wifi', 'titel' => "Titel $id", 'textHtml' => '<p>Text</p>'] + $more + ['stand' => 'offen'];
    mkdir("$bench->dir/privat/nur-terminal");
    file_put_contents("$bench->dir/privat/nur-terminal/it.json", json_encode([$entry('safe'), $entry('wlan', ['wlan' => ['name' => 'Platzhalter', 'passwort' => 'platzhalter', 'art' => 'WPA']]), $entry('sauna')]));
    $list = static function () use ($bench): array {
        $app = new \Infoterminal\App("$bench->dir/privat", "$bench->dir/konfig", "$bench->dir/daten");
        $response = $app->answer(new \Infoterminal\Http\Request('GET', '/api/terminal-inhalte', ['sprache' => 'it'], ['x-geraeteschluessel' => Site::DEVICE_KEY]));
        return json_decode($response->body, true);
    };
    same([$entry('safe'), $entry('sauna')], $list(), 'ohne Zugangsdaten eine Liste ohne Lücke');
    $bench->app()->storage->write('wlan.json', $wifi = ['name' => 'Gast', 'passwort' => 'nur-im-haus', 'art' => 'WPA']);
    same([$entry('safe'), $entry('wlan', ['wlan' => $wifi]), $entry('sauna')], $list());
});

test('WLAN: Das Passwort steht nur in wlan.json, und die liest nur der Server', static function (): void {
    $bench = new Bench();
    $bench->login();
    $secret = 'Geheim-im-Haus-26';
    $form = ['name' => 'Gast', 'art' => 'WPA', 'passwort' => $secret];
    $old = umask(0);
    $bench->submit(WIFI, $form);
    umask($old);
    same('0600', sprintf('%04o', fileperms("$bench->dir/daten/wlan.json") & 0777), 'auch bei großzügiger Vorgabe des Systems');
    $traces = static function () use ($bench, $secret): array {
        $files = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($bench->dir, \FilesystemIterator::SKIP_DOTS));
        $found = [];
        foreach ($files as $file) {
            if (str_contains(file_get_contents((string) $file), $secret)) {
                $found[] = $file->getFilename();
            }
        }
        return $found;
    };
    same(['wlan.json'], $traces());
    foreach (['konfiguration', 'hinweis', 'gesund', 'webcam', 'terminal-inhalte'] as $name) {
        ok(!str_contains($bench->get("/api/$name")->body, $secret), "/api/$name");
    }

    // Lässt sich nichts speichern, steht der Grund im Protokoll, aber nicht das Passwort.
    ini_set('error_log', "$bench->dir/protokoll.txt");
    $token = Bench::token($bench->get(WIFI));
    chmod("$bench->dir/daten", 0555);
    $response = $bench->post(WIFI, $form + ['schutz' => $token, 'aktion' => 'speichern']);
    chmod("$bench->dir/daten", 0775);
    ini_restore('error_log');
    same([500, false], [$response->status, str_contains($response->body, $secret)]);
    ok(str_contains(file_get_contents("$bench->dir/protokoll.txt"), 'wlan.json'), 'der Grund');
    same(['wlan.json'], $traces());

    // Ein Entwurf liegt bis zur nächsten Anmeldung bei den Sitzungen; auch die liest sonst niemand.
    $bench->wait('9 hours');
    $page = $bench->post(WIFI, $form + ['schutz' => $token, 'aktion' => 'speichern']);
    $bench->post('/verwaltung/anmelden', ['kennwort' => Bench::STAFF, 'weiter' => WIFI, 'entwurf' => Bench::input($page, 'entwurf')]);
    same('0600', sprintf('%04o', fileperms("$bench->dir/daten/sitzungen.json") & 0777));
    same($secret, Bench::input($bench->get(WIFI), 'passwort'));
    same(['wlan.json'], $traces(), 'abgeholt ist auch gelöscht');
});
