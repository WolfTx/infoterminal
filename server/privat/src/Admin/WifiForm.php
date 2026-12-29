<?php

declare(strict_types=1);

namespace Infoterminal\Admin;

use Infoterminal\House\Wifi;

/** Formular „WLAN der Gäste“ */
final class WifiForm extends Form
{
    /** Füllt das Formular mit dem WLAN, das eingetragen ist; ohne eines ist nur der übliche Fall gewählt. */
    public static function from(?array $file): self
    {
        return new self(Wifi::present($file) ?? ['art' => 'WPA']);
    }

    /** @return array{name: string, passwort: string, art: string}|null Inhalt von wlan.json; null = Fehler stehen in $errors */
    public function check(): ?array
    {
        // Leerraum am Rand kommt beim Einfügen mit, und im Feld sieht ihn niemand. Dazwischen gehört er dazu.
        $name = trim($this->value('name'));
        $password = trim($this->value('passwort'));
        $kind = $this->value('art');
        if ($name === '') {
            $this->errors['name'] = 'Bitte geben Sie den Namen des WLANs an, so wie er am Handy in der Liste steht.';
        } elseif (strlen($name) > Wifi::MAX_NAME) {
            $this->errors['name'] = 'So lang kann der Name eines WLANs nicht sein. Es sind höchstens ' . Wifi::MAX_NAME . ' Zeichen, Umlaute zählen doppelt.';
        }
        $length = mb_strlen($password);
        if ($kind === 'offen') {
            $password = '';
        } elseif ($kind !== 'WPA') {
            $this->errors['art'] = 'Bitte wählen Sie, ob das WLAN ein Passwort hat.';
        } elseif ($password === '') {
            $this->errors['passwort'] = 'Bitte geben Sie das Passwort an. Hat das WLAN keines, wählen Sie oben „Nein“.';
        } elseif ($length < Wifi::MIN_PASSWORD) {
            $this->errors['passwort'] = "Das sind nur $length Zeichen. Ein WLAN-Passwort hat mindestens " . Wifi::MIN_PASSWORD . '.';
        } elseif ($length > Wifi::MAX_PASSWORD) {
            $this->errors['passwort'] = "Das sind $length Zeichen. Ein WLAN-Passwort hat höchstens " . Wifi::MAX_PASSWORD . '.';
        } elseif (!Wifi::isPassword($password)) {
            $this->errors['passwort'] = 'Umlaute und Zeichen wie ß oder € gibt es in einem WLAN-Passwort nicht. Bitte sehen Sie noch einmal nach.';
        }
        return $this->errors === [] ? ['name' => $name, 'passwort' => $password, 'art' => $kind] : null;
    }
}
