<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\App;
use Infoterminal\Clock;
use Infoterminal\IniFile;

/** Ruft werkzeuge/vorfuehrung.sh auf. @return array{int, string, string} Exitcode, Ausgabe, Fehlerausgabe */
$create = static function (array $arguments, array $env = []): array {
    exec('command -v bash && command -v realpath && command -v od', result_code: $missing);
    if ($missing !== 0) {
        throw new Skipped('hier fehlt bash, realpath oder od');
    }
    $process = proc_open(
        ['bash', dirname(__DIR__, 3) . '/werkzeuge/vorfuehrung.sh', ...$arguments],
        [['file', '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes,
        null,
        $env + getenv(),
    );
    [$output, $errors] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
    return [proc_close($process), $output, $errors];
};

/** Was in zugangsdaten.txt steht. @return array{code: string, rezeption: string, status: string} */
$credentials = static function (string $dir): array {
    preg_match_all('/^ *(Zugangscode|Rezeption|Statusseite) +([a-z0-9-]+)/m', file_get_contents("$dir/zugangsdaten.txt"), $found);
    same(['Zugangscode', 'Rezeption', 'Statusseite'], $found[1]);
    return array_combine(['code', 'rezeption', 'status'], $found[2]);
};

test('vorfuehrung: Einstellungen für Webspace und Laptop passen zusammen, Kennwörter liest nur der Besitzer', static function () use ($create, $credentials): void {
    $dir = Suite::dir() . '/neu/vorfuehrung';
    [$code, $output, $errors] = $create([$dir]);
    same([0, ''], [$code, $errors]);
    $secret = $credentials($dir);
    same(1, preg_match('/^[a-hjkmnp-z2-9]{4}-[a-hjkmnp-z2-9]{4}$/D', $secret['code']), 'Schreibweise des Codes');
    ok($secret['rezeption'] !== $secret['status'], 'zwei verschiedene Kennwörter');

    exec('cd ' . escapeshellarg($dir) . " && find . -mindepth 1 -printf '%m %P\n' | sort -k2", $files);
    same(['700 laptop', '600 laptop/geheim.ini', '600 laptop/geraet.ini', '700 webspace', '700 webspace/konfig', '600 webspace/konfig/geheim.ini',
        '600 webspace/konfig/server.ini', '700 webspace/zugang', "600 webspace/zugang/{$secret['code']}", '600 zugangsdaten.txt'], $files);
    same(0, filesize("$dir/webspace/zugang/{$secret['code']}"));

    $app = new App(Site::dir() . '/privat', "$dir/webspace/konfig", Suite::dir() . '/daten', Clock::fixed('2027-01-15T10:00:00+01:00'));
    same([], $app->settingsProblems());
    $settings = $app->settings();
    same(['https://vorschau.example', true, false, '', ''], [
        $settings->url('allgemein', 'oeffentliche_adresse'), $settings->flag('allgemein', 'demo'), $settings->flag('fernsehen', 'aktiv'),
        $settings->time('terminal', 'betrieb_von'), $settings->time('terminal', 'betrieb_bis'),
    ]);
    same([true, true], [password_verify($secret['rezeption'], $settings->secret('verwaltung_kennwort')), password_verify($secret['status'], $settings->secret('status_kennwort'))]);

    $key = $settings->secret('geraeteschluessel');
    same(['' => ['geraeteschluessel' => $key]], IniFile::load("$dir/laptop/geheim.ini")->values, 'Kennwörter bleiben auf dem Webspace');
    $laptop = IniFile::load("$dir/laptop/geraet.ini");
    same([[], ['anzeige' => ['adresse' => "https://vorschau.example/terminal?zugang={$secret['code']}"], 'webcam' => ['beispielbilder' => 'ja']]], [$laptop->problems, array_filter($laptop->values)]);
    $template = IniFile::load(dirname(__DIR__, 3) . '/geraet/geraet.beispiel.ini')->values;
    ok(isset($template['anzeige']['adresse'], $template['webcam']['beispielbilder']), 'Schlüssel stehen in der Vorlage');
    foreach ([...$secret, $key] as $hidden) {
        ok(!str_contains($output, $hidden), 'Die Ausgabe verrät nichts');
    }

    // Eine andere Adresse, und beim zweiten Mal ist alles neu.
    same(0, $create(["$dir-2", 'https://probe-2.example.org/'])[0]);
    ok(str_contains(file_get_contents("$dir-2/laptop/geraet.ini"), 'adresse = "https://probe-2.example.org/terminal?zugang='), 'Schrägstrich am Ende');
    ok(str_contains(file_get_contents("$dir-2/webspace/konfig/server.ini"), 'oeffentliche_adresse = "https://probe-2.example.org"'), 'eigene Adresse');
    same([], array_intersect($secret, $credentials("$dir-2")));
    ok(!str_contains(file_get_contents("$dir-2/laptop/geheim.ini"), $key), 'neuer Schlüssel');
});

test('vorfuehrung: Unbrauchbare Angaben ändern nichts, und nach einem Fehler bleibt nichts Halbes liegen', static function () use ($create): void {
    $dir = Suite::dir();
    foreach ([[], ["$dir/a", 'https://a.example', 'zu viel']] as $arguments) {
        [$code, $output, $errors] = $create($arguments);
        same([2, '', "Aufruf: werkzeuge/vorfuehrung.sh <neuer Ordner> [Adresse]\n"], [$code, $output, $errors]);
    }
    foreach (['http://a.example', 'https://example', 'https://a.example/terminal', 'https://a.example?x', 'https://a.example:8443', 'https://A.example', 'https://a..example', 'https://-a.example',
        "https://a.example\nx", 'https://a.example"', 'https://a.$(id)', 'a.example', ''] as $address) {
        [$code, $output, $errors] = $create(["$dir/a", $address]);
        same([1, '', "Die Adresse muss aussehen wie https://vorschau.example\n"], [$code, $output, $errors], $address);
    }
    $project = dirname(__DIR__, 3);
    foreach ([$project, "$project/vorfuehrung", "$project/server/../vorfuehrung"] as $inside) {
        [$code, , $errors] = $create([$inside]);
        same([1, true], [$code, str_contains($errors, 'liegt im Projekt. Kennwörter gehören nicht hinein.')], $inside);
    }
    ok(!file_exists("$project/vorfuehrung"), 'nichts im Projekt');

    mkdir("$dir/alt");
    file_put_contents("$dir/alt/zugangsdaten.txt", 'gilt noch');
    [$code, , $errors] = $create(["$dir/alt"]);
    same([1, true, 'gilt noch'], [$code, str_starts_with($errors, "$dir/alt gibt es schon."), file_get_contents("$dir/alt/zugangsdaten.txt")]);

    mkdir("$dir/bin");
    file_put_contents("$dir/bin/php", "#!/bin/sh\necho kaputt >&2\nexit 1\n");
    chmod("$dir/bin/php", 0755);
    [$code, $output, $errors] = $create(["$dir/halb"], ['PATH' => "$dir/bin:" . getenv('PATH')]);
    same([1, '', "kaputt\n"], [$code, $output, $errors]);
    same(['.', '..', 'alt', 'bin'], scandir($dir), 'nichts Halbes');
});
