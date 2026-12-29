<?php
use Infoterminal\Admin\Light;

$lamp = static fn (Light $light, ?string $word = null): string => "<span class=\"ampel ampel-{$light->css()}\"><span aria-hidden=\"true\">{$light->sign()}</span> {$e($word ?? $light->word())}</span>";
?>
<h1>Status des Terminals</h1>
<p class="gesamt gesamt-<?= $worst->css() ?>"><?= $lamp($worst) ?>
  <?= $e($summary) ?></p>
<p class="erklaerung">Stand <?= $now->format('d.m.Y, H:i') ?> Uhr. <a href="/verwaltung/status">Neu laden</a></p>

<div class="karten">
  <?php foreach ($cards as $name => $card): ?>
  <section class="karte zustand">
    <h2><?= $e($name) ?></h2>
    <p><?= $lamp($card['light']) ?></p>
    <p class="satz"><?= $e($card['text']) ?></p>
    <?php if (($card['list'] ?? []) !== []): ?>
    <ul class="punkte"><?php foreach ($card['list'] as $line): ?><li><?= $e($line) ?></li><?php endforeach ?></ul>
    <?php endif ?>
    <?php if (isset($card['picture'])): ?><img class="webcam" src="<?= $e($card['picture']) ?>" alt="Letztes Bild der Webcam"><?php endif ?>
    <?php if ($card['rows'] !== []): ?>
    <dl>
      <?php foreach ($card['rows'] as $label => $row): [$value, $light] = is_array($row) ? $row : [$row, Light::Neutral]; ?>
      <div><dt><?= $e($label) ?></dt><dd><?= $e($value) ?><?= $light->value >= Light::Warning->value ? ' ' . $lamp($light) : '' ?></dd></div>
      <?php endforeach ?>
    </dl>
    <?php endif ?>
    <?php foreach ($card['notes'] ?? [] as $index => $note): ?>
    <details class="mehr"<?= $index === 0 ? ' open' : '' ?>>
      <summary><?= $e($note['time']) ?></summary>
      <p class="nachricht"><?= $e($note['text']) ?></p>
      <?php if ($note['mail'] !== ''): ?><p class="erklaerung"><?= $e($note['mail']) ?></p><?php endif ?>
    </details>
    <?php endforeach ?>
  </section>
  <?php endforeach ?>
</div>

<section class="karte">
  <h2>Datenquellen</h2>
  <form method="post" action="/verwaltung/status">
    <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
    <button type="submit" name="aktion" value="holen" data-warten="Wird geholt …">Alle Quellen neu holen</button>
  </form>
  <table class="quellen">
    <thead><tr><th>Quelle</th><th>Zustand</th><th>Letzter Stand</th><th>Nächster Abruf</th><th>Letzter Fehler</th></tr></thead>
    <tbody>
      <?php foreach ($sources as $source): ?>
      <tr>
        <th scope="row"><?= $e($source['name']) ?></th>
        <td><?= $source['light'] === Light::Neutral ? $lamp($source['light'], $source['state']) : $lamp($source['light']) . " <small>{$e($source['state'])}</small>" ?></td>
        <?php foreach (['Letzter Stand' => $source['fetched'], 'Nächster Abruf' => $source['next'], 'Letzter Fehler' => $source['error']] as $column => $value): ?>
        <td data-spalte="<?= $column ?>"<?= $value === null ? ' class="leer"' : '' ?>><?= $e($value ?? '–') ?></td>
        <?php endforeach ?>
      </tr>
      <?php endforeach ?>
    </tbody>
  </table>
</section>
