<?php

declare(strict_types=1);

// Einstieg der Schnittstelle /api/…. Alles Weitere liegt in privat/, außerhalb des DocumentRoot.
require __DIR__ . '/../../privat/pfade.php';

Infoterminal\App::run();
