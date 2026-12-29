<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\App;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** POST /verwaltung/abmelden. Auch wessen Anmeldung schon abgelaufen ist, landet hier ohne Fehler. */
final class Logout implements Handler
{
    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $cookie = $request->cookie(Sessions::COOKIE);
        (new Sessions($this->app))->close($cookie);
        // Kommt die Anfrage von einer fremden Seite, fehlt das Cookie, und die Anmeldung bleibt bestehen.
        return Response::redirect(LoginPage::START . '?abgemeldet=1', $cookie === '' ? [] : ['Set-Cookie' => LoginPage::cookie($request, Sessions::COOKIE, '', 0)]);
    }
}
