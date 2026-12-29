<?php

declare(strict_types=1);

namespace Infoterminal;

/**
 * Zählt, wie oft ein Thema über den QR-Code geöffnet wurde: je Tag und Thema eine Zahl, sonst
 * nichts. Wer es war, lässt sich daraus nicht ablesen.
 */
final class TopicCounter
{
    /** Kennungen aus dem Bauplan, Abschnitt 4, mit den Namen für die Seite „Aufrufe“ */
    public const TOPICS = [
        'start' => 'Startseite',
        'wetter' => 'Wetter & Webcam',
        'veranstaltungen' => 'Veranstaltungen',
        'wandern' => 'Wandern',
        'radfahren' => 'Radfahren',
        'sehenswertes' => 'Sehenswertes',
        'fahrplaene' => 'Fahrpläne & Bahnen',
        'guestpass' => 'Guest Pass',
        'verkehr' => 'Verkehr & Panne',
        'haus' => 'Unser Haus',
        'zimmer' => 'Zimmer',
        'kosmetik' => 'Alpenstudio',
        'reiterhof' => 'Reiterhof',
        'fernsehen' => 'Fernsehen',
        'impressum' => 'Impressum',
        'datenschutz' => 'Datenschutz',
        'quellen' => 'Quellen',
    ];

    private const FILE = 'zaehlung.json';

    /**
     * Mehr Aufrufe in einer Minute kommen nicht von Gästen, die vor dem Bildschirm stehen. Die Grenze
     * gilt für alle zusammen, weil eine je Besucher dessen Adresse bräuchte.
     */
    private const PER_MINUTE = 60;

    /** Etwas über ein Jahr, damit sich eine Saison mit der vorigen vergleichen lässt. */
    private const KEEP_DAYS = 400;

    public function __construct(private readonly Storage $storage, private readonly Clock $clock)
    {
    }

    /** @return bool false = zu viele Aufrufe, nicht gezählt */
    public function count(string $topic): bool
    {
        $minute = $this->clock->now()->format('Y-m-d H:i');
        // Erst ohne Sperre nachsehen: Wer die Adresse bestürmt, soll nicht auch noch den Speicher beschäftigen.
        if ($this->recent($this->storage->read(self::FILE), $minute) >= self::PER_MINUTE) {
            return false;
        }
        $this->storage->update(self::FILE, function (?array $file) use ($topic, $minute): array {
            $day = substr($minute, 0, 10);
            $days = $file['tage'] ?? [];
            $days[$day][$topic] = ($days[$day][$topic] ?? 0) + 1;
            $oldest = Clock::shiftDay($day, -self::KEEP_DAYS);
            return [
                'tage' => array_filter($days, static fn (string $of): bool => $of > $oldest, ARRAY_FILTER_USE_KEY),
                'bremse' => ['minute' => $minute, 'anzahl' => $this->recent($file, $minute) + 1],
            ];
        });
        return true;
    }

    /**
     * Summen je Thema über die letzten Tage, heute eingeschlossen.
     *
     * @param list<int> $spans z. B. [1, 7, 30]
     * @return array<string, array<int, int>> Thema → Zeitraum → Anzahl, nur Themen mit Aufrufen
     */
    public function sums(array $spans): array
    {
        $today = $this->clock->now()->format('Y-m-d');
        $sums = [];
        foreach ($this->storage->read(self::FILE)['tage'] ?? [] as $day => $topics) {
            foreach ($spans as $span) {
                if ($day <= $today && $day > Clock::shiftDay($today, -$span)) {
                    foreach ($topics as $topic => $number) {
                        $sums[$topic] ??= array_fill_keys($spans, 0);
                        $sums[$topic][$span] += $number;
                    }
                }
            }
        }
        return array_intersect_key($sums, self::TOPICS);
    }

    private function recent(?array $file, string $minute): int
    {
        return ($file['bremse']['minute'] ?? null) === $minute ? (int) $file['bremse']['anzahl'] : 0;
    }
}
