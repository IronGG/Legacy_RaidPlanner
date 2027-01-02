<?php
require_once __DIR__ . '/bot_integration_admin.php';
$settings = bot_integration_settings();
$reference = bot_integration_reference();
$publicLinks = bot_public_site_url('journal.php#tutoriels') !== null;
?>
<div class="bot-war-heading">
  <div><h2>Intégration des membres</h2><p class="muted">Accueil sur Discord et suivi du Journal du Daeva.</p></div>
  <span class="bot-state<?= bot_integration_enabled() ? ' is-active' : '' ?>"><?= bot_integration_enabled() ? 'Module actif' : 'Module désactivé' ?></span>
</div>
<?php if (!site_feature_enabled('journal')): ?><p class="muted">Active le Journal du Daeva dans les fonctionnalités du site pour permettre les consultations.</p><?php endif; ?>
<div class="bot-war-grid bot-integration-grid">
  <section class="bot-war-card">
    <h3>Configuration</h3>
    <form method="post" class="bot-form" id="integration-settings">
      <?= csrf_field() ?>
      <label class="ra-switch"><span><strong>Activer l’intégration des membres</strong><small>Accès au parcours depuis Discord après activation du journal.</small></span><input type="checkbox" role="switch" name="enabled"<?= $settings['enabled'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label>
      <label class="ra-switch"><span><strong>Envoyer automatiquement un MP</strong><small>Surveille les nouvelles attributions du rôle. Le premier relevé sert de référence.</small></span><input type="checkbox" role="switch" name="auto_dm"<?= $settings['auto_dm'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label>
      <?php $roles = bot_admin_discord_directory()['roles'] ?? []; ?>
      <label>Rôle déclencheur<select name="role"><option value="">Choisir un rôle</option>
      <?php if ($settings['role'] && !isset($roles[$settings['role']])): ?><option selected value="<?= e($settings['role']) ?>">Rôle à vérifier · <?= e($settings['role']) ?></option><?php endif; ?>
      <?php foreach ($roles as $role => $name): if ((string) $role === (string) dcfg('guild_id')) continue; ?>
        <option value="<?= e((string) $role) ?>"<?= (string) $role === $settings['role'] ? ' selected' : '' ?>><?= e($name) ?> · <?= e((string) $role) ?></option>
      <?php endforeach; ?></select></label>
      <details class="bot-help"><summary>Aide à la configuration</summary><p class="muted">Charge les rôles dans <a href="?tab=config">Configuration</a>. Active Server Members Intent dans Discord. Un seul accueil automatique par membre et par serveur.</p></details>
      <label><input type="checkbox" name="consent"<?= $settings['auto_dm'] && (string) $settings['role'] !== '' ? ' checked' : '' ?>> Les membres acceptent explicitement ce MP lors de l’attribution de ce rôle.</label>
      <?php bot_admin_channel_field('Salon d’accueil (facultatif)', 'channel', $settings['channel']); ?>
      <p class="muted">Configure /integration dans <a href="?tab=commands">Commandes Discord</a>.</p>
      <dialog class="bot-dialog" id="integration-customize"><div class="bot-dialog-head"><h3>Personnaliser le message</h3><button type="button" class="btn btn-ghost" data-bot-close aria-label="Fermer">×</button></div><label>Titre du message<input name="title" maxlength="160" required value="<?= e($settings['title']) ?>"></label>
      <label>Message de bienvenue<textarea name="message" rows="5" maxlength="1800" required><?= e($settings['message']) ?></textarea></label>
      <fieldset><legend>Boutons du salon</legend>
        <p class="muted">Les MP conservent les quatre boutons.</p>
        <?php foreach (bot_integration_buttons() as $key => [$label]): ?>
          <label><input type="checkbox" name="buttons[]" value="<?= e($key) ?>"<?= in_array($key, $settings['buttons'], true) ? ' checked' : '' ?>> <?= e($label) ?></label>
        <?php endforeach; ?>
      </fieldset><p class="muted">Les modifications seront enregistrées avec la configuration.</p><button type="button" class="btn btn-gold" data-bot-close>Terminer</button></dialog>
      <button class="btn btn-gold" name="action" value="save_integration">Enregistrer</button>
    </form>
  </section>
  <section class="bot-war-card">
    <h3>Message d’accueil</h3>
    <div class="panel bot-daeva-preview">
      <h3><?= e($settings['title']) ?></h3>
      <p><?= nl2br(e($settings['message'])) ?></p>
      <img src="<?= e(asset_url('assets/Background/journal-aventure.webp')) ?>" alt="Illustration du Journal du Daeva">
      <div class="bot-actions">
        <?php $dmPreview = bot_integration_rows(['buttons'=>array_keys(bot_integration_buttons())]); ?>
        <?php foreach ($dmPreview[0]['components'] as $button): ?>
          <button type="button" class="btn btn-ghost"<?= !empty($button['disabled']) ? ' disabled' : '' ?>><?= e($button['label']) ?></button>
        <?php endforeach; ?>
      </div>
      <p class="muted">Légion Legacy · Journal du Daeva</p>
    </div>
    <?php if (!$publicLinks): ?><p class="muted">Les liens vers le site sont indisponibles en mode local ou sans adresse HTTPS publique configurée.</p><?php endif; ?>
    <button type="button" class="btn btn-ghost" data-bot-open="integration-customize">Personnaliser le message</button><p><a href="journal_admin.php">Gérer les missions et les tutoriels</a></p>
  </section>
</div>
<section class="bot-war-card">
  <h3>Messages privés</h3>
  <p class="muted"><?php if (bot_local_mode()): ?>En mode local, les MP et les tests fonctionnent sans adresse publique. Seul le bouton de progression reste actif.<?php else: ?>Le titre du MP ouvre le Journal. Les trois liens et le bouton de progression restent disponibles en privé.<?php endif; ?></p>
  <?php $watch = json_decode(kv_get('bot_integration_watch'), true); ?>
  <p class="muted"><?= !bot_integration_enabled() || !$settings['auto_dm'] ? 'Automatisation désactivée' : (isset($watch['previous']) && $watch['scope'] === integration_scope($settings) ? 'Surveillance active' : 'Premier relevé en attente') ?> · <a href="?tab=journal&amp;module=integration">Journal d’activité</a></p>
  <div class="bot-actions"><button type="button" class="btn btn-ghost" data-bot-open="integration-test">Tester sur mon compte</button><button type="button" class="btn btn-gold" data-bot-open="integration-send">Envoyer à un membre</button></div><dialog class="bot-dialog" id="integration-test"><div class="bot-dialog-head"><h3>Tester le MP</h3><button type="button" class="btn btn-ghost" data-bot-close aria-label="Fermer">×</button></div><form method="post" class="bot-form"><?= csrf_field() ?>
    <label><input type="checkbox" name="confirm" required> Recevoir le message enregistré sur mon compte Discord lié</label>
    <div><button name="action" value="test_dm" class="btn btn-ghost">Tester en MP</button></div>
  </form></dialog>
  <dialog class="bot-dialog" id="integration-send"><div class="bot-dialog-head"><h3>Envoyer à un membre</h3><button type="button" class="btn btn-ghost" data-bot-close aria-label="Fermer">×</button></div><form method="post" class="bot-form"><?= csrf_field() ?>
    <label>Membre du serveur · identifiant Discord<input name="recipient" required inputmode="numeric" pattern="[0-9]{17,20}" list="integration-recipients" placeholder="Choisir ou coller son identifiant Discord"></label>
    <datalist id="integration-recipients"><?php foreach (q("SELECT pseudo,discord_id FROM members WHERE discord_id IS NOT NULL AND discord_id<>'' ORDER BY pseudo") as $recipient): ?><option value="<?= e($recipient['discord_id']) ?>"><?= e($recipient['pseudo']) ?></option><?php endforeach; ?></datalist>
    <label><input type="checkbox" name="consent" required> Ce membre a demandé le message d’accueil.</label>
    <label><input type="checkbox" name="confirm" required> J’ai vérifié le destinataire.</label>
    <label><input type="checkbox" name="resend"> Autoriser un renvoi si un accueil a déjà été tenté.</label>
    <div><button class="btn btn-gold" name="action" value="send_dm">Envoyer en MP</button></div>
  </form></dialog>
</section>
<section class="bot-war-card">
  <h3>Message permanent · facultatif</h3>
  <?php if ($reference && kv_get('bot_integration_refresh') === '1'): ?><p class="muted">Le texte a changé. Vérifie l’aperçu puis actualise le message permanent dans Discord.</p><?php endif; ?>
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
      <button class="btn btn-ghost" name="action" value="test_integration">Tester dans le salon</button>
      <button class="btn btn-gold" name="action" value="publish_integration"<?= !empty($reference['pending']) ? ' disabled' : '' ?>><?= !empty($reference['id']) ? 'Actualiser le message permanent' : 'Publier le message permanent' ?></button>
      <?php if (!empty($reference['id'])): ?><button class="btn btn-ghost" name="action" value="remove_integration">Retirer le message permanent</button><?php endif; ?>
    </div>
  </form>
  <p class="muted">Pour synchroniser /integration, ouvre <a href="?tab=commands">Commandes Discord</a>. <a href="?tab=diagnostic">Voir le diagnostic</a>.</p>
</section>
