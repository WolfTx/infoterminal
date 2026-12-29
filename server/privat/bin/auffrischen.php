<?php

declare(strict_types=1);

/**
 * Holt alle Quellen, deren Stand fehlt oder zu alt ist, z. B. gleich nach dem Start des Geräts:
 *
 *   php privat/bin/auffrischen.php
 *
 * Danach steht auf der Startseite sofort etwas, statt dass der erste Gast darauf wartet. Was noch
 * frisch ist oder nach einem Fehler gerade ruht, bleibt unberührt; der Befehl darf also beliebig oft
 * laufen. Exitcode 1 = mindestens eine Quelle hat nicht geantwortet.
 */

namespace Infoterminal;

require __DIR__ . '/../pfade.php';

$app = App::forCommand();
$sources = (new Source\Catalog($app))->sources();
$states = $app->live()->load(...array_values($sources));
$failed = 0;
foreach ($sources as $name => $source) {
    $state = $states[$source->name()];
    $failed += $state->stale ? 1 : 0;
    echo $state->stale ? 'FEHLT   ' : 'ok      ', $name,
        $state->fetched === null ? '' : ', Stand ' . $state->fetched->format('d.m.Y H:i'), "\n";
}
exit($failed === 0 ? 0 : 1);
