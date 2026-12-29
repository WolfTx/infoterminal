<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use DateTimeImmutable;

/** Eine Anmeldung in der Verwaltung. */
final class Session
{
    public const STAFF = 'verwaltung';
    public const STATUS = 'status';

    /** @param string $token Nachweis, dass ein Formular von hier stammt (Schutz vor CSRF) */
    public function __construct(
        public readonly string $id,
        public readonly string $role,
        public readonly DateTimeImmutable $until,
        public readonly string $token,
    ) {
    }

    /** Das Kennwort für den Status öffnet auch das Formular, umgekehrt nicht. */
    public function mayOpen(string $role): bool
    {
        return $role === self::STAFF || $this->role === self::STATUS;
    }
}
