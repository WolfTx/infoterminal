<?php

declare(strict_types=1);

/**
 * Bemerkt, wenn die Anzeige ausfällt und wenn sie wiederkommt, und räumt alte Dateien auf.
 *
 *   php privat/bin/waechter.php
 *
 * Alle fünf Minuten aufrufen: auf dem Webspace mit einem Cronjob, auf dem Gerät mit einem
 * systemd-Timer. Er gibt nur etwas aus, wenn etwas geschehen ist. Exitcode 0 = in Ordnung,
 * 1 = im Datenordner lässt sich nichts speichern.
 */

namespace Infoterminal;

use RuntimeException;

require __DIR__ . '/../pfade.php';

$app = App::forCommand();
$lock = $app->storage->lock('waechter');
if ($lock === null) {
    exit(0); // Der vorige Lauf ist noch unterwegs, z. B. beim Verschicken einer Mail.
}
$mail = $app->settings()->flag('ausfallmeldung', 'aktiv') ? Mail::from($app->settings()) : null;
foreach ((new Device\Watchdog($app, $mail === null ? null : $mail->send(...)))->run() as $line) {
    echo "$line\n";
}
try {
    (new Housekeeping($app))->run();
} catch (RuntimeException $error) {
    // Eine volle Platte hat schon der Wächter gemeldet. Jede Ausgabe hier verschickte Cron alle fünf Minuten.
    if ($app->storage->isWritable()) {
        throw $error;
    }
}
$lock->release();
exit($app->storage->isWritable() ? 0 : 1);
