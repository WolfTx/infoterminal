<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Words;

/**
 * Anmeldung mit einem Kennwort, ohne Benutzernamen.
 *
 * Das Formular erscheint anstelle jeder Seite, die eine Anmeldung braucht, und führt danach
 * dorthin. Wer gerade etwas geschrieben hat, als die Anmeldung ablief, verliert dabei nichts.
 */
final class LoginPage implements Handler
{
    public const START = '/verwaltung/';

    public function __construct(private readonly App $app)
    {
    }

    /**
     * @param string $path Seite, zu der die Anmeldung führt
     * @param array<string, mixed>|null $draft Eingaben, die dort noch nicht gespeichert sind
     * @param string $kind Art der Meldung: gut, achtung oder fehler
     * @param array<string, string> $headers
     */
    public function ask(string $path, string $role, ?array $draft, string $message, string $kind, int $status = 200, array $headers = []): Response
    {
        $settings = $this->app->settings();
        $isPossible = $settings->secret($role . '_kennwort') . $settings->secret('status_kennwort') !== '';
        return View::page('anmelden', [
            'title' => $role === Session::STATUS ? 'Status des Terminals' : 'Hinweise, Termine, WLAN und Aufrufe',
            'role' => $role,
            'path' => $path,
            'draft' => $draft === null ? '' : json_encode($draft, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR),
            'message' => $message === '' ? null : ['art' => $kind, 'text' => $message],
            // Ohne Kennwort käme niemand hinein; dann lieber sagen, woran es liegt.
            'isPossible' => $isPossible,
            'support' => $settings->contact('allgemein', 'betreuung'),
            // Den Befehl gibt es nur am Gerät. Dort läuft der eingebaute Server von PHP.
            'command' => PHP_SAPI === 'cli-server' ? $this->app->command() . ' kennwort' . ($role === Session::STATUS ? ' status' : '') : null,
        ], $status, $headers);
    }

    /** POST /verwaltung/anmelden prüft das Kennwort; wer die Adresse nur aufruft, kommt zur Startseite. */
    public function handle(Request $request): Response
    {
        // Eine fremde Seite soll hier weder Fehlversuche verbrauchen noch Eingaben unterschieben.
        if ($request->method !== 'POST' || $request->isForeign()) {
            return Response::redirect(self::START);
        }
        // Nur Seiten der Verwaltung: Sonst führte ein präparierter Verweis nach dem Anmelden woanders hin.
        $path = preg_match('~^/verwaltung(/[a-z0-9-]+)*/?$~D', $request->field('weiter')) ? $request->field('weiter') : self::START;
        $role = $request->field('rolle') === Session::STATUS ? Session::STATUS : Session::STAFF;
        $draft = json_decode($request->field('entwurf'), true, 4);
        $draft = is_array($draft) ? $draft : null;

        $devices = new KnownDevice($this->app->settings());
        $who = $devices->number($request) ?? $request->ip;
        $brake = new LoginBrake($this->app->storage, $this->app->clock);
        $wait = $brake->enter($who);
        if ($wait > 0) {
            return $this->ask($path, $role, $draft, 'Das waren zu viele Fehlversuche. Bitte warten Sie noch ' . Words::span($wait + 59) . '.', 'fehler', 429, ['Retry-After' => (string) $wait]);
        }
        $granted = $this->roleFor($request->field('kennwort'));
        if ($granted === null) {
            return $this->ask($path, $role, $draft, 'Das Kennwort stimmt nicht. Bitte versuchen Sie es noch einmal.', 'fehler', 403);
        }
        $brake->succeed($who);
        $sessions = new Sessions($this->app);
        $sessions->close($request->cookie(Sessions::COOKIE));
        $cookie = $sessions->open($granted);
        if ($draft !== null) {
            $sessions->leaveDraft(Sessions::id($cookie), $path, $draft);
            // Womöglich meldet sich erst am nächsten Morgen jemand anderes an und wüsste nicht, woher der Text kommt.
            $sessions->leave(Sessions::id($cookie), 'meldung', [
                'art' => 'achtung',
                'text' => 'Dieses Formular ist noch nicht gespeichert.',
                'mehr' => 'Es wurde abgeschickt, als die Anmeldung nicht mehr galt. Soll es ans Terminal, speichern Sie bitte noch einmal.',
            ]);
        }
        return Response::redirect($path, ['Set-Cookie' => [self::cookie($request, Sessions::COOKIE, $cookie), $devices->cookie($request)]]);
    }

    /** Kopfzeile Set-Cookie; ohne $seconds gilt das Cookie, bis der Browser geschlossen wird, mit 0 löscht sie es. */
    public static function cookie(Request $request, string $name, string $value, ?int $seconds = null): string
    {
        return "$name=$value; Path=/verwaltung; HttpOnly; SameSite=Strict"
            . ($seconds === null ? '' : "; Max-Age=$seconds") . ($request->secure ? '; Secure' : '');
    }

    private function roleFor(string $password): ?string
    {
        // Zuerst der Status: Gilt dasselbe Kennwort für beides, zählt die größere Befugnis.
        foreach ([Session::STATUS, Session::STAFF] as $role) {
            $hash = $this->app->settings()->secret($role . '_kennwort');
            if ($hash !== '' && password_verify($password, $hash)) {
                return $role;
            }
        }
        return null;
    }
}
