<?php
$field = require __DIR__ . '/felder.php';
$choose = require __DIR__ . '/auswahl.php';
/** Die Tastatur am Handy soll nichts verbessern, und kein Browser soll die Eingabe zum Prüfen verschicken. */
$exact = ['class' => 'genau', 'autocomplete' => 'off', 'autocapitalize' => 'none', 'autocorrect' => 'off', 'spellcheck' => 'false'];
$shown = $hotspot ?? $own;
?>
<h1>WLAN der Gäste</h1>
<p class="einleitung">Name und Passwort stehen am Terminal unter „Unser Haus &amp; Zimmer“, WLAN, mit einem Code zum Scannen. Auf den Seiten für das Handy erscheinen sie nie.</p>

<?php if ($shown !== null): ?>
<section class="karte jetzt" aria-labelledby="jetzt">
  <h2 id="jetzt">Das steht gerade am Terminal</h2>
  <div class="bildschirm">
    <dl class="zugang">
      <div><dt>Netz</dt><dd class="genau"><?= $e($shown['name']) ?></dd></div>
      <?php if ($shown['art'] === 'WPA'): ?>
      <div><dt>Passwort</dt><dd class="genau"><?= $e($shown['passwort']) ?></dd></div>
      <?php endif ?>
    </dl>
  </div>
  <form method="post" action="/verwaltung/wlan">
    <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
    <?php if ($hotspot !== null): ?>
    <p><strong>Das ist das Vorführ-WLAN</strong>, das dieses Gerät selbst aufgebaut hat. Solange es läuft, geht es vor.
      <?php if ($own !== null): ?>Danach steht hier wieder „<?= $e($own['name']) ?>“.<?php else: ?>Danach steht hier das WLAN, das Sie unten eintragen.<?php endif ?></p>
    <?php elseif ($own['art'] === 'offen'): ?>
    <p>Das WLAN ist offen, es braucht kein Passwort.</p>
    <?php endif ?>
    <?php if ($own !== null): ?>
    <p class="knoepfe"><button type="submit" class="loeschen" name="aktion" value="loeschen"><?= $hotspot === null ? 'Vom Bildschirm nehmen' : "„{$e($own['name'])}“ löschen" ?></button></p>
    <?php endif ?>
  </form>
</section>
<?php endif ?>

<form class="karte schreiben" method="post" action="/verwaltung/wlan" novalidate>
  <h2><?= $own === null ? 'WLAN eintragen' : 'Zugangsdaten ändern' ?></h2>
  <?php if ($form->errors !== []): ?>
  <p class="meldung meldung-fehler" role="alert"><strong>Es ist noch nichts gespeichert.</strong> Bitte sehen Sie sich die rot markierten Stellen an.</p>
  <?php endif ?>
  <?php $field('name', 'Name des WLANs', 'Genau so, wie er am Handy in der Liste steht, auch Groß- und Kleinschreibung', $exact + ['required' => true]) ?>
  <?php $choose('art', 'Hat es ein Passwort?', ['WPA' => ['Ja', 'der übliche Fall (WPA)'], 'offen' => ['Nein', 'offenes WLAN']], 'zweier') ?>
  <div class="nur-wpa">
    <?php $field('passwort', 'Passwort', 'Es bleibt hier lesbar, damit Sie Tippfehler sehen.', $exact) ?>
  </div>
  <p class="knoepfe">
    <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
    <button type="submit" class="haupt" name="aktion" value="speichern">Am Terminal anzeigen</button>
  </p>
</form>
