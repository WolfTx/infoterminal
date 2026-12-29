<?php
use Infoterminal\Words;

/** Zeitangabe, in der „27. Dezember“ und „22:00 Uhr“ nicht umbrechen */
$when = static fn (string $text): string => preg_replace('/(?<=\d|\d\.) (?=\p{Lu})/u', '&nbsp;', $e($text));
/** Ein Tag einer Reihe mit seinem Knopf. Das Formular nennt den Tag, damit es auch später noch diesen meint. */
$day = static function (array $event, string $class, string $label, string $day, string $action, string $button) use ($e, $when, $session, $now): void { ?>
      <form class="<?= $class ?>" method="post" action="/verwaltung/termine">
        <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
        <input type="hidden" name="termin" value="<?= $e($event['key']) ?>">
        <input type="hidden" name="tag" value="<?= $e($day) ?>">
        <p><?= $label ?>: <strong><?= $when(Words::day($day, $now)) ?></strong></p>
        <button type="submit" name="aktion" value="<?= $action ?>"><?= $button ?><span class="nur-vorlesen">: <?= $e($event['name'] . ', ' . Words::date($day, $now)) ?></span></button>
      </form>
<?php };
/** @param array{key: string, name: string, when: string, place: string|null, next: string|null, cancelled: list<string>} $event */
$card = static function (array $event) use ($e, $when, $session, $day): void {
    $path = "/verwaltung/termine/$event[key]";
    $isSeries = $event['next'] !== null || $event['cancelled'] !== []; ?>
  <li class="karte termin">
    <h3><?= $e($event['name']) ?></h3>
    <p><?= $when($event['when']) ?><?php if ($event['place'] !== null): ?><br><?= $e($event['place']) ?><?php endif ?></p>
    <?php if ($isSeries): ?>
    <div class="tage">
      <?php if ($event['next'] === null): ?><p>Alle übrigen Termine fallen aus, am Terminal steht keiner mehr.</p>
      <?php else: $day($event, 'naechster', 'Das nächste Mal', $event['next'], 'absagen', 'Dieses Mal fällt aus'); endif ?>
      <?php foreach ($event['cancelled'] as $cancelled): $day($event, 'ausfall', 'Fällt aus', $cancelled, 'zuruecknehmen', 'Doch nicht'); endforeach ?>
    </div>
    <?php endif ?>
    <div class="knoepfe">
      <a class="knopf" href="<?= $e($path) ?>">Ändern<span class="nur-vorlesen">: <?= $e($event['name']) ?></span></a>
      <details class="entfernen">
        <summary>Löschen<span class="nur-vorlesen">: <?= $e($event['name']) ?></span></summary>
        <form method="post" action="<?= $e($path) ?>">
          <input type="hidden" name="schutz" value="<?= $e($session->token) ?>">
          <p><?= $isSeries ? 'Alle Termine dieser Reihe verschwinden, nicht nur der nächste.' : 'Der Termin verschwindet auch vom Terminal.' ?></p>
          <button type="submit" class="loeschen" name="aktion" value="loeschen">Ja, löschen</button>
        </form>
      </details>
    </div>
  </li>
<?php } ?>
<h1>Eigene Termine</h1>
<p class="einleitung">Was das Haus selbst anbietet, zum Beispiel Fünf Tibeter oder einen Grillabend. Am Terminal stehen diese Termine bei den Veranstaltungen, zusammen mit denen aus dem Tal.</p>
<p class="knoepfe"><a class="knopf haupt" href="/verwaltung/termine/neu">Neuen Termin anlegen</a></p>

<?php if ($coming === []): ?>
<p class="leer">Zurzeit ist kein eigener Termin eingetragen.</p>
<?php else: ?>
<h2>Am Terminal zu sehen</h2>
<ul class="termine"><?php array_map($card, $coming) ?></ul>
<?php endif ?>

<?php if ($past !== []): ?>
<details class="mehr vergangen">
  <summary>Vergangene Termine (<?= count($past) ?>)</summary>
  <p class="erklaerung">Am Terminal sind sie nicht mehr zu sehen. <?= $keepDays ?> Tage nach dem letzten Termin verschwinden sie auch hier.</p>
  <ul class="termine"><?php array_map($card, $past) ?></ul>
</details>
<?php endif ?>
