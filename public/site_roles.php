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
        if (($_POST['action'] ?? '') === 'permissions') {
            site_save_role_permissions($me, $_POST);
        } else {
            site_save_custom_role($me, $_POST);
        }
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
<link rel="stylesheet" href="<?= e(asset_url('assets/CSS/site-roles.css')) ?>">
<script defer src="<?= e(asset_url('assets/JS/site-roles.js')) ?>"></script>
<h1>Rôles du site</h1>
<section class="panel" aria-labelledby="site-roles-title">
  <h2 id="site-roles-title">Rôles standards et autorisations</h2>
  <p class="muted small">Les rôles actifs cumulent leurs droits. Pour modifier un autre compte, il faut aussi un rang supérieur. Seuls les admins peuvent modifier ces autorisations.</p>
  <ul class="access-list">
    <?php foreach ($roles as $key => $label): ?>
      <li><button type="button" class="site-role-open access-name" data-role-dialog="role-permissions-<?= e($key) ?>"><?= e($label) ?> <span class="muted small"><?= $key === 'leader' ? '· Verrouillé' : '· Autorisations' ?></span></button><strong><?= $totals[$key] ?> membre(s) · <?= count(site_permissions_for_roles([$key])) ?> droits</strong></li>
    <?php endforeach; ?>
  </ul>
  <p>Les autorisations contrôlent les actions. La visibilité des blocs du portail se règle séparément.</p>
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
            <button type="button" class="btn btn-ghost" data-role-dialog="role-permissions-<?= e($key) ?>">Autorisations · <?= count(site_permissions_for_roles([$key])) ?>/<?= count(site_permission_catalog()) ?></button>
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
                <?php foreach ($members as $member): if ((int)$member['id'] === (int)$me['id']) continue; ?>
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
<?php foreach ($roles + site_role_labels() as $key => $label): ?>
<dialog class="site-role-dialog panel" id="role-permissions-<?= e($key) ?>" aria-labelledby="role-title-<?= e($key) ?>">
  <div class="site-role-heading"><h2 id="role-title-<?= e($key) ?>">Autorisations · <?= e($label) ?></h2><button type="button" class="btn btn-ghost" data-role-close aria-label="Fermer">×</button></div>
  <?php if ($key === 'leader'): ?>
    <p>Les autorisations administrateur sont verrouillées. La hiérarchie des comptes reste applicable.</p>
  <?php else: ?>
    <form method="post">
      <?= csrf_field() ?><input type="hidden" name="action" value="permissions"><input type="hidden" name="role_key" value="<?= e($key) ?>">
      <?php $activePermissions = site_permissions_for_roles([$key]); $groups = []; foreach (site_permission_catalog() as $permission => $definition) $groups[$definition['group']][$permission] = $definition; ?>
      <p class="site-role-total" aria-live="polite"><span data-role-count><?= count($activePermissions) ?></span>/<?= count(site_permission_catalog()) ?> autorisations actives</p>
      <?php foreach ($groups as $group => $entries): ?><details class="site-role-group"><summary><span><?= e($group) ?></span><span class="site-role-counter"><span data-role-count><?= count(array_filter(array_keys($entries), fn($permission) => isset($activePermissions[$permission]))) ?></span>/<?= count($entries) ?></span></summary>
      <?php foreach ($entries as $permission => $definition): ?>
        <label class="site-role-check"><input type="checkbox" name="permissions[]" value="<?= e($permission) ?>"<?= isset($activePermissions[$permission]) ? ' checked' : '' ?>> <?= e($definition['label']) ?></label>
      <?php endforeach; ?></details><?php endforeach; ?>
      <p class="muted small">Les autorisations accordées par les rôles actifs se cumulent. La suppression d'un autre compte exige toujours un rang strictement supérieur. Les membres ordinaires ne peuvent donc supprimer aucun autre compte. Le changement de rang reste réservé aux officiers habilités et aux admins. Les accès du portail restent configurés séparément.</p>
      <div class="site-role-actions"><button type="button" class="btn btn-ghost" data-role-close>Annuler</button><button type="submit" class="btn btn-gold">Enregistrer</button></div>
    </form>
  <?php endif; ?>
</dialog>
<?php endforeach; ?>
<?php page_footer(runBackgroundTasks: false);
