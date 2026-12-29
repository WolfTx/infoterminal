<?php

declare(strict_types=1);

/**
 * Tests des Servers, ohne fremde Bibliotheken und ohne Netz.
 *
 *   php server/tests/run.php              alles
 *   php server/tests/run.php wetter       nur Fälle aus Dateien, deren Name „wetter“ enthält
 *
 * Exitcode 0 = alles bestanden. Die Fälle stehen in tests/faelle/. Eigene Testdienste laufen nur
 * auf 127.0.0.1, Ports ab 8101 (anders mit INFOTERMINAL_TESTPORT), und werden am Ende beendet.
 */

namespace Infoterminal\Tests;

use Infoterminal\App;
use Throwable;

require __DIR__ . '/../privat/pfade.php';
require __DIR__ . '/hilfen.php';
require __DIR__ . '/probebau.php';
require __DIR__ . '/pruefstand.php';

error_reporting(E_ALL);
ini_set('display_errors', '1');
App::throwWarnings();
// Absichtlich eine fremde Zeitzone: Kein Ergebnis darf von der Einstellung des Servers abhängen.
date_default_timezone_set('America/New_York');

// Testdienste und Ordner auch dann aufräumen, wenn der Lauf abbricht oder mit Strg-C endet.
register_shutdown_function([Suite::class, 'cleanUp']);
if (function_exists('pcntl_signal')) {
    pcntl_async_signals(true);
    pcntl_signal(SIGINT, static fn () => exit(130));
    pcntl_signal(SIGTERM, static fn () => exit(143));
}

$filter = $argv[1] ?? '';
foreach (glob(__DIR__ . '/faelle/*.php') as $file) {
    if ($filter === '' || str_contains(basename($file), $filter)) {
        Suite::$group = basename($file, '.php');
        require $file;
    }
}

$started = microtime(true);
$failed = 0;
$skipped = 0;
$group = '';
foreach (Suite::$cases as [$caseGroup, $name, $body]) {
    if ($caseGroup !== $group) {
        $group = $caseGroup;
        echo "\n$group\n";
    }
    try {
        $body();
        echo "  ok      $name\n";
    } catch (Skipped $reason) {
        $skipped++;
        echo "  --      $name (übersprungen: {$reason->getMessage()})\n";
    } catch (Throwable $error) {
        $failed++;
        $place = $error instanceof Mismatch ? $error->place() : basename($error->getFile()) . ':' . $error->getLine();
        echo "  FEHLER  $name\n          $place: " . str_replace("\n", "\n          ", $error->getMessage()) . "\n";
    }
}

printf(
    "\n%d Fälle, %d Fehler, %d übersprungen, %d Prüfungen, %.1f s\n",
    count(Suite::$cases),
    $failed,
    $skipped,
    Suite::$checks,
    microtime(true) - $started,
);
exit($failed === 0 && Suite::$cases !== [] ? 0 : 1);
