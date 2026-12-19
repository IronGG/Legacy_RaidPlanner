<?php
declare(strict_types=1);
define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/portal_media.php';

$me = require_login();
if (!is_leader($me)) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}
header('Cache-Control: no-store');

$groupsByFolder = [
    'banner' => 'Bannières du portail',
    'audio' => 'Hymnes du portail',
    'emblem' => 'Emblèmes du portail',
    'trash' => 'Corbeille',
];
$assetFolders = [
    'backgrounds' => ['Décors et ressources du thème', 'assets/Background'],
    'raids' => ['Images de raids', 'assets/raids'],
    'dungeons' => ['Images de donjons', 'assets/dungeons'],
    'classes' => ['Classes', 'assets/classes'],
    'icons' => ['Icônes personnalisées', 'assets/classes/custom'],
    'docs' => ['Documentation', 'assets/docs'],
    'journal' => ['Vidéos des tutoriels', 'assets/journal'],
];
$folder = $_GET['folder'] ?? '';
if (!is_string($folder) || !isset(($groupsByFolder + $assetFolders + ['avatars' => true])[$folder])) {
    $folder = '';
}
$folderUrl = 'stored_files.php' . ($folder !== '' ? '?' . http_build_query(['folder' => $folder]) : '');

if (is_post()) {
    $kind = $_POST['kind'] ?? null;
    $name = $_POST['file'] ?? null;
    $action = $_POST['action'] ?? null;
    try {
        if ($action === 'trash_select') {
            $selection = $_POST['trash_files'] ?? [];
            if (!is_array($selection) || !$selection || array_filter($selection, static fn($value): bool =>
                !is_string($value) || !str_contains($value, ':'))) {
                throw new InvalidArgumentException('Coche au moins un fichier à déplacer.');
            }
            $moved = 0;
            $errors = [];
            foreach (array_unique($selection) as $choice) {
                [$kind, $name] = explode(':', $choice, 2);
                try {
                    portal_move_media_file($kind, $name, false);
                    $moved++;
                } catch (InvalidArgumentException $exception) {
                    $errors[] = $exception->getMessage();
                }
            }
            if ($errors) {
                flash('error', sprintf('%d déplacé(s), %d non déplacé(s). %s', $moved, count($errors), implode(' ', array_unique($errors))));
            } else {
                flash('ok', sprintf('%d fichier(s) déplacé(s) dans la corbeille.', $moved));
            }
        } elseif ($action === 'restore') {
            portal_move_media_file($kind, $name, true);
            flash('ok', 'Fichier restauré.');
        } elseif ($action === 'purge') {
            portal_purge_media_file($kind, $name, ($_POST['confirm'] ?? null) === '1');
            flash('ok', 'Fichier supprimé de la corbeille.');
        } else {
            throw new InvalidArgumentException('Action inconnue.');
        }
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect($folderUrl);
}

$groups = [];
$trashRows = [];

$activeFiles = [];
foreach (q("SELECT kind, label, source_file, content FROM portal_media WHERE kind IN ('banner', 'audio', 'emblem')") as $media) {
    $activeFiles[$media['kind']][] = $media;
}
foreach (['banner', 'audio', 'emblem'] as $kind) {
    $rows = [];
    foreach (portal_media_files($kind) as $name) {
        $bundled = portal_media_is_bundled($kind, $name);
        $path = portal_media_file_path($kind, $name);
        $size = @filesize($path);
        $used = array_filter($activeFiles[$kind] ?? [], static fn(array $media): bool => portal_media_is_in_use($media, $kind, $name));
        if ($size !== false) {

            $rows[] = [
                'kind' => $kind, 'name' => $name, 'bytes' => $size,
                'uses' => array_column($used, 'label'), 'bundled' => $bundled,
            ];
        }
    }
    usort($rows, static fn(array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
    $groups[$kind] = ['label' => $groupsByFolder[$kind], 'rows' => $rows];
    foreach (portal_media_trash_files($kind) as $name) {
        $size = @filesize(portal_media_stored_path($kind, $name, true));
        if ($size !== false) {
            $trashRows[] = ['kind' => $kind, 'name' => $name, 'bytes' => $size];
        }
    }
}
usort($trashRows, static fn(array $a, array $b): int => $b['bytes'] <=> $a['bytes']);
if ($folder !== '') {
    $groups = array_intersect_key($groups, [$folder => true]);
}
$hasMovableFiles = false;
foreach ($groups as $group) {
    foreach ($group['rows'] as $row) {
        $hasMovableFiles = $hasMovableFiles || (!$row['uses'] && !$row['bundled']);
    }
}
$free = @disk_free_space(dirname(cfg('db_path')));
$formatSize = static function (int|float $bytes): string {
    return $bytes < 1024 * 1024
        ? number_format($bytes / 1024, 1, ',', ' ') . ' Kio'
        : number_format($bytes / (1024 * 1024), 2, ',', ' ') . ' Mio';
};
$dataDir = dirname(cfg('db_path'));
$otherFolders = [];
foreach ($assetFolders as $key => [$label, $relative]) {
    $otherFolders[$key] = [$label, [__DIR__ . '/' . $relative], $relative];
}
$otherFolders['avatars'] = ['Avatars de comptes', [$dataDir . '/media/avatars', $dataDir . '/avatars'], null];
$otherUsage = [];
foreach ($otherFolders as $key => [$label, $directories, $relative]) {
    if ($folder !== '' && $folder !== $key) {
        continue;
    }
    $files = [];
    foreach ($directories as $directory) {
        if (is_link($directory)) {
            continue;
        }
        foreach (glob($directory . '/*') ?: [] as $path) {
            $bytes = is_file($path) && !is_link($path) ? @filesize($path) : false;
            if ($bytes !== false) {
                $files[] = ['name' => basename($path), 'bytes' => $bytes];
            }
        }
    }
    $otherUsage[$key] = ['label' => $label, 'path' => $relative, 'files' => $files];
}
page_header('Fichiers stockés', 'admin', true);
admin_tabs('stored_files');
?>
<h1>Fichiers stockés</h1><p><a href="content_transfer.php">Transfert de contenu</a></p>
<section class="panel" aria-labelledby="stored-trash-title">
  <h2 id="stored-trash-title">Corbeille</h2>
  <?php if (!$trashRows): ?>
    <p>La corbeille est vide.</p>
  <?php else: ?>
    <ul class="access-list">
      <?php foreach ($trashRows as $row): ?>
        <li>
          <span><?= e($row['name']) ?> · <?= e($formatSize($row['bytes'])) ?> · <?= e($groupsByFolder[$row['kind']]) ?></span>
          <form method="post">
            <?= csrf_field() ?>
            <input type="hidden" name="kind" value="<?= e($row['kind']) ?>">
            <input type="hidden" name="file" value="<?= e($row['name']) ?>">
            <button class="btn btn-ghost" name="action" value="restore">Restaurer</button>
            <details>
              <summary>Supprimer définitivement</summary>
              <label><input type="checkbox" name="confirm" value="1"> Confirmer la suppression de ce fichier</label>
              <button class="btn btn-ghost" name="action" value="purge">Supprimer le fichier</button>
            </details>
          </form>
        </li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
</section>
<form class="panel" method="get">
  <label>Afficher un dossier
    <select name="folder">
      <option value="">Tous les dossiers</option>
      <?php foreach ($groupsByFolder as $key => $label): ?>
        <option value="<?= e($key) ?>" <?= $folder === $key ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
      <?php foreach ($otherFolders as $key => [$label]): ?>
        <option value="<?= e($key) ?>" <?= $folder === $key ? 'selected' : '' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
  </label>
  <button class="btn btn-ghost">Afficher</button>
</form>
<ul>
  <li>Espace disponible <?= $free === false ? 'indisponible' : e($formatSize($free)) ?></li>
</ul>
<?php if ($groups): ?>
<form method="post">
  <?= csrf_field() ?>
  <?php if ($hasMovableFiles): ?>
    <p><button class="btn btn-ghost" name="action" value="trash_select">Mettre la sélection à la corbeille</button></p>
  <?php endif; ?>
<?php foreach ($groups as $group): ?>
  <details class="panel" open>
    <summary><?= e($group['label']) ?>
      · <?= count($group['rows']) ?> · <?= e($formatSize(array_sum(array_column($group['rows'], 'bytes')))) ?>
    </summary>
    <?php if (!$group['rows']): ?>
      <p>Aucun fichier.</p>
    <?php else: ?>
      <ul class="access-list">
      <?php foreach ($group['rows'] as $row):
          ['kind' => $kind, 'name' => $name, 'bytes' => $bytes] = $row;
          $uses = $row['uses'] ?? [];
          $bundled = $row['bundled'] ?? false;
          $preview = 'portal_media.php?' . http_build_query(['preview'=>1, 'kind'=>$kind, 'file'=>$name]);
      ?>
        <li>
          <label style="display:inline-flex;align-items:flex-start;gap:.55rem">
            <input type="checkbox" name="trash_files[]" value="<?= e($kind . ':' . $name) ?>"
                   <?= $uses || $bundled ? 'disabled' : '' ?>
                   style="width:1rem;height:1rem;flex:none">
            <span><?= e($name) ?> · <?= e($formatSize($bytes)) ?></span>
          </label>
          <span><?= $uses ? 'Utilisé par le portail · ' . e(implode(', ', $uses)) : 'Inutilisé' ?><?= $bundled ? ' · Ressource fournie' : '' ?></span>
          <a href="<?= e($preview) ?>" target="_blank" rel="noopener">Prévisualiser</a>
        </li>
      <?php endforeach; ?>
      </ul>
    <?php endif; ?>
  </details>
<?php endforeach; ?>
</form>
<?php endif; ?>
<?php foreach ($otherUsage as $key => $inventory): ?>
  <details class="panel"<?= $folder === $key ? ' open' : '' ?>>
    <summary><?= e($inventory['label']) ?> · <?= count($inventory['files']) ?> · <?= e($formatSize(array_sum(array_column($inventory['files'], 'bytes')))) ?></summary>
    <?php if ($inventory['path'] !== null && $inventory['files']): ?>
      <ul class="access-list">
        <?php foreach ($inventory['files'] as $file): ?>
          <li><span><?= e($file['name']) ?></span><strong><?= e($formatSize($file['bytes'])) ?></strong></li>
        <?php endforeach; ?>
      </ul>
    <?php elseif (!$inventory['files']): ?>
      <p>Aucun fichier.</p>
    <?php endif; ?>
  </details>
<?php endforeach; ?>
<?php page_footer(runBackgroundTasks: false);
