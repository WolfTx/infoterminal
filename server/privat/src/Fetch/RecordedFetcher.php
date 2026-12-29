<?php

declare(strict_types=1);

namespace Infoterminal\Fetch;

/**
 * Liefert aufgezeichnete Antworten statt echter: <Ordner>/<Name der Anfrage>.json, Bilder mit .jpg.
 *
 * So laufen Tests und Bildschirmtests ohne Netz und immer gleich. Eine fehlende Aufzeichnung
 * verhält sich wie eine ausgefallene Quelle.
 */
final class RecordedFetcher implements Fetcher
{
    public function __construct(private readonly string $dir)
    {
    }

    public function fetch(array $queries): array
    {
        $answers = [];
        foreach (array_keys($queries) as $name) {
            $body = @file_get_contents("$this->dir/$name.json");
            if ($body === false) {
                $body = @file_get_contents("$this->dir/$name.jpg");
            }
            $answers[$name] = $body === false
                ? new Answer(0, error: "Aufzeichnung $name.json fehlt")
                : new Answer(200, $body);
        }
        return $answers;
    }
}
