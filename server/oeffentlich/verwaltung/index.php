<?php

declare(strict_types=1);

// Einstieg der Verwaltung /verwaltung/…. Alles Weitere liegt in privat/, außerhalb des DocumentRoot.
require __DIR__ . '/../../privat/pfade.php';

Infoterminal\App::run();
