<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\App;
use Infoterminal\Device\Heartbeat;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Words;

/** Seite, für die man angemeldet sein muss. Anmeldung und Schutz der Formulare sind hier erledigt. */
abstract class Page implements Handler
{
    /** Die Anzeige meldet sich jede Minute. Nach so vielen Sekunden Stille läuft sie wohl nicht. */
    private const SILENT_AFTER = 300;

    protected readonly Sessions $sessions;

    final public function __construct(protected readonly App $app)
    {
        $this->sessions = new Sessions($app);
    }

    final public function handle(Request $request): Response
    {
        $cookie = $request->cookie(Sessions::COOKIE);
        $session = $this->sessions->find($cookie);
        $isPost = $request->method === 'POST';
        $hasToken = $cookie !== '' && hash_equals(Sessions::token($cookie), $request->field('schutz'));
        // Eingaben, die sich gerade nicht speichern lassen, hebt die Verwaltung nur auf, wenn das Formular
        // von hier stammt. Sonst könnte eine fremde Seite dem Personal einen Text unterschieben.
        $isOurs = $isPost && ($hasToken || $request->header('Sec-Fetch-Site') === 'same-origin');
        // Andere Knöpfe, etwa zum Löschen, schicken keine Eingaben mit.
        $draft = $isOurs && in_array($request->field('aktion'), ['speichern', 'vorschau'], true) ? $request->fields() : null;

        if ($session === null || !$session->mayOpen($this->role())) {
            $isLogout = $request->query('abgemeldet') !== '';
            return (new LoginPage($this->app))->ask($request->path, $this->role(), $draft, match (true) {
                $isLogout => 'Sie sind abgemeldet.',
                $session !== null => 'Sie sind mit dem Kennwort der Rezeption angemeldet. Es öffnet nur Hinweise, Termine, WLAN und Aufrufe, für diese Seite gibt es ein eigenes.',
                $cookie === '' => '',
                $draft === null => 'Ihre Anmeldung ist abgelaufen. Bitte melden Sie sich noch einmal an.',
                default => 'Ihre Anmeldung ist abgelaufen, aber Ihre Eingaben sind noch da. Bitte melden Sie sich an, und speichern Sie dann noch einmal.',
            }, $isLogout ? 'gut' : 'achtung');
        }
        if ($isPost && !$hasToken) {
            // Kommt vor, wenn sich jemand in einem zweiten Fenster neu angemeldet hat.
            if ($draft !== null) {
                $this->sessions->leaveDraft($session->id, $request->path, $draft);
            }
            return $this->back($session, $request->path, 'Das Formular war veraltet, es ist nichts gespeichert.', $draft === null
                ? 'Bitte versuchen Sie es noch einmal.'
                : 'Ihre Eingaben sind noch da. Bitte speichern Sie noch einmal.', 'achtung');
        }
        return $isPost ? $this->receive($request, $session) : $this->show($request, $session);
    }

    protected function role(): string
    {
        return Session::STAFF;
    }

    abstract protected function show(Request $request, Session $session): Response;

    /** Nimmt ein Formular entgegen, dessen Herkunft schon geprüft ist. */
    protected function receive(Request $request, Session $session): Response
    {
        return $this->show($request, $session);
    }

    /**
     * Seite samt der Meldung, die eine frühere für sie zurückgelegt hat
     *
     * @param array<string, mixed> $values Variablen der Vorlage
     */
    protected function page(string $template, Session $session, array $values, int $status = 200): Response
    {
        return View::page($template, $values + [
            'session' => $session,
            'now' => $this->app->clock->now(),
            'message' => $this->sessions->collect($session, 'meldung'),
        ], $status);
    }

    /** Weiter zu einer Seite, die dann $text zeigt und $more erklärt. $kind: gut oder achtung */
    protected function back(Session $session, string $path, string $text, string $more, string $kind = 'gut'): Response
    {
        $this->sessions->leave($session->id, 'meldung', ['art' => $kind, 'text' => $text, 'mehr' => $more]);
        return Response::redirect($path);
    }

    /**
     * Wie back(), aber nur, wenn das Terminal stillsteht: Sonst wartet das Personal davor vergeblich.
     *
     * @param string $done was gerade geschehen ist, z. B. „Der Hinweis ist gespeichert“
     * @param string $then was am Terminal daraus wird, z. B. „steht der Hinweis dort“
     */
    protected function backIfSilent(Session $session, string $path, string $done, string $then): ?Response
    {
        $heartbeat = new Heartbeat($this->app);
        if (($heartbeat->age() ?? 0) <= self::SILENT_AFTER) {
            return null;
        }
        return $this->back($session, $path, "$done, aber das Terminal läuft anscheinend nicht.", 'Es hat sich zuletzt '
            . Words::moment($heartbeat->seen(), $this->app->clock->now()) . " gemeldet. Sobald es wieder läuft, $then.", 'achtung');
    }
}
