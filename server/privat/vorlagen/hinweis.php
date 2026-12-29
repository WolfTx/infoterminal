<?php
use Infoterminal\Admin\NoticeForm;

$field = require __DIR__ . '/felder.php';
$choose = require __DIR__ . '/auswahl.php';
$text = static fn (string $lang): array => ['lang' => $lang, 'data-hoechstens' => NoticeForm::MAX, 'rows' => 4, 'required' => $lang === 'de'];
$isTranslated = $form->value('text_it') . $form->value('text_en') !== '' || isset($form->errors['text_it']) || isset($form->errors['text_en']);
/** So heißt der Hinweis am Terminal in der jeweiligen Sprache. */
$headings = ['de' => 'Hinweis des Hauses', 'it' => 'Avviso dell’hotel', 'en' => 'A note from the hotel'];
?>
<h1>Hinweis des Hauses</h1>
<p class="einleitung">Er steht auf der Startseite des Terminals und bei Gästen, die das Terminal am Handy öffnen. Zum Beispiel: „Heute kein Abendessen“.</p>

<?php if ($current !== null): ?>
<section class="karte jetzt" aria-labelledby="jetzt">
  <h2 id="jetzt">Das steht gerade am Terminal</h2>
  <div class="bildschirm">
    <div class="zettel">
      <h3><?= $headings['de'] ?></h3>
      <p lang="<?= $e($current['textSprache']) ?>"><?= $e($current['text']) ?></p>
    </div>
  </div>
  <form method="post" action="/verwaltung/">
    <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
    <input type="hidden" name="stand" value="<?= $e($version) ?>">
    <p><?= $e($end) ?></p>
    <p class="knoepfe"><button type="submit" class="loeschen" name="aktion" value="loeschen">Hinweis jetzt löschen</button></p>
  </form>
</section>
<?php endif ?>

<form class="karte schreiben mit-vorschau" method="post" action="/verwaltung/" novalidate>
  <div class="eingaben">
    <h2><?= $current === null ? 'Neuen Hinweis schreiben' : 'Hinweis ändern' ?></h2>
    <?php if ($isOutdated): ?>
    <p class="meldung meldung-achtung" role="alert"><strong>Am Terminal steht inzwischen ein anderer Hinweis.</strong> Speichern Sie noch einmal, ersetzt ihn dieser hier.</p>
    <?php endif ?>
    <?php if ($form->errors !== []): ?>
    <p class="meldung meldung-fehler" role="alert"><strong>Es ist noch nichts gespeichert.</strong> Bitte sehen Sie sich die rot markierten Stellen an.</p>
    <?php endif ?>
    <?php $field('text_de', 'Text auf Deutsch', 'Höchstens ' . NoticeForm::MAX . ' Zeichen. Je kürzer, desto eher lesen ihn die Gäste im Vorbeigehen.', $text('de')) ?>
    <details class="mehr"<?= $isTranslated ? ' open' : '' ?>>
      <summary>Auch auf Italienisch und Englisch (freiwillig)</summary>
      <p class="erklaerung">Bleibt ein Feld leer, sehen diese Gäste den deutschen Text. Daneben steht, dass es ihn nur auf Deutsch gibt.</p>
      <?php $field('text_it', 'Text auf Italienisch', '', $text('it')) ?>
      <?php $field('text_en', 'Text auf Englisch', '', $text('en')) ?>
    </details>
    <?php $choose('dauer', 'Wie lange soll er stehen?', [
        'heute' => ['Nur heute', $ends['heute']],
        'morgen' => ['Bis morgen', $ends['morgen']],
        'woche' => ['Eine Woche', "bis $ends[woche]"],
        'datum' => 'Bis zu einem bestimmten Tag',
    ]) ?>
    <div class="nur-datum">
      <?php $field('datum', 'Letzter Tag', '', ['type' => 'date', 'min' => $now->format('Y-m-d')]) ?>
    </div>
  </div>

  <div class="vorschau" id="vorschau">
    <h3>So sieht er am Terminal aus</h3>
    <div class="bildschirm">
      <?php foreach ($headings as $lang => $heading): $value = trim($form->value("text_$lang")); ?>
      <div class="zettel" lang="<?= $lang ?>" data-vorschau="text_<?= $lang ?>"<?= $lang !== 'de' && $value === '' ? ' hidden' : '' ?>>
        <h4><?= $heading ?></h4>
        <p><?= $value === '' ? 'Hier erscheint Ihr Text.' : $e($value) ?></p>
      </div>
      <?php endforeach ?>
    </div>
  </div>

  <p class="knoepfe">
    <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
    <input type="hidden" name="gefragt" value="<?= $e(implode(' ', $form->asked)) ?>">
    <input type="hidden" name="stand" value="<?= $e($form->value('stand')) ?>">
    <button type="submit" class="haupt" name="aktion" value="speichern">Am Terminal anzeigen</button>
    <button type="submit" name="aktion" value="vorschau" formaction="/verwaltung/#vorschau" data-ohne-skript>Nur Vorschau ansehen</button>
  </p>
</form>
