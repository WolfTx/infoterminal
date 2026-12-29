<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\App;
use Infoterminal\Clock;

/**
 * Wer ist angemeldet?
 *
 * Eigene Ablage statt der Sitzungen von PHP: Deren Dateien räumt der Webspace nach eigener Frist
 * weg, oft schon nach 24 Minuten. Im Cookie steht ein zufälliges Kennzeichen, in der Ablage nur
 * dessen Prüfsumme; wer die Datei liest, kann sich damit nicht anmelden.
 */
final class Sessions
{
    public const COOKIE = 'verwaltung';

    private const FILE = 'sitzungen.json';
    private const HOURS = 8;

    /** Schutz vor einer Datei, die immer weiter wächst. So viele Geräte gibt es an keiner Rezeption. */
    private const MAX = 100;

    public function __construct(private readonly App $app)
    {
    }

    /** @return string Kennzeichen für das Cookie */
    public function open(string $role): string
    {
        $cookie = bin2hex(random_bytes(32));
        $this->app->storage->update(self::FILE, fn (?array $file): array => [
            self::id($cookie) => [
                'rolle' => $role,
                'bis' => Clock::iso($this->app->clock->now()->modify('+' . self::HOURS . ' hours')),
                'kennwort' => $this->passwordMark($role),
            ],
        ] + array_slice($this->valid($file ?? []), 0, self::MAX - 1, true));
        return $cookie;
    }

    public function find(string $cookie): ?Session
    {
        $id = self::id($cookie);
        $record = $cookie === '' ? null : $this->valid($this->app->storage->read(self::FILE) ?? [])[$id] ?? null;
        return $record === null ? null : new Session($id, $record['rolle'], Clock::parse($record['bis']), self::token($cookie));
    }

    public function close(string $cookie): void
    {
        $this->app->storage->tidy(self::FILE, static fn (array $file): array => array_diff_key($file, [self::id($cookie) => 0]));
    }

    /** Lässt sich auch dann noch bilden, wenn die Anmeldung schon abgelaufen ist. */
    public static function token(string $cookie): string
    {
        return hash_hmac('sha256', 'Formular', $cookie);
    }

    /** Legt etwas für die nächste Seite zurück, z. B. die Bestätigung nach dem Speichern. */
    public function leave(string $id, string $key, array $value): void
    {
        $this->app->storage->tidy(self::FILE, static function (array $file) use ($id, $key, $value): array {
            if (isset($file[$id])) {
                $file[$id][$key] = $value;
            }
            return $file;
        });
    }

    /**
     * Hebt Eingaben auf, die nicht gespeichert werden konnten.
     *
     * @param array<string, mixed> $fields Felder des Formulars
     */
    public function leaveDraft(string $id, string $path, array $fields): void
    {
        $this->leave($id, 'entwurf', ['pfad' => rtrim($path, '/'), 'felder' => $fields]);
    }

    /** @return array<string, mixed>|null aufgehobene Eingaben für die Seite $path */
    public function collectDraft(Session $session, string $path): ?array
    {
        $draft = $this->collect($session, 'entwurf');
        return ($draft['pfad'] ?? null) === rtrim($path, '/') ? $draft['felder'] : null;
    }

    /** Holt Zurückgelegtes genau einmal ab. */
    public function collect(Session $session, string $key): ?array
    {
        $value = $this->app->storage->read(self::FILE)[$session->id][$key] ?? null;
        if ($value !== null) {
            $this->app->storage->tidy(self::FILE, static function (array $file) use ($session, $key): array {
                unset($file[$session->id][$key]);
                return $file;
            });
        }
        return $value;
    }

    public function cleanUp(): void
    {
        $this->app->storage->tidy(self::FILE, $this->valid(...));
    }

    public static function id(string $cookie): string
    {
        return hash('sha256', $cookie);
    }

    /** @return array<string, array> Anmeldungen, die noch gelten */
    private function valid(array $file): array
    {
        $now = $this->app->clock->now();
        return array_filter($file, fn (array $record): bool => Clock::parse($record['bis'] ?? null) > $now
            // Mit einem neuen Kennwort enden alle Anmeldungen, die noch das alte benutzt haben.
            && ($record['kennwort'] ?? null) === $this->passwordMark($record['rolle'] ?? ''));
    }

    private function passwordMark(string $role): string
    {
        return substr(hash('sha256', $this->app->settings()->secret($role . '_kennwort')), 0, 16);
    }
}
