<?php
$services=bot_diag_services(); $rows=[]; $stats=[]; $cron=null; $storage=true;
try {
    $p=bot_diag_db();
    $p->exec('DELETE FROM events WHERE ts < '.(time()-7*86400));
    $stats=$p->query('SELECT kind, COUNT(*) n, AVG(ms) avg_ms, MAX(ms) max_ms, SUM(CASE WHEN ms>=3000 AND kind=\'interaction\' THEN 1 ELSE 0 END) slow, SUM(CASE WHEN code>=400 OR outcome=\'Transport\' THEN 1 ELSE 0 END) errors FROM events WHERE ts >= '.(time()-86400).' GROUP BY kind')->fetchAll(PDO::FETCH_UNIQUE|PDO::FETCH_ASSOC);
    $rows=$p->query('SELECT * FROM events ORDER BY id DESC LIMIT 50')->fetchAll(PDO::FETCH_ASSOC);
    $cron=$p->query("SELECT * FROM events WHERE kind='cron' ORDER BY id DESC LIMIT 1")->fetch(PDO::FETCH_ASSOC);
} catch(Throwable $e) {$storage=false;}
$ms=static fn($v)=>$v===null?'—':number_format((float)$v,0,',',' ').' ms';
$i=$stats['interaction']??[]; $a=$stats['api']??[]; $test=$_SESSION['bot_diag_test']??null;
?>
<section class="bot-war-card"><h2>Diagnostic Discord</h2><p class="muted">Collecte indépendante, 7 jours maximum / 10 000 événements. Mesures PHP avant envoi de la réponse, hors réseau et attente avant PHP. Les HTTP 401 peuvent être des tests de signature normaux de Discord.</p>
<form method="post" class="bot-actions"><?= csrf_field() ?><strong>Collecte : <?= bot_diag_enabled()?'active':'désactivée' ?></strong><button class="btn btn-ghost" name="action" value="diag_toggle"><?= bot_diag_enabled()?'Désactiver':'Activer' ?></button><a class="btn btn-ghost" href="?tab=diagnostic">Actualiser</a></form>
<?php if(!$storage): ?><p class="flash flash-error">Stockage diagnostic indisponible.</p><?php endif; ?></section>
<div class="bot-war-grid"><?php foreach(['Interactions (24 h)'=>$i['n']??0,'Moyenne interactions'=>$ms($i['avg_ms']??null),'Maximum interactions'=>$ms($i['max_ms']??null),'Seuil 3 s atteint'=>$i['slow']??0,'Appels API (24 h)'=>$a['n']??0,'Erreurs API'=>$a['errors']??0,'Dernier CRON observé'=>$cron?date('d/m H:i:s',(int)$cron['ts']):'Non observé'] as $label=>$value): ?><section class="bot-war-card bot-diag-metric"><span><?= e($label) ?></span><strong><?= e((string)$value) ?></strong></section><?php endforeach; ?></div>
<section class="bot-war-card"><h3>État des services — contrôles automatiques PHP web</h3><div class="bot-diag-table"><table><thead><tr><th>Service</th><th>État</th><th>Contrôle</th></tr></thead><tbody><?php foreach($services as [$name,$ok,$detail]): ?><tr><td><?= e($name) ?></td><td><span class="bot-diag-<?= $ok===null?'neutral':($ok?'ok':'bad') ?>"><?= $ok===null?'Désactivé':($ok?'OK':'À vérifier') ?></span></td><td><?= e($detail) ?></td></tr><?php endforeach; ?></tbody></table></div>
<form method="post" class="bot-actions"><?= csrf_field() ?><button class="btn btn-gold" name="action" value="diag_test">Tester la connexion Discord</button></form><p class="muted">Test GET sans publication ni message privé. Ne vérifie pas les permissions des salons.</p><?php if($test): ?><p><?= e(date('d/m H:i:s',$test['at'])) ?> · <?= $test['ok']?'Connexion OK':'Connexion non confirmée' ?> · <?= e($ms($test['ms'])) ?></p><?php endif; ?></section>
<section class="bot-war-card"><h3>50 derniers événements</h3><div class="bot-diag-table"><table><thead><tr><th>Heure</th><th>Type</th><th>Module</th><th>Durée</th><th>HTTP</th><th>Résultat</th></tr></thead><tbody><?php foreach($rows as $r): ?><tr><td><?= e(date('d/m H:i:s',(int)$r['ts'])) ?></td><td><?= e($r['kind']) ?></td><td><?= e($r['module']) ?></td><td class="<?= $r['kind']==='interaction'&&$r['ms']>=3000?'bot-diag-bad':'' ?>"><?= e($ms($r['ms'])) ?></td><td><?= $r['code']?(int)$r['code']:'—' ?></td><td><?= e($r['outcome']) ?></td></tr><?php endforeach; ?></tbody></table></div><?php if(!$rows): ?><p>Aucune mesure disponible.</p><?php endif; ?></section>
