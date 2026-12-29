<?php
/**
 * Gibt eine Funktion zurück, die eine Gruppe zum Antippen ausgibt, passend zum Formular $form.
 *
 *   $choose = require __DIR__ . '/auswahl.php';
 *   $choose('art', 'Wie oft findet er statt?', ['einmal' => 'Einmal', 'tag' => 'Jeden Tag']);
 *
 * Eine Möglichkeit ist ein Text oder ['Text', 'kleiner Zusatz'].
 */
return static function (string $name, string $legend, array $choices, string $class = '', bool $isMultiple = false) use ($e, $form): void {
    $error = $form->errors[$name] ?? null;
    ?>
    <fieldset class="feld <?= $class ?><?= $error === null ? '' : ' mit-fehler' ?>">
      <legend><?= $e($legend) ?></legend>
      <?php if ($error !== null): ?><p class="fehlertext"><?= $e($error) ?></p><?php endif ?>
      <div class="auswahl">
        <?php foreach ($choices as $value => $choice): [$label, $detail] = (array) $choice + ['', '']; ?>
        <label>
          <input type="<?= $isMultiple ? 'checkbox' : 'radio' ?>" name="<?= $name . ($isMultiple ? '[]' : '') ?>" value="<?= $value ?>"<?= $form->has($name, (string) $value) ? ' checked' : '' ?>>
          <span><?= $e($label) ?><?php if ($detail !== ''): ?> <small><?= $e($detail) ?></small><?php endif ?></span>
        </label>
        <?php endforeach ?>
      </div>
    </fieldset>
    <?php
};
