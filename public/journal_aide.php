<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/daeva_journal.php';
if (!site_feature_enabled('journal')) { http_response_code(404); exit('Les tutoriels du journal sont désactivés.'); }
$me = current_member();
$catalog = journal_catalog();
$essential = $me ? array_filter(journal_missions($me), static fn(array $m): bool => $m['required']) : array_slice($catalog['missions'], 0, 2);
// Les missions facultatives restent consultables ; les tutoriels de découverte peuvent être masqués séparément.
$extras = $me ? array_values(array_filter([
    ...array_filter(journal_available_missions($me), static fn(array $mission): bool => empty($mission['draft']) && (!$mission['enabled'] || !$mission['required'])),
    ...array_filter($catalog['extraTutorials'], static fn(array $tutorial): bool => $tutorial['enabled'] && ($tutorial['id'] !== 'fiche-daeva' || site_feature_enabled('stuff'))),
])) : [];
$tutorials = array_column([...$essential, ...$extras], null, 'id');
$requested = $_GET['tutorial'] ?? '';
$selected = is_string($requested) ? ($tutorials[$requested] ?? null) : null;
if ($requested !== '' && $selected === null) { http_response_code(404); exit('Tutoriel introuvable.'); }
page_header('Tutoriels du Daeva', 'aide');
?>
<h1>Tutoriels du Daeva</h1>
<p><a href="<?= $me ? 'journal.php' : 'home.php' ?>">← <?= $me ? 'Retour au journal' : 'Retour au portail' ?></a> <?php if ($selected): ?><a href="journal_aide.php"> · Voir tous les tutoriels</a><?php endif; ?></p>
<?php if ($selected): ?>
<section class="card journal-guide"><h2><?= e($selected['title']) ?></h2><?php if ($url = journal_media_url($selected)): ?><div class="journal-player"><video controls playsinline preload="metadata" loop poster="<?= e(journal_media_url($selected, true)) ?>" src="<?= e($url) ?>"></video><div class="journal-video-actions"><button type="button" class="btn btn-ghost" data-video="play">Lecture</button><button type="button" class="btn btn-ghost" data-video="pause">Pause</button><button type="button" class="btn btn-ghost" data-video="restart">Recommencer</button><button type="button" class="btn btn-ghost" data-video="enlarge">Agrandir</button></div></div><?php endif; ?><p class="journal-instruction"><?= e($selected['instruction']) ?></p><a class="btn btn-gold" href="<?= e($selected['link']) ?>">Ouvrir sur Legacy</a><?php if ($selected['id'] === 'creation-compte'): ?> <a href="login.php">J’ai déjà un compte</a> · <a href="activate.php">Activer mon profil</a><?php endif; ?></section>
<?php else: ?><h2>Missions essentielles</h2><?php journal_tutorial_cards($essential); if ($extras): ?><h2>Découvrir Legacy à ton rythme</h2><?php journal_tutorial_cards($extras); endif; endif; ?>
<?php page_footer(runBackgroundTasks: false); ?>
