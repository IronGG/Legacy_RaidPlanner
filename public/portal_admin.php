<?php
declare(strict_types=1);

define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/portal_content.php';
require __DIR__ . '/../src/portal_media.php';
require __DIR__ . '/../src/portal_layout.php';
require __DIR__ . '/../src/portal_visibility.php';
require __DIR__ . '/../src/portal_widgets.php';

header('Cache-Control: no-store');
$me = require_login();
if (!site_has_permission($me, 'manage_portal_layout')) {
    http_response_code(403);
    exit('Gestion de l’accueil réservée aux officiers de la légion.');
}

$showLayout = ($_GET['layout'] ?? null) === '1';
$layoutAudience = ($_GET['audience'] ?? null) === 'public' ? 'public' : 'members';
$layoutUrl = 'portal_admin.php?layout=1&audience=' . $layoutAudience;

if (is_post()) {
    try {
        if (($_POST['action'] ?? null) === 'save_widget') {
            portal_widget_save($_POST['widget'] ?? null, $_POST);
            flash('ok', 'Réglages du bloc enregistrés.');
        } elseif (($_POST['action'] ?? null) === 'save_visibility') {
            portal_save_visibility($_POST['visibility_block'] ?? null, $_POST['visible_to'] ?? []);
            flash('ok', 'Visibilité enregistrée.');
        } elseif (in_array($_POST['action'] ?? null, ['save_layout', 'apply_model_layout'], true)) {
            $layout = $_POST['action'] === 'apply_model_layout' ? portal_model_layout($layoutAudience)
                : json_decode(is_string($_POST['layout'] ?? null) ? $_POST['layout'] : '', true);
            if (!portal_layout_valid($layout, $layoutAudience)) {
                throw new InvalidArgumentException('Disposition invalide.');
            }
            if (!$showLayout) {
                throw new InvalidArgumentException('Ouvre la disposition à modifier.');
            }
            kv_set(portal_layout_storage_key($layoutAudience), json_encode($layout, JSON_THROW_ON_ERROR));
            flash('ok', 'Disposition enregistrée.');
        } elseif (($_POST['action'] ?? null) === 'media_audio_settings') {
            kv_set('portal_audio_autoplay', ($_POST['autoplay'] ?? null) === '1' ? '1' : '0');
            flash('ok', 'Réglage audio enregistré.');
        } elseif (($_POST['action'] ?? null) === 'media_audio_global') {
            kv_set('portal_audio_global', ($_POST['global_playback'] ?? null) === '1' ? '1' : '0');
            flash('ok', 'Réglage audio enregistré.');
        } elseif (($_POST['action'] ?? null) === 'media_upload') {
            portal_media_upload($_POST['kind'] ?? null, $_FILES['media'] ?? []);
            flash('ok', 'Fichier ajouté au dossier. Tu peux maintenant le sélectionner.');
        } elseif (($_POST['action'] ?? null) === 'media_activate') {
            portal_media_activate($_POST);
            flash('ok', 'Média activé.');
        } elseif (($_POST['action'] ?? null) === 'media_remove') {
            $id = filter_input(INPUT_POST, 'media_id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$id) {
                throw new InvalidArgumentException('Média invalide.');
            }
            q("DELETE FROM portal_media WHERE id = ? AND kind IN ('banner', 'audio', 'emblem')", [$id]);
            flash('ok', 'Média retiré.');
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    }
    $edit = $_GET['edit'] ?? null;
    $editItems = array_keys(portal_visibility_labels());
    redirect($showLayout ? $layoutUrl : 'portal_admin.php' . (in_array($edit, $editItems, true) ? '?edit=' . $edit : ''));
}

page_header('Personnaliser l’accueil', 'portal_admin', true);
?>
<div class="portal-editor">
<header class="portal-editor-header">
  <h1>Personnaliser l’accueil</h1>
  <div class="portal-editor-actions">
    <a class="btn btn-gold" href="home.php?preview=1">Aperçu des brouillons</a>
    <?php if (site_feature_enabled('portal')): ?>
      <a class="btn btn-ghost" href="home.php">Voir l’accueil public</a>
    <?php else: ?>
      <a class="btn btn-ghost" href="home.php?preview=public">Prévisualiser l’accueil public</a>
    <?php endif; ?>
    <?php if (is_leader($me)): ?><a class="btn btn-ghost" href="site_features.php">Fonctionnalités</a><?php endif; ?>
  </div>
</header>

<?php if ($showLayout): ?>
  <?php require __DIR__ . '/../src/portal_layout_admin_view.php'; ?>
<?php else: ?>

<div class="portal-launchers">
<a class="portal-launcher-link" href="?layout=1">
  <span class="portal-launcher-icon" aria-hidden="true">▦</span>
  <strong>Disposition de l’accueil</strong>
  <small>Place les blocs sur la page, règle leur taille et choisis le nombre de colonnes.</small>
</a>
<?php
$icons = ['presentation' => '✦', 'reglement' => '§', 'actualites' => '✎', 'recrutement' => '♟'];
$descriptions = [
    'events' => 'Choisis qui peut consulter les prochains événements.',
    'official' => 'Règle la visibilité des annonces, mises à jour et événements AION 2.',
    'stats' => 'Choisis les compteurs visibles sur le portail.',
    'discord' => 'Renseigne l’invitation et le message de la légion.',
    'signups' => 'Règle le nombre de sorties et la visibilité du bloc personnel.',
];
?>
<?php foreach (portal_labels() as $visibilityBlock => $label): ?>
  <section class="portal-launcher">
    <a class="portal-launcher-link" href="?edit=<?= e($visibilityBlock) ?>" data-portal-edit="dialog-<?= e($visibilityBlock) ?>">
      <span class="portal-launcher-icon" aria-hidden="true"><?= e($icons[$visibilityBlock]) ?></span>
      <strong><?= e($label) ?></strong>
      <small>Choisis qui peut consulter ce contenu.</small>
    </a>
    <dialog class="portal-editor-card portal-edit-dialog" id="dialog-<?= e($visibilityBlock) ?>" aria-labelledby="dialog-title-<?= e($visibilityBlock) ?>"<?= ($_GET['edit'] ?? null) === $visibilityBlock ? ' open' : '' ?>>
      <header class="portal-card-header">
        <h2 id="dialog-title-<?= e($visibilityBlock) ?>"><?= e($label) ?></h2>
        <a class="btn btn-ghost" href="portal_admin.php" data-portal-close>Fermer</a>
      </header>
      <?php require __DIR__ . '/../src/portal_visibility_admin_view.php'; ?>
      <a class="btn btn-ghost" href="legion_content.php?edit=<?= e($visibilityBlock) ?>">Modifier le contenu</a>
    </dialog>
  </section>
<?php endforeach; ?>
<?php require __DIR__ . '/../src/portal_media_admin_view.php'; ?>
<?php foreach (['events' => '◷', 'official' => '✧', 'stats' => '▥', 'discord' => '✦', 'signups' => '✓'] as $visibilityBlock => $icon): ?>
  <?php $label = portal_visibility_labels()[$visibilityBlock]; ?>
  <a class="portal-launcher-link" href="?edit=<?= e($visibilityBlock) ?>" data-portal-edit="dialog-<?= e($visibilityBlock) ?>">
    <span class="portal-launcher-icon" aria-hidden="true"><?= e($icon) ?></span>
    <strong><?= e($label) ?></strong>
    <?php if (isset($descriptions[$visibilityBlock])): ?><small><?= e($descriptions[$visibilityBlock]) ?></small><?php endif; ?>
  </a>
  <dialog class="portal-editor-card portal-edit-dialog" id="dialog-<?= e($visibilityBlock) ?>" aria-labelledby="dialog-title-<?= e($visibilityBlock) ?>"<?= ($_GET['edit'] ?? null) === $visibilityBlock ? ' open' : '' ?>>
    <header class="portal-card-header">
      <h2 id="dialog-title-<?= e($visibilityBlock) ?>"><?= e($label) ?></h2>
      <a class="btn btn-ghost" href="portal_admin.php" data-portal-close>Fermer</a>
    </header>
    <?php if (in_array($visibilityBlock, ['stats', 'discord', 'signups'], true)): ?>
      <?php require __DIR__ . '/../src/portal_widget_admin_view.php'; ?>
    <?php endif; ?>
    <?php require __DIR__ . '/../src/portal_visibility_admin_view.php'; ?>
  </dialog>
<?php endforeach; ?>
</div>
<?php endif; ?>
</div>
<?php page_footer(runBackgroundTasks: false);
