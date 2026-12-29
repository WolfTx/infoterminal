<?php

declare(strict_types=1);

/**
 * Setzt ein Kennwort für /verwaltung. In geheim.ini kommt nur seine Prüfsumme.
 *
 *   php privat/bin/kennwort.php          Formular für die Rezeption
 *   php privat/bin/kennwort.php status   Statusseite; öffnet auch das Formular
 *
 * Fragt zweimal nach und zeigt nichts an. Kommt die Eingabe nicht von einer Tastatur, gilt ihre
 * erste Zeile, z. B. aus einem Kennwortspeicher: pass info-terminal | php privat/bin/kennwort.php
 */

namespace Infoterminal;

use Throwable;

require __DIR__ . '/../pfade.php';

const SHORTEST = 8;
const LONGEST = 72; // Bytes; was darüber hinausgeht, übergeht das Prüfsummenverfahren stillschweigend

$app = App::forCommand();
$role = $argv[1] ?? 'verwaltung';
if (!in_array($role, ['verwaltung', 'status'], true) || $argc > 2) {
    fwrite(STDERR, "Aufruf: kennwort.php [status]\nOhne Zusatz für die Rezeption, mit „status“ für die Statusseite.\n");
    exit(2);
}

$isTyped = stream_isatty(STDIN);
$password = $isTyped
    ? askHidden($role === 'status' ? 'Neues Kennwort für die Statusseite: ' : 'Neues Kennwort für die Verwaltung: ')
    : line();
$problem = match (true) {
    $password === '' => 'Es wurde kein Kennwort eingegeben.',
    !mb_check_encoding($password, 'UTF-8') || preg_match('/[\x00-\x1F\x7F]/', $password) => 'Das Kennwort enthält Zeichen, die sich im Browser nicht eintippen lassen.',
    mb_strlen($password) < SHORTEST => 'Das Kennwort ist zu kurz, es braucht mindestens ' . SHORTEST . ' Zeichen.',
    strlen($password) > LONGEST => 'Das Kennwort ist zu lang, höchstens ' . LONGEST . ' Zeichen sind möglich, mit Umlauten weniger.',
    $isTyped && askHidden('Noch einmal zur Kontrolle: ') !== $password => 'Die beiden Eingaben sind verschieden.',
    default => null,
};
if ($problem !== null) {
    fwrite(STDERR, "$problem Es ist nichts geändert.\n");
    exit(1);
}
try {
    (new SecretsFile($app->secretsPath()))->set("{$role}_kennwort", password_hash($password, PASSWORD_DEFAULT));
} catch (Throwable $error) {
    fwrite(STDERR, $error->getMessage() . "\n");
    exit(1);
}
echo "Gespeichert. Das neue Kennwort gilt sofort. Wer noch mit dem alten angemeldet ist, muss sich neu anmelden.\n";

function line(): string
{
    return rtrim((string) fgets(STDIN), "\r\n");
}

function askHidden(string $question): string
{
    fwrite(STDERR, $question);
    $before = shell_exec('stty -g 2>/dev/null');
    // Auch wer mit Strg-C abbricht, soll danach wieder sehen, was er tippt.
    $restore = static fn () => $before && exec('stty ' . escapeshellarg(trim($before)));
    if (function_exists('pcntl_signal')) {
        pcntl_async_signals(true);
        pcntl_signal(SIGINT, static function () use ($restore): never {
            $restore();
            fwrite(STDERR, "\nAbgebrochen. Es ist nichts geändert.\n");
            exit(130);
        });
    }
    exec('stty -echo 2>/dev/null');
    try {
        // fgets() allein ließe sich nicht unterbrechen: PHP setzt das Lesen nach einem Signal fort.
        do {
            $input = [STDIN];
            $none = null;
        } while (!@stream_select($input, $none, $none, 1));
        return line();
    } finally {
        $restore();
        fwrite(STDERR, "\n");
    }
}
