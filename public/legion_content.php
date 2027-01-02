<?php
declare(strict_types=1);
define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/portal_content.php';

$member = require_login();
$officer = site_has_permission($member, 'manage_legion_content');
if (!$officer && !site_has_permission($member, 'manage_announcements')) {
    http_response_code(403);
    exit('Accès réservé à l’équipe de la légion.');
}
header('Cache-Control: no-store');
$edit = $_GET['edit'] ?? null;
if ($edit === 'actualites' || !$officer) {
    redirect('annonce.php');
}
$labels = array_diff_key(portal_labels(), ['actualites' => true]);
if (is_post()) {
    $key = $_POST['block'] ?? null;
    if (!is_string($key) || !isset($labels[$key])) {
        http_response_code(403);
        exit('Ce bloc est réservé aux officiers.');
    }
    try {
        flash('ok', portal_save($_POST));
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('legion_content.php?edit=' . $key);
}
$drafts = portal_blocks(true);
$published = portal_blocks(false);
$icons = ['presentation' => '✧', 'reglement' => '§', 'recrutement' => '♟'];
$descriptions = [
    'presentation' => 'Rédige la présentation de la Légion.',
    'reglement' => 'Mets à jour les règles de la Légion.',
    'recrutement' => 'Définis le message et les priorités de recrutement.',
];
page_header('Contenu de la Légion', 'admin', true);
admin_tabs('legion_content');
?>
<div class="portal-editor">
  <header class="portal-editor-header">
    <h1>Contenu de la Légion</h1>
      <a class="btn btn-ghost" href="home.php?preview=1">Aperçu des brouillons</a>
  </header>
  <div class="portal-launchers">
<?php foreach ($labels as $key => $label): ?>
  <?php $draft = $drafts[$key] ?? ['title' => $label, 'body' => '', 'revision' => 0]; ?>
  <section class="portal-launcher" data-block="<?= e($key) ?>">
    <a class="portal-launcher-link" href="?edit=<?= e($key) ?>" data-portal-edit="dialog-<?= e($key) ?>" aria-label="Modifier la rubrique <?= e($label) ?>">
      <span class="portal-launcher-icon" aria-hidden="true"><?= e($icons[$key]) ?></span>
      <strong><?= e($label) ?></strong>
      <small><?= e($descriptions[$key]) ?></small>
      <?php if (isset($published[$key])): ?>
        <span class="portal-card-status"><?= $published[$key]['title'] === $draft['title'] && $published[$key]['body'] === $draft['body']
            && ($key !== 'recrutement' || portal_recruitment_priorities(true) === portal_recruitment_priorities(false))
            ? 'Publié' : 'Brouillon en attente' ?></span>
      <?php else: ?>
        <span class="portal-card-status"><?= isset($drafts[$key]) ? 'Brouillon' : 'Non publié' ?></span>
      <?php endif; ?>
    </a>
    <dialog class="portal-editor-card portal-edit-dialog portal-content-dialog" id="dialog-<?= e($key) ?>" aria-labelledby="dialog-title-<?= e($key) ?>"<?= $edit === $key ? ' open' : '' ?>>
      <header class="portal-card-header">
        <h2 id="dialog-title-<?= e($key) ?>"><span class="portal-dialog-icon" aria-hidden="true"><?= e($icons[$key]) ?></span><?= e($label) ?></h2>
        <a class="btn btn-ghost" href="legion_content.php" data-portal-close>Fermer</a>
      </header>
    <div>
    <form method="post" class="portal-dialog-main">
      <?= csrf_field() ?>
      <input type="hidden" name="block" value="<?= e($key) ?>">
      <input type="hidden" name="revision" value="<?= (int) $draft['revision'] ?>">
        <label>Titre <input name="title" maxlength="120" value="<?= e($draft['title']) ?>"></label>

      <?php if ($key === 'recrutement'): ?>
        <?php $priorities = portal_recruitment_priorities(true); ?>
        <fieldset class="portal-recruitment-settings">
          <legend>Priorités par classe</legend>
          <?php foreach (portal_recruitment_classes() as $id => $class): ?>
            <label>
              <span><?= class_icon($class, 26) ?><?= e($class) ?></span>
              <select name="priorities[<?= (int) $id ?>]" aria-label="Priorité pour <?= e($class) ?>">
                <option value="">Ne pas afficher</option>
                <?php foreach (portal_recruitment_levels() as $value => $label): ?>
                  <option value="<?= e($value) ?>"<?= ($priorities[$id] ?? '') === $value ? ' selected' : '' ?>><?= e($label) ?></option>
                <?php endforeach; ?>
              </select>
            </label>
          <?php endforeach; ?>
        </fieldset>
      <?php endif; ?>
        <label><?= $key === 'recrutement' ? 'Message de recrutement (facultatif)' : 'Contenu' ?>
          <textarea name="body" rows="<?= $key === 'recrutement' ? 3 : 6 ?>" maxlength="12000"><?= e($draft['body']) ?></textarea>
        </label>

      <div class="portal-editor-actions portal-dialog-actions">
        <button class="btn" name="action" value="draft">Enregistrer le brouillon</button>
        <button class="btn btn-gold" name="action" value="publish">Publier</button>
        <?php if (isset($published[$key])): ?>
          <button class="btn btn-ghost" name="action" value="unpublish">Retirer de l’accueil</button>
        <?php endif; ?>
      </div>
    </form>

    </div>
    </dialog>
  </section>
<?php endforeach; ?>

</div></div>
<?php page_footer(runBackgroundTasks: false);
