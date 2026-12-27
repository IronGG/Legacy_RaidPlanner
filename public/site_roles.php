<?php
declare(strict_types=1);

require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/site_roles.php';

$me = require_login();
if (!is_leader($me)) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}
header('Cache-Control: no-store');

if (is_post()) {
    try {
        site_save_custom_role($_POST);
        flash('ok', 'Rôle mis à jour.');
    } catch (InvalidArgumentException $e) {
        flash('error', $e->getMessage());
    }
    redirect('site_roles.php');
}

$roles = ['member' => 'Membre', 'raid_lead' => 'Raid lead', 'officer' => 'Officier', 'leader' => 'Admin'];
$totals = array_fill_keys(array_keys($roles), 0);
$members = q('SELECT id, pseudo, is_leader, is_officer, is_raid_lead FROM members ORDER BY pseudo COLLATE NOCASE')->fetchAll();
foreach ($members as $member) {
    $totals[site_role_key($member)]++;
}

page_header('Rôles du site', 'admin');
admin_tabs('site_roles');
?>
<h1>Rôles du site</h1>
<section class="panel" aria-labelledby="site-roles-title">
  <h2 id="site-roles-title">Rôles et accès au portail</h2>
  <ul class="access-list">
    <?php foreach ($roles as $key => $label): ?>
      <li><span class="access-name"><?= e($label) ?></span><strong><?= $totals[$key] ?></strong></li>
    <?php endforeach; ?>
  </ul>
  <p>Les administrateurs voient tous les blocs publiés. Les autres accès se règlent bloc par bloc.</p>
  <a class="btn btn-ghost" href="portal_admin.php">Gérer la visibilité du portail</a>
</section>
<section class="panel" aria-labelledby="custom-roles-title">
  <h2 id="custom-roles-title">Rôles personnalisés</h2>
  <form method="post" class="manage-row site-role-create">
    <?= csrf_field() ?>
    <label>Nouveau rôle <input name="label" required maxlength="40"></label>
    <button class="btn btn-gold" name="action" value="add">Ajouter un rôle</button>
  </form>
  <?php foreach (site_custom_roles() as $key => $role): ?>
    <details class="panel admin-fold">
      <summary><?= e($role['label']) ?><?= !empty($role['archived']) ? ' · Archivé' : '' ?></summary>
      <div class="admin-fold-body">
        <form method="post" class="manage-row">
          <?= csrf_field() ?>
          <input type="hidden" name="role_key" value="<?= e($key) ?>">
          <?php if (!empty($role['archived'])): ?>
            <button class="btn btn-ghost" name="action" value="restore">Restaurer</button>
          <?php else: ?>
            <label>Nom du rôle <input name="label" value="<?= e($role['label']) ?>" maxlength="40"></label>
            <button class="btn btn-ghost" name="action" value="rename">Renommer</button>
            <button class="btn btn-ghost" name="action" value="archive">Supprimer</button>
          <?php endif; ?>
        </form>
        <?php if (empty($role['archived'])): ?>
          <form method="post" class="manage-row">
            <?= csrf_field() ?>
            <input type="hidden" name="role_key" value="<?= e($key) ?>">
            <label>Membre
              <select name="member_id" required>
                <option value="">Choisir un membre</option>
                <?php foreach ($members as $member): ?>
                  <option value="<?= (int) $member['id'] ?>"><?= e($member['pseudo']) ?><?= in_array((int) $member['id'], $role['members'], true) ? ' · Attribué' : '' ?></option>
                <?php endforeach; ?>
              </select>
            </label>
            <button class="btn btn-gold" name="action" value="assign">Attribuer</button>
            <button class="btn btn-ghost" name="action" value="remove">Retirer du membre</button>
          </form>
        <?php endif; ?>
      </div>
    </details>
  <?php endforeach; ?>
</section>
<?php page_footer(runBackgroundTasks: false);
