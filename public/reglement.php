<?php
declare(strict_types=1);

define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/portal_visibility.php';

$member = current_member();
$preview = isset($_GET['preview']) && $member && site_has_permission($member, 'manage_legion_content');
$rules = ($preview || portal_can_view('reglement', $member)) ? (portal_blocks($preview)['reglement'] ?? null) : null;
header('Cache-Control: private, no-store');
if (!$rules || $rules['title'] === '' || $rules['body'] === '') {
    http_response_code(404);
    $rules = null;
}
page_header($rules['title'] ?? 'Règlement', 'home', true);
?>
<article class="portal-rules-page">
  <a href="home.php<?= $preview ? '?preview=1' : '' ?>">← Retour à l’accueil</a>
  <header class="portal-rules-hero"><h1><?= e($rules['title'] ?? 'Règlement indisponible') ?></h1></header>
  <?php if ($rules): ?>
    <div class="portal-block portal-rules-copy">
      <?php foreach (preg_split('/\R\h*\R/u', $rules['body']) as $paragraph): ?>
        <p><?= e($paragraph) ?></p>
      <?php endforeach; ?>
    </div>
  <?php endif; ?>
</article>
<?php page_footer(runBackgroundTasks: false);
