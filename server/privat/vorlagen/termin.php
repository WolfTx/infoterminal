<?php
use Infoterminal\Admin\EventForm;
use Infoterminal\Words;

$field = require __DIR__ . '/felder.php';
$choose = require __DIR__ . '/auswahl.php';
$name = static fn (string $lang): array => ['lang' => $lang, 'data-hoechstens' => EventForm::MAX_TITLE, 'required' => $lang === 'de'];
$text = static fn (string $lang): array => ['lang' => $lang, 'data-hoechstens' => EventForm::MAX_TEXT, 'rows' => 4];
$foreign = ['titel_it', 'text_it', 'titel_en', 'text_en'];
$questions = [
    EventForm::DELETED => ['Dieser Termin wurde inzwischen gelöscht.', 'Wollen Sie ihn neu anlegen, speichern Sie noch einmal.'],
    EventForm::CHANGED => ['Dieser Termin wurde inzwischen geändert.', 'Speichern Sie noch einmal, gilt, was hier steht.'],
    EventForm::TWIN => ['Genau diesen Termin gibt es schon.', 'Wollen Sie ihn ein zweites Mal anlegen, speichern Sie noch einmal.'],
];
$isTranslated = implode('', array_map($form->value(...), $foreign)) !== '' || array_intersect_key($form->errors, array_flip($foreign)) !== [];
?>
<h1><?= $e($title) ?></h1>
<form class="karte schreiben" method="post" action="<?= $e($path) ?>" novalidate>
  <?php if ($question !== null): ?>
  <p class="meldung meldung-achtung" role="alert"><strong><?= $questions[$question][0] ?></strong> <?= $questions[$question][1] ?><?php if ($question === EventForm::CHANGED): ?> <a href="<?= $e($path) ?>">Die andere Fassung öffnen</a><?php endif ?></p>
  <?php endif ?>
  <?php if ($form->errors !== []): ?>
  <p class="meldung meldung-fehler" role="alert"><strong>Es ist noch nichts gespeichert.</strong> Bitte sehen Sie sich die rot markierten Stellen an.</p>
  <?php endif ?>
  <?php $field('titel_de', 'Name des Termins', 'Zum Beispiel: Grillabend', $name('de')) ?>
  <?php $choose('art', 'Wie oft findet er statt?', ['einmal' => 'Einmal', 'woche' => 'Jede Woche', 'tag' => 'Jeden Tag'], 'dreier') ?>
  <?php $choose('wochentage', 'An welchen Wochentagen?', Words::WEEKDAYS, 'wochentage nur-woche', true) ?>
  <div class="paar">
    <?php $field('datum', ['einmal' => 'Tag', 'reihe' => 'Erster Tag (freiwillig)'], ['einmal' => 'Bei mehreren Tagen der erste', 'reihe' => 'Leer = ab heute'], ['type' => 'date']) ?>
    <?php $field('bis_datum', 'Letzter Tag (freiwillig)', ['einmal' => 'Nur bei mehreren Tagen. Die Uhrzeit gilt für jeden dieser Tage.', 'reihe' => 'Leer = bis Sie ihn löschen'], ['type' => 'date']) ?>
  </div>
  <div class="paar uhrzeit">
    <?php $field('von', 'Beginn (freiwillig)', 'Leer = ganztägig', ['type' => 'time']) ?>
    <?php $field('bis', 'Ende (freiwillig)', 'Leer = Ende offen', ['type' => 'time']) ?>
  </div>
  <?php $field('ort', 'Ort (freiwillig)', 'Zum Beispiel: Terrasse', ['data-hoechstens' => EventForm::MAX_PLACE]) ?>
  <?php $field('text_de', 'Kurze Beschreibung (freiwillig)', 'Was Gäste wissen sollten, zum Beispiel Preis und Anmeldung', $text('de')) ?>

  <details class="mehr"<?= $isTranslated ? ' open' : '' ?>>
    <summary>Auch auf Italienisch und Englisch (freiwillig)</summary>
    <p class="erklaerung">Bleibt ein Feld leer, sehen diese Gäste den deutschen Text. Fehlt die Beschreibung, steht dabei, dass es sie nur auf Deutsch gibt.</p>
    <?php $field('titel_it', 'Name auf Italienisch', '', $name('it')) ?>
    <?php $field('text_it', 'Beschreibung auf Italienisch', '', $text('it')) ?>
    <?php $field('titel_en', 'Name auf Englisch', '', $name('en')) ?>
    <?php $field('text_en', 'Beschreibung auf Englisch', '', $text('en')) ?>
  </details>

  <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
  <input type="hidden" name="kennung" value="<?= $e($form->value('kennung')) ?>">
  <input type="hidden" name="stand" value="<?= $e($form->value('stand')) ?>">
  <input type="hidden" name="gefragt" value="<?= $e(implode(' ', $form->asked)) ?>">
  <p class="knoepfe">
    <button type="submit" class="haupt" name="aktion" value="speichern">Termin speichern</button>
    <a class="knopf" href="/verwaltung/termine">Abbrechen</a>
  </p>
</form>
