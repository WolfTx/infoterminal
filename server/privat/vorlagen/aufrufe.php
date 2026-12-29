<?php
/** Waagerechter Balken. Als SVG, weil die Seite keine eingebetteten Stile zulässt; das zweite Rechteck macht das Ende am Anfang der Skala gerade. */
$bar = static function (int $number, int $max): string {
    $width = round(100 * $number / $max, 1);
    return '<svg class="balken" aria-hidden="true">' . ($number === 0 ? '' : "<rect width=\"$width%\" height=\"100%\" rx=\"4\"/><rect width=\"4\" height=\"100%\"/>") . '</svg>';
};
?>
<h1>Aufrufe über die <span class="am-stueck">QR-Codes</span></h1>
<p class="einleitung">Gezählt wird, wenn ein Gast eine Seite über den QR-Code am Terminal öffnet: für jeden Tag und jedes Thema eine Zahl, ohne Angaben zu den Gästen. Nicht dabei sind der Code für das WLAN und alles, was am Terminal selbst angetippt oder danach am Handy noch geöffnet wird.</p>
<?php if (!$isCounting): ?>
<p class="meldung meldung-achtung"><strong>Die Zählung ist ausgeschaltet.</strong> Neue Aufrufe kommen nicht dazu.</p>
<?php elseif ($rows === []): ?>
<p class="leer">In den letzten 30 Tagen hat niemand eine Seite über den QR-Code geöffnet.</p>
<?php endif ?>

<?php if ($rows !== []): ?>
<section class="karte">
  <table class="zaehlung">
    <thead><tr><th>Thema</th><?php foreach ($spans as $label): ?><th><?= $label ?></th><?php endforeach ?></tr></thead>
    <tbody>
      <?php foreach ($rows as $topic => $sums): ?>
      <tr>
        <th scope="row"><?= $e($topic) ?></th>
        <?php foreach ($spans as $span => $label): ?>
        <td><span class="zahl"><?= $sums[$span] ?></span><?= $bar($sums[$span], $max[$span]) ?></td>
        <?php endforeach ?>
      </tr>
      <?php endforeach ?>
    </tbody>
  </table>
  <p class="erklaerung">Jede Spalte hat ihren eigenen Maßstab.</p>
</section>
<?php endif ?>
