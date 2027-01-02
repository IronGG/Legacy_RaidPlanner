<?php
declare(strict_types=1);

define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/portal_visibility.php';

$member = current_member();
$canManage = $member && site_has_permission($member, 'manage_announcements');
$preview = isset($_GET['preview']) && $member && site_has_permission($member, 'manage_legion_content');
if (!site_feature_enabled('legion_announcements') && (is_post() || !$preview)) {
    header('Cache-Control: private, no-store');
    http_response_code(is_post() ? 403 : 404);
    exit('Les annonces de la Légion sont désactivées.');
}
if (is_post()) {
    if (!$canManage) {
        http_response_code(403);
        exit('Publication réservée à l’équipe de la légion.');
    }
    $action = $_POST['announcement_action'] ?? null;
    try {
        flash('ok', portal_change_announcement($action, $_POST));
        redirect('annonce.php');
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
        if (!in_array($action, ['publish', 'edit'], true)) {
            redirect('annonce.php');
        }
    }
}
$id = $_GET['id'] ?? null;
$announcements = [];
if ($preview || $canManage || portal_can_view('actualites', $member)) {
    $block = portal_blocks($preview)['actualites'] ?? null;
    if ($block && $block['title'] !== '') {
        $announcements = portal_announcements($block['body']);
    }
}

$editId = $canManage && !$preview ? ($_GET['modifier'] ?? null) : null;
$editing = null;
if (is_string($editId)) {
    foreach ($announcements as $item) {
        if (portal_announcement_id($item) === $editId) {
            $editing = $item;
            break;
        }
    }
}
if ($editId !== null && $editing === null) {
    flash('error', 'Cette annonce est indisponible.');
    redirect('annonce.php');
}
$formTitle = $editing ? 'Modifier l’annonce' : 'Nouvelle annonce';
$formUrl = $editing ? 'annonce.php?modifier=' . $editId : 'annonce.php?nouvelle=1';
$announcement = null;
if (is_string($id) && preg_match('/\A[a-f0-9]{64}\z/D', $id)) {
    foreach ($announcements as $item) {
        if (portal_announcement_id($item) === $id) {
            $announcement = $item;
            break;
        }
    }
}

header('Cache-Control: private, no-store');
if ($id !== null && $announcement === null) {
    http_response_code(404);
}
$title = $id === null ? 'Annonces de la légion' : ($announcement['title'] ?? 'Annonce indisponible');
$homeUrl = site_home_url($member !== null);
$returnUrl = $id === null
    ? ($preview ? 'home.php?preview=1#actualites' : $homeUrl . ($homeUrl === 'home.php' ? '#actualites' : ''))
    : 'annonce.php' . ($preview ? '?preview=1' : '');
page_header($title, 'home', true);
?>
<article class="portal-rules-page">
  <a href="<?= e($returnUrl) ?>">← <?= $id === null ? 'Retour à l’accueil' : 'Retour aux annonces' ?></a>
  <header class="portal-rules-hero"><h1><?= e($title) ?></h1></header>
  <?php if ($id === null): ?>
    <?php if ($canManage && !$preview): ?>
      <a class="btn btn-gold" href="annonce.php?nouvelle=1" data-portal-edit="new-legion-announcement">Nouvelle annonce</a>
      <dialog class="portal-editor-card portal-edit-dialog portal-new-announcement" id="new-legion-announcement"
              aria-labelledby="new-announcement-title"<?= ($editing || isset($_GET['nouvelle'])) ? ' open' : '' ?> data-portal-return>
        <header class="portal-card-header">
          <h2 id="new-announcement-title"><?= e($formTitle) ?></h2>
          <a class="btn btn-ghost" href="annonce.php" data-portal-close>Fermer</a>
        </header>
        <form method="post" action="<?= e($formUrl) ?>">
          <?= csrf_field() ?>
          <?php if ($editing): ?><input type="hidden" name="announcement_id" value="<?= e($editId) ?>"><?php endif; ?>
          <label>Titre<input name="title" maxlength="120" required
              value="<?= e(is_string($_POST['title'] ?? null) ? $_POST['title'] : ($editing['title'] ?? '')) ?>"></label>
          <label>Texte<textarea name="body" rows="8" maxlength="12000" required><?= e(is_string($_POST['body'] ?? null) ? $_POST['body'] : ($editing['body'] ?? '')) ?></textarea></label>
          <button class="btn btn-gold" name="announcement_action" value="<?= $editing ? 'edit' : 'publish' ?>"><?= $editing ? 'Enregistrer' : 'Publier' ?></button>
        </form>
      </dialog>
    <?php endif; ?>
    <?php if (!$announcements): ?>
      <p>Aucune annonce disponible.</p>
    <?php else: ?>
      <ul class="portal-news-items portal-legion-news">
        <?php foreach ($announcements as $item): ?>
          <li class="portal-news-category portal-announcement-row">
            <a class="portal-legion-announcement"
               href="annonce.php?id=<?= e(portal_announcement_id($item)) ?><?= $preview ? '&amp;preview=1' : '' ?>">
              <strong><?= e($item['title']) ?></strong>
              <span aria-hidden="true">→</span>
            </a>
            <?php if ($canManage && !$preview): ?>
              <div class="portal-announcement-actions">
                <a class="btn btn-ghost" href="annonce.php?modifier=<?= e(portal_announcement_id($item)) ?>">Modifier</a>
                <form method="post" action="annonce.php" data-confirm="<?= e('Supprimer l’annonce « ' . $item['title'] . ' » ?') ?>">
                <?= csrf_field() ?>
                <input type="hidden" name="announcement_id" value="<?= e(portal_announcement_id($item)) ?>">
                <button class="btn btn-ghost portal-announcement-trash" name="announcement_action" value="delete"
                        aria-label="<?= e('Supprimer ' . $item['title']) ?>" title="Supprimer cette annonce">
                  <span aria-hidden="true">🗑</span>
                </button>
                </form>
              </div>
            <?php endif; ?>
          </li>
        <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  <?php elseif ($announcement && $announcement['body'] !== ''): ?>
    <div class="portal-block portal-rules-copy portal-announcement-copy"><?= e($announcement['body']) ?></div>
  <?php endif; ?>
</article>
<?php page_footer(runBackgroundTasks: false);
