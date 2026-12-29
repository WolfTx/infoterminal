<?php

declare(strict_types=1);

namespace Infoterminal\Http;

use Infoterminal\App;

/** Beantwortet einen Pfad der Schnittstelle. Welche Klasse welchen Pfad bedient, steht in Routes. */
interface Handler
{
    public function __construct(App $app);

    /** @throws HttpError */
    public function handle(Request $request): Response;
}
