<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\Http\Response;

/** Füllt die Vorlagen aus privat/vorlagen/ und macht daraus Seiten. */
final class View
{
    private const HEADERS = [
        'Content-Type' => 'text/html; charset=utf-8',
        // Nach dem Abmelden soll der Zurück-Knopf nichts mehr zeigen.
        'Cache-Control' => 'no-store',
        'Content-Security-Policy' => "default-src 'none'; script-src 'self'; style-src 'self'; img-src 'self' data:; font-src 'self'; "
            . "form-action 'self'; base-uri 'none'; frame-ancestors 'none'",
        'X-Robots-Tag' => 'noindex',
    ];

    /**
     * @param array<string, mixed> $values Variablen der Vorlage; 'title' ist Pflicht
     * @param array<string, string> $headers
     */
    public static function page(string $template, array $values, int $status = 200, array $headers = []): Response
    {
        $values += ['session' => null, 'active' => '', 'message' => null];
        $html = self::render('seite', ['content' => self::render($template, $values)] + $values);
        return new Response($status, $html, $headers + self::HEADERS);
    }

    /** @param array<string, string> $headers */
    public static function error(int $status, string $message, array $headers = []): Response
    {
        return self::page('fehler', [
            'title' => $status === 404 ? 'Diese Seite gibt es nicht' : 'Das hat nicht geklappt',
            'text' => match ($status) {
                404 => 'Vielleicht ist der Termin inzwischen gelöscht, oder die Adresse ist unvollständig.',
                500 => 'Auf dem Server ist ein Fehler aufgetreten. Bitte versuchen Sie es in ein paar Minuten noch einmal.',
                default => "$message.",
            },
        ], $status, $headers);
    }

    private static function render(string $template, array $values): string
    {
        // Jede Ausgabe in den Vorlagen geht durch $e. Texte des Personals dürfen alles enthalten.
        $values['e'] = static fn (string|int|null $text): string => htmlspecialchars((string) $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
        return (static function (string $__file, array $__values): string {
            extract($__values);
            ob_start();
            try {
                require $__file;
                return ob_get_contents();
            } finally {
                ob_end_clean();
            }
        })(dirname(__DIR__, 2) . "/vorlagen/$template.php", $values);
    }
}
