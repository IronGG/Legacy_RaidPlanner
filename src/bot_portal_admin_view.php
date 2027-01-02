<?php
$settings = bot_portal_settings($tab);
$title = bot_portal_modules()[$tab];
?>
<div class="bot-war-heading">
  <div><h2><?= e($title) ?></h2>
    <p class="muted"><?= $tab === 'aion_news'
        ? 'Publie les nouveautés des flux officiels activés pour le portail.'
        : 'Synchronise les annonces publiées depuis le portail.' ?></p>
  </div>
  <?php bot_admin_automation_badge($automation[$tab]); ?>
</div>
<form method="post" class="bot-form">
  <?= csrf_field() ?>
  <div class="bot-war-grid"><section class="bot-war-card"><h3>Configuration Discord</h3>
      <?php bot_admin_channel_field('Salon des annonces', 'portal_channel', $settings['channel']); ?>
      <?php if ($tab === 'legion_news'): ?>
        <label>Mention des nouvelles annonces
          <select name="portal_mention">
            <?php foreach (bot_portal_mention_modes() as $mode => $label): ?>
              <option value="<?= e($mode) ?>"<?= $settings['mention'] === $mode ? ' selected' : '' ?>><?= e($label) ?></option>
            <?php endforeach; ?>
          </select>
        </label>
        <label>Identifiant du rôle (si rôle personnalisé)
          <input name="portal_role" inputmode="numeric" pattern="[0-9]{17,20}" value="<?= e($settings['role']) ?>">
        </label>
      <?php endif; ?>
  </section><section class="bot-war-card"><h3>Automatisation</h3>
      <label class="ra-switch">
        <span><strong>Activer les annonces</strong><small>Les publications sont envoyées par le planificateur.</small></span>
        <input type="checkbox" role="switch" name="portal_enabled"<?= $settings['enabled'] ? ' checked' : '' ?>>
        <span class="ra-track" aria-hidden="true"></span>
      </label>
  </section></div>
  <div class="bot-actions">
    <button class="btn btn-gold" name="action" value="save_portal_news">Enregistrer</button>
    <button class="btn btn-ghost" name="action" value="test_portal_news" formnovalidate>Tester le salon Discord</button>
  </div>
</form>
