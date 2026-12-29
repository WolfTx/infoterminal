<?php
/** Rahmen aller Seiten der Verwaltung: Kopf mit Reitern, Meldung, Inhalt, Fuß */
use Infoterminal\Admin\Session;

$tabs = [
    'hinweis' => ['/verwaltung/', 'Hinweis'],
    'termine' => ['/verwaltung/termine', 'Termine'],
    'wlan' => ['/verwaltung/wlan', 'WLAN'],
    'aufrufe' => ['/verwaltung/aufrufe', 'Aufrufe'],
    'status' => ['/verwaltung/status', 'Status'],
];
if ($session?->role !== Session::STATUS) {
    unset($tabs['status']);
}
?>
<!doctype html>
<html lang="de">
<head>
  <meta charset="utf-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <meta name="color-scheme" content="light">
  <title><?= $e($title) ?> – Infoterminal</title>
  <link rel="icon" href="/logo/symbol.svg" type="image/svg+xml">
  <link rel="stylesheet" href="/verwaltung/verwaltung.css">
  <script src="/verwaltung/verwaltung.js" defer></script>
</head>
<body>
<header class="kopf">
  <div class="kopf-innen">
    <img class="logo" src="/logo/haus.svg" alt="Logo des Hauses" width="130" height="65">
    <?php if ($session !== null): ?>
    <nav aria-label="Bereiche">
      <?php foreach ($tabs as $name => [$path, $label]): ?>
      <a href="<?= $path ?>"<?= $name === $active ? ' aria-current="page"' : '' ?>><?= $label ?></a>
      <?php endforeach ?>
    </nav>
    <form class="abmelden" method="post" action="/verwaltung/abmelden">
      <button type="submit" class="leise">Abmelden</button>
    </form>
    <?php endif ?>
  </div>
</header>
<main>
  <?php if ($message !== null): ?>
  <div class="meldung meldung-<?= $e($message['art']) ?>" role="<?= $message['art'] === 'gut' ? 'status' : 'alert' ?>">
    <p><strong><?= $e($message['text']) ?></strong></p>
    <?php if (($message['mehr'] ?? '') !== ''): ?><p><?= $e($message['mehr']) ?></p><?php endif ?>
  </div>
  <?php endif ?>
<?= $content ?>
</main>
<footer class="fuss">
  <?php if ($session !== null): ?><p>Sie sind bis <?= $session->until->format('H:i') ?> Uhr angemeldet.</p><?php endif ?>
  <p class="macher">Powered by <img src="/logo/t-wolf-hell.svg" alt="T-Wolf.it" width="200" height="43"></p>
</footer>
</body>
</html>
