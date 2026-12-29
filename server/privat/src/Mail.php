<?php

declare(strict_types=1);

namespace Infoterminal;

/** Versand kurzer Texte über die Funktion mail(). Auf dem Webspace ist sie eingerichtet, auf dem Gerät meist nicht. */
final class Mail
{
    private const ADDRESS = '/^[\w.+-]+@[a-z0-9-]+(\.[a-z0-9-]+)+$/iD';

    private function __construct(public readonly string $to, private readonly string $from)
    {
    }

    /** Empfänger und Absender aus [ausfallmeldung]; null, wenn einer fehlt oder keine Mailadresse ist */
    public static function from(Settings $settings): ?self
    {
        $to = $settings->text('ausfallmeldung', 'empfaenger');
        $from = $settings->text('ausfallmeldung', 'absender');
        return preg_match(self::ADDRESS, $to) && preg_match(self::ADDRESS, $from) ? new self($to, $from) : null;
    }

    /** @return bool true = der Mailserver hat sie angenommen */
    public function send(string $subject, string $text): bool
    {
        // Umlaute und lange Zeilen überstehen so jeden Mailserver. PHP beendet die Kopfzeilen mit CRLF;
        // stünde im Text nur LF, machte Exim daraus Leerzeichen.
        $body = quoted_printable_encode(str_replace("\n", "\r\n", $text));
        // -f setzt den Absender des Umschlags. Ohne ihn lehnen viele Empfänger die Mail als Fälschung ab.
        return @mail($this->to, mb_encode_mimeheader($subject, 'UTF-8', 'Q'), $body, [
            'From' => $this->from,
            'MIME-Version' => '1.0',
            'Content-Type' => 'text/plain; charset=utf-8',
            'Content-Transfer-Encoding' => 'quoted-printable',
            'Auto-Submitted' => 'auto-generated',
        ], "-f$this->from");
    }
}
