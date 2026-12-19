<?php
declare(strict_types=1);

define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/content_export.php';
require __DIR__ . '/../src/content_import.php';

$me = require_login();
if (!is_leader($me)) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}
header('Cache-Control: no-store');

$categories = ['raid' => 'Raids', 'dungeon' => 'Donjons'];
$preview = [];
$conflicts = [];
if (is_post() && isset($_POST['import_action'])) {
    $action = $_POST['import_action'];
    $upload = $_FILES['archive'] ?? [];
    try {
        if ($action === 'analyze') {
            if (($upload['error'] ?? null) !== UPLOAD_ERR_OK || !is_uploaded_file($upload['tmp_name'])) {
                throw new RuntimeException('Sélectionne une archive ZIP valide.');
            }
            [$preview] = content_import_read($upload['tmp_name']);
            $conflicts = array_map('content_import_conflict', $preview);
            $directory = dirname(cfg('db_path'));
            $cutoff = time() - 1800;
            foreach (glob($directory . '/content-import-*') ?: [] as $staged) {
                if (is_file($staged) && !is_link($staged) && filemtime($staged) < $cutoff) {
                    @unlink($staged);
                }
            }
            $token = bin2hex(random_bytes(16));
            $path = $directory . '/content-import-' . $token;
            if (!move_uploaded_file($upload['tmp_name'], $path)) {
                throw new RuntimeException('Impossible de préparer l’archive.');
            }
            chmod($path, 0600);
            $_SESSION['content_import_review'] = [
                'token' => $token,
                'conflicts' => $conflicts,
            ];
        } elseif ($action === 'apply') {
            $review = $_SESSION['content_import_review'] ?? [];
            $token = $review['token'] ?? null;
            $submitted = $_POST['review_token'] ?? null;
            if (!is_string($token) || !is_string($submitted) || !hash_equals($token, $submitted)) {
                throw new RuntimeException('Cette analyse a expiré. Dépose à nouveau le ZIP.');
            }
            $path = dirname(cfg('db_path')) . '/content-import-' . $token;
            if (!is_file($path) || is_link($path) || filemtime($path) < time() - 1800) {
                throw new RuntimeException('Cette analyse a expiré. Dépose à nouveau le ZIP.');
            }
            [$items, $images] = content_import_read($path);
            $selection = $_POST['selected'] ?? [];
            if (!is_array($selection) || count($selection) > count($items) || !$selection) {
                throw new RuntimeException('Sélection d’activités invalide.');
            }
            $decisions = $_POST['conflict'] ?? [];
            if (!is_array($decisions) || count($decisions) > count($items)) {
                throw new RuntimeException('Décisions de conflit invalides.');
            }
            if (in_array('replace_presentation', $decisions, true) && ($_POST['confirm_replace'] ?? null) !== '1') {
                throw new RuntimeException('Confirme le remplacement de la présentation.');
            }
            $counts = content_import_apply($items, $images, $selection, $decisions, $review['conflicts'] ?? []);
            unset($_SESSION['content_import_review']);
            if (!@unlink($path)) {
                error_log('Legacy: nettoyage du ZIP temporaire impossible.');
            }
            error_log(sprintf('Legacy content import actor=%d added=%d replaced=%d skipped=%d',
                (int) $me['id'], $counts['added'], $counts['replaced'], $counts['skipped']));
            flash('ok', sprintf('%d élément(s) ajouté(s), %d présentation(s) remplacée(s), %d élément(s) ignoré(s).',
                $counts['added'], $counts['replaced'], $counts['skipped']));
            redirect('content_transfer.php');
        } else {
            throw new RuntimeException('Action inconnue.');
        }
    } catch (Throwable $error) {
        flash('error', get_class($error) === RuntimeException::class ? $error->getMessage() : 'Impossible de traiter l’archive.');
        redirect('content_transfer.php');
    }
} elseif (is_post()) {
    $archive = null;
    try {
        $type = $_POST['export_type'] ?? null;
        $archive = content_export_folders($_POST['folders'] ?? [], $type);
        $filename = $type === 'catalog' ? 'legacy-catalogue.zip' : 'legacy-medias.zip';
        error_log(sprintf('Legacy content export actor=%d', (int) $me['id']));
        session_write_close();
        header('Content-Type: application/zip');
        header('Content-Disposition: attachment; filename="' . $filename . '"');
        header('Content-Length: ' . filesize($archive));
        readfile($archive);
    } catch (RuntimeException $error) {
        flash('error', $error->getMessage());
        redirect('content_transfer.php');
    } finally {
        if ($archive !== null) {
            unlink($archive);
        }
    }
    exit;
}

page_header('Transfert de contenu', 'admin', true);
admin_tabs('stored_files');
?>
<div class="content-transfer">
<h1>Transfert de contenu</h1>
<section class="panel transfer-panel" aria-labelledby="transfer-export-title">
  <h2 id="transfer-export-title">Exporter le catalogue</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="export_type" value="catalog">
    <fieldset class="transfer-group">
      <legend>Activités à inclure</legend>
      <div class="transfer-grid">
        <?php foreach ($categories as $kind => $label):
            $count = count(content_export_catalog($kind));
        ?>
          <label class="transfer-choice">
            <input type="checkbox" name="folders[]" value="<?= e($kind) ?>" <?= $count === 0 ? 'disabled' : '' ?>>
            <span><strong><?= e($label) ?></strong><small><?= $count ?> activité<?= $count === 1 ? '' : 's' ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <button class="btn btn-gold">Exporter le catalogue</button>
  </form>
</section>
<section class="panel transfer-panel" aria-labelledby="transfer-media-title">
  <h2 id="transfer-media-title">Exporter les médias</h2>
  <form method="post">
    <?= csrf_field() ?>
    <input type="hidden" name="export_type" value="media">
    <fieldset class="transfer-group">
      <legend>Dossiers de médias</legend>
      <div class="transfer-grid">
        <?php foreach (CONTENT_MEDIA_FOLDERS as $folder => [$label]):
            $count = count(content_media_inventory($folder));
        ?>
          <label class="transfer-choice">
            <input type="checkbox" name="folders[]" value="<?= e($folder) ?>" <?= $count === 0 ? 'disabled' : '' ?>>
            <span><strong><?= e($label) ?></strong><small><?= $count ?> fichier<?= $count === 1 ? '' : 's' ?></small></span>
          </label>
        <?php endforeach; ?>
      </div>
    </fieldset>
    <button class="btn btn-gold">Exporter les dossiers</button>
  </form>
</section>
<section class="panel transfer-panel" aria-labelledby="transfer-import-title">
<h2 id="transfer-import-title">Importer</h2>
<?php if (!$preview): ?>
  <form method="post" enctype="multipart/form-data" class="transfer-import">
    <?= csrf_field() ?>
    <label>Archive ZIP <input type="file" name="archive" accept=".zip" required></label>
    <button class="btn" name="import_action" value="analyze">Analyser</button>
  </form>
<?php else: ?>
  <form method="post" class="transfer-import">
    <?= csrf_field() ?>
    <p class="transfer-review-count"><?= count($preview) ?> élément<?= count($preview) === 1 ? '' : 's' ?> dans l’archive</p>
    <div class="transfer-review">
    <?php foreach ($preview as $index => $item):
        $isMedia = $item['kind'] === 'media';
        $category = $isMedia ? CONTENT_MEDIA_FOLDERS[$item['folder']][0] : $categories[$item['kind']];
        $hasInstance = $isMedia || content_import_instance($item['instance']) !== false;
        $hasConflict = (bool) $conflicts[$index];
    ?>
      <article class="transfer-review-card">
        <label class="transfer-review-choice">
          <input type="checkbox" name="selected[]" value="<?= (int) $index ?>" <?= !$hasInstance && !$hasConflict ? 'disabled' : '' ?>>
          <span>
            <small><?= e($category) ?></small>
            <strong><?= e($item['name']) ?></strong>
            <?php if (!$isMedia): ?><span><?= e($item['instance']) ?><?= $hasInstance ? '' : ' · Instance manquante' ?></span><?php endif; ?>
          </span>
        </label>
        <?php if ($hasConflict): ?>
          <label class="transfer-review-conflict">
            <span>Nom déjà utilisé</span>
            <select name="conflict[<?= (int) $index ?>]">
              <option value="ignore">Ignorer</option>
              <?php if ($hasInstance): ?>
                <option value="copy">Créer « <?= e(content_import_copy_name($item)) ?> »</option>
              <?php endif; ?>
              <option value="replace_presentation">Remplacer la description, l’illustration et l’ordre</option>
            </select>
          </label>
        <?php endif; ?>
      </article>
    <?php endforeach; ?>
    </div>
    <?php if (array_filter($conflicts)): ?>
      <label class="transfer-confirm">
        <input type="checkbox" name="confirm_replace" value="1">
        <span>Confirmer les remplacements de présentation sélectionnés</span>
      </label>
    <?php endif; ?>
    <input type="hidden" name="review_token" value="<?= e($token) ?>">
    <div class="transfer-review-actions">
      <button class="btn btn-gold" name="import_action" value="apply">Importer la sélection</button>
    </div>
  </form>
<?php endif; ?>
</section>
</div>
<?php page_footer(runBackgroundTasks: false);
