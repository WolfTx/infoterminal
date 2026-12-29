<?php

declare(strict_types=1);

/**
 * Lädt die Klassen aus src/ nach. Jeder Einstieg (Schnittstelle, Verwaltung, Tests) bindet
 * zuerst diese Datei ein; wo Einstellungen und Laufzeitdaten liegen, weiß danach App.
 */

namespace Infoterminal;

spl_autoload_register(static function (string $class): void {
    if (!str_starts_with($class, __NAMESPACE__ . '\\')) {
        return;
    }
    $file = __DIR__ . '/src/' . strtr(substr($class, strlen(__NAMESPACE__) + 1), '\\', '/') . '.php';
    if (is_file($file)) {
        require $file;
    }
});
