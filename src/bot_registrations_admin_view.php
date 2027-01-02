<?php
$signup = bot_registration_settings();
$roles = bot_admin_discord_directory()['roles'] ?? [];
$example = bot_registration_payload(bot_registration_demo(), $signup['role']);
$active = bot_registration_enabled();
$pending = (int) q("SELECT COUNT(*) FROM discord_jobs WHERE module=? AND state IN ('pending','running')", [BOT_REGISTRATION_QUEUE])->fetchColumn();
?>
<div class="bot-war-heading">
  <div><h2><?= e(BOT_REGISTRATION_MODULE) ?></h2><p class="muted">Bunny avertit les officiers après la création d’un compte sur le site.</p></div>
  <span class="bot-state<?= $active ? ' is-active' : '' ?>"><?= $active ? 'Notifications actives' : 'Notifications désactivées' ?></span>
</div>
<div class="bot-war-grid">
  <section class="bot-war-card">
    <h3>Salon des officiers</h3>
    <form method="post" class="bot-form">
      <?= csrf_field() ?>
      <label class="ra-switch"><span><strong>Notifier les nouvelles inscriptions</strong><small>Envoi au prochain passage du CRON, même sans liaison Discord.</small></span><input type="checkbox" role="switch" name="enabled"<?= $signup['enabled'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label>
      <?php bot_admin_channel_field('Salon privé', 'channel', $signup['channel']); ?>
      <label>Rôle à mentionner (facultatif)
        <select name="role">
          <option value="">Aucune mention</option>
          <?php if ($signup['role'] && !isset($roles[$signup['role']])): ?><option selected value="<?= e($signup['role']) ?>">Rôle à vérifier · <?= e($signup['role']) ?></option><?php endif; ?>
          <?php foreach ($roles as $idRole=>$name): if ((string)$idRole===(string)dcfg('guild_id')) continue; ?>
            <option value="<?= e((string)$idRole) ?>"<?= (string)$idRole===$signup['role'] ? ' selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <p class="muted">Recharge les salons et les rôles dans <a href="?tab=config">Configuration</a>. Refuse « Voir le salon » à @everyone dans Discord et vérifie les accès de chaque rôle.</p>
      <label><input type="checkbox" name="private"> Je confirme que seuls les officiers ont accès à ce salon. À confirmer à chaque enregistrement actif.</label>
      <button class="btn btn-gold" name="action" value="save_registration">Enregistrer</button>
    </form>
  </section>
  <section class="bot-war-card">
    <h3>Aperçu du message enregistré</h3>
    <div class="panel">
      <?php if ($signup['role']): ?><p><?= e('@' . ($roles[$signup['role']] ?? 'Rôle à vérifier')) ?></p><?php endif; ?>
      <h3><?= e($example['embeds'][0]['title']) ?></h3>
      <dl><?php foreach ($example['embeds'][0]['fields'] as $field): ?>
        <dt class="muted"><?= e($field['name']) ?></dt>
        <dd><?= e($field['name']==='Inscription' ? local_dt(time())->format('d/m/Y à H:i') : $field['value']) ?></dd>
      <?php endforeach; ?></dl>
      <?php if (bot_local_mode()): ?>
        <button type="button" class="btn btn-ghost" disabled>Comptes à vérifier</button>
        <p class="muted small">En mode local, Bunny envoie les alertes et les tests sans lien vers le site.</p>
      <?php else: ?>
        <a class="btn btn-ghost" href="verification.php">Comptes à vérifier</a>
      <?php endif; ?>
    </div>
    <form method="post" class="bot-form">
      <?= csrf_field() ?>
      <p class="muted">Les données sont fictives. Le test part dans le salon enregistré, sans mention.</p>
      <label><input type="checkbox" name="confirm" required> Confirmer le test dans le salon enregistré</label>
      <button class="btn btn-ghost" name="action" value="test_registration"<?= !$signup['channel'] ? ' disabled' : '' ?>>Envoyer un test</button>
    </form>
    <p class="muted">En attente ou en cours : <strong><?= $pending ?></strong>. Le test manuel ne traite pas la file.</p>
    <a href="?tab=journal&amp;module=registrations">Voir le journal des envois</a>
  </section>
</div>
