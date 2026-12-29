<?php

declare(strict_types=1);

namespace Infoterminal\House;

/**
 * WLAN der Gäste, wie es am Bildschirm in der Halle steht.
 *
 * Datei wlan.json: {"name": "…", "passwort": "…", "art": "WPA"}, bei einem Netz ohne Passwort
 * "art": "offen". Die Rezeption pflegt sie unter /verwaltung/wlan. In den Inhalten steht davon
 * nichts: Die liegen auf dem Webspace, und die Handy-Seiten zeigen sie jedem.
 */
final class Wifi
{
    public const FILE = 'wlan.json';

    /** So lang darf der Name eines WLANs sein, gezählt in Byte: Ein Umlaut braucht zwei. */
    public const MAX_NAME = 32;

    /** So lang darf das Passwort bei WPA sein */
    public const MIN_PASSWORD = 8;
    public const MAX_PASSWORD = 63;

    /**
     * Zugangsdaten für das Terminal; null, wenn sich damit kein Handy verbinden könnte.
     *
     * @return array{name: string, passwort: string, art: string}|null
     */
    public static function present(?array $file): ?array
    {
        $name = $file['name'] ?? null;
        $password = $file['passwort'] ?? '';
        $isValid = is_string($name) && $name !== '' && strlen($name) <= self::MAX_NAME && match ($file['art'] ?? null) {
            'WPA' => is_string($password) && self::isPassword($password),
            'offen' => true,
            default => false,
        };
        return $isValid ? ['name' => $name, 'passwort' => $file['art'] === 'WPA' ? $password : '', 'art' => $file['art']] : null;
    }

    /** WPA kennt nur Zeichen, die auch auf einer englischen Tastatur stehen, dazu das Leerzeichen. */
    public static function isPassword(string $password): bool
    {
        return preg_match('/^[\x20-\x7E]{' . self::MIN_PASSWORD . ',' . self::MAX_PASSWORD . '}$/D', $password) === 1;
    }
}
