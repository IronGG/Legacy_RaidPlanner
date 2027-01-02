<?php
$daeva = bot_daeva_settings();
$directory = bot_admin_discord_directory();
$commandsActive = bot_bot_enabled() && $daeva['enabled'] && array_intersect(array_keys(BOT_DAEVA_COMMANDS), $daeva['commands']);

$characters = character_choices($me);
$previewChoice = (int) ($_SESSION['bot_daeva_preview'] ?? array_key_first($characters) ?? 0);
$previewCharacter = $characters[$previewChoice] ?? null;
$previewData = $previewCharacter ? bot_daeva_snapshot($previewCharacter) : [];
?>
<div class="bot-war-heading"><div><h2>Équipement Daeva</h2><p class="muted">Consultation des fiches locales depuis les commandes Discord.</p></div>
  <span class="bot-state<?= $commandsActive ? ' is-active' : '' ?>"><?= $commandsActive ? 'Commandes actives' : 'Commandes désactivées' ?></span>
</div>
<div class="bot-war-grid bot-daeva-layout"><section class="bot-war-card">
    <h3>Accès et configuration</h3>
    <form class="bot-form" method="post">
      <?= csrf_field() ?>
      <label class="ra-switch">
        <span><strong>Activer Équipement Daeva</strong></span>
        <input type="checkbox" role="switch" name="enabled"<?= $daeva['enabled'] ? ' checked' : '' ?>>
        <span class="ra-track" aria-hidden="true"></span>
      </label>
      <p class="muted">Choisis les commandes individuelles dans <a href="?tab=commands">Commandes Discord</a>.</p>
      <?php bot_admin_channel_field('Salons autorisés', 'channels', $daeva['channels']); ?>
      <label class="ra-switch">
        <span>
          <strong>Limiter l’accès à certains rôles Discord</strong>
          <small>Activé, un seul des rôles sélectionnés suffit. Désactivé, Discord gère l’accès au salon.</small>
        </span>
        <input type="checkbox" role="switch" name="role_filter"<?= $daeva['role_filter'] ? ' checked' : '' ?>>
        <span class="ra-track" aria-hidden="true"></span>
      </label>
      <label class="bot-daeva-roles">Rôles Discord autorisés
        <?php if (!empty($directory['roles'])): ?>
          <select name="roles[]" multiple size="5">
          <?php foreach ($directory['roles'] + array_combine($daeva['roles'], $daeva['roles']) as $id => $name): ?>
            <option value="<?= e($id) ?>"<?= in_array((string) $id, $daeva['roles'], true) ? ' selected' : '' ?>><?= e($name) ?></option>
          <?php endforeach; ?>
          </select>
        <?php else: ?>
          <textarea name="roles" rows="3" placeholder="Un identifiant par ligne"><?= e(implode("\n", $daeva['roles'])) ?></textarea>
        <?php endif; ?>
      </label>
      <label>Permission Legacy
        <select name="access">
        <?php foreach (['member' => 'Comptes Legacy liés', 'staff' => 'Raid leads, officiers et administrateurs', 'admin' => 'Administrateurs'] as $key => $label): ?>
          <option value="<?= e($key) ?>"<?= $daeva['access'] === $key ? ' selected' : '' ?>><?= e($label) ?></option>
        <?php endforeach; ?>
        </select>
      </label>
      <label><input type="checkbox" name="public"<?= $daeva['public'] ? ' checked' : '' ?>> Afficher les réponses dans le salon</label>
      <label>Délai entre commandes d’un même compte (secondes) <input type="number" name="gap" value="<?= (int) $daeva['gap'] ?>" min="3" max="120" required></label>
      <div class="bot-actions"><button class="btn btn-gold" name="action" value="save_daeva">Enregistrer</button></div>
    </form>
</section>
<section class="bot-war-card">
  <h3>Aperçus des fiches</h3>
  <form class="form" method="post">
    <?= csrf_field() ?>
    <?= character_select($me, $previewChoice) ?>
    <button class="btn btn-ghost" name="action" value="prepare_daeva">Préparer les aperçus</button>
  </form>
  <?php if ($previewData): ?>
  <div class="bot-daeva-preview bot-preview-stack">
    <?php foreach (['stuff', 'arcanas', 'skills', 'stigmas', 'daevanion'] as $view):
      $card = bot_daeva_card($previewCharacter, $previewData, $daeva, (int) $me['id'], $previewChoice, $view, 0, time() + 900);
      if (!isset($card['image'])) continue;
      $url = '?tab=daeva&preview=' . $view . '&personnage=' . $previewChoice;
    ?>
      <figure class="doc-figure"><a href="<?= e($url) ?>"><img src="<?= e($url) ?>" alt="<?= e(bot_daeva_label($view)) ?>" loading="lazy"></a>
        <figcaption><?= e(bot_daeva_label($view)) ?></figcaption></figure>
    <?php endforeach; ?>
  </div>
  <?php endif; ?>
</section>

</div>
