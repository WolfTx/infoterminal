<?php

declare(strict_types=1);

namespace Infoterminal\Tests;

/**
 * werkzeuge/hochladen.sh gegen einen Ordner, der den Webspace spielt. Ein eigenes „sshpass“ steht
 * im Suchpfad vorn und reicht die Befehle an den sftp-server dieses Rechners weiter, ohne Netz.
 * Kopie des Skripts und Zugang sind erfunden: Das echte Ziel ist von hier aus nicht zu erreichen.
 */
const TARGET = 'public_html/infoterminal';

/** Kleiner Bau: Pfad → Inhalt */
$build = array_merge(...array_map(static fn (string $path): array => [$path => "Inhalt von $path\n"], [
    'oeffentlich/.htaccess', 'oeffentlich/index.html', 'oeffentlich/terminal.html', 'oeffentlich/zugang.html', 'oeffentlich/sw.js', 'oeffentlich/sw-terminal.js',
    'oeffentlich/api/index.php', 'oeffentlich/api/.user.ini', 'oeffentlich/verwaltung/index.php', 'oeffentlich/verwaltung/.user.ini', 'oeffentlich/assets/start-A1.js', 'oeffentlich/touren/see.gpx',
    'privat/.htaccess', 'privat/pfade.php', 'privat/server.beispiel.ini', 'privat/inhalte-server.json', 'privat/bin/waechter.php', 'privat/vorlagen/status.php',
])) + ['privat/version.txt' => "0.1.0\n"];

/** Schreibt Dateien unterhalb von $dir; null löscht. @param array<string, ?string> $files */
$write = static function (string $dir, array $files): void {
    foreach ($files as $path => $content) {
        if ($content === null) {
            unlink("$dir/$path");
            continue;
        }
        is_dir(dirname("$dir/$path")) || mkdir(dirname("$dir/$path"), 0775, true);
        file_put_contents("$dir/$path", $content);
    }
};

/** Alle Dateien und leeren Ordner unterhalb von $dir. @return array<string, string> Pfad → Inhalt */
$read = static function (string $dir) use (&$read): array {
    $found = [];
    foreach (array_diff(scandir($dir), ['.', '..']) as $name) {
        $path = "$dir/$name";
        foreach (is_dir($path) ? $read($path) ?: ['' => 'leerer Ordner'] : ['' => file_get_contents($path)] as $below => $content) {
            $found[rtrim("$name/$below", '/')] = $content;
        }
    }
    return $found;
};

$setUp = static function () use ($build, $write): string {
    $dir = Suite::dir();
    $write("$dir/projekt/dist", $build);
    $write($dir, [
        'projekt/werkzeuge/hochladen.sh' => file_get_contents(dirname(__DIR__, 3) . '/werkzeuge/hochladen.sh'),
        'zugang/sftp.conf' => "SFTP_HOST=webspace.invalid\nSFTP_PORT=22\nSFTP_USER=probenutzer\n",
        'zugang/sftp-passwort' => "probekennwort\n",
        'webspace/public_html/index.php' => 'Seite einer Kundin',
        'webspace/public_html/kundin/index.html' => 'Seite einer Kundin',
        'webspace/public_html/nachbar/index.html' => 'Seite nebenan',
        // PROBE_ZEILEN: Die Verbindung reißt nach so vielen Befehlen ab. PROBE_CODE: Sie kommt gar nicht zustande.
        'bin/sshpass' => <<<'SH'
            #!/usr/bin/env bash
            printf '%s\n' "$*" >> "$PROBE/anmeldungen.txt"
            cat > "$PROBE/auftrag.txt"
            # Eine eigene Sitzung, sonst kürzt ein Strg-C die laufende Datei, und es heißt trotzdem „Fertig“.
            [[ $(cut -d' ' -f6 "/proc/$$/stat") == "$$" ]] || exit 9
            if [[ -z "${PROBE_CODE:-}" ]]; then
              head -n "${PROBE_ZEILEN:-9999}" "$PROBE/auftrag.txt" | "$(command -v sftp)" -D "$PROBE_SFTP -d $PROBE/webspace" -b - || exit
              [[ -n "${PROBE_ZEILEN:-}" ]] || exit 0
            fi
            echo "ssh: connect to host webspace.invalid (192.0.2.7, 2001:db8::7) port 22 as probenutzer: abgerissen" >&2
            exit "${PROBE_CODE:-255}"
            SH,
    ]);
    chmod("$dir/bin/sshpass", 0755);
    return $dir;
};

/** Ruft das Skript auf. @return array{int, string, string} Exitcode, Ausgabe, Fehlerausgabe */
$upload = static function (string $dir, array $options, array $env = []): array {
    $server = array_values(array_filter(['/usr/lib/openssh/sftp-server', '/usr/libexec/openssh/sftp-server', '/usr/lib/ssh/sftp-server'], 'is_executable'))[0] ?? null;
    exec('command -v bash && command -v sftp && command -v flock', result_code: $missing);
    if ($server === null || $missing !== 0) {
        throw new Skipped('hier fehlt bash, sftp, sftp-server oder flock');
    }
    $process = proc_open(
        ['bash', "$dir/projekt/werkzeuge/hochladen.sh", ...$options],
        [['file', '/dev/null', 'r'], ['pipe', 'w'], ['pipe', 'w']],
        $pipes,
        '/',
        $env + ['PATH' => "$dir/bin:" . getenv('PATH'), 'INFOTERMINAL_ZUGANG' => "$dir/zugang", 'INFOTERMINAL_GESPERRT' => 'Nachbar anderer', 'PROBE' => $dir, 'PROBE_SFTP' => $server, 'TMPDIR' => $dir] + getenv(),
    );
    [$output, $errors] = [stream_get_contents($pipes[1]), stream_get_contents($pipes[2])];
    $code = proc_close($process);
    foreach (['webspace.invalid', 'probenutzer', 'probekennwort', '192.0.2.7', '2001:db8'] as $secret) {
        ok(!str_contains($output . $errors, $secret), "der Zugang bleibt geheim: $secret");
    }
    same([], glob("$dir/hochladen-*"), 'keine Zwischendateien');
    return [$code, $output, $errors];
};
/** Wie oft hat sich das Skript angemeldet? */
$logins = static fn (string $dir): int => is_file("$dir/anmeldungen.txt") ? count(file("$dir/anmeldungen.txt")) : 0;
/** Was nach dem Hochladen von $files im Zielordner liegen muss, ohne die Dateien des Webspace selbst */
$complete = static fn (string $dir, array $files): array => $files + [
    'info-terminal.txt' => file_get_contents("$dir/webspace/" . TARGET . '/info-terminal.txt'),
    'konfig/.htaccess' => $files['privat/.htaccess'],
    'daten/.htaccess' => $files['privat/.htaccess'],
    'zugang/.htaccess' => $files['privat/.htaccess'],
];
$sorted = static function (array $files): array {
    ksort($files);
    return $files;
};

test('Ohne brauchbares Ziel geschieht nichts, ein gesperrter Ordner bleibt in jeder Schreibweise gesperrt', static function () use ($setUp, $upload, $read, $logins): void {
    $dir = $setUp();
    $before = $read("$dir/webspace");
    [$code, $output, $errors] = $upload($dir, ['--ziel', '', '--wirklich', '--erstmals']);
    same([1, '', true], [$code, $output, str_starts_with($errors, 'Es fehlt der Zielordner auf dem Webspace')]);
    same(1, preg_match('~^Ziel: public_html/infoterminal$~m', $upload($dir, [])[1]), 'ohne Angabe gilt der eingetragene Ordner');
    same([2, '', "--ziel braucht einen Ordner.\n"], $upload($dir, ['--wirklich', '--ziel']));
    same([2, '', "Unbekannte Option: --los\n"], $upload($dir, ['--ziel', TARGET, '--los']));
    $refusals = [
        'gehört zu nachbar' => ['public_html/nachbar', 'public_html/nachbar/', 'public_html/nachbar/terminal', 'Public_HTML/Nachbar/x', 'nachbar', 'sicherung/nachbar'],
        'gehört einer anderen Seite' => ['public_html', 'public_html/', 'PUBLIC_HTML'],
        'nur aus einfachen Namen' => [
            '/', '.', '..', './public_html/nachbar', 'public_html/./nachbar', 'public_html//nachbar', 'public_html/x/../nachbar', '/usr/home/x/public_html/nachbar', '~/terminal',
            'public_html/info terminal', "public_html/a\nrm public_html/index.php", 'public_html/"a', 'public_html/*', 'public_html/-r', 'public_html/größe', '$HOME/a',
        ],
    ];
    foreach ($refusals as $reason => $targets) {
        foreach ($targets as $target) {
            [$code, $output, $errors] = $upload($dir, ['--ziel', $target, '--wirklich', '--erstmals']);
            same([1, '', true], [$code, $output, str_contains($errors, $reason)], "$target: $errors");
        }
    }
    same([0, $before], [$logins($dir), $read("$dir/webspace")]);
    same(0, $upload($dir, ['--ziel', 'public_html/nachbar-terminal'])[0], 'ein anderer Ordner mit ähnlichem Namen');
});

test('Ohne --wirklich zeigt es nur, was zu tun wäre', static function () use ($setUp, $upload, $read, $logins, $build): void {
    $dir = $setUp();
    $before = $read($dir);
    foreach ([[], ['--probelauf'], ['--wirklich', '--probelauf'], ['--erstmals']] as $options) {
        [$code, $output, $errors] = $upload($dir, ['--ziel', TARGET, ...$options]);
        same([0, ''], [$code, $errors]);
        same(count($build), preg_match_all('/^neu      \S+$/m', $output));
        foreach (['Ziel: ' . TARGET . "\n", 'Bau:  Fassung 0.1.0 vom ', "\n19 neu, 0 geändert (zusammen 1 KB), 0 zu löschen, 0 unverändert\n", 'Probelauf: keine Verbindung, nichts übertragen.'] as $part) {
            ok(str_contains($output, $part), "$part\n$output");
        }
    }
    same([0, $before], [$logins($dir), $read($dir)]);
});

test('Erstes Hochladen: nur in einen Ordner, in dem noch nichts liegt', static function () use ($setUp, $upload, $read, $write, $logins, $build, $complete, $sorted): void {
    $dir = $setUp();
    $before = $read("$dir/webspace");
    [$code, , $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich']);
    same([1, true, true], [$code, str_contains($errors, 'liegt kein Info-Terminal'), str_contains($errors, 'Es ist nichts übertragen.')], $errors);
    foreach (['public_html/kundin', 'fehlt/infoterminal'] as $target) {
        [$code, , $errors] = $upload($dir, ['--ziel', $target, '--wirklich', '--erstmals']);
        same([1, true, true], [$code, str_contains($errors, "$target ist nicht leer oder lässt sich nicht anlegen"), str_contains($errors, 'Es ist nichts übertragen.')], $errors);
        [$code, , $errors] = $upload($dir, ['--ziel', $target, '--wirklich']);
        same([1, true], [$code, str_contains($errors, 'liegt kein Info-Terminal')], $errors);
    }
    same([$before, ['hochladen.sh']], [$read("$dir/webspace"), array_keys($read("$dir/projekt/werkzeuge"))], 'nichts verändert, nichts gemerkt');

    // Die Verwaltung der Domain hat den DocumentRoot schon angelegt; lokal sind die Rechte eng.
    mkdir("$dir/webspace/" . TARGET . '/oeffentlich', 0755, true);
    chmod("$dir/projekt/dist/privat/pfade.php", 0600);
    $count = $logins($dir);
    [$code, $output, $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich', '--erstmals']);
    same([0, ''], [$code, $errors]);
    ok(str_contains($output, 'Fertig.') && str_contains($output, 'Noch ist die Seite für alle zu.') && str_contains($output, 'Noch zu tun'), $output);
    same($sorted($complete($dir, $build)), $sorted($read("$dir/webspace/" . TARGET)));
    $steps = file("$dir/auftrag.txt", FILE_IGNORE_NEW_LINES);
    $rules = 'put oeffentlich/.htaccess ' . TARGET . '/oeffentlich/.htaccess';
    ok(array_search('mkdir ' . TARGET . '/zugang', $steps, true) < array_search($rules, $steps, true), 'erst verschließen');
    same($rules, current(preg_grep('~^put oeffentlich/~', $steps)), 'dann die Regeln, dann alles andere');
    same([0644, $count + 1], [fileperms("$dir/webspace/" . TARGET . '/privat/pfade.php') & 0777, $logins($dir)], 'Apache darf lesen, und es war eine Anmeldung');
    same($before, array_intersect_key($read("$dir/webspace"), $before), 'fremde Seiten bleiben');

    // Kein Code mehr und auch sonst nichts in zugang/: So ist die Seite für alle zu, und das bleibt sie.
    unlink("$dir/webspace/" . TARGET . '/zugang/.htaccess');
    $before = $read("$dir/webspace");
    [$code, , $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich', '--erstmals']);
    same([1, true, $before], [$code, str_contains($errors, 'ist nicht leer'), $read("$dir/webspace")], $errors);
});

test('Später: nur Änderungen, in der richtigen Reihenfolge, konfig/, daten/ und zugang/ bleiben', static function () use ($setUp, $upload, $read, $write, $logins, $build, $complete, $sorted): void {
    $dir = $setUp();
    $target = "$dir/webspace/" . TARGET;
    same(0, $upload($dir, ['--ziel', TARGET, '--wirklich', '--erstmals'])[0]);
    $own = ['konfig/server.ini' => 'eigene Einstellungen', 'konfig/geheim.ini' => 'geheim', 'daten/hinweis.json' => '{}', 'zugang/abcd-efgh' => '', 'oeffentlich/google1234.html' => 'von Hand', 'oeffentlich/touren/liste.txt' => 'von Hand'];
    $write($target, $own);

    [$code, $output] = $upload($dir, ['--ziel', TARGET . '/', '--wirklich']);
    same([0, true, 1], [$code, str_contains($output, 'Oben liegt schon alles in dieser Fassung.'), $logins($dir)], 'ohne Änderung keine Anmeldung');

    $changes = [
        'privat/version.txt' => "0.1.1\n", 'oeffentlich/sw.js' => 'neu', 'oeffentlich/sw-terminal.js' => 'neu', 'oeffentlich/index.html' => 'neu', 'oeffentlich/assets/start-B2.js' => 'neu',
        'oeffentlich/bilder/klein/see.webp' => 'neu', 'privat/src/App.php' => 'neu', 'oeffentlich/assets/start-A1.js' => null, 'oeffentlich/touren/see.gpx' => null, 'privat/vorlagen/status.php' => 'neu',
    ];
    $write("$dir/projekt/dist", $changes);
    [$code, $output] = $upload($dir, ['--ziel', TARGET]);
    ok($code === 0 && str_contains($output, "\n3 neu, 5 geändert (zusammen 0 KB), 2 zu löschen, 12 unverändert\n"), $output);
    ok(str_contains($output, "\ngeändert oeffentlich/index.html\n") && str_contains($output, "gelöscht oeffentlich/assets/start-A1.js\n"), $output);
    same(1, $logins($dir));

    [$code, $output, $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich']);
    same([0, '', 2, true], [$code, $errors, $logins($dir), str_contains($output, "\nDie Seite ist verschlossen: ")], $output);
    $now = array_filter($changes + $build, 'is_string');
    same($sorted($own + $complete($dir, $now)), $sorted($read($target)));
    ok(is_dir("$target/oeffentlich/touren") && !is_file("$target/oeffentlich/touren/see.gpx"), 'ein Ordner mit fremden Dateien bleibt');

    $steps = preg_replace('/^(put) (\S+) .*$/', '$1 $2', file("$dir/auftrag.txt", FILE_IGNORE_NEW_LINES));
    same([
        'get ' . TARGET . '/info-terminal.txt ../info-terminal.txt', 'lmkdir ../begonnen',
        '-mkdir ' . TARGET . '/konfig', 'put privat/.htaccess', '-mkdir ' . TARGET . '/daten', 'put privat/.htaccess', '-put privat/.htaccess ' . TARGET . '/zugang/.htaccess',
        '-mkdir ' . TARGET . '/oeffentlich/bilder', '-mkdir ' . TARGET . '/oeffentlich/bilder/klein', '-mkdir ' . TARGET . '/privat/src',
        'put oeffentlich/assets/start-B2.js', 'put oeffentlich/bilder/klein/see.webp', 'put privat/src/App.php', 'put privat/vorlagen/status.php',
        'put oeffentlich/index.html', 'put oeffentlich/sw-terminal.js', 'put oeffentlich/sw.js', 'put privat/version.txt',
        '-rm ' . TARGET . '/oeffentlich/assets/start-A1.js', '-rm ' . TARGET . '/oeffentlich/touren/see.gpx', '-rmdir ' . TARGET . '/oeffentlich/touren',
        '-get ' . TARGET . '/zugang/.htaccess ../verschlossen',
    ], $steps, 'erst was geladen wird, dann die Seiten, zuletzt Service Worker und Fassung');

    // Inzwischen ist die Seite für alle geöffnet; das darf kein Hochladen rückgängig machen.
    array_map('unlink', ["$target/zugang/.htaccess", "$target/zugang/abcd-efgh"]);
    rmdir("$target/zugang");
    unlink(glob("$dir/projekt/werkzeuge/hochgeladen-*")[0]);
    file_put_contents("$target/privat/pfade.php", 'beschädigt');
    [$code, $output, $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich']);
    same([0, '', true], [$code, $errors, str_contains($output, "\nDie Seite ist für alle offen: ")], $output);
    same($sorted(array_diff_key($own + $complete($dir, $now), ['zugang/.htaccess' => 1, 'zugang/abcd-efgh' => 1])), $sorted($read($target)), 'ohne Gedächtnis geht alles neu hinauf');
});

test('Reißt die Verbindung ab, macht der nächste Lauf fertig', static function () use ($setUp, $upload, $read, $write, $build, $complete, $sorted): void {
    // Nach so vielen Befehlen, von der Anmeldung bis kurz vor Schluss; ab dem zwölften gilt es als begonnen.
    foreach ([...range(1, 16), 23, 37] as $steps) {
        // Danach ruft jemand dasselbe noch einmal auf oder lässt --erstmals weg und folgt dann der Meldung.
        foreach ([true, false] as $isFirst) {
            $case = "$steps Befehle, dann " . ($isFirst ? 'mit' : 'ohne') . ' --erstmals';
            $dir = $setUp();
            [$code, , $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich', '--erstmals'], ['PROBE_ZEILEN' => (string) $steps]);
            same([1, $steps >= 12, false], [$code, str_contains($errors, 'Oben liegt nur ein Teil der neuen Fassung.'), str_contains($errors, 'womöglich offen')], "$case: $errors");
            ok(str_contains($errors, 'Verbindung zum Webspace') && str_contains($errors, 'connect to host … (…, …) port 22 as …: abgerissen'), $errors);
            $target = "$dir/webspace/" . TARGET;
            for ($attempt = 1; $attempt < 3; ++$attempt) {
                ok(is_dir("$target/zugang") || !is_file("$target/info-terminal.txt"), "$case: Was begonnen ist, ist auch verschlossen");
                [$code, , $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich', ...($isFirst ? ['--erstmals'] : [])]);
                if ($code === 0) {
                    break;
                }
                ok(str_contains($errors, $isFirst ? 'ohne --erstmals wiederholen.' : 'Beim ersten Mal kommt --erstmals dazu.'), "$case: $errors");
                $isFirst = !$isFirst;
            }
            same([0, ''], [$code, $errors], $case);
            same($sorted($complete($dir, $build)), $sorted($read($target)), $case);
        }
    }

    $dir = $setUp();
    $target = "$dir/webspace/" . TARGET;
    same(0, $upload($dir, ['--ziel', TARGET, '--wirklich', '--erstmals'])[0]);
    $write("$dir/projekt/dist", ['oeffentlich/api/index.php' => 'halb oben', 'oeffentlich/assets/start-C3.js' => 'neu', 'oeffentlich/touren/see.gpx' => null, 'privat/pfade.php' => 'neu']);
    [$code, , $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich'], ['PROBE_ZEILEN' => '8']);
    same([1, false], [$code, str_contains($errors, 'womöglich offen')], $errors);
    same('halb oben', file_get_contents("$target/oeffentlich/api/index.php"));
    // Inzwischen ist wieder die alte Fassung gebaut: Auch die halb übertragene Datei muss zurück.
    $write("$dir/projekt/dist", $build + ['oeffentlich/assets/start-C3.js' => null]);
    same(0, $upload($dir, ['--ziel', TARGET, '--wirklich'])[0]);
    same($sorted($complete($dir, $build)), $sorted(array_diff_key($read($target), ['oeffentlich/assets/start-C3.js' => 1])));

    $write("$dir/projekt/dist", ['oeffentlich/.htaccess' => 'neue Regeln']);
    [$code, , $errors] = $upload($dir, ['--ziel', TARGET, '--wirklich'], ['PROBE_ZEILEN' => '8']);
    same([1, true], [$code, str_contains($errors, 'eine verschlossene Seite womöglich offen')], 'Beim Überschreiben ist die .htaccess einen Augenblick lang leer');
});

test('Fehler sind verständlich und verraten den Zugang nicht', static function () use ($setUp, $upload, $read, $write, $logins): void {
    $dir = $setUp();
    $before = $read("$dir/webspace");
    $first = ['--ziel', TARGET, '--wirklich', '--erstmals'];
    foreach (['5' => 'nimmt das Kennwort nicht an', '6' => 'Der Schlüssel des Webspace', '7' => 'Der Schlüssel des Webspace', '255' => 'kam nicht zustande oder ist abgerissen (Code 255)', '3' => '(Code 3)'] as $given => $text) {
        [$code, , $errors] = $upload($dir, $first, ['PROBE_CODE' => (string) $given]);
        same([1, true, true], [$code, str_contains($errors, $text), str_contains($errors, 'Es ist nichts übertragen.')], $errors);
    }
    same(5, $logins($dir), 'nie ein zweiter Versuch von selbst');

    $lock = fopen("$dir/projekt/werkzeuge/hochladen.sh", 'r');
    flock($lock, LOCK_EX);
    [$code, , $errors] = $upload($dir, $first);
    same([1, "Es läuft schon ein Hochladen.\n"], [$code, $errors]);
    fclose($lock);

    $write($dir, ['zugang/sftp.conf' => "SFTP_HOST=webspace.invalid\n"]);
    ok(str_contains($upload($dir, $first)[2], 'fehlt SFTP_HOST oder SFTP_USER.'), 'unvollständiger Zugang');
    $write($dir, ['zugang/sftp-passwort' => null]);
    ok(str_contains($upload($dir, $first)[2], 'fehlt sftp.conf oder sftp-passwort.'), 'kein Zugang');
    same(0, $upload($dir, ['--ziel', TARGET])[0], 'der Probelauf braucht keinen');
    same([5, $before], [$logins($dir), $read("$dir/webspace")]);
});

test('Ein unvollständiger oder ungewöhnlicher Bau geht nicht hinauf', static function () use ($setUp, $upload, $write, $build): void {
    $dir = $setUp();
    $run = static fn (): array => $upload($dir, ['--ziel', TARGET, '--wirklich', '--erstmals']);
    $write("$dir/projekt/dist", ['oeffentlich/index.html' => '', 'privat/bin/waechter.php' => null]);
    same([1, '', "dist/ ist unvollständig, es fehlt:\n  oeffentlich/index.html\n  privat/bin/waechter.php\nZuerst werkzeuge/bauen.sh.\n"], $run());
    $write("$dir/projekt/dist", $build);
    foreach (['oeffentlich/zwei Wörter.txt', 'oeffentlich/stern*.js', 'privat/"zitat".php'] as $name) {
        $write("$dir/projekt/dist", [$name => 'x']);
        [$code, $output, $errors] = $run();
        same([1, '', true], [$code, $output, str_contains($errors, "\n./$name\n")], $errors);
        $write("$dir/projekt/dist", [$name => null]);
    }
    symlink('/etc/hostname', "$dir/projekt/dist/oeffentlich/verweis.txt");
    [$code, , $errors] = $run();
    same([1, true], [$code, str_contains($errors, './oeffentlich/verweis.txt')], $errors);
    rename("$dir/projekt/dist", "$dir/projekt/dist.alt");
    same([1, '', "dist/ fehlt. Zuerst werkzeuge/bauen.sh.\n"], $run());
    ok(!is_file("$dir/anmeldungen.txt"), 'keine Anmeldung');
});
