<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use DateTimeImmutable;
use Infoterminal\Clock;
use Infoterminal\House\Notice;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;
use Infoterminal\Words;

/** /verwaltung/: Hinweis des Hauses schreiben, ansehen, löschen */
final class NoticePage extends Page
{
    protected function show(Request $request, Session $session): Response
    {
        $draft = $this->sessions->collectDraft($session, $request->path);
        return $this->form($session, $draft === null
            ? NoticeForm::from($this->app->storage->read(Notice::FILE), $this->app->clock->now())
            : new NoticeForm($draft));
    }

    protected function receive(Request $request, Session $session): Response
    {
        $now = $this->app->clock->now();
        $form = new NoticeForm($request->fields());
        $old = $this->stored($now);
        if ($request->field('aktion') === 'loeschen') {
            if ($old !== null && $form->isOutdated($old, null)) {
                return $this->back($session, LoginPage::START, 'Es ist nichts gelöscht: Am Terminal steht inzwischen ein anderer Hinweis.',
                    'Soll auch dieser weg, tippen Sie noch einmal auf „Hinweis jetzt löschen“.', 'achtung');
            }
            $this->app->storage->delete(Notice::FILE);
            return $this->backIfSilent($session, LoginPage::START, 'Der Hinweis ist gelöscht', 'verschwindet er auch dort')
                ?? $this->back($session, LoginPage::START, 'Der Hinweis ist gelöscht.', 'Spätestens in einer Minute ist er auch am Terminal verschwunden.');
        }
        $isPreview = $request->field('aktion') === 'vorschau';
        $notice = $form->check($now, $isPreview ? null : $old['text'] ?? null);
        $isOutdated = !$isPreview && $old !== null && $form->isOutdated($old, $notice);
        // Vorschau ohne JavaScript: Das Formular kommt mit dem neuen Text zurück, gespeichert wird nichts.
        if (($isOutdated && $form->ask(NoticeForm::CHANGED)) || $notice === null || $isPreview) {
            return $this->form($session, $form, $notice === null || $isOutdated ? 422 : 200, $isOutdated);
        }
        $this->app->storage->write(Notice::FILE, $notice);
        return $this->backIfSilent($session, LoginPage::START, 'Der Hinweis ist gespeichert', 'steht der Hinweis dort')
            ?? $this->back($session, LoginPage::START, 'Der Hinweis steht jetzt am Terminal.', 'Es kann eine Minute dauern, bis er zu sehen ist. '
                . 'Er bleibt dort ' . self::until($notice['bis'], $now) . ' und verschwindet dann von selbst.');
    }

    /** Gespeicherter Hinweis, solange er gilt */
    private function stored(DateTimeImmutable $now): ?array
    {
        $file = $this->app->storage->read(Notice::FILE);
        return Notice::present($file, 'de', $now) === null ? null : $file;
    }

    private function form(Session $session, NoticeForm $form, int $status = 200, bool $isOutdated = false): Response
    {
        $now = $this->app->clock->now();
        $stored = $this->stored($now);
        $current = Notice::present($stored, 'de', $now);
        $end = Clock::parse($current['bis'] ?? null);
        return $this->page('hinweis', $session, [
            'title' => 'Hinweis des Hauses',
            'active' => 'hinweis',
            'form' => $form,
            'isOutdated' => $isOutdated,
            'current' => $current,
            'version' => NoticeForm::version($stored),
            'end' => match (true) {
                $end === null => 'Er bleibt stehen, bis Sie ihn löschen.',
                $end->format('H:i') === '23:59' => 'Er steht dort ' . self::until($end->format('Y-m-d'), $now) . '.',
                default => 'Er steht dort bis ' . Words::moment($end, $now) . '.',
            },
            'ends' => array_map(static fn (string $day): string => Words::date($day, $now), NoticeForm::ends($now)),
        ], $status);
    }

    /** „bis morgen um Mitternacht“ ließe offen, ob morgen noch dazugehört. */
    private static function until(string $day, DateTimeImmutable $now): string
    {
        $name = Words::day($day, $now);
        return $name === 'heute' ? 'heute bis Mitternacht' : "bis einschließlich $name";
    }
}
