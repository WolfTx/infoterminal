<div class="schmal">
  <h1><?= $e($title) ?></h1>
  <?php if (!$isPossible): ?>
  <p class="einleitung">Für diese Seite ist noch kein Kennwort eingerichtet.</p>
  <?php else: ?>
  <p class="einleitung">Verwaltung des Info-Terminals. Bitte melden Sie sich an.</p>
  <form method="post" action="/verwaltung/anmelden">
    <input type="hidden" name="weiter" value="<?= $e($path) ?>">
    <input type="hidden" name="rolle" value="<?= $e($role) ?>">
    <input type="hidden" name="entwurf" value="<?= $e($draft) ?>">
    <?php /* Ein Name, damit der Browser die beiden Kennwörter auseinanderhält, wenn er sie sich merken soll. */ ?>
    <input type="text" name="name" value="<?= $e($role) ?>" autocomplete="username" hidden>
    <div class="feld">
      <label for="kennwort">Kennwort</label>
      <?php /* Daneben setzt verwaltung.js den Knopf „Anzeigen“. */ ?>
      <div class="mit-knopf"><input type="password" id="kennwort" name="kennwort" autocomplete="current-password" autocapitalize="none" spellcheck="false" autofocus></div>
    </div>
    <p class="knoepfe"><button type="submit" class="haupt">Anmelden</button></p>
  </form>
  <?php endif ?>
  <?php /* Vor und nach jedem Versuch derselbe Satz: Er verrät nichts über das Kennwort. */ ?>
  <p class="erklaerung"><?= $isPossible ? 'Kennwort vergessen? Ein neues' : 'Eines' ?> bekommen Sie von <?= preg_replace('/[^\s,][^,]*,?/u', '<span class="am-stueck">$0</span>', $e("$support.")) ?><?= $command === null ? '' : ' Am Gerät selbst geht es mit diesem Befehl:' ?></p>
  <?php if ($command !== null): ?><p><code><?= $e($command) ?></code></p><?php endif ?>
</div>
