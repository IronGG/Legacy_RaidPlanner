<?php
declare(strict_types=1);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/daeva_journal.php';
$me = require_login();
if (!site_feature_enabled('journal')) {
    if (is_post()) { http_response_code(403); exit('Le journal est désactivé.'); }
    redirect('daeva.php');
}
header('Cache-Control: private, no-store');
if (is_post()) {
    $action = $_POST['action'] ?? '';
    if ($action === 'confirm_mission') {
        $mission = array_column(journal_missions($me), null, 'id')[in_str('mission', 60, $_POST)] ?? null;
        if (($mission['check'] ?? '') !== 'manual') { http_response_code(403); exit('Mission non disponible.'); }
        journal_mark((int) $me['id'], $mission['id']);
        redirect('journal.php?mission=' . rawurlencode($mission['id']));
    } elseif ($action === 'read_rules') {
        if (in_array('reglement', array_column(journal_missions($me), 'id'), true)) journal_mark((int) $me['id'], 'reglement');
    } elseif ($action === 'welcome' || $action === 'start') {
        journal_mark((int) $me['id'], '_welcome');
        $return = $_POST['return_to'] ?? '';
        if ($action === 'welcome' && in_array($return, ['home.php', 'daeva.php', 'index.php'], true)) redirect($return);
    } elseif ($action === 'celebrated') {
        $check = journal_progress($me);
        if ($check['done'] === $check['total']) journal_mark((int) $me['id'], '_celebrated');
    } else { http_response_code(400); exit('Action inconnue.'); }
    redirect('journal.php');
}
$progress = journal_progress($me);
$missions = array_column([...$progress['missions'], ...$progress['optional']], null, 'id');
$requested = $_GET['mission'] ?? '';
$selected = is_string($requested) ? ($missions[$requested] ?? null) : null;
$selected ??= $progress['next'] ?? reset($missions);
$finished = $progress['done'] === $progress['total'];
$done = isset($progress['completed'][$selected['id']]);
page_header('Journal du Daeva', 'progression');
?>
<section class="card journal-hero"><div><p class="journal-kicker">LÉGION LEGACY · PARCOURS D’INTÉGRATION</p><h1>Journal du Daeva</h1><p>De tes premiers battements d’ailes à ta première aventure avec la Légion.</p><?php journal_meter($progress); ?></div><img src="assets/Background/journal-embleme.webp" alt="" class="journal-seal"></section>
<div class="journal-layout">
<aside class="card journal-list"><h2>Tes missions <small><?= $progress['done'] ?> / <?= $progress['total'] ?></small></h2>
<?php foreach ($missions as $mission): $complete = isset($progress['completed'][$mission['id']]); $next = ($progress['next']['id'] ?? '') === $mission['id']; ?>
<a class="journal-row<?= $complete ? ' journal-complete' : '' ?><?= $next ? ' journal-next' : '' ?>" href="?mission=<?= e($mission['id']) ?>"<?= $selected['id'] === $mission['id'] ? ' aria-current="page"' : '' ?>><img src="assets/Background/<?= e(rawurlencode($mission['art'])) ?>" alt=""><span><strong><?= e($mission['title']) ?></strong><small><?= $mission['required'] ? '' : 'Facultative · ' ?><?= $complete ? 'Mission accomplie' : ($next ? 'Prochaine mission' : 'Disponible') ?></small></span><b aria-hidden="true"><?= $complete ? '✓' : ($next ? '✦' : '○') ?></b></a>
<?php endforeach; ?>
<a class="btn btn-ghost" href="daeva.php">Reprendre plus tard</a></aside>
<article class="card journal-detail"><header class="journal-mission-art"><img src="assets/Background/<?= e(rawurlencode($selected['art'])) ?>" alt=""><div><span><?= $done ? 'Mission accomplie' : 'Mission du Daeva' ?></span><h2><?= e($selected['title']) ?></h2></div></header><div class="journal-body"><p><?= e($selected['description']) ?></p><div class="journal-objective"><strong><?= e($selected['objective']) ?></strong><small><?= e($selected['validation']) ?></small></div>
<a class="journal-tutorial-link" href="journal_aide.php?tutorial=<?= e($selected['id']) ?>"><img src="<?= e(journal_media_url($selected, true)) ?>" alt=""><span><strong>▶ Voir le tutoriel</strong><small><?= e(journal_media_label($selected)) ?></small></span></a>
<?php if ($done): ?><p class="journal-success">✦ Mission accomplie !</p><?php if (!$finished): ?><a class="btn btn-gold" href="?mission=<?= e($progress['next']['id']) ?>">Mission suivante →</a><?php endif; ?>
<?php else: ?>
<a class="btn btn-gold" href="<?= e($selected['link']) ?>"><?= $selected['id'] === 'discord' ? 'Associer mon compte Discord' : 'Ouvrir sur Legacy' ?></a>
<?php if ($selected['check'] === 'manual'): ?>
<form method="post" class="journal-action"><?= csrf_field() ?><input type="hidden" name="mission" value="<?= e($selected['id']) ?>"><button type="submit" class="btn btn-gold" name="action" value="confirm_mission">Valider cette mission</button></form>
<?php elseif ($selected['id'] === 'reglement'): ?><form method="post" class="journal-action"><?= csrf_field() ?><button type="submit" class="btn btn-ghost" name="action" value="read_rules">J’ai lu le règlement</button></form><?php else: ?><p class="muted small">La mission se valide lorsque Legacy constate l’action réussie. Reviens ensuite au journal.</p><?php endif; ?>
<?php endif; ?><p><a href="journal_aide.php">Retrouver tous les tutoriels</a></p></div></article></div>
<?php require __DIR__ . '/../src/journal_welcome.php'; ?>
<?php page_footer(); ?>
