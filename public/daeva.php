<?php
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/checklist.php';
$me=require_login();
$m=$me;
$id=(int)$me['id'];
$selfUrl='daeva.php';
$readOnly=false;
if (is_post()) {
    if (($_POST['form']??'')!=='availability') { http_response_code(400); exit; }
    q('UPDATE members SET jours=?, creneau=?, inscription=?, notes=?, updated_at=? WHERE id=?', [implode(',',array_values(array_intersect(DAYS,(array)($_POST['jours']??[])))),in_str('creneau',120)?:null,in_choice('inscription',INSCRIPTION,'À confirmer'),in_str('notes',600)?:null,time(),$id]);
    if (($_SERVER['HTTP_X_LEGACY_AUTOSAVE']??'')==='1') { header('Content-Type: application/json; charset=utf-8'); echo json_encode(['ok'=>true]); exit; }
    flash('ok','Disponibilités enregistrées.'); redirect($selfUrl);
}
$activeDays=member_days($m);
$chars=character_choices($me);
$rooms=q("SELECT r.*, rm.slot, rm.character_id FROM rooms r JOIN room_members rm ON rm.room_id=r.id WHERE rm.member_id=? AND r.status='active' ORDER BY r.starts_at IS NULL,r.starts_at,r.id",[$id])->fetchAll();
$rooms=array_values(array_filter($rooms, fn($r)=>room_visible($r,$me)));
$adventures=[];
foreach($rooms as $r) {
    $kind=$r['kind'];
    $art=match($kind) {
        'abyss'=>'assets/Background/abyss-background.webp',
        'raid'=>q('SELECT image FROM raid_catalog WHERE id=?',[(int)$r['raid_id']])->fetchColumn()?:'',
        'donjon'=>q('SELECT image FROM dungeon_catalog WHERE id=?',[(int)$r['dungeon_id']])->fetchColumn()?:'',
        default=>''
    };
    $adventures[]=['kind'=>$kind,'title'=>$r['title'],'starts_at'=>$r['starts_at'],'character_id'=>$r['character_id'],'status'=>$r['slot']==='reserve'?'Réserve':'Inscrit','url'=>'room.php?r='.rawurlencode($r['slug']),'art'=>$art];
}
$wars=q("SELECT w.id,w.starts_at,w.published_at,s.character_id,s.status,t.name AS troop,g.position AS group_position FROM wars w JOIN war_signups s ON s.war_id=w.id LEFT JOIN war_places p ON p.war_id=w.id AND p.member_id=s.member_id LEFT JOIN war_groups g ON g.id=p.group_id LEFT JOIN war_troops t ON t.id=g.troop_id WHERE s.member_id=? AND w.cancelled=0 AND w.starts_at>? AND s.status<>'absent'",[$id,time()-war_length()])->fetchAll();
foreach($wars as $w) {
    $status=WAR_STATUSES[$w['status']]??'Inscrit';
    if(($w['published_at']||can_manage_war($me)) && $w['troop']!==null) $status.=' · '.$w['troop'].' · Groupe '.((int)$w['group_position']+1);
    $adventures[]=['kind'=>'war','title'=>'War de légion','starts_at'=>$w['starts_at'],'character_id'=>$w['character_id'],'status'=>$status,'url'=>'war.php?w='.(int)$w['id'],'art'=>'assets/Background/abyss-background.webp'];
}
usort($adventures,fn($a,$b)=>($a['starts_at']??PHP_INT_MAX)<=>($b['starts_at']??PHP_INT_MAX));
$clears=q('SELECT raid_id,character_id,clear_semaine FROM raid_progress WHERE member_id=?',[$id])->fetchAll();
$modeClears=q('SELECT raid_id,character_id,difficulty_id,clear_count FROM raid_difficulty_clears WHERE member_id=?',[$id])->fetchAll();
$normal=[]; $modes=[];
foreach($clears as $r) $normal[$r['raid_id']][$r['character_id']]=(int)$r['clear_semaine'];
foreach($modeClears as $r) $modes[$r['raid_id']][$r['character_id']][$r['difficulty_id']]=(int)$r['clear_count'];
$done=0; $total=0;
foreach(q('SELECT id,settings FROM raid_catalog WHERE enabled=1 AND upcoming=0')->fetchAll() as $raid) {
    $settings=json_decode($raid['settings'],true)?:[];
    if(empty($settings['clear_semaine'])) continue;
    foreach($chars as $cid=>$char) {
        $difficulty=$settings['difficulty_ids']??[];
        foreach(raid_shared_clears($settings)?['']:($difficulty?:['']) as $mode) { $limit=raid_clear_limit($settings,$mode); $total+=$limit; $done+=min($limit,raid_clear_tally($settings,$mode,$modes[$raid['id']][$cid]??[],$normal[$raid['id']][$cid]??0)); }
    }
}
$taskDone=0; $taskTotal=0;
foreach(['daily','weekly'] as $freq) {
    $taskTotal+=count($chars)*(int)q('SELECT COUNT(*) FROM checklist_tasks WHERE frequency=?',[$freq])->fetchColumn();
    foreach($chars as $cid=>$char) $taskDone+=(int)q('SELECT COUNT(*) FROM checklist_checks c JOIN checklist_tasks t ON t.id=c.task_id WHERE c.member_id=? AND c.character_id=? AND c.period=? AND t.frequency=?',[$id,$cid,checklist_period($freq),$freq])->fetchColumn();
}
foreach($chars as $cid=>$char) { $personal=personal_checklist_rows($id,(int)$cid); $taskTotal+=count($personal); $taskDone+=array_sum(array_column($personal,'done')); }
page_header('Mon espace Daeva','progression');
?>
<section class="daeva-hero"><div><small>LÉGION LEGACY · AION 2</small><h1>Mon espace Daeva</h1><p>Retrouve ta progression et prépare tes prochaines aventures.</p></div></section>
<?php require __DIR__.'/../src/journal_callout.php'; require __DIR__.'/../src/journal_welcome.php'; ?>
<div class="daeva-stats">
<?php foreach([['profile.php',count($chars),'Mes personnages'],['#daeva-sorties',count($adventures),'Aventures rejointes'],['raid_progress.php',"$done / $total",'Clears hebdomadaires'],['checklist.php',"$taskDone / $taskTotal",'Activités terminées']] as [$url,$value,$label]): ?>
<a href="<?= e($url) ?>"><strong><?= e($value) ?></strong><span><?= e($label) ?></span></a><?php endforeach; ?>
</div>
<div class="daeva-grid">
<section class="card"><header class="card-header"><h2>Mes personnages</h2><a href="profile.php">Mon profil ›</a></header><div class="card-body daeva-list">
<?php if(!$chars): ?><p class="muted">Aucun personnage.</p><?php endif; ?>
<?php foreach($chars as $cid=>$c): ?><div class="daeva-character"><?= character_avatar($c,48) ?><div><strong><?= e($c['character_name']) ?></strong><small><?= $cid===0?'Principal':'Secondaire' ?> · <?= e($c['classe']??'') ?> · <?= e($c['role']??'—') ?></small></div><span>GS <?= e(fmt_gs($c['gs']??null)) ?></span></div><?php endforeach; ?>
</div></section>
<section class="card" id="daeva-sorties"><header class="card-header"><h2>Mes prochaines aventures</h2><a href="index.php">Salles ›</a></header><div class="card-body daeva-list">
<?php if(!$adventures): ?><p class="muted">Aucune aventure active rejointe.</p><?php endif; ?>
<?php foreach($adventures as $r): ?><a class="daeva-outing daeva-kind-<?= e($r['kind']) ?>" href="<?= e($r['url']) ?>"><?php if($r['art']): ?><img src="<?= e($r['art']) ?>" alt="" loading="lazy"><?php endif; ?><div><small class="daeva-kind"><?= e(['raid'=>'Raid','donjon'=>'Donjon','abyss'=>'Abysses','war'=>'War'][$r['kind']]??'Salle') ?></small><strong><?= e($r['title']) ?></strong><small><?= $r['starts_at']?e(fmt_dt($r['starts_at'])):'Départ non défini' ?> · <?= e($r['status']) ?></small><small><?= e($chars[$r['character_id']]['character_name']??'Personnage indisponible') ?></small></div></a><?php endforeach; ?>
</div></section>
</div>
<?php require __DIR__.'/../src/availability_view.php'; ?>
<script type="module" src="<?= e(asset_url('assets/JS/raid-progress.js')) ?>"></script>
<?php page_footer(); ?>
