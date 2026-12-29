<?php

declare(strict_types=1);

namespace Infoterminal\Device;

use Closure;
use DateTimeImmutable;
use Infoterminal\App;
use Infoterminal\Clock;
use RuntimeException;

/**
 * Bemerkt, wenn die Anzeige in der Betriebszeit verstummt, und wenn sie wieder da ist.
 *
 * Läuft alle paar Minuten über privat/bin/waechter.php. Je Ausfall gibt es genau zwei Meldungen,
 * auch wenn er über Nacht andauert. Zum Wächter auf dem Gerät: Der startet den Browser neu; dieser
 * hier fällt auch dann auf, wenn das ganze Gerät keinen Strom oder kein Internet hat.
 */
final class Watchdog
{
    private const FILE = 'waechter.json';
    private const KEEP = 10;

    /** So lange (Sekunden) versucht er es mit einer Mail, die sich nicht verschicken lässt. */
    private const GIVE_UP_AFTER = 86_400;

    /** Zeit von einem Lauf zum nächsten (Sekunden) */
    private const INTERVAL = 300;

    /** @param (Closure(string $subject, string $text): bool)|null $mail null = Ausfallmeldung abgeschaltet */
    public function __construct(private readonly App $app, private readonly ?Closure $mail)
    {
    }

    /** @return list<string> was geschehen ist, für das Protokoll; meist nichts */
    public function run(): array
    {
        $now = $this->app->clock->now();
        $file = $this->app->storage->read(self::FILE) ?? [];
        $file['lauf'] = Clock::iso($now);
        $file['ausfall'] ??= null;
        $file['meldungen'] ??= [];
        $done = [];

        $note = $file['ausfall'] === null ? $this->lost() : $this->returned($file['ausfall']);
        if ($note !== null) {
            $file['ausfall'] = $note['ausfall'];
            unset($note['ausfall']);
            array_unshift($file['meldungen'], ['zeit' => Clock::iso($now), 'mail' => $this->mail === null ? 'aus' : 'offen'] + $note);
            $file['meldungen'] = array_slice($file['meldungen'], 0, self::KEEP);
            $done[] = $note['betreff'];
        }
        // Erst festhalten, dann verschicken: Bricht der Versand ab, geht die Meldung nicht verloren.
        try {
            $this->app->storage->write(self::FILE, $file);
        } catch (RuntimeException) {
            return $this->reportFullStorage();
        }

        foreach (array_reverse(array_keys($file['meldungen'])) as $index) {
            if ($file['meldungen'][$index]['mail'] !== 'offen') {
                continue;
            }
            $file['meldungen'][$index]['mail'] = $this->deliver($file['meldungen'][$index]);
            $this->app->storage->write(self::FILE, $file);
            if ($file['meldungen'][$index]['mail'] !== 'gesendet') {
                $done[] = 'Die Mail ließ sich nicht verschicken: ' . $file['meldungen'][$index]['betreff'];
            }
        }
        return $done;
    }

    /** @return array{lauf: DateTimeImmutable|null, meldungen: list<array{zeit: string, betreff: string, text: string, mail: string}>} neueste Meldung zuerst */
    public function state(): array
    {
        $file = $this->app->storage->read(self::FILE);
        return ['lauf' => Clock::parse($file['lauf'] ?? null), 'meldungen' => $file['meldungen'] ?? []];
    }

    /**
     * Lässt sich nichts speichern, kommt auch kein Lebenszeichen mehr an, und was schon gemeldet ist, kann
     * sich niemand merken. Die Mail geht deshalb nur in dem Lauf hinaus, in dem die Frist gerade
     * abgelaufen ist: einmal am Tag, nicht alle fünf Minuten.
     *
     * @return list<string> wie run()
     */
    private function reportFullStorage(): array
    {
        $display = new Heartbeat($this->app);
        $overdue = ($display->silence() ?? -1) - $display->patience();
        if ($overdue < 0 || $overdue % 86_400 >= self::INTERVAL) {
            return [];
        }
        $subject = 'Info-Terminal: Der Server kann nichts speichern';
        $isSent = $this->mail === null || ($this->mail)($subject, 'Auf dem Server des Info-Terminals lässt sich nichts speichern. Wahrscheinlich ist der '
            . "Speicherplatz aufgebraucht, oder die Rechte für den Datenordner stimmen nicht.\n\n"
            . 'Das letzte Lebenszeichen der Anzeige ist deshalb vom ' . self::at($display->seen()) . '. Ob sie läuft, ist von hier aus nicht zu erkennen. '
            . 'Hinweise, Termine und WLAN lassen sich nicht ändern, und in die Verwaltung kommt niemand neu hinein.'
            . "\n\nDiese Mail kommt jeden Tag, bis es wieder geht." . $this->link('/api/gesund'));
        return $isSent ? [$subject] : [$subject, "Die Mail ließ sich nicht verschicken: $subject"];
    }

    /** Beginnt gerade ein Ausfall? */
    private function lost(): ?array
    {
        $display = new Heartbeat($this->app);
        if (($display->silence() ?? 0) < $display->patience()) {
            return null;
        }
        $seen = $display->seen();
        $device = (new Report($this->app))->seen();
        return [
            'ausfall' => Clock::iso($seen),
            'betreff' => 'Info-Terminal: Anzeige meldet sich nicht',
            'text' => 'Die Anzeige des Info-Terminals meldet sich nicht mehr, zuletzt ' . self::at($seen) . ".\n\n" . match (true) {
                $device === null => 'Das Gerät selbst hat sich noch nie gemeldet.',
                // Fällt beides zugleich aus, liegen die letzten Meldungen dicht beisammen.
                $device > $seen->modify('+5 minutes') => 'Das Gerät selbst meldet sich noch, zuletzt ' . self::at($device) . '. Wahrscheinlich hängt nur der Browser.',
                default => 'Auch das Gerät meldet sich nicht mehr, zuletzt ' . self::at($device) . '. Wahrscheinlich fehlt Strom oder Internet.',
            } . $this->link(),
        ];
    }

    /** Ist die Anzeige nach einem Ausfall wieder da? $since: letztes Lebenszeichen davor */
    private function returned(string $since): ?array
    {
        $before = Clock::parse($since);
        $seen = (new Heartbeat($this->app))->seen();
        return $seen === null || $seen <= $before ? null : [
            'ausfall' => null,
            'betreff' => 'Info-Terminal: Anzeige läuft wieder',
            'text' => 'Die Anzeige des Info-Terminals meldet sich wieder, zuletzt ' . self::at($seen) . ".\n\n"
                . 'Davor war sie still seit ' . self::at($before) . '.' . $this->link(),
        ];
    }

    /** Mit Datum statt „heute“: Der Text steht noch Tage später auf der Statusseite. */
    private static function at(DateTimeImmutable $moment): string
    {
        return $moment->format('d.m.Y, H:i') . ' Uhr';
    }

    private function link(string $path = '/verwaltung/status'): string
    {
        $address = $this->app->settings()->url('allgemein', 'oeffentliche_adresse');
        return $address === '' ? '' : "\n\n$address$path";
    }

    private function deliver(array $note): string
    {
        if ($this->mail === null) {
            return 'aus';
        }
        if (($this->mail)($note['betreff'], $note['text'])) {
            return 'gesendet';
        }
        return ($this->app->clock->age(Clock::parse($note['zeit'])) ?? INF) > self::GIVE_UP_AFTER ? 'gescheitert' : 'offen';
    }
}
