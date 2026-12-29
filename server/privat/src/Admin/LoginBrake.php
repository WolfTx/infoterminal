<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\Clock;
use Infoterminal\Storage;

/**
 * Bremse gegen das Durchprobieren von Kennwörtern, je Internetanschluss. Nur Geräte, die sich
 * schon einmal richtig angemeldet haben, zählen einzeln, siehe KnownDevice.
 *
 * Eine Grenze für alle zusammen gibt es mit Absicht nicht: Damit könnte ein Fremder das Personal
 * aussperren. Statt der IP-Adresse steht eine Prüfsumme mit zufälligem Zusatz in der Ablage, und
 * nach einem Tag ist auch sie wieder weg.
 */
final class LoginBrake
{
    private const FILE = 'anmeldeversuche.json';

    /** So viele Fehlversuche bleiben ohne Wartezeit. */
    private const FREE = 5;

    /** Wartezeit nach dem 5., 6., 7. … Fehlversuch (Sekunden); die letzte gilt für alle weiteren */
    private const WAIT = [60, 300, 900, 3600];

    private const FORGET_AFTER = 86_400;

    /** Schutz vor einer Datei, die immer weiter wächst */
    private const MAX = 2000;

    public function __construct(private readonly Storage $storage, private readonly Clock $clock)
    {
    }

    /**
     * Fragt, ob ein Versuch erlaubt ist, und zählt ihn gleich als Fehlversuch. Gezählt wird vor der
     * Prüfung des Kennworts, sonst kämen viele gleichzeitige Anfragen alle durch.
     *
     * @param string $who IP-Adresse oder Nummer eines bekannten Geräts
     * @return int Sekunden, die noch zu warten sind; 0 = erlaubt
     */
    public function enter(string $who): int
    {
        $now = $this->clock->now();
        $wait = 0;
        $this->storage->update(self::FILE, function (?array $file) use ($who, $now, &$wait): array {
            $file = $this->recent($file ?? []) + ['salz' => bin2hex(random_bytes(16))];
            $id = self::id($who, $file['salz']);
            $record = $file['versuche'][$id] ?? ['fehler' => 0, 'frei' => null];
            $wait = max(0, (int) Clock::parse($record['frei'])?->getTimestamp() - $now->getTimestamp());
            if ($wait === 0) {
                $failures = $record['fehler'] + 1;
                $pause = $failures < self::FREE ? 0 : self::WAIT[min($failures - self::FREE, count(self::WAIT) - 1)];
                unset($file['versuche'][$id]);
                $file['versuche'] = [$id => [
                    'fehler' => $failures,
                    'zuletzt' => Clock::iso($now),
                    'frei' => Clock::iso($now->modify("+$pause seconds")),
                ]] + array_slice($file['versuche'], 0, self::MAX - 1, true);
            }
            return $file;
        });
        return $wait;
    }

    /** Das Kennwort war richtig: Die Zählung beginnt von vorn. */
    public function succeed(string $who): void
    {
        $this->storage->tidy(self::FILE, static function (array $file) use ($who): array {
            unset($file['versuche'][self::id($who, $file['salz'] ?? '')]);
            return $file;
        });
    }

    public function cleanUp(): void
    {
        $this->storage->tidy(self::FILE, $this->recent(...));
    }

    private function recent(array $file): array
    {
        return ['versuche' => array_filter($file['versuche'] ?? [], fn (array $record): bool =>
            ($this->clock->age(Clock::parse($record['zuletzt'] ?? null)) ?? INF) < self::FORGET_AFTER)] + $file;
    }

    private static function id(string $who, string $salt): string
    {
        $bytes = @inet_pton($who) ?: $who;
        if (str_starts_with($bytes, str_repeat("\0", 10) . "\xFF\xFF")) {
            $bytes = substr($bytes, 12); // IPv4 in der Schreibweise von IPv6
        }
        // Bei IPv6 bekommt ein Anschluss ganze Netze: Wer die Adresse darin wechselt, bleibt derselbe.
        $network = strlen($bytes) === 16 ? substr($bytes, 0, 6) : $bytes;
        return substr(hash_hmac('sha256', $network, $salt), 0, 16);
    }
}
