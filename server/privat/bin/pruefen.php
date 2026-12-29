<?php

declare(strict_types=1);

/**
 * Nennt, was in server.ini und geheim.ini nicht stimmt, je Zeile eine Meldung:
 *
 *   php privat/bin/pruefen.php
 *
 * Der Server muss dafür nicht laufen. Werte aus geheim.ini stehen in keiner Meldung. Exitcode 1 = es
 * gibt etwas zu berichtigen.
 */

namespace Infoterminal;

require __DIR__ . '/../pfade.php';

$problems = App::forCommand()->settingsProblems();
foreach ($problems as $problem) {
    echo "$problem\n";
}
exit($problems === [] ? 0 : 1);
