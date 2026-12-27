<?php
require __DIR__ . '/../src/bootstrap.php';
if (current_member()) redirect(site_home_url(true));

$error = null;
$pseudo = '';
if (is_post()) {
    $pseudo = in_str('pseudo', 40);
    $result = guarded_login($pseudo, (string) ($_POST['password'] ?? ''));
    if ($result['wait'] > 0) {
        $seconds = $result['wait'];
        $error = sprintf('Trop de tentatives. Réessaie dans %d min %02d s.', intdiv($seconds, 60), $seconds % 60);
    } elseif ($m = $result['member']) {
        login_member($m);
        redirect(after_login_url());
    } else {
        $error = 'Pseudo ou mot de passe incorrect.';
    }
}
page_header('Connexion', 'login');
?>
<div class="auth">
  <h1>Connexion</h1>
  <?php if ($error): ?><p class="flash flash-error"><?= e($error) ?></p><?php endif; ?>
  <form method="post" class="form">
    <?= csrf_field() ?>
    <div class="field"><label for="f-pseudo">Pseudo en jeu</label><input id="f-pseudo" name="pseudo" required autocomplete="username" value="<?= e($pseudo) ?>"></div>
    <div class="field"><label for="f-pw">Mot de passe</label><input id="f-pw" type="password" name="password" required autocomplete="current-password"></div>
    <p><button class="btn btn-gold" type="submit">Se connecter</button></p>
  </form>
  <p class="muted">Tu es dans le recensement de la légion ? <a href="activate.php">Active ton profil</a> avec le code reçu d'un officier.<br>
  Nouveau dans la légion ? <a href="register.php">Inscris-toi</a>.</p>
</div>
<?php page_footer();
