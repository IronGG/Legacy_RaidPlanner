<?php
declare(strict_types=1);

define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';

if (!is_leader(require_login())) {
    http_response_code(403);
    exit('Accès réservé aux administrateurs.');
}
header('Cache-Control: no-store');

if (is_post()) {
    try {
        site_save_feature($_POST['feature'] ?? null, ($_POST['enabled'] ?? null) === '1');
        flash('ok', 'Réglage enregistré.');
    } catch (InvalidArgumentException $exception) {
        flash('error', $exception->getMessage());
    }
    redirect('site_features.php');
}

page_header('Fonctionnalités', 'admin');
admin_tabs('site_features');
?>
<h1>Fonctionnalités</h1>
<?php foreach (site_features() as $key => [$label, $description]): ?>
  <form method="post" class="panel form">
    <?= csrf_field() ?>
    <input type="hidden" name="feature" value="<?= e($key) ?>">
    <label class="ra-switch">
      <span><strong><?= e($label) ?></strong><small><?= e($description) ?></small></span>
      <input type="checkbox" role="switch" name="enabled" value="1"<?= site_feature_enabled($key) ? ' checked' : '' ?>>
      <span class="ra-track" aria-hidden="true"></span>
    </label>
    <div class="form-actions"><button type="submit" class="btn btn-gold" aria-label="Enregistrer le réglage pour <?= e($label) ?>">Enregistrer</button></div>
  </form>
<?php endforeach; ?>
<?php page_footer(runBackgroundTasks: false);
