<?php

declare(strict_types=1);

namespace Infoterminal\Live;

use Infoterminal\Clock;
use Infoterminal\Fetch\Answer;
use Infoterminal\Fetch\Fetcher;
use Infoterminal\Fetch\Query;
use Infoterminal\Storage;
use Throwable;

/**
 * Zwischenspeicher für fremde Daten.
 *
 * Geholt wird nur, wenn jemand fragt und der letzte Stand zu alt ist. Fragen mehrere
 * gleichzeitig, holt einer, die anderen bekommen sofort den alten Stand. Scheitert ein Abruf,
 * bleibt der letzte Stand erhalten, und der nächste Versuch wartet immer länger. So belastet
 * das Terminal die Quellen auch dann kaum, wenn viele Handys fragen oder eine Quelle ausfällt.
 */
final class LiveCache
{
    /** Wartezeit nach dem 1., 2., 3. und jedem weiteren Fehler in Folge (Sekunden) */
    private const BACKOFF = [60, 120, 300, 600];

    /**
     * @param float $patience so lange (Sekunden) wartet eine Anfrage auf den Abruf einer anderen,
     *                        wenn es noch keinen brauchbaren Stand gibt
     * @param bool $always bei jeder Frage neu holen (Aufzeichnungen: Änderungen gelten sofort)
     */
    public function __construct(
        private readonly Storage $storage,
        private readonly Fetcher $fetcher,
        private readonly Clock $clock,
        private readonly string $dir = 'quellen',
        private readonly float $patience = 12.0,
        private readonly bool $always = false,
    ) {
    }

    /** @return array<string, LiveState> nach Name der Quelle */
    public function load(Source ...$sources): array
    {
        $byName = $records = $locks = $foreign = [];
        try {
            foreach ($sources as $source) {
                $name = $source->name();
                $byName[$name] = $source;
                $records[$name] = $this->read($source);
                if (!$this->isDue($source, $records[$name])) {
                    continue;
                }
                $lock = $this->storage->lock($this->file($name));
                if ($lock === null) {
                    $foreign[] = $name;
                    continue;
                }
                $locks[$name] = $lock;
                // Zwischen Lesen und Sperren kann ein anderer Prozess fertig geworden sein.
                $records[$name] = $this->read($source);
            }
            $due = array_filter(
                array_intersect_key($byName, $locks),
                fn (Source $source): bool => $this->isDue($source, $records[$source->name()]),
            );
            if ($due !== []) {
                $this->refresh($due, $records);
            }
        } finally {
            foreach ($locks as $lock) {
                $lock->release();
            }
        }

        foreach ($foreign as $name) {
            // Der alte Stand genügt, solange er nicht völlig überholt ist. Sonst lieber kurz
            // auf den anderen Prozess warten als eine leere Seite liefern.
            if ($this->isOutdated($byName[$name], $records[$name])) {
                $this->storage->lock($this->file($name), $this->patience)?->release();
                $records[$name] = $this->read($byName[$name]);
            }
        }

        $states = [];
        foreach ($records as $name => $record) {
            $stale = $record->failures > 0 || $this->isOutdated($byName[$name], $record);
            $states[$name] = new LiveState($record->data, $record->fetched, $stale);
        }
        return $states;
    }

    /**
     * Zustand aller bisher benutzten Quellen für die Statusseite.
     *
     * @return array<string, array> wie die Datei im Zwischenspeicher, ohne die Daten
     */
    public function report(): array
    {
        $report = [];
        foreach (glob($this->storage->path($this->dir . '/*.json')) ?: [] as $path) {
            $name = basename($path, '.json');
            $file = $this->storage->read($this->file($name));
            if ($file !== null) {
                unset($file['daten'], $file['umwandlung'], $file['etag'], $file['geaendert'], $file['format']);
                $report[$name] = $file;
            }
        }
        return $report;
    }

    /**
     * Holt die Quellen gleichzeitig und legt das Ergebnis in $records und in den Dateien ab.
     *
     * @param array<string, Source> $sources
     * @param array<string, Record> $records
     */
    private function refresh(array $sources, array $records): void
    {
        $now = $this->clock->now();
        $queries = [];
        $names = [];
        foreach ($sources as $name => $source) {
            $requests = $source->requests($now);
            $names[$name] = array_keys($requests);
            // „Unverändert“ sagt nur etwas über die Quelle. Hat sich das Programm geändert, muss die Antwort ganz her.
            $known = $records[$name]->conversion === self::conversion() ? $records[$name] : null;
            foreach ($requests as $request => $url) {
                $queries[$request] = new Query($url, $known?->etag, $known?->lastModified);
            }
        }
        $answers = $this->fetcher->fetch($queries);

        $bodies = $errors = $queries = [];
        foreach ($sources as $name => $source) {
            try {
                $bodies[$name] = $this->unpack($source, $names[$name], $answers);
                foreach ($source->followUps($bodies[$name], $now) as $request => $url) {
                    $queries[$request] = new Query($url);
                    $names[$name][] = $request;
                }
            } catch (Throwable $error) {
                $errors[$name] = $error;
            }
        }
        if ($queries !== []) {
            $answers += $this->fetcher->fetch($queries);
        }
        unset($bodies); // Ausgepackt sind die Termine der Umgebung sehr groß, und gleich werden sie es noch einmal.

        foreach ($sources as $name => $source) {
            $record = $records[$name];
            try {
                if (isset($errors[$name])) {
                    throw $errors[$name];
                }
                $single = count($names[$name]) === 1 ? $answers[$names[$name][0]] : null;
                if ($single?->status !== 304) {
                    $record->data = $source->parse($this->unpack($source, $names[$name], $answers), $now);
                    $record->conversion = self::conversion();
                    // „Unverändert“ ist nur aussagekräftig, wenn der Stand aus einer Antwort stammt.
                    $record->etag = $single?->etag;
                    $record->lastModified = $single?->lastModified;
                } elseif ($record->conversion !== self::conversion()) {
                    // Gefragt war ohne Kennung. Zählte das als Erfolg, ginge jede weitere Frage sofort an die Quelle.
                    throw new UnusableAnswer('„Unverändert“, obwohl ohne Kennung gefragt war');
                }
                $record->succeed($now);
            } catch (Throwable $error) {
                // Ohne Internet belastet ein Versuch keine Quelle. Er zählt deshalb immer als erster: So
                // folgt jede Minute einer, und nach dem Verbinden des WLANs stehen nicht noch zehn Minuten
                // lang alte Daten, auch wenn die erste Antwort zu lange braucht.
                if ($error instanceof UnusableAnswer && $error->offline) {
                    $record->failures = 0;
                }
                $wait = self::BACKOFF[min($record->failures, count(self::BACKOFF) - 1)];
                $record->fail($now, $this->describe($name, $error), $wait);
            }
            $this->save($source, $record);
        }
    }

    /**
     * @param list<string> $requests
     * @param array<string, Answer> $answers
     * @return array<string, mixed>
     */
    private function unpack(Source $source, array $requests, array $answers): array
    {
        $bodies = [];
        foreach ($requests as $request) {
            $answer = $answers[$request];
            if ($answer->status === 304 || ($answer->status === 404 && $source->acceptsMissing())) {
                $bodies[$request] = null;
                continue;
            }
            if ($answer->error !== null) {
                throw new UnusableAnswer($answer->error, $answer->offline);
            }
            $body = json_decode($answer->body, true, 128, JSON_INVALID_UTF8_SUBSTITUTE);
            if (!is_array($body)) {
                // Kommt vor, wenn ein Anmeldeportal oder ein Wartungshinweis als HTML antwortet.
                throw new UnusableAnswer('Antwort ist kein JSON');
            }
            $bodies[$request] = $body;
        }
        return $bodies;
    }

    private function describe(string $name, Throwable $error): string
    {
        if ($error instanceof UnusableAnswer) {
            return $error->getMessage();
        }
        // Die Quelle hat ihren Aufbau geändert, oder die Umwandlung hat einen Fehler.
        error_log("Infoterminal: Quelle $name: $error");
        return 'Unerwarteter Aufbau der Antwort (' . $error->getMessage() . ')';
    }

    private function isDue(Source $source, Record $record): bool
    {
        if ($this->always) {
            return true;
        }
        $now = $this->clock->now()->getTimestamp();
        $wait = (int) $record->retryAt?->getTimestamp() - $now;
        // Die Obergrenze zählt, wenn die Uhr des Geräts beim letzten Versuch falsch ging.
        if ($record->failures > 0 && $wait > 0 && $wait <= max(self::BACKOFF)) {
            return false;
        }
        $age = $this->age($record);
        return $age === null || $age >= $source->ttl() || $age < -60 || $record->conversion !== self::conversion();
    }

    private function isOutdated(Source $source, Record $record): bool
    {
        $age = $this->age($record);
        return $age === null || $age > 2 * $source->ttl();
    }

    private function age(Record $record): ?int
    {
        return $record->data === null ? null : $this->clock->now()->getTimestamp() - $record->fetched->getTimestamp();
    }

    /**
     * Prüfsumme über alles, was Antworten umwandelt. Ist dort nach einer Aktualisierung etwas besser gelöst, soll es
     * gleich zu sehen sein und nicht erst, wenn die Quelle Neues hat; beim Lawinenbericht dauert das bis zu einem Tag.
     */
    private static function conversion(): string
    {
        static $sum = null;
        if ($sum === null) {
            $src = dirname(__DIR__);
            $files = [...glob("$src/Source/*.php"), "$src/Text.php", "$src/Clock.php"];
            $sum = hash('crc32b', implode(array_map(file_get_contents(...), $files)));
        }
        return $sum;
    }

    private function read(Source $source): Record
    {
        return Record::fromArray($this->storage->read($this->file($source->name())), $source::FORMAT);
    }

    private function save(Source $source, Record $record): void
    {
        try {
            $this->storage->write($this->file($source->name()), $record->toArray($source::FORMAT));
        } catch (Throwable $error) {
            // Speicher voll oder Rechte falsch: Diese Anfrage bekommt ihre Daten trotzdem.
            error_log('Infoterminal: ' . $error->getMessage());
        }
    }

    private function file(string $name): string
    {
        return "$this->dir/$name.json";
    }
}
