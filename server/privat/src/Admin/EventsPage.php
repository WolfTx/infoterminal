<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\House\OwnEvents;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Text;
use Infoterminal\Words;

/** /verwaltung/termine: was das Haus selbst anbietet, die nächsten zuerst; einen Tag einer Reihe absagen */
final class EventsPage extends Page
{
    public const PATH = '/verwaltung/termine';

    protected function show(Request $request, Session $session): Response
    {
        $now = $this->app->clock->now();
        $coming = $past = [];
        foreach (array_filter($this->app->storage->read(OwnEvents::FILE) ?? [], 'is_array') as $entry) {
            $next = OwnEvents::next($entry, $now);
            $cancelled = OwnEvents::cancelled($entry, $now);
            $event = [
                'key' => OwnEvents::key($entry),
                'name' => self::name($entry),
                'when' => OwnEvents::describe($entry, $now),
                'place' => Text::line($entry['ort'] ?? null),
                // Bei einer Reihe interessiert, wann sie das nächste Mal an der Reihe ist.
                'next' => OwnEvents::isSeries($entry) ? $next['datum'] ?? null : null,
                'cancelled' => $cancelled,
                'order' => ($next['datum'] ?? $cancelled[0] ?? '') . ($next['von'] ?? ''),
            ];
            // Fallen alle übrigen Tage aus, soll sich das noch zurücknehmen lassen.
            $next === null && $cancelled === [] ? $past[] = $event : $coming[] = $event;
        }
        usort($coming, static fn (array $a, array $b): int => $a['order'] <=> $b['order']);
        return $this->page('termine', $session, [
            'title' => 'Eigene Termine',
            'active' => 'termine',
            'coming' => $coming,
            'past' => $past,
            'keepDays' => OwnEvents::KEEP_DAYS,
        ]);
    }

    /** Ein Tag einer Reihe fällt aus oder doch nicht. Welcher, sagt das Formular: Wer doppelt tippt, sagt so nicht auch den nächsten ab. */
    protected function receive(Request $request, Session $session): Response
    {
        $takesPlace = ['absagen' => false, 'zuruecknehmen' => true][$request->field('aktion')] ?? null;
        if ($takesPlace === null) {
            return $this->show($request, $session);
        }
        $now = $this->app->clock->now();
        $key = $request->field('termin');
        $day = $request->field('tag');
        $this->app->storage->tidy(OwnEvents::FILE, static function (array $file) use ($key, $day, $takesPlace, $now): array {
            $entry = OwnEvents::find($file, $key);
            return $entry === null ? $file
                : OwnEvents::withoutOld(OwnEvents::with($file, ['id' => $key] + OwnEvents::withDay($entry, $day, $takesPlace, $now)), $now);
        });
        $entry = OwnEvents::find($this->app->storage->read(OwnEvents::FILE), $key);
        if ($entry === null || !OwnEvents::includes($entry, $day, $now)) {
            return $this->back($session, self::PATH, 'Diesen Termin gibt es nicht mehr, es ist nichts geändert.',
                'Er ist vorbei, oder jemand hat ihn inzwischen geändert oder gelöscht.', 'achtung');
        }
        $done = '„' . self::name($entry) . '“ ' . ($takesPlace ? 'findet am ' : 'fällt am ') . Words::date($day, $now) . ($takesPlace ? ' doch statt' : ' aus');
        return $this->backIfSilent($session, self::PATH, $done, $takesPlace ? 'steht dieser Tag wieder dort' : 'verschwindet dieser Tag auch dort')
            ?? $this->back($session, self::PATH, "$done.", $takesPlace
                ? 'Spätestens in zwei Minuten steht dieser Tag wieder am Terminal.'
                : 'Spätestens in zwei Minuten ist dieser Tag auch am Terminal verschwunden.');
    }

    private static function name(array $entry): string
    {
        return Text::pick($entry['titel'] ?? null, 'de')[0] ?? 'Ohne Namen';
    }
}
