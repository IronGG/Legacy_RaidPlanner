<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_login();
if (!is_leader($me)) { http_response_code(403); exit('Accès réservé aux administrateurs.'); }
header('Cache-Control: no-store');
$diagnostic = null;
if (is_post()) {
    $action = $_POST['do'] ?? '';
    if ($action === 'disable' || $action === 'enable') {
        $ok = $action === 'disable' ? (is_file(perf_disabled_path()) || @file_put_contents(perf_disabled_path(), 'disabled', LOCK_EX) !== false) : (!is_file(perf_disabled_path()) || @unlink(perf_disabled_path()));
        flash($ok ? 'ok' : 'error', $ok ? 'Collecte mise à jour.' : 'Impossible de modifier la collecte.');
        redirect('performance.php');
    }
    if ($action === 'check') {
        try { $diagnostic = db()->query('PRAGMA quick_check(1)')->fetchColumn() === 'ok' ? 'Contrôle rapide SQLite : OK' : 'Contrôle rapide SQLite : anomalie détectée.'; }
        catch (Throwable $e) { $diagnostic = 'Contrôle SQLite indisponible.'; }
    } else { http_response_code(400); exit('Action inconnue.'); }
}
$profileRows = []; $rows = []; $total = null; $error = false;
try {
    if (is_file(perf_path())) {
        $p = perf_db();
        $p->exec('DELETE FROM samples WHERE ts < '.(time()-30*86400));
        $p->exec('DELETE FROM profile_samples WHERE ts < '.(time()-30*86400));
        $since = time()-86400;
        $profileRows = $p->query('SELECT action, COUNT(*) n, AVG(total) total, MAX(total) maximum, AVG(bootstrap) bootstrap, AVG(sql_ms) sql_ms, AVG(sql_n) sql_n, AVG(aion_ms) aion_ms, AVG(aion_n) aion_n, AVG(render_ms) render_ms FROM profile_samples WHERE ts >= '.$since.' GROUP BY action ORDER BY action')->fetchAll(PDO::FETCH_ASSOC);
        $total = $p->query('SELECT COUNT(*) n, AVG(ms) avg_ms, MAX(ms) max_ms, MAX(mem) mem, SUM(failed) failed FROM samples WHERE ts >= '.$since)->fetch(PDO::FETCH_ASSOC);
        $rows = $p->query('SELECT page, COUNT(*) n, AVG(ms) avg_ms, MAX(ms) max_ms FROM samples WHERE ts >= '.$since.' GROUP BY page ORDER BY avg_ms DESC')->fetchAll(PDO::FETCH_ASSOC);
    }
} catch (Throwable $e) { $error = true; }
function perf_mb($v): string { return $v === null || $v === false ? '—' : number_format($v/1048576, 1, ',', ' ') . ' Mo'; }
function perf_ms($v): string { return $v === null ? '—' : number_format($v, 0, ',', ' ') . ' ms'; }
page_header('Performances & Diagnostic', 'admin', true);
admin_tabs('performance');
?>
<section class="perf-dashboard">
<h1>Performances &amp; Diagnostic</h1>
<p class="lede">Surveillance technique réservée aux administrateurs. Échantillon de 5 % des requêtes sélectionnées, plus les réponses lentes (500 ms et plus) et les erreurs serveur. Profil et paramètres du compte : collecte intégrale pendant ce test. Les autres moyennes ne représentent pas toutes les visites.</p>
<section class="panel perf-controls"><strong>Collecte : <?= perf_enabled() ? 'Activée' : 'Désactivée' ?></strong><form method="post"><?= csrf_field() ?><button class="btn btn-gold" name="do" value="<?= perf_enabled() ? 'disable' : 'enable' ?>"><?= perf_enabled() ? 'Désactiver' : 'Activer' ?></button></form></section>
<?php if ($error): ?><p class="flash flash-error">Statistiques temporairement indisponibles.</p><?php endif; ?>
<h2>Dernières 24 heures</h2>
<div class="perf-grid">
<?php foreach (['Temps PHP moyen'=>perf_ms($total['avg_ms']??null),'Temps PHP maximal'=>perf_ms($total['max_ms']??null),'Pic mémoire PHP'=>perf_mb($total['mem']??null),'Mesures enregistrées'=>$total['n']??0,'Erreurs serveur observées'=>$total['failed']??0,'Taille SQLite principale'=>perf_mb(is_file(cfg('db_path')) ? @filesize(cfg('db_path')) : null),'Espace disque libre'=>perf_mb(@disk_free_space(dirname(cfg('db_path')))),'Base de diagnostic'=>perf_mb(is_file(perf_path()) ? @filesize(perf_path()) : null)] as $label=>$value): ?>
<div class="panel perf-metric"><span><?= e($label) ?></span><strong><?= e($value) ?></strong></div>
<?php endforeach; ?>
</div>
<section class="panel"><h2>Temps de traitement par page</h2><p class="muted">Mesures serveur, hors chargement des images et rendu navigateur. Les tâches de fond exécutées après la réponse ne sont pas incluses.</p>
<?php if (!$rows): ?><p>Aucune mesure disponible pour le moment.</p><?php else: ?><div class="perf-table"><table><thead><tr><th>Page</th><th>Mesures</th><th>Moyenne</th><th>Maximum</th></tr></thead><tbody><?php foreach ($rows as $r): ?><tr><td><?= e($r['page']) ?></td><td><?= e($r['n']) ?></td><td><?= e(perf_ms($r['avg_ms'])) ?></td><td><?= e(perf_ms($r['max_ms'])) ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="panel"><h2>Diagnostic détaillé du profil — 24 h</h2><p class="muted">Toutes les requêtes depuis le patch. SQL : préparation et exécution via q(), hors lecture des résultats. AION : appels via aion_get(). Les durées peuvent se recouvrir (SQL dans bootstrap ou rendu) : ne pas les additionner. Rendu : avant le pied de page. Aucun contenu de formulaire enregistré.</p>
<?php if (!$profileRows): ?><p>Aucune mesure détaillée disponible.</p><?php else: ?><div class="perf-table"><table><thead><tr><th>Action</th><th>Mesures</th><th>Total moyen</th><th>Max.</th><th>Bootstrap</th><th>SQL</th><th>Requêtes SQL</th><th>AION</th><th>Appels AION</th><th>Rendu</th></tr></thead><tbody><?php foreach ($profileRows as $r): ?><tr><td><?= e($r['action']) ?></td><td><?= e($r['n']) ?></td><?php foreach (['total','maximum','bootstrap','sql_ms','sql_n','aion_ms','aion_n','render_ms'] as $k): ?><td><?= e(in_array($k,['sql_n','aion_n'],true) ? number_format((float)$r[$k],1,',',' ') : perf_ms($r[$k])) ?></td><?php endforeach; ?></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></section>
<section class="panel"><h2>Diagnostic manuel</h2><p>PHP <?= e(PHP_VERSION) ?> · Limite mémoire <?= e(ini_get('memory_limit')) ?></p><p>Le contrôle rapide SQLite peut prendre du temps sur une grosse base. À lancer ponctuellement.</p><form method="post"><?= csrf_field() ?><button class="btn btn-gold" name="do" value="check">Vérifier SQLite</button></form><?php if ($diagnostic !== null): ?><p role="status"><?= e($diagnostic) ?></p><?php endif; ?></section>
</section>
<?php page_footer();
