<?php
declare(strict_types=1);
define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/daeva_journal.php';
if (!site_feature_enabled('journal')) { http_response_code(404); exit('Les tutoriels du journal sont désactivés.'); }
$me = current_member();
header('Cache-Control: private, no-store');
if (isset($_GET['preview'])) {
    if (!$me || !site_has_permission($me, 'manage_journal_admin')) { http_response_code(404); exit; }
    $catalog = journal_catalog();
} else {
    $catalog = journal_visible_catalog($me);
}
$tutorials = [];
foreach ([...$catalog['missions'], ...$catalog['extraTutorials']] as $entry) {
    if (isset($entry['id'])) $tutorials[$entry['id']] = $entry;
}
if (isset($_GET['video']) || isset($_GET['preview'])) {
    $key = $_GET['preview'] ?? $_GET['video'];
    $tutorial = is_string($key) ? ($tutorials[$key] ?? null) : null;
    if (!$tutorial) { http_response_code(404); exit; }
    require __DIR__ . '/../src/journal_video.php';
    exit;
}
$requested = $_GET['tutorial'] ?? '';
$selected = is_string($requested) ? ($tutorials[$requested] ?? null) : null;
if ($requested !== '' && $selected === null) { http_response_code(404); exit('Tutoriel introuvable.'); }
if (!$selected) redirect('journal.php#tutoriels');
page_header($selected['title'], 'aide');
?>
<p><a class="btn btn-ghost" href="journal.php">← Retour au journal</a></p>
<section class="card journal-guide"><h2><?= e($selected['title']) ?></h2><?php if ($url = journal_media_url($selected)): ?><div class="journal-player"><video controls playsinline preload="metadata" loop poster="<?= e(journal_media_url($selected, true)) ?>" src="<?= e($url) ?>"></video><div class="journal-video-actions"><button type="button" class="btn btn-ghost" data-video="play">Lecture</button><button type="button" class="btn btn-ghost" data-video="pause">Pause</button><button type="button" class="btn btn-ghost" data-video="restart">Recommencer</button><button type="button" class="btn btn-ghost" data-video="enlarge">Agrandir</button></div></div><?php endif; ?><p class="journal-instruction"><?= e($selected['instruction']) ?></p><?php if (!$me && $selected['id'] === 'creation-compte'): ?><a class="btn btn-gold" href="register.php">Créer mon compte</a><?php elseif ($selected['link']): ?><a class="btn btn-gold" href="<?= e($selected['link']) ?>">Ouvrir sur Legacy</a><?php elseif (!$me): ?><a class="btn btn-gold" href="login.php">Se connecter</a><?php else: ?><p class="muted">L’accès à cette page demande une vérification par un officier.</p><?php endif; ?><?php if ($selected['id'] === 'creation-compte'): ?> <a href="login.php">J’ai déjà un compte</a> · <a href="activate.php">Activer mon profil</a><?php endif; ?></section>
<?php page_footer(runBackgroundTasks: false); ?>
