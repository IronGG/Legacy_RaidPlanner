<?php
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__.'/../src/discord_oauth.php';
perf_profile_mark('bootstrap');
$me = require_login();
if (discord_oauth_enabled()) {
    send_security_headers(true);
}
$isOfficer = is_officer($me);
$settings = defined("ACCOUNT_SETTINGS");

// Un officier peut modifier un compte de rang inférieur ; un raid lead peut le consulter sans rien modifier.
$id = $settings ? (int) $me['id'] : (int) ($_GET['id'] ?? $me['id']);
if ($id !== (int) $me['id'] && !can_lead($me)) {
    redirect('profile.php');
}
$m = member_by_id($id);
if (!$m) {
    flash('error', 'Membre introuvable.');
    redirect('members.php');
}
$self = (int) $m['id'] === (int) $me['id'];
$selfUrl = $settings ? 'account_settings.php' : 'profile.php' . ($self ? '' : '?id=' . (int) $m['id']);
$readOnly = !$self && !can_act_on($me, $m);
$errors = [];
$passwordNotice = null;
if ($self && !is_post()) {
    $passwordNotice = $_SESSION['password_notice'] ?? null;
    unset($_SESSION['password_notice']);
}

if (is_post() && $readOnly) {
    flash('error', 'Modification réservée à un officier de rang supérieur.');
    redirect($selfUrl);
}


if (is_post() && in_array($_POST['form'] ?? '', ['avatar_upload','avatar_remove'], true)) {
    if (!$self) { http_response_code(403); exit; }
    try {
        account_avatar_change((int)$me['id'], $_POST['form'] === 'avatar_remove' ? null : ($_FILES['avatar'] ?? []));
        flash('ok','Avatar mis à jour.');
    } catch (UserError $e) { flash('error',$e->getMessage()); }
    redirect($selfUrl);
}

if (is_post() && ($_POST['form'] ?? '') === 'hero_role') {
    $cid=(int)($_POST['character_id']??0);
    $target=$cid===-1?$m:q('SELECT * FROM member_characters WHERE id=? AND member_id=?',[$cid,$id])->fetch();
    if (!$target || $cid===0) { flash('error','Personnage introuvable.'); redirect($selfUrl); }
    $role=in_choice('character_role',opts('role',$target['role']));
    if ($role === null) { flash('error','Rôle invalide.'); redirect($selfUrl); }
    if ($cid===-1) q('UPDATE members SET role=?,verifie=?,updated_at=? WHERE id=?',[$role,$isOfficer?$m['verifie']:0,time(),$id]);
    else q('UPDATE member_characters SET role=? WHERE id=? AND member_id=?',[$role,$cid,$id]);
    flash('ok','Rôle enregistré.'); redirect($selfUrl);
}
require __DIR__.'/../src/raid_progress.php';
$maxExtras = 4;
// Recherche et liaison des personnages secondaires.
if (is_post() && in_array($_POST['form'] ?? '', ['alt_search','alt_link','alt_refresh'], true)) {
    $action = $_POST['form'];
    $cid = (int) ($_POST['character_id'] ?? 0);
    try {
        if ($cid < -1) throw new AionError('Personnage invalide.');
        if ($cid === 0 && $action !== 'alt_refresh' && (int) q('SELECT COUNT(*) FROM member_characters WHERE member_id=?', [$id])->fetchColumn() >= $maxExtras) {
            unset($_SESSION['alt_search'][$id]);
            throw new AionError('Limite de 4 personnages secondaires atteinte.');
        }
        if (!aion_enabled()) throw new AionError('Synchronisation AION désactivée.');
        $main = $cid === -1;
        $old = $cid > 0 ? q('SELECT * FROM member_characters WHERE id=? AND member_id=?', [$cid,$id])->fetch() : null;
        if ($cid > 0 && !$old) throw new AionError('Personnage introuvable.');
        if ($action === 'alt_search') {
            unset($_SESSION['alt_search'][$id]);
            $name = in_str('alt_name',20);
            if (!preg_match('/^[\p{L}\p{N}_-]{2,20}$/u',$name)) throw new AionError('Nom invalide.');
            $rows = aion_search($name);
            $_SESSION['alt_search'][$id] = ['rows'=>$rows,'cid'=>$cid];
            if (!$rows) flash('warn','Aucun personnage trouvé.');
        } else {
            $pending = $_SESSION['alt_search'][$id] ?? [];
            $key = $action === 'alt_refresh' ? (($main ? $m : $old)['aion_char_id'] ?? '') : (string) ($_POST['alt_key'] ?? '');
            if ($action === 'alt_link' && (($pending['cid'] ?? -1) !== $cid || !in_array($key,array_column($pending['rows'] ?? [],'id'),true))) throw new AionError('Relance la recherche.');
            if (!$key) throw new AionError('Personnage non lié.');
            $info = aion_info($key);
            if (!$info || !$info['name']) throw new AionError('Fiche indisponible.');
            if (!$main && empty($m['character_removed']) && ($key === ($m['aion_char_id'] ?? '') || aion_fold($info['name']) === aion_fold(aion_char_name($m)))) throw new AionError('Ce personnage est déjà ton principal.');
            foreach (q('SELECT * FROM member_characters WHERE member_id=? AND id<>?',[$id,$cid])->fetchAll() as $other) {
                if ($key === ($other['aion_char_id'] ?? '') || aion_fold($info['name']) === aion_fold($other['name'])) throw new AionError('Ce personnage existe déjà.');
            }
            if ($key === (($main ? $m : $old)['aion_char_id'] ?? null)) { foreach (['gs'=>'gs','cp'=>'cp','avatar'=>'aion_avatar'] as $k=>$col) $info[$k] ??= ($main ? $m : $old)[$col] ?? null; }
            $class = in_array($info['class'],opts('classe',null,true),true) ? $info['class'] : ($old['classe'] ?? 'Autre');
            $v = [$info['name'],$class,$info['gs'],$info['cp'],$key,$info['avatar'],$info['level'],$info['legion'],time()];
            if ($main) {
                $perso = mb_strtolower($info['name']) === mb_strtolower($m['pseudo']) ? null : $info['name'];
                $changed = $key !== ($m['aion_char_id'] ?? '');
                q("UPDATE members SET perso=?,classe=?,gs=?,cp=?,aion_char_id=?,aion_avatar=?,aion_level=?,aion_legion=?,synced_at=?,sync_tried_at=?,sync_status='ok',sync_message=NULL,character_removed=0,verifie=?,updated_at=? WHERE id=?", [$perso,$class,$info['gs'],$info['cp'],$key,$info['avatar'],$info['level'],$info['legion'],time(),time(),$changed ? 0 : $m['verifie'],time(),$id]);
            } elseif ($cid) q('UPDATE member_characters SET name=?,classe=?,gs=?,cp=?,aion_char_id=?,aion_avatar=?,aion_level=?,aion_legion=?,synced_at=? WHERE id=? AND member_id=?',[...$v,$cid,$id]);
            else {
                // Insertion conditionnelle atomique pour respecter la limite même en cas de requêtes simultanées.
                $insert = q('INSERT INTO member_characters(name,classe,gs,cp,aion_char_id,aion_avatar,aion_level,aion_legion,synced_at,member_id) SELECT ?,?,?,?,?,?,?,?,?,? WHERE (SELECT COUNT(*) FROM member_characters WHERE member_id=?) < ?',[...$v,$id,$id,$maxExtras]);
                if ($insert->rowCount() !== 1) {
                    unset($_SESSION['alt_search'][$id]);
                    throw new AionError('Limite de 4 personnages secondaires atteinte.');
                }
            }
            unset($_SESSION['alt_search'][$id]);
            flash('ok','Personnage synchronisé.');
        }
    } catch (AionError $e) { flash('error',$e->getMessage()); }
    redirect($selfUrl);
}

if (is_post() && in_array($_POST['form'] ?? '', ['character_save','character_delete','character_remove_main'], true)) {
    $action = $_POST['form'];
    $cid = (int) ($_POST['character_id'] ?? 0);
    if (in_array($action,['character_remove_main','character_delete'],true)) {
        $ref=$action==='character_remove_main'?0:$cid;
        if(q("SELECT 1 FROM room_members rm JOIN rooms r ON r.id=rm.room_id WHERE rm.member_id=? AND rm.character_id=? AND r.status='active' UNION ALL SELECT 1 FROM war_signups WHERE member_id=? AND character_id=? LIMIT 1",[$id,$ref,$id,$ref])->fetchColumn()) {flash('error','Ce personnage est inscrit à une salle active ou une war.');redirect($selfUrl);}
    }
    if ($action === 'character_remove_main') {

        q("UPDATE members SET character_removed=1, perso=NULL, aion_char_id=NULL, aion_avatar=NULL, aion_level=NULL, aion_legion=NULL, synced_at=NULL, sync_status=NULL, sync_message=NULL, sync_tried_at=NULL, classe='Autre', role=NULL, gs=NULL, cp=NULL, verifie=0, updated_at=? WHERE id=?", [time(), $id]);
    } elseif ($action === 'character_delete') {
        if ($cid <= 0 || !q('SELECT 1 FROM member_characters WHERE id=? AND member_id=?', [$cid,$id])->fetchColumn()) { flash('error','Personnage introuvable.'); redirect($selfUrl); }
        q('DELETE FROM member_characters WHERE id=? AND member_id=?', [$cid,$id]);
    } else {
        $existing = $cid ? q('SELECT * FROM member_characters WHERE id=? AND member_id=?',[$cid,$id])->fetch() : null;
        if ($cid && !$existing) { flash('error','Personnage introuvable.'); redirect($selfUrl); }
        if (!$existing) { flash('error','Utilise la recherche AION 2.'); redirect($selfUrl); }
        q('UPDATE member_characters SET role=? WHERE id=? AND member_id=?',[in_choice('character_role',opts('role',$existing['role'])),$cid,$id]);
    }
    if(in_array($action,['character_remove_main','character_delete'],true)) {
        q('DELETE FROM raid_difficulty_clears WHERE member_id=? AND character_id=?',[$id,$ref]);
        q('DELETE FROM raid_weekly_signups WHERE member_id=? AND character_id=?',[$id,$ref]);
        q('UPDATE raid_progress SET clear_semaine=0 WHERE member_id=? AND character_id=?',[$id,$ref]);
    }
    flash('ok','Fiche personnage mise à jour.'); redirect($selfUrl);
}

if (is_post() && ($_POST['form'] ?? '') === 'account_permissions') {
    if (!can_act_on($me, $m)) { http_response_code(403); exit('Modification des permissions non autorisée.'); }
    $new=['verifie'=>in_bool('verifie'),'updated_at'=>time()];
    $rank=in_str('rank',20);
    if ($rank!=='' && can_act_on($me,$m)) {
        if (!in_array($rank,['member','raid_lead','officer','leader'],true) || (in_array($rank,['officer','leader'],true)&&!can_grant_officer($me,$m)) || ($rank==='leader'&&!$m['password_hash'])) {flash('error','Rang non autorisé.');redirect($selfUrl);}
        $new['is_raid_lead']=$rank==='raid_lead'?1:0;
        if(can_grant_officer($me,$m)) $new['is_officer']=in_array($rank,['officer','leader'],true)?1:0;
        if($rank==='leader') $new['is_leader']=1;
    }
    $set=implode(', ',array_map(fn($k)=>"$k = ?",array_keys($new)));
    q("UPDATE members SET $set WHERE id = ?",[...array_values($new),$id]);
    flash('ok','Permissions enregistrées.');redirect($selfUrl);
}

// Nommer un autre admin depuis son profil
if (is_post() && ($_POST['form'] ?? '') === 'make_leader' && !$self) {
    if (!is_leader($me)) {
        flash('error', 'Seul un admin peut nommer un autre admin.');
    } elseif (!$m['password_hash']) {
        flash('error', $m['pseudo'] . ' doit d\'abord activer son profil.');
    } elseif (!is_leader($m)) {
        make_leader($m);
        flash('ok', $m['pseudo'] . ' est maintenant admin.');
    }
    redirect($selfUrl);
}

if (is_post() && ($_POST['form'] ?? '') === 'delete') {
    require_once __DIR__.'/../src/account_delete.php';
    try {
        if ($self && rate_limited()) throw new UserError('Trop de tentatives. Réessaie plus tard.');
        delete_account((int)$me['id'], $id, (string)($_POST['delete_password'] ?? ''), (string)($_POST['delete_confirmation'] ?? ''));
    } catch (UserError $ex) {
        if ($self && $ex->getMessage()==='Mot de passe incorrect.') record_failed_attempt();
        flash('error', $ex->getMessage()); redirect($selfUrl);
    } catch (Throwable $ex) {
        error_log('Legacy account deletion failed: '.$ex->getMessage());
        flash('error','La suppression a échoué. Aucune modification enregistrée.'); redirect($selfUrl);
    }
    if ($self) {
        $_SESSION=[]; session_regenerate_id(true); session_destroy(); redirect('login.php');
    }
    flash('ok','Compte supprimé.'); redirect('members.php');
}

// Compte Discord lié
if (is_post() && ($_POST['form'] ?? '') === 'discord' && !$self) {
    try {
        if (!can_act_on($me, $m)) throw new DiscordError('Seul un rang supérieur au sien peut changer le compte Discord de ce membre.');
        flash('ok', discord_set_link($m, ($_POST['unlink'] ?? '') === '1' ? '' : in_str('discord_id', 25), $me));
    } catch (UserError $e) {
        flash('error', $e->getMessage());
    }
    redirect($selfUrl);
}

if (is_post() && ($_POST['form'] ?? '') === 'password' && $self) {
    $current = $_POST['current_password'] ?? null;
    $new = $_POST['new_password'] ?? null;
    $confirm = $_POST['confirm_password'] ?? null;
    $error = null;
    if (!is_string($current) || !is_string($new) || !is_string($confirm)) {
        $error = 'Formulaire invalide.';
    } elseif (!pw_verify($current, (string) $m['password_hash'])) {
        $error = 'Mot de passe actuel incorrect.';
    } elseif ($new !== $confirm) {
        $error = 'Les nouveaux mots de passe ne correspondent pas.';
    } elseif ($err = validate_password($new)) {
        $error = $err;
    } else {
        $hash = pw_hash($new);
        $updated = q('UPDATE members SET password_hash = ?, updated_at = ? WHERE id = ? AND password_hash = ?', [$hash, time(), $m['id'], $m['password_hash']]);
        if ($updated->rowCount() !== 1) {
            $error = 'Le compte a changé entre-temps. Réessaie.';
        } else {
            login_member(member_by_id((int) $m['id']));
        }
    }
    $_SESSION['password_notice'] = $error === null
        ? ['ok', 'Mot de passe modifié avec succès.']
        : ['error', $error];
    redirect($selfUrl);
}

// Lier le personnage en jeu et relire sa fiche officielle (GS, CP, classe, portrait)
if (is_post() && ($_POST['form'] ?? '') === 'sync' && aion_enabled()) {
    $perso = in_str('perso', 40);
    if ($perso !== '' && !preg_match('/^[\p{L}\p{N}_\-]{2,20}$/u', $perso)) {
        flash('error', 'Nom de personnage invalide : 2 à 20 lettres ou chiffres.');
        redirect($selfUrl);
    }
    $persoValue = ($perso === '' || mb_strtolower($perso) === mb_strtolower($m['pseudo'])) ? null : $perso;
    if ($persoValue === $m['perso'] && (int) $m['sync_tried_at'] > time() - 20) {
        flash('warn', 'Fiche relue il y a quelques secondes. Réessaie dans un instant.');
        redirect($selfUrl);
    }
    if ($persoValue !== $m['perso']) {
        q('UPDATE members SET perso = ?, aion_char_id = NULL, verifie = 0, updated_at = ? WHERE id = ?', [$persoValue, time(), $m['id']]);
    }
    q('UPDATE members SET character_removed=0 WHERE id=?', [$id]);
    $r = aion_sync_member(member_by_id((int) $m['id']));
    flash(match ($r['status']) { 'ok' => 'ok', 'not_found' => 'warn', default => 'error' }, ($r['status'] === 'ok' ? 'Fiche officielle lue. ' : '') . $r['message']);
    if (!empty($r['candidates'])) {
        $_SESSION['aion_candidates'][(int) $m['id']] = $r['candidates'];
    }
    redirect($selfUrl);
}

$synced = aion_enabled() && ($m['sync_status'] ?? '') === 'ok';

$activeDays = member_days($m);
$roleOptions = opts('role', $m['role']);
$currentRole = $m['role'] ?: ($roleOptions[0] ?? 'Tank');
$charName = aion_enabled() ? aion_char_name($m) : $m['pseudo'];
$avatarUrl = trim((string) ($m['aion_avatar'] ?? ''));
$cands = aion_enabled() ? ($_SESSION['aion_candidates'][(int) $m['id']] ?? []) : [];
if (aion_enabled()) {
    unset($_SESSION['aion_candidates'][(int) $m['id']]);
}

perf_profile_mark('render_start');
page_header($settings ? 'Paramètres du compte' : ($self ? 'Mon profil' : $m['pseudo']), $settings ? 'settings' : ($self ? 'profile' : 'members'));
?>



<?php if (!$self): ?>
  <p class="back"><a href="members.php">← Retour aux membres</a></p>
<?php endif; ?>

<?php foreach ($errors as $err): ?>
  <p class="flash flash-error"><?= e($err) ?></p>
<?php endforeach; ?>

<?php if ($readOnly): ?>
  <p class="flash flash-warn">Lecture seule : modification réservée à un officier de rang supérieur.</p>
<?php endif; ?>

<?php if ($settings): ?>
<div class="account-settings-page">
<h1>Paramètres du compte</h1>
<?php $rank=member_rank($m)??'member'; $ranks=['member'=>['♙','Membre'],'raid_lead'=>['⚔','Raid lead'],'officer'=>['🛡','Officier'],'leader'=>['♛','Admin']]; $canDelete = $self; ?>
<section class="card settings-identity">
  <div class="settings-avatar"><?php if ($avatar = account_avatar_url($m)): ?><img src="<?= e($avatar) ?>" alt="Avatar" width="76" height="76"><?php else: ?><svg viewBox="0 0 24 24" width="40" height="40" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2z"/></svg><?php endif; ?></div>
  <div class="settings-info"><h2><?= e($m['pseudo']) ?></h2><div class="account-status"><span class="account-rank"><?= e($ranks[$rank][1]) ?></span><span class="account-verified<?= !empty($m['verifie']) ? ' is-verified' : '' ?>"><?= !empty($m['verifie'])?'✓ Vérifié':'Non vérifié' ?></span></div></div>
  <button type="button" class="account-action" data-account-open="account-avatar">Modifier l’avatar</button>
</section>
<h2 class="settings-heading">Compte et sécurité</h2>
<section class="card settings-list">
  <div class="settings-row"><span class="settings-icon" aria-hidden="true">◈</span><div class="settings-info"><strong>Discord</strong><small><?= $m['discord_id'] ? 'Lié' : 'Non lié' ?></small></div><button type="button" class="account-action" data-account-open="account-discord">Consulter</button></div>
  <div class="settings-row"><span class="settings-icon" aria-hidden="true">🔒</span><div class="settings-info"><strong>Mot de passe</strong><small>Sécurité de votre compte</small></div><button type="button" class="account-action" data-account-open="account-password">Modifier</button></div>
  <div class="settings-row"><span class="settings-icon" aria-hidden="true">⚙</span><div class="settings-info"><strong>Permissions</strong><small>Vos droits d’accès</small></div><button type="button" class="account-action" data-account-open="account-permissions">Consulter</button></div>
</section>
<section class="card settings-danger"><h2>Zone dangereuse</h2><div class="settings-row"><div class="settings-info"><strong>Suppression du compte</strong><small>Cette action est définitive.</small></div><button type="button" class="account-action btn-danger" data-account-open="account-delete">Supprimer mon compte</button></div></section>
<p><a href="profile.php" class="btn btn-back">← Retour au profil</a></p>
</div>
<?php else: ?>
<!-- Bannière identité du compte -->
<section class="card account-banner">
  <div class="card-body account-identity">
    <div class="account-avatar-layout">
    <div class="account-avatar-frame">
      <?php if ($avatar = account_avatar_url($m)): ?><img src="<?= e($avatar) ?>" alt="Avatar" width="100" height="100"><?php else: ?><svg viewBox="0 0 24 24" width="46" height="46" fill="currentColor" aria-hidden="true"><circle cx="12" cy="8" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2z"/></svg><?php endif; ?>
      <?php if ($settings): ?><button type="button" class="avatar-edit" data-account-open="account-avatar" aria-label="Modifier mon avatar" title="Modifier mon avatar">📷</button><?php endif; ?>
    </div><div class="account-avatar-text">
    <span class="account-subtitle">Profil membre • Légion Legacy</span>
    <h1 id="account-pseudo-display"><?= e($m['pseudo']) ?></h1>
<?php $rank=member_rank($m)??'member'; $ranks=['member'=>['♙','Membre'],'raid_lead'=>['⚔','Raid lead'],'officer'=>['🛡','Officier'],'leader'=>['♛','Admin']]; ?>
    <div class="account-status"><span class="account-rank"><?= e($ranks[$rank][1]) ?></span><span class="account-verified<?= !empty($m['verifie']) ? ' is-verified' : '' ?>"><?= !empty($m['verifie'])?'✓ Vérifié':'Non vérifié' ?></span></div>
    </div></div>
  </div>
  <div class="card-body hero-branding">
    <div class="game-logo">
      <span class="game-title">AION 2</span>
      <span class="game-subtitle">UN NOUVEAU CIEL NOUS ATTEND</span>
    </div>
    <blockquote class="hero-quote">
      « Plus loin que les frontières,<br>ensemble vers l'éternité. »
    </blockquote>
  </div>
 <?php if ($settings || !$self): ?><div class="account-actions">
<?php if ($self || can_lead($me)): ?><button type="button" class="account-action" data-account-open="account-discord"><span aria-hidden="true">◈</span>Discord <small><?= $m['discord_id'] ? 'Lié' : 'Non lié' ?></small></button>
<?php endif; ?>
<?php if ($self): ?><button type="button" class="account-action" data-account-open="account-password"><span aria-hidden="true">🔒</span>Mot de passe</button>
<?php endif; ?>
<?php if (can_act_on($me,$m) || $settings): ?><button type="button" class="account-action" data-account-open="account-permissions"><span aria-hidden="true">⚙</span>Permissions</button>
<?php endif; ?>
<?php $canDelete = $self || (is_leader($me) && can_act_on($me,$m)); ?>
<?php if ($canDelete): ?><button type="button" class="account-action btn-danger" data-account-open="account-delete">🗑 <?= $self?'Supprimer mon compte':'Supprimer le compte' ?></button><?php endif; ?>
</div><?php endif; ?></section>
<?php endif; ?>
<?php if ($settings || !$self): ?>
<?php if ($self): ?><dialog class="account-dialog" id="account-avatar" aria-labelledby="account-avatar-title"><div class="account-dialog-header"><h2 id="account-avatar-title">Mon avatar</h2><button type="button" class="account-close" data-account-close aria-label="Fermer">×</button></div><div class="account-dialog-body">
<form method="post" enctype="multipart/form-data" action="<?= e($selfUrl) ?>" class="form form-narrow"><?= csrf_field() ?><input type="hidden" name="form" value="avatar_upload"><label>Image (JPEG, PNG, WebP · 2 Mo maximum)<input type="file" name="avatar" accept="image/jpeg,image/png,image/webp" required></label><p>Recadrage carré automatique.</p><button class="btn" type="submit">Enregistrer</button></form>
<?php if (account_avatar_url($m)): ?><form method="post" action="<?= e($selfUrl) ?>"><?= csrf_field() ?><input type="hidden" name="form" value="avatar_remove"><button class="btn btn-danger" type="submit">Supprimer mon avatar</button></form><?php endif; ?>
</div></dialog><?php endif; ?>
<?php if ($canDelete): ?><dialog class="account-dialog" id="account-delete" aria-labelledby="account-delete-title"><div class="account-dialog-header"><h2 id="account-delete-title">Supprimer <?= $self?'mon compte':e($m['pseudo']) ?></h2><button type="button" class="account-close" data-account-close aria-label="Fermer">×</button></div><div class="account-dialog-body"><p class="flash flash-warn">Action définitive : le compte, ses personnages, progressions, checklists et inscriptions seront supprimés.</p><form method="post" action="<?= e($selfUrl) ?>" class="form form-narrow"><?= csrf_field() ?><input type="hidden" name="form" value="delete">
<?php if ($self): ?><div class="field"><label for="delete-password">Mot de passe actuel</label><input id="delete-password" name="delete_password" type="password" required autocomplete="current-password"></div><?php endif; ?>
<div class="field"><label for="delete-confirmation">Écris SUPPRIMER pour confirmer</label><input id="delete-confirmation" name="delete_confirmation" required pattern="SUPPRIMER" autocomplete="off"></div><p><button type="button" class="btn btn-ghost" data-account-close>Annuler</button> <button type="submit" class="btn btn-danger">Supprimer définitivement</button></p></form></div></dialog><?php endif; ?>
<?php if ($self || can_lead($me)): ?><dialog class="account-dialog" id="account-discord" aria-labelledby="account-discord-title"><div class="account-dialog-header"><h2 id="account-discord-title">Compte Discord</h2><button type="button" class="account-close" data-account-close aria-label="Fermer">×</button></div><div class="account-dialog-body">    <?php if ($m['discord_id']): ?>
      <p>Lié à <strong><?= e($m['discord_name'] ?: 'ID ' . $m['discord_id']) ?></strong><?= $m['discord_name'] ? ' <span class="muted small">(ID ' . e($m['discord_id']) . ')</span>' : '' ?>.</p>
    <?php else: ?>
      <p class="muted">Pas encore lié.</p>
    <?php endif; ?>
    <?php if ($self): ?>
      <?php if (discord_oauth_enabled()): ?><form method="post" action="discord_oauth.php" class="discord-form"><?= csrf_field() ?><button class="btn btn-gold" name="action" value="start"><?= $m['discord_id']?'Vérifier / changer mon compte Discord':'Associer mon compte Discord' ?></button></form>
      <?php else: ?><p class="muted">La liaison personnelle Discord est désactivée.</p><?php endif; ?>
      <?php if ($m['discord_id']): ?><form method="post" action="discord_oauth.php" class="discord-form"><?= csrf_field() ?><button class="btn btn-danger" name="action" value="unlink" data-confirm="Délier ton compte Discord ?">Délier mon compte Discord</button></form><?php endif; ?>
    <?php endif; ?>
    <?php if (!$self && can_act_on($me, $m)): ?>
      <form method="post" action="<?= e($selfUrl) ?>" class="discord-form">
        <?= csrf_field() ?><input type="hidden" name="form" value="discord">
        <div class="inline-fields">
          <input id="f-discord" name="discord_id" inputmode="numeric" maxlength="21" value="<?= e($m['discord_id']) ?>" placeholder="123456789012345678">
          <button class="btn btn-ghost" type="submit">Lier</button>
          <?php if ($m['discord_id']): ?>
            <button class="btn btn-danger" type="submit" name="unlink" value="1" data-confirm="Délier le compte Discord de <?= e($m['pseudo']) ?> ?">Délier</button>
          <?php endif; ?>
        </div>
      </form>
    <?php endif; ?>
</div></dialog>
<?php endif; ?>
<?php if ($self): ?><dialog class="account-dialog" id="account-password"<?= $passwordNotice ? ' data-password-result' : '' ?> aria-labelledby="account-password-title"><div class="account-dialog-header"><h2 id="account-password-title">Changer de mot de passe</h2><button type="button" class="account-close" data-account-close aria-label="Fermer">×</button></div><div class="account-dialog-body">
    <?php if ($passwordNotice): ?><p class="flash flash-<?= e($passwordNotice[0]) ?>" role="<?= $passwordNotice[0] === 'ok' ? 'status' : 'alert' ?>"><?= e($passwordNotice[1]) ?></p><?php endif; ?>
    <form method="post" class="form form-narrow" action="<?= e($selfUrl) ?>" data-password-form>
      <?= csrf_field() ?><input type="hidden" name="form" value="password">
      <div class="field"><label for="f-cur">Mot de passe actuel</label><input id="f-cur" type="password" name="current_password" required autocomplete="current-password"></div>
      <div class="field"><label for="f-new">Nouveau mot de passe</label><input id="f-new" type="password" name="new_password" required minlength="8" autocomplete="new-password"></div>
      <div class="field"><label for="f-confirm">Confirmer le nouveau mot de passe</label><input id="f-confirm" type="password" name="confirm_password" required minlength="8" autocomplete="new-password"></div>
      <p><button class="btn btn-gold" type="submit">Changer le mot de passe</button></p>
    </form>
</div></dialog>
<?php endif; ?>
<?php if (can_act_on($me,$m) || $settings): ?><dialog class="account-dialog" id="account-permissions" aria-labelledby="account-permissions-title"><div class="account-dialog-header"><h2 id="account-permissions-title">Permissions & vérification</h2><button type="button" class="account-close" data-account-close aria-label="Fermer">×</button></div><div class="account-dialog-body"><?php if ($settings): ?><p>Grade : <?= e($ranks[$rank][1]) ?></p><p><?= !empty($m["verifie"]) ? "Compte vérifié" : "Compte non vérifié" ?></p><?php else: ?><form method="post" action="<?= e($selfUrl) ?>" class="account-permission-form"><?= csrf_field() ?><input type="hidden" name="form" value="account_permissions"><div class="account-rank-grid">
<?php foreach($ranks as $key=>[$icon,$label]): $allowed=can_act_on($me,$m)&&(!in_array($key,['officer','leader'],true)||can_grant_officer($me,$m))&&($key!=='leader'||$m['password_hash']); ?><label><input type="radio" name="rank" value="<?= e($key) ?>"<?= $rank===$key?' checked':'' ?><?= $allowed?'':' disabled' ?>><span><?= e($icon.' '.$label) ?></span></label><?php endforeach; ?></div>
<label class="account-switch"><input type="checkbox" name="verifie" value="1"<?= !empty($m['verifie'])?' checked':'' ?>><span>Compte vérifié</span></label><button class="btn btn-gold">Enregistrer les permissions</button></form><?php endif; ?></div></dialog>
<?php endif; ?>

<?php endif; ?>
<?php if (!$settings): ?>
<!-- 1 personnage actif lié au membre -->
<div id="added-heroes-container" class="added-heroes-stack">
  <?php if (empty($m['character_removed'])): ?>
  <?php $hero=$m; $heroMain=true; include __DIR__.'/../src/profile_hero.php'; ?>
<?php elseif (!$readOnly && aion_enabled()): ?>
<section class="card character-search-card"><h2>Ajouter le personnage principal</h2><?php $searchCid=-1; $searchName=''; include __DIR__.'/../src/profile_character_search.php'; ?></section>
<?php endif; ?>
<?php $extras = q('SELECT * FROM member_characters WHERE member_id=? ORDER BY id',[$id])->fetchAll(); ?>
<?php if (!$readOnly && !empty($_SESSION['alt_search'][$id]['rows']) && ((int)($_SESSION['alt_search'][$id]['cid'] ?? 0) !== 0 || count($extras) < $maxExtras)): $pending=$_SESSION['alt_search'][$id]; ?>
<section class="hero-banner-card"><h2>Résultats AION 2 · <?= (int)$pending['cid'] === -1 ? 'Personnage principal' : 'Personnage secondaire' ?></h2><?php foreach ($pending['rows'] as $r): ?><form method="post" action="<?= e($selfUrl) ?>"><?= csrf_field() ?><input type="hidden" name="form" value="alt_link"><input type="hidden" name="character_id" value="<?= (int)$pending['cid'] ?>"><input type="hidden" name="alt_key" value="<?= e($r['id']) ?>"><button class="btn">Ajouter / lier <?= e($r['name']) ?> (niveau <?= (int)$r['level'] ?>)</button></form><?php endforeach; ?></section><?php endif; ?>

<?php foreach ($extras as $ch): ?>
<?php $hero=$ch; $heroMain=false; include __DIR__.'/../src/profile_hero.php'; ?>
<?php endforeach; ?>
<?php if (!$readOnly): ?>
<section class="card character-search-card">
  <div class="alt-capacity"><div><h2>Personnages secondaires</h2>
  <div class="alt-slots" aria-label="<?= count($extras) ?> sur <?= $maxExtras ?> emplacements occupés">
  <?php for ($slot=0; $slot<$maxExtras; $slot++): ?><svg class="alt-slot<?= $slot<count($extras)?' occupied':'' ?>" viewBox="0 0 24 24" width="26" height="26" fill="none" stroke="currentColor" stroke-width="1.7" aria-hidden="true"><circle cx="12" cy="7" r="4"/><path d="M4 21v-2a8 8 0 0 1 16 0v2"/></svg><?php endfor; ?>
  <strong><?= count($extras) ?> / <?= $maxExtras ?></strong></div>
  <p class="muted"><?= count($extras)<$maxExtras ? ($maxExtras-count($extras)).' emplacement(s) disponible(s)' : 'Tous les emplacements sont occupés' ?></p></div>
  <?php if (count($extras) < $maxExtras): ?>
  <details class="alt-add"><summary>+ Ajouter un Alt</summary><?php $editChar=[]; include __DIR__.'/../src/profile_character_form.php'; ?></details>
  <?php endif; ?></div>
</section>
<?php endif; ?>
</div>


<?php if (!$self && can_lead($me)): ?><p><a class="btn btn-ghost" href="raid_progress.php?id=<?= (int)$id ?>">Consulter la progression raid</a></p><?php endif; ?>
<?php endif; ?>
<?php if (!$settings): ?><footer class="profile-actions-bar">
<a href="<?= $settings ? 'profile.php' : ($self ? 'index.php' : 'members.php') ?>" class="btn btn-back">← Retour</a>
<p class="footer-motto">Des cieux plus vastes, une même légion.</p>
</footer><?php endif; ?>

<script src="<?= e(asset_url('assets/JS/profile.js')) ?>"></script>

<?php perf_profile_mark('render_end'); page_footer();