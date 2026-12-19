<?php
declare(strict_types=1);
define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/journal_admin_helpers.php';
$me = require_officer();
header('Cache-Control: no-store');
if (is_post()) {
    try {
        journal_admin_change($_POST, $_FILES['video_file'] ?? []);
        flash('ok', 'Réglage du journal enregistré.');
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    $id = is_string($_POST['id'] ?? null) ? $_POST['id'] : '';
    redirect('journal_admin.php' . ($id !== '' ? '?' . http_build_query(['edit' => $id]) . '#journal-' . rawurlencode($id) : ''));
}
$catalog = journal_catalog();
$videos = journal_video_inventory();
$illustrations = journal_art_inventory();
$editing = $_GET['edit'] ?? '';
page_header('Journal du Daeva', 'admin');
admin_tabs('journal_admin');
?>
<h1>Journal du Daeva</h1>
<p class="lede">Configure le parcours commun aux membres et sa bibliothèque de tutoriels.</p>
<div class="journal-admin-status panel">
  <div><strong><?= site_feature_enabled('journal') ? 'Journal actif' : 'Journal désactivé' ?></strong><p>Les réglages et la progression sont conservés lorsque le journal est désactivé.</p></div>
  <?php if (is_leader($me)): ?><a class="btn btn-ghost" href="site_features.php">Fonctionnalités du site</a><?php endif; ?>
  <?php if (site_feature_enabled('journal')): ?><a class="btn btn-ghost" href="journal.php">Voir le journal</a><?php endif; ?>
</div>
<?php foreach (['missions' => 'Missions du parcours', 'extraTutorials' => 'Tutoriels complémentaires'] as $group => $label): ?>
<section class="journal-admin-group" aria-label="<?= e($label) ?>">
<h2><?= e($label) ?></h2>
<?php if ($group === 'missions'): ?><p class="muted">L’inscription et la liaison Discord restent les deux premières missions. Une mission désactivée sort du parcours, et son tutoriel reste dans la bibliothèque.</p><?php endif; ?>
<?php foreach ($catalog[$group] as $position => $item):
    $priority = !empty($item['priority']);
    $id = $item['id'];
    $video = $item['video'] ?? '@default';
    if ($video === '') $video = '@none';
    $preview = journal_media_url($item);
    $canUp = !$priority && isset($catalog[$group][$position - 1]) && empty($catalog[$group][$position - 1]['priority']);
    $canDown = !$priority && isset($catalog[$group][$position + 1]) && empty($catalog[$group][$position + 1]['priority']);
?>
<details class="panel admin-fold journal-admin-item" id="journal-<?= e($id) ?>"<?= $editing === $id ? ' open' : '' ?>>
  <summary><span><?= e($item['title']) ?></span><span class="journal-admin-badge<?= $item['enabled'] ? ' active' : '' ?>"><?= $priority ? 'Prioritaire' : ($item['enabled'] ? 'Actif' : 'Désactivé') ?></span></summary>
  <div class="admin-fold-body">
    <form method="post" enctype="multipart/form-data" class="form journal-admin-form">
      <?= csrf_field() ?><input type="hidden" name="id" value="<?= e($id) ?>">
      <?php if (!$priority): ?><label class="ra-switch"><span><strong><?= $group === 'missions' ? 'Mission active' : 'Tutoriel actif' ?></strong><small><?= $group === 'missions' ? 'Compte dans les missions obligatoires.' : 'Visible dans la bibliothèque.' ?></small></span><input type="checkbox" role="switch" name="enabled" value="1"<?= $item['enabled'] ? ' checked' : '' ?>><span class="ra-track" aria-hidden="true"></span></label><?php else: ?><p class="muted small">Mission prioritaire · Position <?= $position + 1 ?></p><?php endif; ?>
      <label>Titre<input name="title" required maxlength="100" value="<?= e($item['title']) ?>"></label>
      <?php if ($group === 'missions'): ?><label>Description<textarea name="description" rows="3" required maxlength="600"><?= e($item['description']) ?></textarea></label><?php endif; ?>
      <p class="journal-admin-objective"><strong><?= e($item['objective']) ?></strong><?php if (isset($item['validation'])): ?><small><?= e($item['validation']) ?></small><?php endif; ?></p>
      <label>Instructions du tutoriel<textarea name="instruction" rows="5" required maxlength="2400"><?= e($item['instruction']) ?></textarea></label>
      <div class="journal-admin-media">
        <div><label>Illustration<select name="art"><?php foreach ($illustrations as $art): ?><option value="<?= e($art) ?>"<?= $item['art'] === $art ? ' selected' : '' ?>><?= e($art) ?></option><?php endforeach; ?></select></label><img class="journal-admin-art" src="assets/Background/<?= e(rawurlencode($item['art'])) ?>" loading="lazy" alt="Illustration actuelle"></div>
        <div><label>Vidéo du tutoriel<select name="video"><option value="@default"<?= $video === '@default' ? ' selected' : '' ?>>Tutoriel d’origine</option><option value="@none"<?= $video === '@none' ? ' selected' : '' ?>>Guide écrit uniquement</option><?php if (!in_array($video, ['@default', '@none'], true) && !in_array($video, $videos, true)): ?><option value="<?= e($video) ?>" selected><?= e($video) ?> · indisponible</option><?php endif; ?><?php foreach ($videos as $name): ?><option value="<?= e($name) ?>"<?= $video === $name ? ' selected' : '' ?>><?= e($name) ?></option><?php endforeach; ?></select></label>
        <label>Ajouter et sélectionner une vidéo<input type="file" name="video_file" accept="video/webm,video/mp4,.webm,.mp4"><small>WebM ou MP4 · 24 Mio maximum</small></label>
        <?php if ($preview): ?><a href="<?= e($preview) ?>" target="_blank" rel="noopener">Prévisualiser la vidéo actuelle ↗</a><?php else: ?><p class="muted small">Guide écrit</p><?php endif; ?></div>
      </div>
      <div class="form-actions journal-admin-actions"><button class="btn btn-gold" name="action" value="save">Enregistrer</button><button class="btn btn-ghost" name="action" value="reset" formnovalidate>Rétablir le contenu d’origine</button></div>
    </form>
    <?php if (!$priority): ?><form method="post" class="journal-admin-order"><?= csrf_field() ?><input type="hidden" name="id" value="<?= e($id) ?>"><span class="muted small">Position <?= $position + 1 ?></span><button class="btn btn-ghost" name="action" value="up"<?= !$canUp ? ' disabled' : '' ?>>↑ Monter</button><button class="btn btn-ghost" name="action" value="down"<?= !$canDown ? ' disabled' : '' ?>>↓ Descendre</button></form><?php endif; ?>
  </div>
</details>
<?php endforeach; ?>
</section>
<?php endforeach; ?>
<?php page_footer(runBackgroundTasks: false); ?>
