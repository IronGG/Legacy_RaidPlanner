<?php
require_once __DIR__ . '/bot_integration_admin.php';
$settings = bot_integration_settings();
$reference = bot_integration_reference();
$publicLinks = bot_public_site_url('journal_aide.php') !== null;
?>
<div class="bot-war-heading">
  <div><h2>Intégration des membres</h2><p class="muted">Accueil sur Discord et suivi du Journal du Daeva.</p></div>
  <span class="bot-state<?= bot_integration_enabled() ? ' is-active' : '' ?>"><?= bot_integration_enabled() ? 'Module actif' : 'Module désactivé' ?></span>
</div>
<?php if (!site_feature_enabled('journal')): ?><p class="muted">Active le Journal du Daeva dans les fonctionnalités du site pour permettre les consultations.</p><?php endif; ?>
<div class="bot-war-grid">
  <section class="bot-war-card">
    <h3>Configuration Discord</h3>
    <form method="post" class="bot-form">
      <?= csrf_field() ?>
      <label class="ra-switch"><span><strong>Activer l’intégration des membres</strong><small>Accès au parcours depuis Discord après activation du journal.</small></span><input type="checkbox" role="switch" name="enabled"<?= $settings['enabled'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label>
      <?php bot_admin_channel_field('Salon d’accueil', 'channel', $settings['channel']); ?>
      <p class="muted">Configure /integration dans <a href="?tab=commands">Commandes Discord</a>.</p>
      <label>Titre du message<input name="title" maxlength="160" required value="<?= e($settings['title']) ?>"></label>
      <label>Message de bienvenue<textarea name="message" rows="5" maxlength="1800" required><?= e($settings['message']) ?></textarea></label>
      <fieldset><legend>Boutons du message</legend>
        <?php foreach (bot_integration_buttons() as $key => [$label]): ?>
          <label><input type="checkbox" name="buttons[]" value="<?= e($key) ?>"<?= in_array($key, $settings['buttons'], true) ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </fieldset>
      <button class="btn btn-gold" name="action" value="save_integration">Enregistrer</button>
    </form>
  </section>
  <section class="bot-war-card">
    <h3>Aperçu du message enregistré</h3>
    <div class="panel bot-daeva-preview">
      <h3><?= e($settings['title']) ?></h3>
      <p><?= nl2br(e($settings['message'])) ?></p>
      <img src="<?= e(asset_url('assets/Background/journal-aventure.webp')) ?>" alt="Illustration du Journal du Daeva">
      <div class="bot-actions">
        <?php foreach (bot_integration_buttons() as $key => [$label, $page]): if (in_array($key, $settings['buttons'], true)): ?>
          <span class="btn btn-ghost"><?= e($label) ?></span>
        <?php endif; endforeach; ?>
      </div>
      <p class="muted">Légion Legacy · Journal du Daeva</p>
    </div>
    <?php if (!$publicLinks): ?><p class="muted">Les liens vers le site sont indisponibles en mode local ou sans adresse HTTPS publique configurée.</p><?php endif; ?>
    <p><a href="journal_admin.php">Gérer les missions et les tutoriels</a></p>
  </section>
</div>
<section class="bot-war-card">
  <h3>Message permanent</h3>
  <?php if (!empty($reference['id'])): ?>
    <p class="muted">Message enregistré dans Discord. <a href="<?= e('https://discord.com/channels/' . $reference['guild'] . '/' . $reference['channel'] . '/' . $reference['id']) ?>" target="_blank" rel="noopener">Voir le message ↗</a></p>
  <?php elseif (!empty($reference['pending'])): ?>
    <p class="muted">Publication précédente incertaine. Vérifie le salon avant toute nouvelle publication.</p>
    <form method="post" class="bot-form"><?= csrf_field() ?>
      <label>Identifiant du message retrouvé (laisser vide uniquement si le salon a été vérifié et qu’aucun message n’a été publié)<input name="message_id" inputmode="numeric" pattern="[0-9]{17,20}"></label>
      <label><input type="checkbox" name="confirm" required> J’ai vérifié le salon Discord.</label>
      <button class="btn btn-ghost" name="action" value="resolve_integration">Résoudre la publication</button>
    </form>
  <?php else: ?><p class="muted">Aucun message permanent publié.</p><?php endif; ?>
  <form method="post" class="bot-form"><?= csrf_field() ?>
    <p>Enregistre les réglages avant d’envoyer un test ou de publier. Les tests sont identifiés et ne remplacent pas le message permanent.</p>
    <label><input type="checkbox" name="confirm" required> Confirmer l’action dans Discord</label>
    <div class="bot-actions">
      <button class="btn btn-ghost" name="action" value="test_integration">Envoyer un message de test</button>
      <button class="btn btn-gold" name="action" value="publish_integration"<?= !empty($reference['pending']) ? ' disabled' : '' ?>><?= !empty($reference['id']) ? 'Actualiser le message permanent' : 'Publier le message permanent' ?></button>
      <?php if (!empty($reference['id'])): ?><button class="btn btn-ghost" name="action" value="remove_integration">Retirer le message permanent</button><?php endif; ?>
    </div>
  </form>
  <p class="muted">Pour synchroniser /integration, ouvre <a href="?tab=commands">Commandes Discord</a>. <a href="?tab=diagnostic">Voir le diagnostic</a>.</p>
</section>


