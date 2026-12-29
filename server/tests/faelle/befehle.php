<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

use Infoterminal\IniFile;

/** Ruft einen Befehl aus privat/bin/ auf. @return array{int, string, string} Exitcode, Ausgabe, Fehlerausgabe */
$run = static function (Bench $bench, string $command, array $arguments = [], string $input = '', array $env = []): array {
    $process = proc_open(
        [PHP_BINARY, Site::dir() . "/privat/bin/$command.php", ...$arguments],
        [['pipe', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes,
        null,
        $env + ['INFOTERMINAL_KONFIG' => "$bench->dir/konfig", 'INFOTERMINAL_DATEN' => "$bench->dir/daten", 'INFOTERMINAL_AUFZEICHNUNG' => '', 'INFOTERMINAL_JETZT' => $bench->now] + getenv(),
    );
    fwrite($pipes[0], $input);
    fclose($pipes[0]);
    [$output, $errors] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
    return [proc_close($process), $output, $errors];
};

test('kennwort: aus einer Datei oder einem Kennwortspeicher', static function () use ($run): void {
    $bench = new Bench();
    $file = "$bench->dir/konfig/geheim.ini";
    file_put_contents($file, "; Nur für dieses Gerät\ngeraeteschluessel = \"" . Site::DEVICE_KEY . "\"\n  Verwaltung_Kennwort=\nstatus_kennwort = \"\"");
    chmod($file, 0640);
    same([0, "Gespeichert. Das neue Kennwort gilt sofort. Wer noch mit dem alten angemeldet ist, muss sich neu anmelden.\n", ''], $run($bench, 'kennwort', input: "Zirbe Lärche 7\nzweite Zeile\n"));
    same([200, 403], [$bench->login('Zirbe Lärche 7')->status, $bench->login('zweite Zeile')->status]);
    same(0, $run($bench, 'kennwort', ['status'], 'nur-fuer-betreuung')[0], 'ohne Zeilenende');
    ok(str_contains($bench->login('nur-fuer-betreuung', '/verwaltung/status')->body, 'Datenquellen'), 'Statusseite');
    $lines = file($file, FILE_IGNORE_NEW_LINES);
    same([4, '; Nur für dieses Gerät', 'geraeteschluessel = "' . Site::DEVICE_KEY . '"', 0640], [count($lines), $lines[0], $lines[1], fileperms($file) & 0777], 'der Rest der Datei bleibt');
    ok(!str_contains(implode($lines), 'Zirbe') && !str_contains(implode($lines), 'betreuung-'), 'kein Kennwort im Klartext');

    array_map('unlink', glob("$bench->dir/konfig/*"));
    rmdir("$bench->dir/konfig");
    same(0, $run($bench, 'kennwort', input: 'erstes-kennwort')[0]);
    clearstatcache();
    same([0600, 0700], [fileperms($file) & 0777, fileperms(dirname($file)) & 0777], 'eine neue Datei liest nur ihr Besitzer');
    same(200, $bench->login('erstes-kennwort')->status);
});

test('kennwort: Unbrauchbares ändert nichts', static function () use ($run): void {
    $bench = new Bench();
    $before = file_get_contents("$bench->dir/konfig/geheim.ini");
    $cases = [
        '' => 'Es wurde kein Kennwort eingegeben.', "\n" => 'Es wurde kein Kennwort eingegeben.', "kürzer7\n" => 'Das Kennwort ist zu kurz, es braucht mindestens 8 Zeichen.',
        str_repeat('ä', 37) => 'Das Kennwort ist zu lang, höchstens 72 Zeichen sind möglich, mit Umlauten weniger.', "mit\tTabulator" => 'Das Kennwort enthält Zeichen, die sich im Browser nicht eintippen lassen.',
        "kaputt\xFF\xFF\xFF" => 'Das Kennwort enthält Zeichen, die sich im Browser nicht eintippen lassen.',
    ];
    foreach ($cases as $input => $text) {
        same([1, '', "$text Es ist nichts geändert.\n"], $run($bench, 'kennwort', input: (string) $input), $text);
    }
    foreach ([['verwalter'], ['status', 'geheim'], ['--hilfe']] as $arguments) {
        [$code, , $errors] = $run($bench, 'kennwort', $arguments, 'langes-kennwort');
        same([2, true], [$code, str_starts_with($errors, 'Aufruf: kennwort.php [status]')]);
    }
    same($before, file_get_contents("$bench->dir/konfig/geheim.ini"));
    same(['geheim.ini', 'server.ini'], array_values(array_diff(scandir("$bench->dir/konfig"), ['.', '..'])), 'keine Reste');
});

test('kennwort: getippt wird es zweimal gefragt und nie angezeigt', static function (): void {
    $bench = new Bench();
    $type = static function (string ...$answers) use ($bench): array {
        $terminal = [['pty'], ['pty'], ['pty']];
        $process = @proc_open([PHP_BINARY, Site::dir() . '/privat/bin/kennwort.php'], $terminal, $pipes, null, ['INFOTERMINAL_KONFIG' => "$bench->dir/konfig"] + getenv());
        if ($process === false) {
            throw new Skipped('PHP kann hier kein Terminal nachstellen');
        }
        $seen = '';
        stream_set_blocking($pipes[1], false);
        $questions = 0;
        for ($deadline = microtime(true) + 5; proc_get_status($process)['running'] && microtime(true) < $deadline; usleep(10_000)) {
            $seen .= (string) @fread($pipes[1], 8192);
            if (substr_count($seen, ': ') > $questions) {
                // Erst antworten, wenn die Frage dasteht und das Terminal nichts mehr anzeigt.
                usleep(50_000);
                fwrite($pipes[0], ($answers[$questions++] ?? '') . "\n");
            }
        }
        $seen .= (string) @fread($pipes[1], 8192);
        $code = proc_get_status($process)['exitcode'];
        proc_close($process);
        return [$code, str_replace("\r\n", "\n", $seen)];
    };
    [$code, $seen] = $type('mein-kennwort', 'mein-kennwort');
    same([0, "Neues Kennwort für die Verwaltung: \nNoch einmal zur Kontrolle: \nGespeichert. Das neue Kennwort gilt sofort. Wer noch mit dem alten angemeldet ist, muss sich neu anmelden.\n"], [$code, $seen]);
    same(200, $bench->login('mein-kennwort')->status);
    [$code, $seen] = $type('neues-kennwort', 'neues-kenwort');
    same([1, true, false], [$code, str_contains($seen, 'Die beiden Eingaben sind verschieden. Es ist nichts geändert.'), str_contains($seen, 'neues')]);
    same(200, $bench->login('mein-kennwort')->status);
});

test('auffrischen: holt alles einmal und nennt, was fehlt', static function () use ($run): void {
    $bench = new Bench();
    $env = ['INFOTERMINAL_AUFZEICHNUNG' => __DIR__ . '/../aufzeichnungen'];
    [$code, $output] = $run($bench, 'auffrischen', env: $env);
    $lines = explode("\n", trim($output));
    same([0, count((new \Infoterminal\Source\Catalog($bench->app()))->sources()), []], [$code, count($lines), preg_grep('/^ok      \S.*, Stand 23\.12\.2026 11:45$/', $lines, PREG_GREP_INVERT)]);
    same(count($lines), count($bench->app()->live()->report()));

    $some = Suite::dir();
    foreach (preg_grep('~/verkehr\.json$~', glob(__DIR__ . '/../aufzeichnungen/*.*'), PREG_GREP_INVERT) as $file) {
        copy($file, "$some/" . basename($file));
    }
    [$code, $output] = $run(new Bench(), 'auffrischen', env: ['INFOTERMINAL_AUFZEICHNUNG' => $some]);
    same([1, ['FEHLT   Verkehrsmeldungen']], [$code, array_values(preg_grep('/^FEHLT/', explode("\n", $output)))]);
});

test('pruefen: nennt alles, was an den Einstellungen nicht stimmt', static function () use ($run): void {
    $bench = new Bench(settings: "[fernsehen]\naktiv = nein\n");
    same([0, '', ''], $run($bench, 'pruefen'));
    ok(!is_dir("$bench->dir/daten"), 'legt nichts an, was danach root gehörte');
    $bench->configure("[fernsehen]\naktief = nein\n");
    file_put_contents("$bench->dir/konfig/geheim.ini", "status_kennwort = \"streng-geheim\n");
    $noKey = "geheim.ini: \"geraeteschluessel\" fehlt oder ist unbrauchbar (64 Zeichen, 0 bis 9 und a bis f), das Gerät kann sich nicht ausweisen\n";
    same([1, "geheim.ini, Zeile 1 ist nicht lesbar\nserver.ini: Schlüssel \"aktief\" im Abschnitt [fernsehen] ist unbekannt\n$noKey", ''], $run($bench, 'pruefen'));

    $bench->configure('');
    foreach (['', 'geraeteschluessel = ""', 'geraeteschluessel = "' . substr(Site::DEVICE_KEY, 1) . '"', 'geraeteschluessel = "' . Site::DEVICE_KEY . '0"'] as $content) {
        file_put_contents("$bench->dir/konfig/geheim.ini", $content);
        same([1, $noKey, ''], $run($bench, 'pruefen'), $content);
    }
    file_put_contents("$bench->dir/konfig/geheim.ini", 'geraeteschluessel = "' . strtoupper(Site::DEVICE_KEY) . '"');
    same([0, '', ''], $run($bench, 'pruefen'), 'in Großbuchstaben');
});

test('pruefen: übersieht keinen unzulässigen Wert', static function () use ($run): void {
    $settings = '';
    $expected = [];
    foreach (IniFile::load(__DIR__ . '/../../server.beispiel.ini')->values as $section => $values) {
        $settings .= "[$section]\n";
        // Die Adressen für die Ausfallmeldung sind freier Text; über sie wacht die Statusseite.
        foreach (array_diff(array_keys($values), ['empfaenger', 'absender']) as $key) {
            $settings .= "$key = ???\n";
            $expected[] = "server.ini: \"???\" ist für \"$key\" im Abschnitt [$section] nicht zulässig, es gilt der Standardwert";
        }
    }
    [$code, $output, $errors] = $run(new Bench(settings: $settings), 'pruefen');
    $found = explode("\n", trim($output));
    sort($expected);
    sort($found);
    same([1, $expected, ''], [$code, $found, $errors]);
});

test('Befehle tun über einen Webserver nichts', static function (): void {
    foreach (['waechter', 'auffrischen', 'kennwort', 'pruefen'] as $command) {
        ok(in_array(http(Site::router(), "/privat/bin/$command.php")['status'], [403, 404], true), $command);
    }
    // Auch dann nicht, wenn privat/ durch einen Fehler beim Hochladen im DocumentRoot läge.
    $port = port(3);
    requireFreePort($port);
    $server = new Process([PHP_BINARY, '-S', "127.0.0.1:$port", '-t', Site::dir() . '/privat'], [], Suite::dir() . '/php.txt');
    $server->waitForPort($port);
    foreach (['waechter', 'auffrischen', 'kennwort', 'pruefen'] as $command) {
        $response = http($port, "/bin/$command.php");
        same([403, ''], [$response['status'], $response['body']], $command);
    }
    $server->stop();
});
