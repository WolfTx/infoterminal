<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;

/**
 * Webcams von foto-webcam.eu: wann jede Kamera zuletzt ein Bild geliefert hat.
 *
 * Bedingungen des Anbieters (https://www.foto-webcam.eu/page/webcam-infos.html, 28.12.2026): Bilder
 * immer ganz und in 16:9 zeigen, „www.foto-webcam.eu“ deutlich lesbar dazu, im Internet als Link zur
 * Kamera. Die Bilder selbst holt CameraPictures.
 */
final class PublicCameras extends Source
{
    private const URL = 'https://www.foto-webcam.eu/webcam/include/metadata.php';

    /** Alle zehn Minuten (Sekunden) macht eine Kamera ein Bild; hochgeladen ist es kurz davor oder danach. */
    public const STEP = 600;
    private const EARLY = 180;

    /** Ein älteres Bild (Sekunden) zeigt ein anderes Wetter: Dann fehlt die Kamera, bis sie wieder sendet. */
    private const MAX_AGE = 3 * 3600;

    /** @param list<string> $ids Namen der Kameras beim Anbieter, in der Reihenfolge der Inhalte */
    public function __construct(private readonly array $ids)
    {
    }

    public function name(): string
    {
        return 'webcams';
    }

    public function ttl(): int
    {
        return 600;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => self::URL];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $taken = [];
        foreach ($answers[$this->name()]['cams'] ?? throw new UnusableAnswer('Antwort ohne Liste der Kameras') as $camera) {
            $uploaded = $camera['modtime'] ?? null;
            if (in_array($camera['id'] ?? null, $this->ids, true) && is_numeric($uploaded)) {
                // Mancher Eintrag nennt eine Sekunde vor der vollen Minute, die im Bild steht.
                $moment = intdiv((int) $uploaded + self::EARLY, self::STEP) * self::STEP;
                $taken[$camera['id']] = ($camera['offline'] ?? false) || ($camera['hidden'] ?? false)
                    ? null
                    : Clock::iso((new DateTimeImmutable("@$moment"))->setTimezone(Clock::zone()));
            }
        }
        if ($taken === []) {
            throw new UnusableAnswer('Keine der gewünschten Kameras steht in der Liste');
        }
        return ['aufgenommen' => $taken];
    }

    /** @return array<string, DateTimeImmutable> Kameras mit einem Bild von jetzt, in der Reihenfolge der Inhalte */
    public function present(array $data, DateTimeImmutable $now): array
    {
        $current = [];
        foreach ($this->ids as $id) {
            $taken = Clock::parse($data['aufgenommen'][$id] ?? null);
            if ($taken !== null && $now->getTimestamp() - $taken->getTimestamp() <= self::MAX_AGE) {
                $current[$id] = $taken;
            }
        }
        return $current;
    }

    public function credit(string $lang): array
    {
        return Credits::of('webcams', $lang);
    }
}
