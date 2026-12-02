<?php
require __DIR__ . '/../src/bootstrap.php';
if (current_member()) redirect('profile.php');
$ajax = is_post() && ($_POST['ajax'] ?? '') === '1' && ($_POST['action'] ?? '') === 'search';
$errors=[]; $pseudo=''; $name=''; $role=null;
$pending=$_SESSION['register_character'] ?? null;
if ($pending && ($pending['expires'] ?? 0)<time()) { unset($_SESSION['register_character']); $pending=null; }
function registration_taken(string $key,string $name): bool {
    foreach(q('SELECT pseudo,perso,aion_char_id FROM members WHERE COALESCE(character_removed,0)=0')->fetchAll() as $m) {
        if ($key===($m['aion_char_id']??'') || aion_fold($name)===aion_fold(aion_char_name($m))) return true;
    }
    foreach(q('SELECT name,aion_char_id FROM member_characters')->fetchAll() as $c) {
        if ($key===($c['aion_char_id']??'') || aion_fold($name)===aion_fold($c['name'])) return true;
    }
    return false;
}
if (is_post()) {
    $pseudo=in_str('pseudo',40); $name=in_str('alt_name',20); $role=in_choice('role',opts('role'));
    $action=in_str('action',20);
    if ($action==='search') { unset($_SESSION['register_character']); $pending=null; }
    if (rate_limited()) $errors[]='Trop de tentatives. Réessaie dans quelques minutes.';
    else {
        record_failed_attempt();
        try {
            if ($action==='search') {
                unset($_SESSION['register_character']); $pending=null;
                if (!aion_enabled()) throw new AionError('Synchronisation AION désactivée.');
                if (!preg_match('/^[\p{L}\p{N}_-]{2,20}$/u',$name)) throw new AionError('Nom invalide.');
                $rows=array_values(array_filter(aion_search($name),fn($r)=>aion_fold($r['name'])===aion_fold($name)));
                if (count($rows)!==1) throw new AionError('Aucun personnage unique trouvé. Indique son nom exact.');
                $key=$rows[0]['id']; $info=aion_info($key);
                if (!$info || aion_fold($info['name'])!==aion_fold($name) || !in_array($info['class'],opts('classe',null,true),true) || $info['class']==='Autre') throw new AionError('Fiche AION 2 indisponible ou incomplète.');
                if (registration_taken($key,$info['name'])) throw new AionError('Ce personnage est déjà associé à un profil. Contacte un officier.');
                $pending=['key'=>$key,'info'=>$info,'expires'=>time()+900]; $_SESSION['register_character']=$pending;
            } elseif ($action==='create') {
                $pw=(string)($_POST['password']??'');
                if ($err=validate_pseudo($pseudo)) $errors[]=$err;
                if ($err=validate_password($pw)) $errors[]=$err;
                if (!$role) $errors[]='Choisis ton rôle.';
                if (!$pending || aion_fold($name)!==aion_fold($pending['info']['name'])) $errors[]='Recherche et valide ton personnage sur AION 2.';
                if (!$errors) {
                    $info=$pending['info']; $key=$pending['key']; $now=time(); $hash=pw_hash($pw);
                    $pdo=db(); $pdo->exec('BEGIN IMMEDIATE');
                    try {
                        if (member_by_pseudo($pseudo)) throw new AionError('Ce pseudo existe déjà. Connecte-toi ou contacte un officier.');
                        if (registration_taken($key,$info['name'])) throw new AionError('Ce personnage est déjà associé à un profil.');
                        q("INSERT INTO members(pseudo,perso,password_hash,classe,role,gs,cp,aion_char_id,aion_avatar,aion_level,aion_legion,synced_at,sync_tried_at,sync_status,created_at,updated_at) VALUES(?,?,?,?,?,?,?,?,?,?,?,?,?,'ok',?,?)",[$pseudo,$info['name'],$hash,$info['class'],$role,$info['gs'],$info['cp'],$key,$info['avatar'],$info['level'],$info['legion'],$now,$now,$now,$now]);
                        $created=member_by_pseudo($pseudo); $pdo->exec('COMMIT');
                    } catch (Throwable $e) { $pdo->exec('ROLLBACK'); throw $e; }
                    unset($_SESSION['register_character']); login_member($created); flash('ok','Bienvenue dans la légion !'); redirect('profile.php');
                }
            }
        } catch (AionError $e) { $errors[]=$e->getMessage(); }
    }
}
function render_registration_result($pending,$role): void {
?>
<?php if($pending): $info=$pending['info']; ?>
<div class="registration-result" data-character="<?= e($info['name']) ?>">
<?= character_avatar(['classe'=>$info['class'],'aion_avatar'=>$info['avatar'],'aion_level'=>$info['level']],76) ?>
<div class="registration-identity"><strong><?= e($info['name']) ?></strong><p><?= e($info['class']) ?> · Niveau <?= (int)$info['level'] ?></p></div><span class="registration-found">✓ Personnage trouvé</span>
</div>
<fieldset class="field"><legend>Rôle</legend><?= chip_group('role',opts('role'),$role) ?></fieldset>
<?php endif; ?>
<?php
}
if ($ajax) {
    header('Content-Type: application/json; charset=UTF-8');
    header('Cache-Control: no-store');
    ob_start(); render_registration_result($pending,$role); $html=ob_get_clean();
    echo json_encode(['ok'=>!$errors && (bool)$pending,'html'=>$html,'error'=>implode(' ', $errors)], JSON_INVALID_UTF8_SUBSTITUTE);
    exit;
}
if ($name==='' && $pending) $name=$pending['info']['name'];
page_header('Inscription','register');
?>
<div class="auth auth-wide registration-page">
<header class="registration-heading"><span class="registration-kicker">LÉGION LEGACY · AION 2</span><h1>Rejoindre la légion</h1><p>Crée ton compte et associe ton personnage principal.</p></header>
<?php foreach($errors as $err): ?><p class="flash flash-error"><?= e($err) ?></p><?php endforeach; ?>
<form method="post" class="form" id="registration-form">
<?= csrf_field() ?>
<section class="registration-panel"><h2><span>01</span> Informations du compte</h2><div class="field-row">
<div class="field"><label for="f-pseudo">Pseudo de connexion</label><input id="f-pseudo" name="pseudo" required minlength="2" maxlength="20" autocomplete="username" value="<?= e($pseudo) ?>"></div>
<div class="field"><label for="f-pw">Mot de passe <span class="opt">8 caractères min.</span></label><input id="f-pw" name="password" type="password" required minlength="8" maxlength="200" autocomplete="new-password"></div>
</div></section>
<section class="card character-search-card registration-panel"><h2><span>02</span> Personnage principal</h2>
<div class="hero-extra-form character-search-form">
<label>Nom du personnage sur <?= e(cfg('aion_server_name')) ?><input name="alt_name" required maxlength="20" autocomplete="off" placeholder="Nom en jeu…" value="<?= e($name) ?>"></label>
<button class="btn" type="button" id="register-search">Rechercher sur AION 2</button>
<p class="muted small">Les informations du personnage seront récupérées automatiquement depuis AION 2.</p>
</div>
<p id="registration-search-status" role="status" aria-live="polite" hidden></p>
<div id="registration-search-result">
<?php render_registration_result($pending,$role); ?>
</div>
</section>
<div class="registration-actions"><p>Tous les champs sont obligatoires. Ce que le site fait de tes données : <a href="confidentialite.php">Protection des données</a>.</p><button class="btn btn-gold" type="submit" name="action" value="create" id="register-create" disabled>Créer mon compte</button><a href="login.php">Déjà membre ? Se connecter</a></div>
<noscript>Active JavaScript pour utiliser le formulaire.</noscript>
</form></div>
<script src="<?= e(asset_url('assets/JS/register.js')) ?>" defer></script>
<?php page_footer();
