<?php
$services=bot_diag_services(); $rows=[]; $stats=[]; $cron=null; $storage=true; $queue=null; $cronModules=[]; $refusals=0; $rateLimits=0;
$collecting = bot_diag_enabled();
if ($collecting) {
    try {
        $p=bot_diag_db();
        $p->exec('DELETE FROM events WHERE ts < '.(time()-7*86400));
        $stats=$p->query('SELECT kind, COUNT(*) n, AVG(ms) avg_ms, MAX(ms) max_ms, SUM(CASE WHEN ms>=3000 AND kind=\'interaction\' THEN 1 ELSE 0 END) slow, SUM(CASE WHEN code>=400 OR outcome=\'Transport\' THEN 1 ELSE 0 END) errors FROM events WHERE ts >= '.(time()-86400).' GROUP BY kind')->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
        $rows=$p->query('SELECT * FROM events ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
        $cron=$p->query("SELECT * FROM events WHERE kind='cron' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
        $cronModules=$p->query("SELECT module,ts,ms,outcome FROM events WHERE id IN (
            SELECT MAX(id) FROM events WHERE kind='cron_module' GROUP BY module
        )")->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
        $window = $p->prepare("SELECT
            SUM(CASE WHEN kind='interaction' AND outcome LIKE 'Refus applicatif%' THEN 1 ELSE 0 END) AS refusals,
            SUM(CASE WHEN kind='api' AND code=429 THEN 1 ELSE 0 END) AS rate_limits
            FROM events WHERE ts>=?");
        $window->execute([time()-86400]);
        $counts = $window->fetch();
        $refusals = (int) $counts['refusals'];
        $rateLimits = (int) $counts['rate_limits'];
    } catch(Throwable $e) {$storage=false;}
}
try { $queue=discord_queue_summary(); } catch (Throwable $e) {}
$when=static fn(?int $ts)=>$ts===null?'—':date('d/m H:i:s', $ts);
$ms=static fn($v)=>$v===null?'—':number_format((float)$v,0,',',' ').' ms';
$i=$stats['interaction']??[]; $a=$stats['api']??[]; $test=$_SESSION['bot_diag_test']??null;
?>
<section class="bot-war-card"><h2>Diagnostic Discord</h2><p class="muted">Collecte indépendante, 7 jours maximum / 10 000 événements. Interactions mesurées côté PHP avant la réponse. Les durées du CRON incluent ses appels à Discord. Les HTTP 401 peuvent être des tests de signature normaux de Discord.</p>
<form method="post" class="bot-actions"><?= csrf_field() ?><strong>Collecte : <?= $collecting?'active':'désactivée' ?></strong><button class="btn btn-ghost" name="action" value="diag_toggle"><?= $collecting?'Désactiver':'Activer et repartir de zéro' ?></button><a class="btn btn-ghost" href="?tab=diagnostic">Actualiser</a></form>
<?php if(!$storage): ?><p class="flash flash-error">Stockage diagnostic indisponible.</p><?php endif; ?></section>
<?php if ($collecting || !empty($queue['attention'])): ?>
<section class="bot-war-card" id="discord-queue"><h3>File Discord</h3>
<?php if ($queue === null): ?>
  <p>État de la file indisponible.</p>
<?php else:
    $modules = [
        'war' => 'Wars', 'raid' => 'Raids', 'dungeon' => 'Donjons', 'roster' => 'Rosters',
    ] + bot_portal_modules();
    $counts = [];
    foreach ($queue['counts'] as $row) {
        $module = $row['module'] === 'compo' ? 'war' : $row['module'];
        $modules[$module] ??= $module;
        $state = $row['state'] === 'running' ? 'pending' : $row['state'];
        $counts[$module][$state] = ($counts[$module][$state] ?? 0) + (int) $row['total'];
    }
?>
  <?php if ($collecting): ?>
    <div class="bot-diag-table"><table>
      <thead><tr><th scope="col">Module</th><th scope="col">En attente</th><th scope="col">Échecs</th><th scope="col">À vérifier</th></tr></thead>
      <tbody><?php foreach ($modules as $module => $name): ?>
        <tr><th scope="row"><?= e($name) ?></th>
          <td><?= $counts[$module]['pending'] ?? 0 ?></td>
          <td><?= $counts[$module]['failed'] ?? 0 ?></td>
          <td><?= $counts[$module]['uncertain'] ?? 0 ?></td></tr>
      <?php endforeach; ?></tbody>
    </table></div>
  <?php elseif ($queue['attention']): ?>
    <p class="flash flash-error">Des envois Discord sont en échec ou à vérifier.</p>
  <?php endif; ?>
  <?php if ($queue['attention']): ?>
    <details class="bot-diagnostic"><summary>Consulter les envois à traiter</summary>
      <div class="bot-diag-table"><table>
        <thead><tr><th>Dernier changement</th><th>Module</th><th>Action</th><th>Essais</th><th>Résultat</th><th>Reprise</th></tr></thead>
        <tbody><?php foreach ($queue['attention'] as $job): ?>
          <tr><td><?= e($when((int) $job['updated_at'])) ?></td><td><?= e($job['module'] === 'compo' ? 'Compositions War' : ($modules[$job['module']] ?? $job['module'])) ?></td><td><?= e($job['action']) ?></td>
          <td><?= (int) $job['attempts'] ?></td><td><?= e(($job['state'] === 'uncertain' ? 'Envoi à vérifier' : 'Échec').($job['last_result'] ? ' · '.$job['last_result'] : '')) ?></td>
          <td><?php if ($job['state'] === 'failed'): ?>
            <form method="post"><?= csrf_field() ?><input type="hidden" name="job_id" value="<?= (int) $job['id'] ?>">
            <button class="mini" name="action" value="diag_retry_job">Remettre en file</button></form>
          <?php else: ?>Vérifier dans Discord<?php endif; ?></td></tr>
        <?php endforeach; ?></tbody>
      </table></div>
    </details>
  <?php endif; ?>
<?php endif; ?>
</section>
<?php endif; ?>
<section class="bot-war-card"><h3>État des services — contrôles automatiques PHP web</h3><div class="bot-diag-table"><table><thead><tr><th>Service</th><th>État</th><th>Contrôle</th></tr></thead><tbody><?php foreach($services as [$name,$ok,$detail]): ?><tr><td><?= e($name) ?></td><td><span class="bot-diag-<?= $ok===null?'neutral':($ok?'ok':'bad') ?>"><?= $ok===null?'Désactivé':($ok?'OK':'À vérifier') ?></span></td><td><?= e($detail) ?></td></tr><?php endforeach; ?></tbody></table></div>
<form method="post" class="bot-actions"><?= csrf_field() ?><button class="btn btn-gold" name="action" value="diag_test">Tester la connexion Discord</button></form><p class="muted">Test GET sans publication ni message privé. Ne vérifie pas les permissions des salons.</p><?php if($test): ?><p><?= e(date('d/m H:i:s',$test['at'])) ?> · <?= $test['ok']?'Connexion OK':'Connexion non confirmée' ?> · <?= e($ms($test['ms'])) ?></p><?php endif; ?></section>
<?php if ($collecting): ?>
<details class="bot-war-card bot-diagnostic"><summary>Mesures et événements détaillés</summary>
<div class="bot-war-grid"><?php foreach(['Interactions (24 h)'=>$i['n']??0,'Moyenne interactions'=>$ms($i['avg_ms']??null),'Maximum interactions'=>$ms($i['max_ms']??null),'Seuil 3 s atteint'=>$i['slow']??0,'Appels API (24 h)'=>$a['n']??0,'Erreurs API'=>$a['errors']??0,'HTTP 429 (24 h)'=>$rateLimits,'Refus applicatifs (24 h)'=>$refusals,'Dernier CRON observé'=>$cron?date('d/m H:i:s',(int)$cron['ts']):'Non observé','Résultat du dernier CRON'=>$cron['outcome']??'—'] as $label=>$value): ?><section class="bot-war-card bot-diag-metric"><span><?= e($label) ?></span><strong><?= e((string)$value) ?></strong></section><?php endforeach; ?></div>
<section class="bot-war-card">
<h3>Dernier passage par module</h3>
<div class="bot-diag-table"><table>
<thead><tr><th>Module</th><th>Début</th><th>Durée</th><th>Résultat</th></tr></thead>
<tbody><?php foreach (['Donjons','Raids','Rosters','Wars',...array_values(bot_portal_modules()),'Collecte des flux AION 2'] as $name):
    $run = $cronModules[$name] ?? null;
    $unfinished = $run && $run['outcome'] === 'Début enregistré · fin en attente';
    $outcome = $unfinished && (int) $run['ts'] < time()-120 ? 'Fin non enregistrée' : ($run['outcome'] ?? 'Non observé');
?><tr><td><?= e($name) ?></td><td><?= e($when($run ? (int) $run['ts'] : null)) ?></td>
<td><?= e($ms($run && !$unfinished ? $run['ms'] : null)) ?></td><td><?= e($outcome) ?></td></tr>
<?php endforeach; ?></tbody>
</table></div>
</section>
<section class="bot-war-card"><h3>50 derniers événements</h3><div class="bot-diag-table"><table><thead><tr><th>Heure</th><th>Type</th><th>Module</th><th>Durée</th><th>HTTP</th><th>Résultat</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?= e(date('d/m H:i:s',(int)$r['ts'])) ?></td><td><?= e($r['kind']) ?></td><td><?= e($r['module']) ?></td><td class="<?= $r['kind']==='interaction'&&$r['ms']>=3000?'bot-diag-bad':'' ?>"><?= e($ms($r['ms'])) ?></td><td><?= $r['code']?(int)$r['code']:'—' ?></td><td><?= e($r['outcome']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if(!$rows): ?><p>Aucune mesure disponible.</p><?php endif; ?></section>
</details>
<?php endif; ?>
