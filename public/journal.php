<?php
declare(strict_types=1);
define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/daeva_journal.php';
$me = current_member();
if (!$me && is_post()) { http_response_code(403); exit('Connexion requise.'); }
if (!site_feature_enabled('journal')) {
    if (is_post()) { http_response_code(403); exit('Le journal est désactivé.'); }
    redirect($me && member_has_full_access($me) ? 'daeva.php' : 'home.php');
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
        if (!in_array('reglement', array_column(journal_missions($me), 'id'), true)) { http_response_code(403); exit('Mission non disponible.'); }
        journal_mark((int) $me['id'], 'reglement');
    } elseif ($action === 'welcome' || $action === 'start') {
        journal_mark((int) $me['id'], '_welcome');
        $return = $_POST['return_to'] ?? '';
        if ($action === 'welcome' && in_array($return, ['home.php', 'daeva.php', 'index.php'], true)) redirect($return);
    } elseif ($action === 'celebrated') {
        $check = journal_progress($me);
        if (!$check['waiting'] && $check['done'] === $check['total']) journal_mark((int) $me['id'], '_celebrated');
    } else { http_response_code(400); exit('Action inconnue.'); }
    redirect('journal.php');
}
$catalog = journal_visible_catalog($me);
$progress = journal_progress($me, $catalog);
$extras = array_filter($catalog['missions'], static fn(array $item): bool => !$item['enabled']);
$extras = [...$extras, ...$catalog['extraTutorials']];
$missions = array_column([...$progress['missions'], ...$progress['optional']], null, 'id');
$requested = $_GET['mission'] ?? '';
$selected = is_string($requested) ? ($missions[$requested] ?? null) : null;
if ($requested !== '' && !$selected) { http_response_code(404); exit('Mission introuvable.'); }
$selected ??= $progress['next'] ?? reset($missions);
$finished = $me && !$progress['waiting'] && $progress['done'] === $progress['total'];
$done = isset($progress['completed'][$selected['id']]);
page_header('Journal du Daeva', 'progression');
?>
<section class="card journal-hero"><div><p class="journal-kicker">LÉGION LEGACY · PARCOURS D’INTÉGRATION</p><h1>Journal du Daeva</h1><p>De tes premiers battements d’ailes à ta première aventure avec la Légion.</p><?php if ($me): journal_meter($progress); else: ?>
<p><a class="btn btn-gold" href="register.php">Créer mon compte</a> <a class="btn btn-ghost" href="login.php">Se connecter</a></p>
<?php endif; ?></div><img src="assets/Background/journal-embleme.webp" alt="" class="journal-seal"></section>
<div class="journal-layout">
<aside class="card journal-list"<?= !$extras ? ' id="tutoriels"' : '' ?>><h2><?= $me ? 'Tes missions' : 'Aperçu des missions' ?><?php if ($me): ?> <small><?= $progress['done'] ?> / <?= $progress['total'] ?></small><?php endif; ?></h2>
<?php foreach ($missions as $mission): $complete = isset($progress['completed'][$mission['id']]); $next = ($progress['next']['id'] ?? '') === $mission['id']; ?>
<a class="journal-row<?= $complete ? ' journal-complete' : '' ?><?= $next ? ' journal-next' : '' ?>" href="?mission=<?= e($mission['id']) ?>"<?= $selected['id'] === $mission['id'] ? ' aria-current="page"' : '' ?>><img src="assets/Background/<?= e(rawurlencode($mission['art'])) ?>" alt=""><span><strong><?= e($mission['title']) ?></strong><small><?= $mission['required'] ? '' : 'Facultative · ' ?><?= $complete ? 'Mission accomplie' : ($next ? 'Prochaine mission' : 'Disponible') ?></small></span><b aria-hidden="true"><?= $complete ? '✓' : ($next ? '✦' : '○') ?></b></a>
<?php endforeach; ?>
<?php foreach ($progress['locks'] as $lock): ?>
<div class="journal-row journal-locked"><b aria-hidden="true">🔒</b><span><strong><?= $lock['required'] ? 'Mission verrouillée' : 'Mission facultative verrouillée' ?></strong><small><?= e($lock['locked']) ?></small></span></div>
<?php endforeach; ?>
<?php if ($me): ?><a class="btn btn-ghost" href="<?= member_has_full_access($me) ? 'daeva.php' : 'home.php' ?>">Reprendre plus tard</a><?php endif; ?></aside>
<article class="card journal-detail"><header class="journal-mission-art"><img src="assets/Background/<?= e(rawurlencode($selected['art'])) ?>" alt=""><div><span><?= $done ? 'Mission accomplie' : 'Mission du Daeva' ?></span><h2><?= e($selected['title']) ?></h2></div></header><div class="journal-body"><p><?= e($selected['description']) ?></p><div class="journal-objective"><strong><?= e($selected['objective']) ?></strong><small><?= e($selected['validation']) ?></small></div>
<a class="journal-tutorial-link" href="journal_aide.php?tutorial=<?= e($selected['id']) ?>"><img src="<?= e(journal_media_url($selected, true)) ?>" alt=""><span><strong>▶ Voir le tutoriel</strong><small><?= e(journal_media_label($selected)) ?></small></span></a>
<?php if ($done): ?><p class="journal-success">✦ Mission accomplie !</p><?php if ($progress['next']): ?><a class="btn btn-gold" href="?mission=<?= e($progress['next']['id']) ?>">Mission suivante →</a>
<?php elseif (!$finished && $progress['waiting']): ?><p class="journal-objective">🔒 <?= e($progress['waiting']) ?></p>
<?php endif; ?>
<?php else: ?>
<?php if (!$me && $selected['id'] === 'creation-compte'): ?><a class="btn btn-gold" href="register.php">Créer mon compte</a>
<?php elseif ($selected['link']): ?><a class="btn btn-gold" href="<?= e($selected['link']) ?>"><?= $selected['id'] === 'discord' ? 'Associer mon compte Discord' : 'Ouvrir sur Legacy' ?></a>
<?php elseif ($selected['id'] === 'discord'): ?><a class="btn btn-gold" href="login.php">Se connecter pour associer Discord</a>
<?php else: ?><p class="muted small">La destination de cette mission nécessite un accès membre.</p><?php endif; ?>
<?php if (!$me): ?><p class="muted small">Connecte-toi pour suivre ta progression.</p>
<?php elseif ($selected['check'] === 'manual'): ?>
<form method="post" class="journal-action"><?= csrf_field() ?><input type="hidden" name="mission" value="<?= e($selected['id']) ?>"><button type="submit" class="btn btn-gold" name="action" value="confirm_mission">Valider cette mission</button></form>
<?php elseif ($selected['id'] === 'reglement'): ?><form method="post" class="journal-action"><?= csrf_field() ?><button type="submit" class="btn btn-ghost" name="action" value="read_rules">J’ai lu le règlement</button></form><?php else: ?><p class="muted small">La mission se valide lorsque Legacy constate l’action réussie. Reviens ensuite au journal.</p><?php endif; ?>
<?php endif; ?></div></article></div>
<?php if ($extras): ?>
<section class="journal-extras" id="tutoriels" aria-labelledby="titre-tutoriels">
  <h2 id="titre-tutoriels">Tutoriels complémentaires</h2>
  <p class="muted">Ces guides sont facultatifs et ne comptent pas dans ta progression.</p>
  <?php journal_tutorial_cards($extras); ?>
</section>
<?php endif; ?>
<?php require __DIR__ . '/../src/journal_welcome.php'; ?>
<?php page_footer(runBackgroundTasks: false); ?>
