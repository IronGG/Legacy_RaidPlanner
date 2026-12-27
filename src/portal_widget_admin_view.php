<form method="post" action="?edit=<?= e($visibilityBlock) ?>">
  <?= csrf_field() ?>
  <input type="hidden" name="widget" value="<?= e($visibilityBlock) ?>">
  <label class="portal-switch">
    <input type="checkbox" role="switch" name="shown" value="1"<?= kv_get('portal_widget_shown_' . $visibilityBlock, '1') === '1' ? ' checked' : '' ?>>
    <span>Afficher le bloc sur l’accueil</span>
  </label>
  <?php if ($visibilityBlock === 'signups'): ?>
    <label>Courte description
      <input name="description" maxlength="160" value="<?= e(portal_widget_description($visibilityBlock)) ?>">
    </label>
  <?php endif; ?>
  <?php if ($visibilityBlock === 'discord'): ?>
    <label>Lien d’invitation
      <input type="url" name="discord_url" placeholder="https://discord.gg/…" value="<?= e(kv_get('portal_discord_url')) ?>">
    </label>
    <label>Message du bloc
      <textarea name="discord_message" rows="3" maxlength="250"><?= e(portal_widget_discord_message()) ?></textarea>
    </label>
  <?php elseif ($visibilityBlock === 'signups'): ?>
    <label>Inscriptions à afficher <input type="number" name="limit" min="1" max="8" value="<?= (int) kv_get('portal_signups_limit', '3') ?>" required></label>
  <?php else: ?>
    <?php $enabledOptions = portal_widget_enabled($visibilityBlock); ?>
    <fieldset class="portal-visibility">
      <legend>Éléments affichés</legend>
      <?php foreach (portal_widget_options($visibilityBlock) as $key => $label): ?>
        <label class="portal-switch">
          <input type="checkbox" role="switch" name="enabled[]" value="<?= e($key) ?>"<?= in_array($key, $enabledOptions, true) ? ' checked' : '' ?>>
          <span><?= e($label) ?></span>
        </label>
      <?php endforeach; ?>
    </fieldset>
  <?php endif; ?>
  <div><button class="btn btn-gold" name="action" value="save_widget">Enregistrer le bloc</button></div>
</form>
