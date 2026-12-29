<?php

declare(strict_types=1);

namespace Infoterminal\Api;

use DateTimeImmutable;
use Infoterminal\App;
use Infoterminal\CalendarFile;
use Infoterminal\Clock;
use Infoterminal\Http\Handler;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\PublicAddress;

/**
 * GET /api/kalender?id=…&tag=…: eine Veranstaltung an diesem Tag, als Datei für den Kalender des Handys.
 *
 * Die Handyseite öffnet das als gewöhnlichen Link. Es gibt nur, was auch in /api/veranstaltungen steht.
 */
final class Calendar implements Handler
{
    /** Läuft etwas so viele Tage durch, kommt nur der gewählte in den Kalender. Der Weihnachtsmarkt läge sonst als Balken über dem ganzen Monat. */
    private const LONG = 7;

    private const WORDS = [
        'de' => ['datei' => 'termin', 'treffpunkt' => 'Treffpunkt', 'anmeldung' => 'Anmeldung', 'preis' => 'Preis', 'schluss' => 'Letzter Tag', 'datum' => 'j.n.Y'],
        'it' => ['datei' => 'evento', 'treffpunkt' => 'Punto di ritrovo', 'anmeldung' => 'Iscrizione', 'preis' => 'Prezzo', 'schluss' => 'Ultimo giorno', 'datum' => 'j/n/Y'],
        'en' => ['datei' => 'event', 'treffpunkt' => 'Meeting point', 'anmeldung' => 'Booking', 'preis' => 'Price', 'schluss' => 'Last day', 'datum' => 'j F Y'],
    ];

    public function __construct(private readonly App $app)
    {
    }

    public function handle(Request $request): Response
    {
        $lang = $request->lang();
        $day = Clock::day($request->query('tag'));
        [$events] = (new Events($this->app))->load($lang);
        $event = array_column($events, null, 'id')[$request->query('id')] ?? null;
        // Findet sie an dem Tag zweimal statt, stehen beide Zeiten in der Datei; der Link nennt keine.
        $dates = array_filter(
            $event['termine'] ?? [],
            static fn (array $date): bool => $date['datum'] <= $day && ($date['bisDatum'] ?? $date['datum']) >= $day,
        );
        if ($day === null || $dates === []) {
            throw new HttpError(404, 'Diesen Termin gibt es hier nicht');
        }
        $page = PublicAddress::of($this->app, $request->port) . "/$lang/veranstaltungen/";
        $house = $this->app->built('inhalte-server.json')['haus'];
        $entries = array_map(static fn (array $date): array => self::entry($event, $date, $day, $lang, $page, "$house[name], $house[anschrift]"), $dates);
        return new Response(200, CalendarFile::of(array_values($entries), $this->app->clock->now(), $house['domain']), [
            'Content-Type' => 'text/calendar; charset=utf-8',
            'Content-Disposition' => 'inline; filename="' . self::WORDS[$lang]['datei'] . "-$day.ics\"",
            'Cache-Control' => 'no-store',
            'X-Content-Type-Options' => 'nosniff',
        ]);
    }

    /**
     * @param string $house Name und Anschrift des Hauses; dort finden die eigenen Termine statt
     * @return array Eintrag für CalendarFile
     */
    private static function entry(array $event, array $date, string $day, string $lang, string $page, string $house): array
    {
        if ($date['bisDatum'] !== null && Clock::shiftDay($date['datum'], self::LONG) <= $date['bisDatum']) {
            $date = ['datum' => $day, 'bisDatum' => null] + $date;
        }
        // Wie occurrenceId in web/src/lib/events/agenda.ts; so führt die Adresse zu genau diesem Termin.
        $id = implode('_', array_filter([$event['id'], $date['datum'], str_replace(':', '', $date['von'] ?? '')]));
        $words = self::WORDS[$lang];
        $text = [$event['kurz'] ?? implode("\n", $event['absaetze'])];
        $last = $event['reihe']['bis'] ?? '';
        if ($last > ($date['bisDatum'] ?? $date['datum'])) {
            $text[] = "$words[schluss]: " . (new DateTimeImmutable($last))->format($words['datum']);
        }
        foreach (['treffpunkt', 'anmeldung', 'preis'] as $field) {
            $text[] = $event[$field] === null ? '' : "$words[$field]: $event[$field]";
        }
        return [
            'id' => $id,
            'titel' => $event['titel'],
            'termin' => $date,
            'text' => implode("\n", array_filter([...$text, $page . $id])),
            'ort' => implode(', ', array_filter([$event['ort'], $event['gemeinde'], $event['herkunft'] === 'haus' ? $house : null])),
            'url' => $page . $id,
            'lat' => $event['lat'],
            'lon' => $event['lon'],
        ];
    }
}
