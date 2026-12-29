<?php

declare(strict_types=1);

namespace Infoterminal\Device;

use Infoterminal\Http\HttpError;
use Infoterminal\Http\Upload;

/** Geprüftes JPEG, aus einem Formular oder von einer fremden Webcam. */
final class Jpeg
{
    private const MAX_BYTES = 8 * 1024 * 1024;
    private const MAX_SIDE = 12_000;

    private function __construct(
        public readonly string $bytes,
        public readonly int $width,
        public readonly int $height,
    ) {
    }

    /** @throws HttpError mit einem Text, den das Gerät in sein Protokoll schreibt */
    public static function from(Upload $upload, string $field): self
    {
        if ($upload->error === UPLOAD_ERR_INI_SIZE || $upload->size > self::MAX_BYTES) {
            throw new HttpError(413, "Das Bild \"$field\" ist zu groß, höchstens 8 MB sind möglich");
        }
        if ($upload->error === UPLOAD_ERR_NO_FILE) {
            throw new HttpError(400, "Das Bild \"$field\" fehlt");
        }
        if ($upload->error === UPLOAD_ERR_PARTIAL) {
            throw new HttpError(400, "Das Bild \"$field\" kam nicht vollständig an");
        }
        $bytes = $upload->error === UPLOAD_ERR_OK ? @file_get_contents($upload->path) : false;
        if ($bytes === false) {
            // Ordner für hochgeladene Dateien fehlt oder ist voll.
            error_log("Infoterminal: Hochgeladenes Bild ist nicht lesbar (Fehler $upload->error)");
            throw new HttpError(500, 'Der Server konnte das Bild nicht annehmen');
        }

        // Maßgeblich ist der Inhalt, nicht der Name oder der Typ, den der Absender nennt.
        $info = @getimagesizefromstring($bytes);
        if ($info === false || $info[2] !== IMAGETYPE_JPEG || min($info[0], $info[1]) < 1 || max($info[0], $info[1]) > self::MAX_SIDE) {
            throw new HttpError(400, "\"$field\" ist kein lesbares JPEG");
        }
        if (!self::isComplete($bytes)) {
            throw new HttpError(400, "Das Bild \"$field\" ist unvollständig");
        }
        return new self($bytes, $info[0], $info[1]);
    }

    /** null, wenn das kein ganzes JPEG ist, z. B. eine Fehlerseite */
    public static function read(string $bytes): ?self
    {
        $info = @getimagesizefromstring($bytes);
        return $info !== false && $info[2] === IMAGETYPE_JPEG && self::isComplete($bytes) ? new self($bytes, $info[0], $info[1]) : null;
    }

    /**
     * Folgt auf die Bilddaten die Endmarke? getimagesize() liest nur den Anfang; bricht die Kamera
     * mittendrin ab, bliebe der untere Teil des Bilds grau.
     */
    private static function isComplete(string $bytes): bool
    {
        $position = 2;
        while (isset($bytes[$position + 3]) && $bytes[$position] === "\xFF") {
            $marker = $bytes[$position + 1];
            if ($marker === "\xDA") {
                return strpos($bytes, "\xFF\xD9", $position) !== false;
            }
            // Jeder Abschnitt davor nennt seine Länge. Wer sie überspringt, fällt nicht auf die
            // Endmarke eines Vorschaubilds herein, das in den Kopfdaten steckt. FF FF ist Füllung.
            $position += $marker === "\xFF" ? 1 : 2 + unpack('n', $bytes, $position + 2)[1];
        }
        return false;
    }
}
