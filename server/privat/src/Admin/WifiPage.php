<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\Device\Hotspot;
use Infoterminal\House\Wifi;
use Infoterminal\Http\Request;
use Infoterminal\Http\Response;

/** /verwaltung/wlan: Zugangsdaten des Gäste-WLANs für den Bildschirm in der Halle eintragen oder wegnehmen */
final class WifiPage extends Page
{
    private const PATH = '/verwaltung/wlan';

    protected function show(Request $request, Session $session): Response
    {
        $draft = $this->sessions->collectDraft($session, $request->path);
        return $this->form($session, $draft === null ? WifiForm::from($this->app->storage->read(Wifi::FILE)) : new WifiForm($draft));
    }

    protected function receive(Request $request, Session $session): Response
    {
        $hotspot = (new Hotspot($this->app))->wifi();
        if ($request->field('aktion') === 'loeschen') {
            $this->app->storage->delete(Wifi::FILE);
            return $this->backIfSilent($session, self::PATH, 'Die Zugangsdaten sind gelöscht', 'verschwinden sie auch dort')
                ?? $this->back($session, self::PATH, 'Die Zugangsdaten sind gelöscht.', $hotspot === null
                    ? 'Wer jetzt am Terminal „Unser Haus & Zimmer“ öffnet, liest dort nur noch, dass es das Passwort an der Rezeption gibt.'
                    : 'Am Terminal steht im Moment das Vorführ-WLAN.');
        }
        $form = new WifiForm($request->fields());
        $wifi = $form->check();
        if ($wifi === null) {
            return $this->form($session, $form, 422);
        }
        $this->app->storage->write(Wifi::FILE, $wifi);
        return $this->backIfSilent($session, self::PATH, 'Das WLAN ist gespeichert', 'steht das WLAN dort')
            ?? $this->back($session, self::PATH, 'Das WLAN ist gespeichert.', $hotspot === null
                ? 'Bitte prüfen Sie es gleich: Öffnen Sie am Terminal „Unser Haus & Zimmer“, WLAN, scannen Sie den Code '
                    . 'mit Ihrem Handy, und verbinden Sie sich.'
                : 'Am Terminal steht im Moment noch das Vorführ-WLAN. Sobald es ausgeschaltet ist, steht dort dieses.');
    }

    private function form(Session $session, WifiForm $form, int $status = 200): Response
    {
        return $this->page('wlan', $session, [
            'title' => 'WLAN der Gäste',
            'active' => 'wlan',
            'form' => $form,
            'own' => Wifi::present($this->app->storage->read(Wifi::FILE)),
            'hotspot' => (new Hotspot($this->app))->wifi(),
        ], $status);
    }
}
