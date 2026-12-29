<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\Http\Request;
use Infoterminal\Settings;

/**
 * Erkennt ein Gerät wieder, an dem sich schon einmal jemand mit dem richtigen Kennwort angemeldet hat.
 *
 * Rezeption und Gäste gehen oft über denselben Anschluss ins Internet. Zählte die Bremse nur je
 * Anschluss, sperrte ein Gast mit ein paar falschen Kennwörtern auch die Rezeption aus; bekannte
 * Geräte zählen deshalb für sich. Hinein kommt mit diesem Cookie niemand: Es enthält eine zufällige
 * Nummer und unsere Unterschrift, sonst nichts.
 */
final class KnownDevice
{
    private const COOKIE = 'verwaltung-geraet';
    private const SECONDS = 365 * 86_400;

    public function __construct(private readonly Settings $settings)
    {
    }

    /** Nummer des Geräts, von dem die Anfrage kommt; null = unbekannt */
    public function number(Request $request): ?string
    {
        [$number, $signature] = explode('.', $request->cookie(self::COOKIE), 2) + ['', ''];
        return hash_equals($this->sign($number), $signature) ? $number : null;
    }

    /** Kopfzeile Set-Cookie nach einer richtigen Anmeldung. Ein bekanntes Gerät behält seine Nummer. */
    public function cookie(Request $request): string
    {
        $number = $this->number($request) ?? bin2hex(random_bytes(16));
        return LoginPage::cookie($request, self::COOKIE, "$number.{$this->sign($number)}", self::SECONDS);
    }

    private function sign(string $number): string
    {
        // Schlüssel sind die Prüfsummen der Kennwörter: Nach einem Wechsel ist jedes Gerät wieder unbekannt.
        return hash_hmac('sha256', "Gerät $number", $this->settings->secret('verwaltung_kennwort') . $this->settings->secret('status_kennwort'));
    }
}
