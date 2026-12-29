<?php
/**
 * Gibt eine Funktion zurück, die ein Feld des Formulars $form ausgibt: Beschriftung, Erklärung,
 * Fehlertext und Eingabe, für Vorlesegeräte miteinander verknüpft.
 *
 *   $field = require __DIR__ . '/felder.php';
 *   $field('titel_de', 'Name des Termins', 'Zum Beispiel: Grillabend', ['required' => true]);
 *
 * Beschriftung und Erklärung dürfen je Auswahl verschieden sein: ['einmal' => 'Tag', 'reihe' => 'Erster Tag'];
 * welche zu sehen ist, entscheidet das Stylesheet. $attributes kommen in das Eingabefeld, 'rows' macht
 * daraus eines mit mehreren Zeilen.
 */
return static function (string $name, string|array $label, string|array $hint = '', array $attributes = []) use ($e, $form): void {
    $error = $form->errors[$name] ?? null;
    $write = static fn (string|array $text): string => is_string($text)
        ? $e($text)
        : implode(' ', array_map(static fn (string $case, string $part): string => "<span class=\"bei-$case\">{$e($part)}</span>", array_keys($text), $text));
    $attributes += [
        'id' => $name,
        'name' => $name,
        'aria-describedby' => trim(($hint === '' ? '' : "$name-erklaerung ") . ($error === null ? '' : "$name-fehler")) ?: false,
        'aria-invalid' => $error === null ? false : 'true',
    ];
    $html = '';
    foreach ($attributes as $key => $value) {
        $html .= match ($value) {
            false => '',
            true => " $key",
            default => " $key=\"{$e($value)}\"",
        };
    }
    ?>
    <div class="feld<?= $error === null ? '' : ' mit-fehler' ?>">
      <label for="<?= $name ?>"><?= $write($label) ?></label>
      <?php if ($hint !== ''): ?><p class="erklaerung" id="<?= $name ?>-erklaerung"><?= $write($hint) ?></p><?php endif ?>
      <?php if ($error !== null): ?><p class="fehlertext" id="<?= $name ?>-fehler"><?= $e($error) ?></p><?php endif ?>
      <?php if (isset($attributes['rows'])): ?>
      <textarea<?= $html ?>><?= "\n" . $e($form->value($name)) ?></textarea>
      <?php else: ?>
      <input value="<?= $e($form->value($name)) ?>"<?= $html ?>>
      <?php endif ?>
    </div>
    <?php
};
