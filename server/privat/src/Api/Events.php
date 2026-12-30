<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use Infoterminal\App;
use Infoterminal\House\OwnEvents;
use Infoterminal\Http\Handler;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Live\LiveState;
use Infoterminal\Source\Catalog;
use Infoterminal\Source\RegionEvents;

/** GET /api/veranstaltungen: Region und eigene Termine des Hauses, nach dem nächsten Termin (Live<Veranstaltung[]>). */
final class Events implements Handler
{
    private const MAX_DATES = 12;

    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        [$events, $state] = $this->load($lang);
        $credits = [(new RegionEvents())->credit($lang)];
        return $state->data === null && $events === []
            ? Response::live(null, null, true, $credits)
            : Response::live($events, $state->fetched, $state->stale, $credits);
    }

    /** @return array{list<array>, LiveState} Veranstaltungen nach dem nächsten Termin, und wie alt die der Region sind */
    public function load(string $lang): array
    {
        $now = $this->app->clock->now();
        $catalog = new Catalog($this->app);
        $source = $catalog->events();
        $state = $this->app->live()->load($source)[$source->name()];
        // Eigene Termine liegen nicht im Zwischenspeicher: Was das Haus einträgt, gilt sofort,
        // auch wenn der Open Data Hub nicht antwortet.
        $own = OwnEvents::present($this->app->storage->read(OwnEvents::FILE), $lang, $now, self::MAX_DATES);
        $region = $state->data === null ? [] : $source->present($state->data, $lang, $now, self::MAX_DATES, $catalog->places());
        $events = [...$own, ...$region];
        // Ganztägiges vor den Uhrzeiten; bei Gleichstand bleibt die Reihenfolge, Haus zuerst.
        usort($events, static fn (array $a, array $b): int => self::order($a) <=> self::order($b));
        return [$events, $state];
    }

    /** @return array{string, string} */
    private static function order(array $event): array
    {
        return [$event['termine'][0]['datum'], $event['termine'][0]['von'] ?? ''];
    }
}
