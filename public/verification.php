<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_site_permission('verify_accounts');
$ranks = ['member'=>'Membre','raid_lead'=>'Raid lead','officer'=>'Officier','leader'=>'Admin'];
if (is_post()) {
    $id = (int) ($_POST['member_id'] ?? 0);
    $rank = in_str('rank', 20);
    $ok = tx(function () use ($me, $id, $rank, $ranks) {
        $actor = member_by_id((int) $me['id']);
        $target = member_by_id($id);
        if (!$actor || !$target || !can_manage_member($actor, $target, 'verify_accounts') || !empty($target['verifie']) || !isset($ranks[$rank])) return false;
        if ($rank !== (member_rank($target) ?? 'member') && !can_change_account_rank($actor,$target,$rank)) return false;
        if ($rank === 'leader' && empty($target['password_hash'])) return false;
        q('UPDATE members SET verifie=1, is_raid_lead=?, is_officer=?, is_leader=?, updated_at=? WHERE id=?', [
            (int) ($rank === 'raid_lead'), (int) in_array($rank, ['officer','leader'], true), (int) ($rank === 'leader'), time(), $id
        ]);
        return true;
    });
    flash($ok ? 'ok' : 'error', $ok ? 'Compte vérifié et permissions enregistrées.' : 'Validation impossible ou non autorisée.');
    redirect('verification.php');
}
$pending = q('SELECT * FROM members WHERE verifie=0 ORDER BY created_at DESC, pseudo COLLATE NOCASE')->fetchAll();
page_header('Comptes à vérifier', 'admin');
admin_tabs('verification');
?>
<h1>Comptes à vérifier</h1>
<p class="muted"><?= count($pending) ?> compte(s) en attente de validation.</p>
<div class="verification-list">
<?php if (!$pending): ?><section class="panel"><p>Tous les comptes sont vérifiés.</p></section><?php endif; ?>
<?php foreach ($pending as $m): $allowed = can_manage_member($me,$m,'verify_accounts'); $current = member_rank($m) ?? 'member'; ?>
<section class="panel verification-card">
  <div class="verification-identity">
    <?php if (empty($m['character_removed'])): ?><?= character_avatar($m,48) ?><?php endif; ?>
    <div><h2><?php if (can_open_profile($me, $m)): ?><a href="profile.php?id=<?= (int) $m['id'] ?>"><?= e($m['pseudo']) ?></a><?php else: ?><?= e($m['pseudo']) ?><?php endif; ?></h2>
    <p class="muted small"><?= empty($m['character_removed']) ? e(aion_char_name($m).' · '.$m['classe'].' · '.($m['role'] ?? '—')) : 'Aucun personnage principal' ?></p>
    <span class="account-verified">Compte non vérifié</span></div>
  </div>
  <?php if ($allowed): ?>
  <form method="post" class="account-permission-form">
    <?= csrf_field() ?><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>">
    <div class="account-rank-grid" role="group" aria-label="Permissions du compte">
    <?php foreach ($ranks as $key=>$label): $grant = $key === $current || can_change_account_rank($me,$m,$key); ?>
      <label><input type="radio" name="rank" value="<?= e($key) ?>"<?= $current===$key?' checked':'' ?><?= $grant?'':' disabled' ?> required> <?= e($label) ?></label>
    <?php endforeach; ?>
    </div>
    <button class="btn btn-gold" type="submit">Valider le compte</button>
  </form>
  <?php else: ?><p class="muted small">Ce compte ne peut pas être validé avec tes permissions actuelles.</p><?php endif; ?>
</section>
<?php endforeach; ?>
</div>
<?php page_footer(); ?>
