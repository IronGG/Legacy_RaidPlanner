<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_login();
if (!can_open_legion_admin($me)) { http_response_code(403); exit('Accès réservé.'); }
$canReset = site_has_permission($me, 'reset_access');
$canSync = site_has_permission($me, 'sync_all_characters');
$canWeekly = site_has_permission($me, 'reset_weekly_raids');

if (is_post()) {
    $allowed = match ($_POST['form'] ?? '') {
        'weekly_reset' => $canWeekly,
        'aion_sync', 'aion_sync_all' => $canSync && aion_enabled(),
        'code' => $canReset,
        default => false,
    };
    if (!$allowed) { http_response_code(403); exit('Action non autorisée.'); }
    switch ($_POST['form'] ?? '') {
        case 'weekly_reset':
            $n = tx(function () {
                q('UPDATE raid_progress SET clear_semaine=0 WHERE clear_semaine<>0');
                q('DELETE FROM raid_difficulty_clears');
                return q('UPDATE members SET clear_semaine = 0, updated_at = ? WHERE clear_semaine <> 0', [time()])->rowCount();
            });
            flash('ok', "Reset hebdomadaire fait : $n joueur" . ($n > 1 ? 's' : '') . ' remis à « pas encore clear ».');
            break;
        case 'aion_sync':
        case 'aion_sync_all':
            if (function_exists('set_time_limit')) @set_time_limit(60);
            $sum = aion_sync_batch(200, 20.0, $_POST['form'] === 'aion_sync_all');
            $total = $sum['ok'] + $sum['not_found'] + $sum['error'];
            flash($sum['error'] ? 'warn' : 'ok', $total === 0 ? 'Toutes les fiches sont déjà à jour.'
                : "$total fiche" . ($total > 1 ? 's' : '') . " relue" . ($total > 1 ? 's' : '') . " : {$sum['ok']} à jour, {$sum['not_found']} introuvable" . ($sum['not_found'] > 1 ? 's' : '') . ", {$sum['error']} erreur" . ($sum['error'] > 1 ? 's' : '') . '.'
                . ($sum['remaining'] ? " Il en reste {$sum['remaining']} : relance pour continuer." : ''));
            break;
        case 'code':
            $result = tx(function () {
                $actor = current_member(true);
                $m = member_by_id((int) ($_POST['member_id'] ?? 0));
                if (!$actor || !$m || !can_manage_member($actor, $m, 'reset_access')) return null;
                return ['id' => (int)$m['id'], 'pseudo' => $m['pseudo'], 'code' => issue_activation_code((int) $m['id'])];
            });
            if ($result === null) {
                flash('error', 'Réinitialisation non autorisée.');
            } else {
                $_SESSION['last_code'] = $result;
            }
            break;
    }
    redirect('admin.php');
}

$lastCode = $canReset ? ($_SESSION['last_code'] ?? null) : null;
if ($lastCode) {
    $target = member_by_id((int)($lastCode['id'] ?? 0));
    if (!$target || !can_manage_member($me, $target, 'reset_access') || !check_activation_code($target, $lastCode['code'])) $lastCode = null;
}
unset($_SESSION['last_code']);
$members = $canReset ? q('SELECT id, pseudo, classe, verifie, is_officer, is_raid_lead, is_leader, password_hash IS NOT NULL AS active, activation_expires FROM members ORDER BY active, pseudo COLLATE NOCASE')->fetchAll() : [];
$stats = $canWeekly ? legion_stats() : [];
$aion = $canSync ? aion_stats() : [];
$backups = is_officer($me) ? backup_status() : [];
$aionIssues = $canSync ? q("SELECT id, pseudo, perso, classe, sync_status, sync_message FROM members WHERE sync_status IN ('not_found', 'error') ORDER BY pseudo COLLATE NOCASE")->fetchAll() : [];

page_header('Officiers', 'admin');
admin_tabs('admin');
?>
<h1>Gérer la Légion</h1>

<?php if ($lastCode): ?>
  <section class="code-box" role="status">
    <p>Code d'activation pour <strong><?= e($lastCode['pseudo']) ?></strong>, valable 7 jours :</p>
    <p class="code"><?= e($lastCode['code']) ?></p>
    <p class="muted small">Envoie-le en message privé avec le lien de la page « Activer mon profil ». Il ne sera plus affiché ensuite. L’ancien mot de passe et les anciennes sessions ne sont plus valides.</p>
  </section>
<?php endif; ?>

<?php if ($canWeekly): ?>
<details class="panel admin-fold">
  <summary><span>Reset hebdomadaire</span></summary>
  <div class="admin-fold-body">
    <p><?= $stats['cleared'] ?> joueur<?= $stats['cleared'] > 1 ? 's ont' : ' a' ?> clear cette semaine.
      <?php if (weekly_reset_enabled()): ?>
        Tout le monde repasse automatiquement à « pas encore clear » chaque semaine. Prochain reset : <?= e(fmt_dt(weekly_reset_next())) ?>.
      <?php else: ?>
        Au reset du jeu, remets tout le monde à « pas encore clear » pour qu'ils puissent rejoindre les salles.
      <?php endif; ?></p>
    <?php if (weekly_reset_enabled() && kv_get('weekly_reset_info') !== ''): ?><p class="muted small">Dernier reset automatique : <?= e(kv_get('weekly_reset_info')) ?>.</p><?php endif; ?>
    <form method="post" data-confirm="Remettre « clear cette semaine » à non pour toute la légion ?">
      <?= csrf_field() ?><input type="hidden" name="form" value="weekly_reset">
      <button class="btn <?= weekly_reset_enabled() ? 'btn-ghost' : 'btn-gold' ?>" type="submit">Faire le reset maintenant</button>
    </form>
  </div>
</details>

<?php endif; ?>
<?php if (is_officer($me) && (int) cfg('backup_every_hours') > 0): ?>
<details class="panel admin-fold">
  <summary><span>Sauvegardes automatiques</span></summary>
  <div class="admin-fold-body">
  <p>Toutes les <?= (int) cfg('backup_every_hours') ?> h, dans <code>data/backups/</code> sur le serveur (hors du site : à récupérer par SFTP).
    <?= $backups['count'] ?> sauvegarde<?= $backups['count'] > 1 ? 's' : '' ?> conservée<?= $backups['count'] > 1 ? 's' : '' ?> sur <?= (int) cfg('backup_keep') ?>,
    dernière <?= e(fmt_ago($backups['last'])) ?>.</p>
  <?php if ($backups['error']): ?><p class="flash flash-error">Dernier échec : <?= e($backups['error']) ?></p><?php endif; ?>
  </div>
</details>
<?php endif; ?>

<?php if ($canSync && aion_enabled()): ?>
<details class="panel admin-fold">
  <summary><span>GS et CP lus en jeu</span></summary>
  <div class="admin-fold-body">
  <p>Les fiches sont lues sur le site officiel d'AION 2 (serveur <?= e(aion_settings()['server_name']) ?>) et relues toutes les <?= (int) aion_settings()['refresh_hours'] ?> h, en arrière-plan.
    <?= $aion['ok'] ?> à jour, <?= $aion['not_found'] ?> introuvable<?= $aion['not_found'] > 1 ? 's' : '' ?>, <?= $aion['error'] ?> en erreur, <?= $aion['never'] ?> jamais lue<?= $aion['never'] > 1 ? 's' : '' ?>.
    Dernière lecture : <?= e(fmt_ago($aion['last'])) ?>.</p>
  <div class="manage-row">
    <form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="aion_sync"><button class="btn btn-gold" type="submit">Relire les fiches à mettre à jour</button></form>
    <form method="post"><?= csrf_field() ?><input type="hidden" name="form" value="aion_sync_all"><button class="btn btn-ghost" type="submit">Tout relire</button></form>
  </div>
  <?php if ($aionIssues): ?>
    <ul class="access-list">
      <?php foreach ($aionIssues as $m): ?>
        <li><?= class_icon($m['classe'], 26) ?><span class="access-name"><?php if (can_open_profile($me, $m)): ?><a href="profile.php?id=<?= (int)$m['id'] ?>"><?= e($m['pseudo']) ?></a><?php else: ?><?= e($m['pseudo']) ?><?php endif; ?></span>
          <span class="muted small"><?= e($m['sync_message']) ?></span></li>
      <?php endforeach; ?>
    </ul>
  <?php endif; ?>
  </div>
</details>
<?php endif; ?>

<?php if ($canReset): ?>
<details class="panel admin-fold">
  <summary><span>Accès des membres</span></summary>
  <div class="admin-fold-body">
  <p class="muted">Les profils importés de l'Excel n'ont pas encore de mot de passe. Génère un code pour qu'un joueur active son profil, ou pour réinitialiser l'accès d'un joueur qui a oublié son mot de passe.</p>
  <ul class="access-list">
    <?php foreach ($members as $m): ?>
      <li>
        <?= class_icon($m['classe'], 26) ?>
        <span class="access-name"><?php if (can_open_profile($me, $m)): ?><a href="profile.php?id=<?= (int)$m['id'] ?>"><?= e($m['pseudo']) ?></a><?php else: ?><?= e($m['pseudo']) ?><?php endif; ?></span>
        <span class="muted small"><?= ($m['active'] ? 'Compte actif' : 'Pas encore activé')
            . (($m['activation_expires'] && $m['activation_expires'] > time()) ? ', code en attente jusqu\'au ' . e(fmt_dt($m['activation_expires'])) : '') ?></span>
        <?php if (can_manage_member($me, $m, 'reset_access')): ?>
        <form method="post" class="inline"<?= $m['active'] ? ' data-confirm="Couper immédiatement les accès et générer un code de réinitialisation pour ' . e($m['pseudo']) . ' ?"' : '' ?>>
          <?= csrf_field() ?><input type="hidden" name="form" value="code"><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>">
          <button class="mini" type="submit"><?= $m['active'] ? 'Réinitialiser l\'accès' : 'Générer un code' ?></button>
        </form>
        <?php else: ?>
        <span class="muted small">Accès protégé</span>
        <?php endif; ?>
      </li>
    <?php endforeach; ?>
  </ul>
  </div>
</details>
<?php endif; page_footer();
