<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Device\Heartbeat;
use Infoterminal\Device\Report;
use Infoterminal\Device\Watchdog;
use Infoterminal\Device\Webcam;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Live\Source;
use Infoterminal\Mail;
use Infoterminal\OperatingHours;
use Infoterminal\Source\Catalog;
use Infoterminal\Words;

/** /verwaltung/status: Wie geht es Anzeige, Gerät und Datenquellen? Für die Betreuung aus der Ferne. */
final class StatusPage extends Page
{
    private const PATH = '/verwaltung/status';

    /** Das Lebenszeichen kommt jede Minute; eines darf ausfallen. */
    private const DISPLAY_LATE = 180;

    /** Das Gerät meldet sich alle fünf Minuten. */
    private const DEVICE_LATE = 900;
    private const DEVICE_LOST = 3600;

    /** Fällt eine Quelle aus, trägt der letzte Stand noch eine Weile (Sekunden). */
    private const SOURCE_LOST = 10_800;

    /** Der Knopf „Alle Quellen neu holen“ fragt jede Quelle höchstens einmal in dieser Zeit (Sekunden). */
    private const SOURCE_PAUSE = 60;

    protected function role(): string
    {
        return Session::STATUS;
    }

    protected function receive(Request $request, Session $session): Response
    {
        $report = $this->app->live()->report();
        $due = array_filter((new Catalog($this->app))->sources(), fn (Source $source): bool =>
            ($this->app->clock->age(Clock::parse($report[$source->name()]['versuch'] ?? null)) ?? INF) > self::SOURCE_PAUSE);
        if ($due === []) {
            return $this->back($session, self::PATH, 'Alle Quellen sind gerade erst abgefragt worden.', 'Bitte warten Sie eine Minute.', 'achtung');
        }
        $states = $this->app->freshLive()->load(...array_values($due));
        $failed = array_keys(array_filter($due, static fn (Source $source): bool => $states[$source->name()]->stale));
        return $failed === []
            ? $this->back($session, self::PATH, count($due) === 1 ? 'Eine Quelle ist neu geholt.' : count($due) . ' Quellen sind neu geholt.', '')
            : $this->back($session, self::PATH, count($failed) . ' von ' . count($due) . ' Quellen haben nicht geantwortet.', implode('; ', $failed) . '.', 'achtung');
    }

    protected function show(Request $request, Session $session): Response
    {
        $sources = $this->sources();
        $cards = [
            'Anzeige' => $this->display(),
            'Gerät' => $this->device(),
            'Webcam' => $this->webcam(),
            'Ausfallmeldung' => $this->alarm(),
            'Server' => $this->server(),
        ];
        $lights = array_map(static fn (array $card): Light => $card['light'], $cards)
            + ['Datenquellen' => Light::worst(...array_column($sources, 'light'))];
        $worst = Light::worst(...array_values($lights));
        $unknown = array_keys($lights, Light::Neutral, true);
        if ($worst === Light::Good && $unknown !== []) {
            // Wer nichts meldet, dem kann es schlecht gehen: Das ist kein „alles läuft“.
            $worst = Light::Neutral;
        }
        return $this->page('status', $session, [
            'title' => 'Status des Terminals',
            'active' => 'status',
            'cards' => $cards,
            'sources' => $sources,
            'worst' => $worst,
            'summary' => match ($worst) {
                Light::Good => 'Alles läuft, wie es soll.',
                Light::Neutral => 'Keine Störung bekannt, aber keine Angabe zu: ' . implode(', ', $unknown) . '.',
                default => 'Betrifft: ' . implode(', ', array_keys($lights, $worst, true)) . '.',
            },
        ]);
    }

    /** @return array{light: Light, text: string, rows: array<string, string|array{string, Light}>, list?: list<string>} */
    private function display(): array
    {
        $heartbeat = new Heartbeat($this->app);
        $last = $heartbeat->last();
        $silence = $heartbeat->silence();
        $hours = (new OperatingHours($this->app->settings()))->toArray();
        [$light, $text] = match (true) {
            $last === null => [Light::Neutral, 'Hat sich noch nie gemeldet.'],
            ($heartbeat->age() ?? INF) <= self::DISPLAY_LATE => [Light::Good, 'Läuft und meldet sich.'],
            $silence === null => [Light::Neutral, 'Betriebspause, das Gerät darf jetzt aus sein.'],
            $silence < $heartbeat->patience() => [Light::Warning, 'Meldet sich gerade nicht.'],
            default => [Light::Failure, 'Meldet sich nicht mehr.'],
        };
        return ['light' => $light, 'text' => $text, 'rows' => [
            'Letztes Lebenszeichen' => $this->moment($heartbeat->seen()),
            'Zeigt' => $last === null ? '–' : ($last['pfad'] ?: '–'),
            'Zustand' => match ($last['zustand'] ?? null) {
                'aktiv' => 'wird benutzt oder zeigt die Startseite',
                'ruhe' => 'Ruhezustand',
                'nacht' => 'dunkel, Betriebspause',
                'verdeckt' => 'verdeckt von einem anderen Fenster',
                default => '–',
            },
            'Betriebszeit' => $hours === null ? 'rund um die Uhr' : "$hours[von] bis $hours[bis] Uhr",
        ]];
    }

    private function device(): array
    {
        $report = new Report($this->app);
        $last = $report->last();
        if ($last === null) {
            return ['light' => Light::Neutral, 'text' => 'Hat sich noch nie gemeldet.', 'rows' => []];
        }
        $isOpen = (new OperatingHours($this->app->settings()))->openSince($this->app->clock->now()) !== null;
        $age = $report->age() ?? INF;
        [$light, $text] = match (true) {
            $age <= self::DEVICE_LATE => [Light::Good, 'Läuft und meldet sich.'],
            !$isOpen => [Light::Neutral, 'Betriebspause, das Gerät darf jetzt aus sein.'],
            $age <= self::DEVICE_LOST => [Light::Warning, 'Meldet sich gerade nicht.'],
            default => [Light::Failure, 'Meldet sich nicht mehr.'],
        };
        $level = static fn (int|float|null $value, float $warning, float $failure): Light => match (true) {
            $value === null => Light::Neutral,
            $warning < $failure ? $value >= $failure : $value <= $failure => Light::Failure,
            $warning < $failure ? $value >= $warning : $value <= $warning => Light::Warning,
            default => Light::Good,
        };
        $number = static fn (int|float|null $value, string $unit, int $digits = 0): string =>
            $value === null ? '–' : number_format($value, $digits, ',', '.') . " $unit";
        $server = $this->app->version();
        $tv = $last['fernseher'];
        $rows = [
            'Letzte Meldung' => $this->moment($report->seen()),
            'Name im Netz' => $last['geraet'] ?? '–',
            'Adresse im Hausnetz' => implode(', ', $last['adressen']) ?: '–',
            'Version' => ($last['version'] ?? '–') . ($last['version'] === $server ? '' : " (Server: $server)"),
            'Läuft ohne Neustart seit' => $last['laufzeitSekunden'] === null ? '–' : Words::span((int) $last['laufzeitSekunden'], true),
            'Auslastung' => $number($last['last'], '', 2),
            'Arbeitsspeicher frei' => [$number($last['speicherFreiMb'], 'MB'), $level($last['speicherFreiMb'], 300, 100)],
            'Speicherplatz frei' => [$last['platteFreiMb'] === null ? '–' : $number($last['platteFreiMb'] / 1000, 'GB', 1), $level($last['platteFreiMb'], 2000, 500)],
            'Temperatur' => [$number($last['temperatur'], '°C', 1), $level($last['temperatur'], 80, 95)],
            'Fernseher' => [$tv ?? 'keine Angabe', $tv === 'aus' && $isOpen ? Light::Warning : Light::Neutral],
        ];
        $lights = array_map(static fn (string|array $row): Light => is_array($row) ? $row[1] : Light::Neutral, array_values($rows));
        if ($last['fehler'] !== []) {
            $lights[] = Light::Warning;
        }
        $worst = Light::worst($light, ...$lights);
        return [
            'light' => $worst,
            'text' => $worst === $light ? $text : rtrim($text, '.') . ', aber bitte sehen Sie sich die markierten Angaben an.',
            'rows' => $rows,
            'list' => $last['fehler'],
        ];
    }

    private function webcam(): array
    {
        $webcam = new Webcam($this->app);
        $current = $webcam->current();
        if ($current === null) {
            return ['light' => Light::Neutral, 'text' => 'Noch kein Bild angekommen.', 'rows' => []];
        }
        $limit = $this->app->settings()->number('webcam', 'alt_nach_minuten', 1, 1440);
        $isOld = ($webcam->age() ?? INF) > 60 * $limit;
        [$light, $text] = match (true) {
            // Kein „läuft“: Das Bild kommt vom Gerät, von einer Kamera weiß hier niemand etwas.
            $current['beispiel'] => [Light::Neutral, 'Beispielbild, noch keine Kamera eingerichtet.'],
            $isOld => [Light::Warning, 'Das letzte Bild ist älter als ' . Words::span((int) (60 * $limit)) . '.'],
            default => [Light::Good, 'Liefert Bilder.'],
        };
        $picture = @file_get_contents((string) $webcam->path($current['klein']['datei']));
        return [
            'light' => $light,
            'text' => $text,
            'rows' => [
                'Letztes Bild' => $this->moment(Clock::parse($current['aufgenommen'])),
                $current['beispiel'] ? 'Titel' : 'Kamera' => $current['fremdeQuelle'] === null ? $current['titel'] : "$current[fremdeQuelle] (fremde Kamera)",
                'Größe' => "{$current['gross']['breite']} × {$current['gross']['hoehe']}",
                'Bilder im Tagesverlauf' => (string) count($current['verlauf']),
            ],
            // Eingebettet: Über die Schnittstelle gibt es das Bild auf einer verschlossenen Seite nur mit Zugangscode.
            'picture' => $picture ? 'data:image/jpeg;base64,' . base64_encode($picture) : null,
        ];
    }

    private function alarm(): array
    {
        $settings = $this->app->settings();
        $state = (new Watchdog($this->app, null))->state();
        $isOn = $settings->flag('ausfallmeldung', 'aktiv');
        $mail = Mail::from($settings);
        $age = $this->app->clock->age($state['lauf']);
        [$light, $text] = match (true) {
            $isOn && $mail === null => [Light::Warning, 'Eingeschaltet, aber in server.ini fehlt eine gültige Adresse bei empfaenger oder absender.'],
            $state['lauf'] === null => [Light::Neutral, 'Der Wächter ist noch nie gelaufen.'],
            $age === null || $age > 3600 => [Light::Warning, 'Der Wächter läuft nicht mehr.'],
            $isOn => [Light::Good, 'Eingeschaltet.'],
            default => [Light::Good, 'Keine Mails; Ausfälle stehen nur hier.'],
        };
        return ['light' => $light, 'text' => $text, 'rows' => [
            'Mail an' => $isOn && $mail !== null ? $mail->to : '–',
            'Letzter Lauf des Wächters' => $this->moment($state['lauf']),
        ], 'notes' => array_map(fn (array $note): array => [
            'time' => Words::moment(Clock::parse($note['zeit']) ?? $this->app->clock->now(), $this->app->clock->now()),
            'text' => $note['text'],
            'mail' => ['aus' => '', 'offen' => 'Mail noch nicht verschickt', 'gesendet' => 'per Mail verschickt', 'gescheitert' => 'Mail ließ sich nicht verschicken'][$note['mail']] ?? '',
        ], $state['meldungen'])];
    }

    private function server(): array
    {
        $problems = $this->app->settingsProblems();
        if (!$this->app->storage->isWritable()) {
            array_unshift($problems, 'Im Datenordner lässt sich nichts speichern: Entweder ist der Speicherplatz aufgebraucht, oder die Rechte stimmen nicht.');
        }
        return [
            'light' => $problems === [] ? Light::Good : Light::Warning,
            'text' => match (count($problems)) {
                0 => $this->app->isRecorded() ? 'Läuft mit aufgezeichneten Daten, die Uhr steht.' : 'Einstellungen und Ablage sind in Ordnung.',
                default => 'Bitte ansehen:',
            },
            'rows' => [
                'Version' => $this->app->version(),
                'PHP' => PHP_VERSION,
                'Uhrzeit' => $this->app->clock->now()->format('d.m.Y, H:i') . ' Uhr',
                'Fernsehen' => $this->television(),
            ],
            'list' => $problems,
        ];
    }

    /** Ohne Ampel: Ob es die Vereinbarung gibt, weiß der Server nicht, und mit ihr stünde sie für immer auf Gelb. */
    private function television(): string
    {
        $settings = $this->app->settings();
        return match (true) {
            !$settings->flag('fernsehen', 'aktiv') => 'ausgeschaltet',
            $settings->flag('allgemein', 'demo') => 'eingeschaltet für die Vorführung',
            default => 'eingeschaltet; vor Gästen nur mit schriftlicher Vereinbarung mit dem Sender',
        };
    }

    /** @return list<array{name: string, light: Light, state: string, fetched: string|null, next: string|null, error: string|null}> Störungen zuerst */
    private function sources(): array
    {
        $now = $this->app->clock->now();
        $report = $this->app->live()->report();
        $rows = [];
        foreach ((new Catalog($this->app))->sources() as $name => $source) {
            $record = $report[$source->name()] ?? null;
            $failures = $record['fehlerInFolge'] ?? 0;
            $fetched = Clock::parse($record['geholt'] ?? null);
            $retry = Clock::parse($record['naechsterVersuch'] ?? null);
            $error = $record['fehler'][0] ?? null;
            [$light, $state] = match (true) {
                $record === null => [Light::Neutral, 'noch nicht gebraucht'],
                $failures === 0 => [Light::Good, ''],
                default => [
                    ($this->app->clock->age($fetched) ?? INF) < self::SOURCE_LOST ? Light::Warning : Light::Failure,
                    // Ohne Internet bleibt der Zähler bei eins, so oft es auch scheitert.
                    $failures === 1 ? 'letzter Versuch gescheitert' : "$failures Versuche gescheitert",
                ],
            };
            $rows[] = [
                'name' => $name,
                'light' => $light,
                'state' => $state,
                'fetched' => $fetched === null ? null : $this->moment($fetched),
                // Geholt wird nur, wenn jemand die Daten sehen will. Früher geschieht das höchstens einmal, nach einer Aktualisierung.
                'next' => match (true) {
                    $retry !== null => 'ab ' . Words::moment($retry, $now),
                    $fetched !== null => 'ab ' . Words::moment($fetched->modify('+' . $source->ttl() . ' seconds'), $now),
                    default => null,
                },
                'error' => $error === null ? null : $this->moment(Clock::parse($error['zeit']), false) . ": $error[meldung]",
            ];
        }
        usort($rows, static fn (array $a, array $b): int => $b['light']->value <=> $a['light']->value);
        return $rows;
    }

    private function moment(?DateTimeImmutable $moment, bool $withAge = true): string
    {
        if ($moment === null) {
            return 'noch nie';
        }
        $age = $this->app->clock->age($moment);
        return Words::moment($moment, $this->app->clock->now()) . ($withAge && $age !== null ? ' (' . Words::ago($age) . ')' : '');
    }
}
