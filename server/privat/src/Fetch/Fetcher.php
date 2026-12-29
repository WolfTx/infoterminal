<?php

declare(strict_types=1);

namespace Infoterminal\Fetch;

/** Holt Antworten fremder Dienste, aus dem Netz oder aus Aufzeichnungen. */
interface Fetcher
{
    /**
     * Holt alle Adressen gleichzeitig. Wirft nie; Fehler stehen in der jeweiligen Antwort.
     *
     * @param array<string, Query> $queries nach Name der Aufzeichnung
     * @return array<string, Answer> unter denselben Namen
     */
    public function fetch(array $queries): array;
}
