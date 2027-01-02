<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require_site_permission('manage_abyss_admin');
if (is_post()) {
    try {
        $action = (string) ($_POST['do'] ?? '');
        $id = (int) ($_POST['id'] ?? 0);
        tx(function (PDO $pdo) use ($action, $id): void {
            $rows = $pdo->query('SELECT * FROM abyss_activities ORDER BY position, id')->fetchAll();
            $ids = array_map('intval', array_column($rows, 'id'));
            $index = array_search($id, $ids, true);
            if ($action !== 'add' && $index === false) throw new UserError('Activité introuvable.');
            if ($action === 'add' || $action === 'save') {
                $name = trim((string) ($_POST['name'] ?? ''));
                $description = trim((string) ($_POST['description'] ?? ''));
                if ($name === '' || mb_strlen($name) > 80 || mb_strlen($description) > 500) throw new UserError('Nom ou description invalide.');
                $st = $pdo->prepare('SELECT id FROM abyss_activities WHERE name = ? COLLATE NOCASE AND id <> ?');
                $st->execute([$name, $action === 'add' ? 0 : $id]);
                if ($st->fetchColumn() !== false) throw new UserError('Cette activité existe déjà.');
                if ($action === 'add') {
                    $st = $pdo->prepare('INSERT INTO abyss_activities (name, description, position) VALUES (?, ?, ?)');
                    $st->execute([$name, $description, count($rows) ? (int) end($rows)['position'] + 1 : 0]);
                } else {
                    $st = $pdo->prepare('UPDATE abyss_activities SET name=?, description=?, active=? WHERE id=?');
                    $st->execute([$name, $description, isset($_POST['active']) ? 1 : 0, $id]);
                }
            } elseif ($action === 'delete') {
                $pdo->prepare('DELETE FROM abyss_activities WHERE id=?')->execute([$id]);
            } elseif (in_array($action, ['up','down'], true)) {
                $other = $index + ($action === 'up' ? -1 : 1);
                if (isset($ids[$other])) {
                    [$ids[$index], $ids[$other]] = [$ids[$other], $ids[$index]];
                    $st = $pdo->prepare('UPDATE abyss_activities SET position=? WHERE id=?');
                    foreach ($ids as $pos => $activityId) $st->execute([$pos, $activityId]);
                }
            } else throw new UserError('Action inconnue.');
        });
        flash('ok', 'Catalogue enregistré.');
    } catch (UserError $e) { flash('error', $e->getMessage()); }
    redirect('abyss_admin.php');
}
$rows = q('SELECT * FROM abyss_activities ORDER BY position, id')->fetchAll();
page_header('Gestion des Abysses', 'admin');
admin_tabs('abyss_admin');
?>
<h1>Gestion des Abysses</h1>
<p class="lede">Configurez les activités proposées lors des futures sorties dans les Abysses.</p>
<section class="panel">
<?php foreach ($rows as $i => $row): ?>
<form method="post" class="opt-row">
<?= csrf_field() ?><input type="hidden" name="id" value="<?= (int) $row['id'] ?>">
<input name="name" class="opt-name" maxlength="80" required aria-label="Nom" value="<?= e($row['name']) ?>">
<textarea name="description" maxlength="500" rows="2" aria-label="Description" placeholder="Description facultative"><?= e($row['description']) ?></textarea>
<label class="check"><input type="checkbox" name="active" value="1"<?= $row['active'] ? ' checked' : '' ?>> Proposée</label>
<span class="opt-actions">
<button class="mini" name="do" value="save">Enregistrer</button>
<button class="mini" name="do" value="up"<?= $i === 0 ? ' disabled' : '' ?> aria-label="Monter">↑</button>
<button class="mini" name="do" value="down"<?= $i === count($rows)-1 ? ' disabled' : '' ?> aria-label="Descendre">↓</button>
<button class="mini mini-danger" name="do" value="delete" data-confirm="Supprimer cette activité ?">Supprimer</button>
</span></form>
<?php endforeach; ?>
<form method="post" class="opt-row opt-add">
<?= csrf_field() ?>
<input name="name" maxlength="80" required placeholder="Nouvelle activité" aria-label="Nom">
<textarea name="description" maxlength="500" rows="2" placeholder="Description facultative" aria-label="Description"></textarea>
<button class="btn btn-gold" name="do" value="add">Ajouter</button>
</form>
</section>
<?php page_footer();
