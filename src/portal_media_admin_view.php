<?php
$activeMediaByKind = array_column(portal_media_list(true), null, 'kind');
foreach (['banner' => 'Image de la bannière', 'emblem' => 'Emblème de la légion', 'audio' => 'Audio'] as $kind => $heading):
$files = portal_media_files($kind);
$activeMedia = $activeMediaByKind[$kind] ?? null;
$isAudio = $kind === 'audio';
?>
<section class="portal-launcher">
  <a class="portal-launcher-link" href="?edit=<?= e($kind) ?>" data-portal-edit="dialog-media-<?= e($kind) ?>" aria-label="Modifier <?= e($heading) ?>">
    <span class="portal-launcher-icon" aria-hidden="true"><?= match ($kind) { 'audio' => '♫', 'emblem' => '✦', default => '▧' } ?></span>
    <strong><?= $isAudio ? 'Médias et hymne' : e($heading) ?></strong>
    <small><?= match ($kind) {
        'audio' => 'Gère l’hymne et ses réglages de lecture.',
        'emblem' => 'Choisis l’emblème affiché sur la bannière.',
        default => 'Choisis l’image de la bannière du portail.',
    } ?></small>
    <span class="portal-card-status"><?= $activeMedia ? 'Actif' : 'Inactif' ?></span>
  </a>
  <dialog class="portal-editor-card portal-edit-dialog" id="dialog-media-<?= e($kind) ?>" aria-labelledby="dialog-title-media-<?= e($kind) ?>"<?= ($_GET['edit'] ?? null) === $kind ? ' open' : '' ?>>
    <header class="portal-card-header">
      <h2 id="dialog-title-media-<?= e($kind) ?>"><?= e($heading) ?></h2>
      <a class="btn btn-ghost" href="portal_admin.php" data-portal-close>Fermer</a>
    </header>
    <?php if ($activeMedia && !$isAudio): ?>
      <img class="portal-media-preview" src="portal_media.php?id=<?= (int) $activeMedia['id'] ?>&amp;editor=1" alt="<?= e($heading) ?>">
    <?php endif; ?>
  <?php if ($isAudio): ?>
    <form method="post" action="?tab=banner&amp;edit=<?= e($kind) ?>" data-portal-autosave>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="media_audio_settings">
      <label class="portal-switch">
        <input type="checkbox" role="switch" name="autoplay" value="1" <?= kv_get('portal_audio_autoplay') === '1' ? 'checked' : '' ?>>
        <span>Lecture automatique à l’ouverture de l’accueil</span>
      </label>
      <noscript><button class="btn" type="submit">Enregistrer le réglage audio</button></noscript>
    </form>
    <form method="post" action="?tab=banner&amp;edit=<?= e($kind) ?>" data-portal-autosave>
      <?= csrf_field() ?>
      <input type="hidden" name="action" value="media_audio_global">
      <label class="portal-switch">
        <input type="checkbox" role="switch" name="global_playback" value="1" <?= kv_get('portal_audio_global', '1') === '1' ? 'checked' : '' ?>>
        <span>Lecture sur tout le site</span>
      </label>
      <noscript><button class="btn" type="submit">Enregistrer la lecture sur tout le site</button></noscript>
    </form>
  <?php endif; ?>
  <?php if ($activeMedia): ?>
    <form method="post" action="?tab=banner&amp;edit=<?= e($kind) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="media_id" value="<?= (int) $activeMedia['id'] ?>">
      <div class="portal-editor-actions">
        <span>En cours d’utilisation</span>
        <a href="portal_media.php?id=<?= (int) $activeMedia['id'] ?>&amp;editor=1"><?= e($activeMedia['label']) ?></a>
        <button class="btn btn-ghost" name="action" value="media_remove">Ne plus utiliser</button>
      </div>
    </form>
    <?php if ($isAudio): ?>
      <audio class="portal-media-preview" controls preload="none" aria-label="Audio actif" src="portal_media.php?id=<?= (int) $activeMedia['id'] ?>&amp;editor=1"></audio>
    <?php endif; ?>
  <?php endif; ?>
  <?php if ($files): ?>
    <form method="post" action="?tab=banner&amp;edit=<?= e($kind) ?>" data-media-preview="<?= e($kind) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="kind" value="<?= e($kind) ?>">
      <label>Choisir un fichier du dossier
        <select name="media_file" required>
          <option value="">Sélectionner un fichier</option>
          <?php foreach ($files as $name): ?>
            <option value="<?= e($name) ?>"><?= e($name) ?></option>
          <?php endforeach; ?>
        </select>
      </label>
      <?php if ($isAudio): ?>
        <audio class="portal-media-preview" data-selected-preview controls preload="none" aria-label="Écouter le fichier sélectionné" hidden></audio>
      <?php else: ?>
        <img class="portal-media-preview" data-selected-preview alt="Aperçu de l’image sélectionnée" hidden>
      <?php endif; ?>
      <p data-preview-error role="status" hidden>Aperçu indisponible pour ce fichier.</p>
      <?php if ($isAudio): ?>
        <label><span><input type="checkbox" name="members_only" value="1" <?= !empty($activeMedia['members_only']) ? 'checked' : '' ?>> Réserver aux membres</span></label>
      <?php endif; ?>
      <div>
        <button class="btn btn-gold" name="action" value="media_activate">Utiliser ce fichier</button>
      </div>
    </form>
  <?php else: ?>
    <p>Aucun fichier dans le dossier.</p>
  <?php endif; ?>
  <form method="post" action="?tab=banner&amp;edit=<?= e($kind) ?>" enctype="multipart/form-data">
    <?= csrf_field() ?>
    <input type="hidden" name="kind" value="<?= e($kind) ?>">
    <label>Ajouter un fichier (<?= e(portal_media_limit_label($kind)) ?> maximum)
      <input type="file" name="media" accept="<?= $isAudio ? 'audio/mpeg' : 'image/jpeg,image/png,image/webp' ?>" required>
    </label>
    <div><button class="btn" name="action" value="media_upload">Ajouter au dossier</button></div>
  </form>
  <?php $visibilityBlock = $kind; require __DIR__ . '/portal_visibility_admin_view.php'; ?>
  </dialog>
</section>
<?php endforeach; ?>
