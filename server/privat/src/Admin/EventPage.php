<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\House\OwnEvents;
use Infoterminal\Http\HttpError;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** /verwaltung/termine/neu und /verwaltung/termine/<kennung>: einen Termin anlegen, ändern, löschen */
final class EventPage extends Page
{
    private const NEW = 'neu';

    protected function show(Request $request, Session $session): Response
    {
        $key = $this->key($request);
        $draft = $this->sessions->collectDraft($session, $request->path);
        if ($draft !== null) {
            return $this->form($session, new EventForm($draft), $key);
        }
        if ($key === self::NEW) {
            return $this->form($session, new EventForm(['art' => 'einmal', 'kennung' => bin2hex(random_bytes(6))]), $key);
        }
        $entry = OwnEvents::find($this->app->storage->read(OwnEvents::FILE), $key)
            ?? throw new HttpError(404, 'Diesen Termin gibt es nicht');
        return $this->form($session, EventForm::from($entry), $key);
    }

    protected function receive(Request $request, Session $session): Response
    {
        $key = $this->key($request);
        $now = $this->app->clock->now();
        if ($request->field('aktion') === 'loeschen') {
            $this->app->storage->tidy(OwnEvents::FILE, static fn (array $file): array => OwnEvents::without($file, $key));
            return $this->backIfSilent($session, EventsPage::PATH, 'Der Termin ist gelöscht', 'verschwindet er auch dort')
                ?? $this->back($session, EventsPage::PATH, 'Der Termin ist gelöscht.', 'Spätestens in zwei Minuten ist er auch am Terminal verschwunden.');
        }
        $form = new EventForm($request->fields());
        $file = $this->app->storage->read(OwnEvents::FILE);
        $isNew = $key === self::NEW;
        $old = $isNew ? null : OwnEvents::find($file, $key);
        $entry = $form->check($now, $old);
        $id = $isNew ? self::newKey($form->value('kennung'), $file, $entry) : $key;
        $question = match (true) {
            $isNew => $entry !== null && OwnEvents::hasTwin($file, $id, $entry) ? EventForm::TWIN : null,
            $old === null => EventForm::DELETED,
            default => $form->isOutdated(OwnEvents::content($old), $entry) ? EventForm::CHANGED : null,
        };
        if (($question !== null && $form->ask($question)) || $entry === null) {
            return $this->form($session, $form, $key, 422, $question);
        }
        $file = $this->app->storage->update(OwnEvents::FILE, static function (?array $file) use ($id, $entry, $now): array {
            $cancelled = ['faelltAus' => OwnEvents::find($file, $id)['faelltAus'] ?? []];
            return OwnEvents::withoutOld(OwnEvents::with($file, ['id' => $id] + $entry + $cancelled), $now);
        });
        $done = "Der Termin „{$entry['titel']['de']}“ ist gespeichert";
        if (OwnEvents::next(OwnEvents::find($file, $id), $now) === null) {
            return $this->back($session, EventsPage::PATH, "$done.", 'Am Terminal steht er nicht, weil alle übrigen Termine ausfallen.');
        }
        return $this->backIfSilent($session, EventsPage::PATH, $done, 'steht der Termin dort')
            ?? $this->back($session, EventsPage::PATH, "$done.", 'Spätestens in zwei Minuten steht er am Terminal unter „Veranstaltungen“.');
    }

    /**
     * Die Kennung steht schon im leeren Formular: Zweimal auf „Speichern“ getippt ergibt so trotzdem nur einen
     * Termin. Wer mit „Zurück“ zum Formular kommt und einen anderen daraus macht, überschreibt den ersten nicht:
     * Er bekommt eine neue, die sich aus dem Inhalt ergibt, damit auch dabei ein Doppeltipp nur einmal zählt.
     */
    private static function newKey(string $key, ?array $file, ?array $entry): string
    {
        if (!preg_match('/^[0-9a-f]{12}$/D', $key)) {
            return bin2hex(random_bytes(6));
        }
        while (($taken = OwnEvents::find($file, $key)) !== null && OwnEvents::content($taken) !== $entry) {
            $key = substr(hash('sha256', $key . json_encode($entry)), 0, 12);
        }
        return $key;
    }

    /** @param string|null $question eine der Fragen aus EventForm, die über dem Formular steht */
    private function form(Session $session, EventForm $form, string $key, int $status = 200, ?string $question = null): Response
    {
        return $this->page('termin', $session, [
            'title' => $key === self::NEW ? 'Neuer Termin' : 'Termin ändern',
            'active' => 'termine',
            'form' => $form,
            'path' => EventsPage::PATH . "/$key",
            'question' => $question,
        ], $status);
    }

    private function key(Request $request): string
    {
        $key = $request->param('id');
        return preg_match('/^[a-z0-9-]{1,40}$/D', $key) ? $key : throw new HttpError(404, 'Diesen Termin gibt es nicht');
    }
}
