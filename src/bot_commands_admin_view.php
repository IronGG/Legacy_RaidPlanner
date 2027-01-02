<?php
$catalog = bot_commands_catalog();
$selected = bot_commands_selected();
$groups = ['general' => 'Général', 'integration' => BOT_INTEGRATION_MODULE, 'daeva' => BOT_DAEVA_MODULE, 'raids' => 'Raids', 'dungeons' => 'Donjons'];
$active = ['general' => bot_bot_enabled(), 'daeva' => bot_bot_enabled() && bot_daeva_settings()['enabled'], 'integration' => bot_integration_enabled(), 'raids' => bot_room_command_active('raid'), 'dungeons' => bot_room_command_active('donjon')];
?>
<div class="bot-war-heading">
  <div><h2>Commandes Discord</h2><p class="muted">Choisis les commandes disponibles puis synchronise-les sur le serveur Discord.</p></div>
  <span class="bot-state<?= $selected && bot_bot_enabled() ? ' is-active' : '' ?>"><?= count($selected) ?> commande(s) sélectionnée(s)</span>
</div>
<form method="post" class="bot-form">
  <?= csrf_field() ?>
  <div class="bot-command-groups">
    <?php foreach ($groups as $group => $title): ?>
      <section class="bot-war-card<?= $group === 'daeva' ? ' bot-command-group-wide' : '' ?>">
        <h3><?= e($title) ?></h3>
        <p><span class="bot-state<?= $active[$group] ? ' is-active' : '' ?>"><?= $active[$group] ? 'Module actif' : 'Module désactivé' ?></span>
          <?php if ($group !== 'general'): ?><a href="?tab=<?= e($group) ?>">Configurer les accès</a><?php endif; ?>
        </p>
        <div class="bot-command-grid">
        <?php foreach ($catalog as $name => $command): if ($command['module'] !== $group) continue; ?>
          <label class="ra-switch"><span><strong>/<?= e($name) ?> · <?= e($command['label']) ?></strong><small><?= e($command['description']) ?></small></span>
            <input type="checkbox" role="switch" name="commands[]" value="<?= e($name) ?>"<?= in_array($name, $selected, true) ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span>
          </label>
        <?php endforeach; ?>
        </div>
      </section>
    <?php endforeach; ?>
  </div>
  <div class="bot-actions"><button class="btn btn-gold" name="action" value="save_commands">Enregistrer les commandes</button></div>
</form>
<section class="bot-war-card">
  <h3>Synchronisation Discord</h3>
  <p>Les commandes sélectionnées sont publiées lorsque leur module est actif. Enregistre les modifications avant de synchroniser.</p>
  <button type="button" class="btn btn-ghost" data-bot-open="commands-sync">Synchroniser les commandes Legacy</button><dialog class="bot-dialog" id="commands-sync"><div class="bot-dialog-head"><h3>Synchronisation Discord</h3><button type="button" class="btn btn-ghost" data-bot-close aria-label="Fermer">×</button></div><form method="post" class="bot-form">
    <?= csrf_field() ?>
    <label><input type="checkbox" name="confirm" required> Confirmer la synchronisation Discord</label>
    <div class="bot-actions">
      <button class="btn btn-ghost" name="action" value="register_commands">Synchroniser les commandes Legacy</button>
      <a href="?tab=diagnostic">Voir le diagnostic</a>
    </div>
  </form></dialog>
</section>
