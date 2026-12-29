<?php

declare(strict_types=1);

namespace Infoterminal\Source;

use DateTimeImmutable;
use Infoterminal\Live\Source;
use Infoterminal\Live\UnusableAnswer;

/**
 * Status der Bergbahnen aus dem Open Data Hub (Aktivitäten, Feld "IsOpen").
 *
 * Das Feld pflegt der Tourismusverein von Hand, zuletzt Anfang November für die Wintersaison.
 * Es sagt also, ob die Bahn in dieser Saison fährt, nicht ob sie gerade wegen Wind steht.
 */
final class LiftStatus extends Source
{
    private const URL = 'https://tourism.api.opendatahub.com/v1/ODHActivityPoi'
        . '?fields=Id,Active,IsOpen&pagesize=20&idlist=';

    /** @param array<string, string> $ids Kennung in den Inhalten → Kennung im Open Data Hub */
    public function __construct(private readonly array $ids)
    {
    }

    public function name(): string
    {
        return 'bahnen';
    }

    public function ttl(): int
    {
        return 900;
    }

    public function requests(DateTimeImmutable $now): array
    {
        return [$this->name() => self::URL . implode(',', array_map('rawurlencode', $this->ids))];
    }

    public function parse(array $answers, DateTimeImmutable $now): array
    {
        $open = [];
        foreach ($answers[$this->name()]['Items'] ?? throw new UnusableAnswer('Antwort ohne Liste') as $item) {
            // Ein leeres Feld heißt, dass niemand etwas eingetragen hat. Fehlt es ganz, ist es umbenannt.
            if (array_key_exists('IsOpen', $item)) {
                // Eine stillgelegte Bahn behält sonst ihren letzten Status.
                $active = ($item['Active'] ?? true) !== false;
                $open[$item['Id'] ?? ''] = $active && is_bool($item['IsOpen']) ? $item['IsOpen'] : null;
            }
        }
        if (array_intersect_key($open, array_flip($this->ids)) === []) {
            throw new UnusableAnswer('Zu keiner der Bergbahnen steht da, ob sie offen ist');
        }
        return ['offen' => $open];
    }

    /** @return list<array{id: string, offen: bool|null}> BahnStatus[]; null = unbekannt */
    public function present(array $data): array
    {
        $status = [];
        foreach ($this->ids as $id => $odhId) {
            $status[] = ['id' => (string) $id, 'offen' => $data['offen'][$odhId] ?? null];
        }
        return $status;
    }

    public function credit(string $lang): array
    {
        return Credits::of('opendatahub', $lang);
    }
}
