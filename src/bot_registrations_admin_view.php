<?php
$signup = bot_registration_settings();
$roles = bot_admin_discord_directory()['roles'] ?? [];
$example = bot_registration_payload(bot_registration_demo(), $signup['role']);
$active = bot_registration_enabled();
$deletions = bot_registration_enabled(true);
$pending = (int) q("SELECT COUNT(*) FROM discord_jobs WHERE module=? AND state IN ('pending','running')", [BOT_REGISTRATION_QUEUE])->fetchColumn();
?>
<div class="bot-war-heading">
  <div><h2><?= e(BOT_REGISTRATION_MODULE) ?></h2><p class="muted">Alertes de création et de suppression dans des salons privés configurables.</p></div>
  <span class="bot-state<?= ($active || $deletions) ? ' is-active' : '' ?>"><?= ($active || $deletions) ? 'Notifications actives' : 'Notifications désactivées' ?></span>
</div>
<div class="bot-war-grid">
  <section class="bot-war-card">
    <h3>Salon des officiers</h3>
    <form method="post" class="bot-form">
      <?= csrf_field() ?>
      <label class="ra-switch"><span><strong>Notifier les nouvelles inscriptions</strong><small>Envoi au prochain passage du CRON, même sans liaison Discord.</small></span><input type="checkbox" role="switch" name="enabled"<?= $signup['enabled'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label>
      <?php bot_admin_channel_field('Salon des inscriptions', 'channel', $signup['channel']); ?>
      <label>Rôle à mentionner pour les inscriptions (facultatif)
        <select name="role">
          <option value="">Aucune mention</option>
          <?php if ($signup['role'] && !isset($roles[$signup['role']])): ?><option selected value="<?= e($signup['role']) ?>">Rôle à vérifier · <?= e($signup['role']) ?></option><?php endif; ?>
          <?php foreach ($roles as $idRole=>$name): if ((string)$idRole===(string)dcfg('guild_id')) continue; ?>
            <option value="<?= e((string)$idRole) ?>"<?= (string)$idRole===$signup['role'] ? ' selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <input type="hidden" name="deletions_present" value="1">
      <label class="ra-switch"><span><strong>Notifier les suppressions de comptes</strong><small>À la suppression effective par le membre ou un administrateur. Aucun rôle mentionné.</small></span><input type="checkbox" role="switch" name="deletions" value="1"<?= $signup['deletions'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label>
      <?php bot_admin_channel_field('Salon des suppressions', 'deletion_channel', $signup['deletion_channel']); ?>
      <details class="bot-help"><summary>Aide et confidentialité</summary><p class="muted">Recharge les salons et les rôles dans <a href="?tab=config">Configuration</a>. Refuse « Voir le salon » à @everyone dans Discord et vérifie les accès de chaque rôle et membre dans les deux salons.</p></details>
      <label class="bunny-check"><input type="checkbox" name="private" value="1"><span>Je confirme que seuls les officiers ont accès au salon des inscriptions.<small>Vérifie les exceptions de chaque rôle et membre, en plus du refus pour @everyone.</small></span></label>
      <label class="bunny-check"><input type="checkbox" name="deletion_private" value="1"><span>Je confirme que seuls les officiers ont accès au salon des suppressions.</span></label>
      <button class="btn btn-gold" name="action" value="save_registration">Enregistrer</button>
    </form>
  </section>
  <section class="bot-war-card">
    <h3>Aperçus des notifications</h3>
    <div class="panel bot-notice-preview">
      <?php if ($signup['role']): ?><p><?= e('@' . ($roles[$signup['role']] ?? 'Rôle à vérifier')) ?></p><?php endif; ?>
      <h3><?= e($example['embeds'][0]['title']) ?></h3>
      <dl><?php foreach ($example['embeds'][0]['fields'] as $field): ?>
        <dt class="muted"><?= e($field['name']) ?></dt>
        <dd><?= e($field['name']==='Inscription' ? local_dt(time())->format('d/m/Y à H:i') : $field['value']) ?></dd>
      <?php endforeach; ?></dl>
      <?php if (!empty($example['components'][0]['components'][0]['disabled'])): ?>
        <button type="button" class="btn btn-ghost" disabled>Comptes à vérifier</button>
        <p class="muted small"><?= bot_local_mode() ? 'Mode local · Le bouton vers le site reste désactivé.' : 'Adresse HTTPS publique nécessaire pour les inscriptions.' ?></p>
      <?php else: ?>
        <a class="btn btn-ghost" href="verification.php">Comptes à vérifier</a>
      <?php endif; ?>
    </div>
    <button type="button" class="btn btn-ghost" data-bot-open="registration-test">Envoyer un test</button><dialog class="bot-dialog" id="registration-test"><div class="bot-dialog-head"><h3>Tester la notification</h3><button type="button" class="btn btn-ghost" data-bot-close aria-label="Fermer">×</button></div><form method="post" class="bot-form">
      <?= csrf_field() ?>
      <p class="muted">Les données sont fictives. Le test part dans le salon enregistré, sans mention.</p>
      <label><input type="checkbox" name="confirm" required> Confirmer le test dans le salon enregistré</label>
      <button class="btn btn-ghost" name="action" value="test_registration"<?= !$signup['channel'] ? ' disabled' : '' ?>>Envoyer un test</button>
    </form></dialog>
    <div class="panel bot-notice-preview">
      <?php $sample = bot_deletion_payload('DaevaTest', 'AdminTest', time())['embeds'][0]; ?>
      <h3><?= e($sample['title']) ?></h3>
      <dl><?php foreach ($sample['fields'] as $field): ?>
        <dt class="muted"><?= e($field['name']) ?></dt>
        <dd><?= e($field['name']==='Suppression' ? local_dt(time())->format('d/m/Y à H:i') : $field['value']) ?></dd>
      <?php endforeach; ?></dl>
    </div>
    <button type="button" class="btn btn-ghost" data-bot-open="deletion-test">Tester la suppression</button>
    <dialog class="bot-dialog" id="deletion-test"><div class="bot-dialog-head"><h3>Tester la notification de suppression</h3><button type="button" class="btn btn-ghost" data-bot-close aria-label="Fermer">×</button></div><form method="post" class="bot-form">
      <?= csrf_field() ?>
      <p class="muted">Exemple fictif envoyé au salon des suppressions enregistré. Aucun compte ne sera supprimé.</p>
      <label><input type="checkbox" name="confirm" required> Confirmer le test</label>
      <button class="btn btn-ghost" name="action" value="test_deletion"<?= !$signup['deletion_channel'] ? ' disabled' : '' ?>>Envoyer un test</button>
    </form></dialog>
    <p class="muted">En attente ou en cours : <strong><?= $pending ?></strong>. Le test manuel ne traite pas la file.</p>
    <a href="?tab=journal&amp;module=registrations">Voir le journal des envois</a>
  </section>
</div>
