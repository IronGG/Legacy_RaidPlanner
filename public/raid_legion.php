<?php
require __DIR__.'/../src/bootstrap.php';
$me=require_login();
$raids=q('SELECT * FROM raid_catalog WHERE enabled=1 OR upcoming=1 ORDER BY position,id')->fetchAll();
$active=array_values(array_filter($raids,fn($r)=>$r['enabled']&&!$r['upcoming']));
$rid=(int)($_GET['raid_id']??0);$raid=null;
foreach($active as $r) if((int)$r['id']===$rid) $raid=$r;
$raid=$raid??($active[0]??null);
page_header('Progression raid — Légion','progression',true);
?>
<section class="page-head"><div><p class="lede">Effectifs et progression collective pour chaque raid.</p></div></section>
<div class="legion-raid-tabs">
<?php foreach($raids as $r): $available=$r['enabled']&&!$r['upcoming']; ?>
<?php if($available): ?><a class="legion-raid-tab" href="raid_legion.php?raid_id=<?= (int)$r['id'] ?>"<?= $raid && $r['id']===$raid['id']?' aria-current="page"':'' ?>><?php else: ?><div class="legion-raid-tab is-upcoming"><?php endif; ?>
<?php if($r['image']): ?><img src="<?= e($r['image']) ?>" alt=""><?php endif; ?><span><strong><?= e($r['name']) ?></strong><small><?= e($available?$r['subtitle']:'Prochainement') ?></small></span>
<?= $available?'</a>':'</div>' ?>
<?php endforeach; ?></div>
<?php if(!$raid): ?><p class="card">Aucun raid actif.</p><?php else:
$settings=json_decode($raid['settings'],true)?:[];
 $modes=!empty($settings['clear_semaine'])&&!raid_shared_clears($settings)?($settings['difficulty_ids']??[]):[];
$mode=(string)($_GET['difficulty']??''); if(!in_array($mode,$modes,true)) $mode=$modes[0]??'';
$modeCleared=[]; foreach(q('SELECT member_id,character_id,difficulty_id,clear_count FROM raid_difficulty_clears WHERE raid_id=?',[$raid['id']])->fetchAll() as $r) $modeCleared[$r['member_id']][$r['character_id']][$r['difficulty_id']]=(int)$r['clear_count'];
$rows=q('SELECT m.id,m.pseudo,p.data,p.clear_semaine FROM members m LEFT JOIN raid_progress p ON p.member_id=m.id AND p.character_id=0 AND p.raid_id=? ORDER BY m.pseudo COLLATE NOCASE',[$raid['id']])->fetchAll();
$registered=[]; $members=[]; $ready=0; $cleared=0; $roles=[];
foreach(array_merge(opts('role'),['Non défini']) as $role) $roles[$role]=['total'=>0,'ready'=>0];
foreach(q('SELECT * FROM members')->fetchAll() as $member) {
    $choices=character_choices($member);
    $legacyClears=[];
    foreach(q('SELECT character_id,clear_semaine FROM raid_progress WHERE member_id=? AND raid_id=?',[$member['id'],$raid['id']])->fetchAll() as $entry) $legacyClears[(int)$entry['character_id']]=(int)$entry['clear_semaine'];
    $members[$member['id']]=true;
    foreach($choices as $cid=>$c) { $role=$c['role']?:'Non défini'; $done=!empty($settings['clear_semaine']) && (raid_clear_tally($settings,$mode,$modeCleared[$member['id']][$cid]??[],$legacyClears[$cid]??0)>=raid_clear_limit($settings,$mode)); $available=!$done;
        $members[$member['id']]=true; $ready+=(int)$available; $cleared+=(int)$done;
        $roles[$role]??=['total'=>0,'ready'=>0]; $roles[$role]['total']++; $roles[$role]['ready']+=(int)$available;
        $registered[]=['member'=>$member['pseudo'],'character'=>$c,'role'=>$role,'done'=>$done,'status'=>$member['inscription']];
    }
}
$total=count($rows);$counts=[];$metrics=['Membres'=>$total];$flags=['helper'=>'Helpers','shot_caller'=>'Shot callers'];
foreach($flags as $key=>$label) if(!empty($settings[$key])) $metrics[$label]=0;
foreach(($settings['meilleure_etape']??[]) as $step) $counts[$step]=0;
foreach($rows as &$row){$row['progress']=json_decode($row['data']??'{}',true)?:[];$step=$row['progress']['meilleure_etape']??'';$step=$step!==''?$step:'Non renseigné';$counts[$step]=($counts[$step]??0)+1;foreach($flags as $key=>$label) if(isset($metrics[$label])&&!empty($row['progress'][$key])) $metrics[$label]++;}unset($row);
?>
<section class="card legion-progress legion-dashboard"><h2><?= e($raid['name']) ?> — Cette semaine</h2><?php if($modes): ?><div class="legion-raid-tabs"><?php foreach($modes as $index=>$key): ?><a class="btn <?= $key===$mode?'btn-gold':'btn-ghost' ?>" href="raid_legion.php?raid_id=<?= (int)$raid['id'] ?>&amp;difficulty=<?= e($key) ?>"<?= $key===$mode?' aria-current="page"':'' ?>><?= e($settings['difficulties'][$index]) ?></a><?php endforeach; ?></div><?php endif; ?><div class="legion-progress-stats"><?php foreach(['Membres de la légion'=>count($members),'Personnages de la légion'=>count($registered),'Personnages non clear'=>$ready,'Déjà clear'=>$cleared] as $label=>$n): ?><div><strong><?= $n ?></strong><span><?= e($label) ?></span></div><?php endforeach; ?></div><div class="legion-progress-stats legion-contributors"><?php foreach($metrics as $label=>$value): if($label==='Membres') continue; ?><div><span class="legion-contributor-icon" aria-hidden="true"><?= $label==='Helpers'?'♡':'♬' ?></span><span><?= e($label) ?></span><strong><?= $value ?></strong></div><?php endforeach; ?></div>
<div class="legion-dashboard-grid"><div class="legion-dashboard-panel"><h3>Personnages non clear par rôle</h3><div class="legion-progress-bars"><?php foreach($roles as $role=>$n): ?><div class="<?= e(role_class($role)) ?>" data-legion-role-name="<?= e($role) ?>"><label><span class="legion-role-name"><?= role_icon($role,32) ?><?= e($role) ?></span><span><?= $n['ready'] ?> / <?= $n['total'] ?></span></label><progress max="<?= max(1,$n['total']) ?>" value="<?= $n['ready'] ?>"></progress></div><?php endforeach; ?></div><p class="muted small">Personnages non clear / total des personnages. Ce statut ne garantit pas leur disponibilité.</p></div>
<div class="legion-dashboard-panel"><?php if(!empty($settings['meilleure_etape'])): ?><h3>Meilleure étape atteinte</h3><div class="legion-progress-bars"><?php foreach($counts as $step=>$n): ?><div><label><?= e($step) ?> <span><?= $n ?> / <?= $total ?></span></label><progress max="<?= max(1,$total) ?>" value="<?= $n ?>"></progress></div><?php endforeach; ?></div><?php endif; ?>
</div></div></section>
<details class="card legion-progress legion-details"><summary>Personnages de la légion <span><?= count($registered) ?> personnages</span></summary><?php if(!$registered): ?><p class="muted">Aucun personnage.</p><?php else: ?><div class="legion-filters" data-legion-filters hidden><label>Recherche <input type="search" data-legion-search placeholder="Membre ou personnage"></label><label>Rôle <select data-legion-role><option value="">Tous</option><?php foreach($roles as $role=>$n): ?><option value="<?= e($role) ?>"><?= e($role) ?></option><?php endforeach; ?></select></label><label>Clear <select data-legion-clear><option value="">Tous</option><option value="0">Non clear</option><option value="1">Déjà clear</option></select></label><span data-legion-count aria-live="polite"></span></div><div class="table-wrap"><table class="roster"><thead><tr><th>Membre</th><th>Personnage</th><th>Rôle</th><th>Disponibilité</th><th>Clear</th></tr></thead><tbody><?php foreach($registered as $entry): ?><tr data-legion-row data-role="<?= e($entry['role']) ?>" data-clear="<?= (int)$entry['done'] ?>"><td><?= e($entry['member']) ?></td><td><?= character_avatar($entry['character'],48) ?> <?= e($entry['character']['character_name']) ?></td><td><?= e($entry['role']) ?></td><td><?= e($entry['status']) ?></td><td><?= $entry['done']?'Oui':'—' ?></td></tr><?php endforeach; ?></tbody></table></div><?php endif; ?></details>
<details class="card legion-progress legion-details"><summary>Progression des membres <span><?= $total ?> membres</span></summary><div class="table-wrap"><table class="roster"><thead><tr><th>Membre</th><?php foreach(['connaissance'=>'Connaissance','meilleure_etape'=>'Meilleure étape','objectif'=>'Objectif'] as $k=>$label) if(!empty($settings[$k])): ?><th><?= e($label) ?></th><?php endif; ?><?php foreach($flags as $k=>$label) if(!empty($settings[$k])): ?><th><?= e($label) ?></th><?php endif; ?></tr></thead><tbody>
<?php foreach($rows as $row): ?><tr><td><?= e($row['pseudo']) ?></td><?php foreach(['connaissance','meilleure_etape','objectif'] as $k) if(!empty($settings[$k])): ?><td><?= e(($row['progress'][$k]??'')?:'—') ?></td><?php endif; ?><?php foreach($flags as $k=>$label) if(!empty($settings[$k])): ?><td><?= !empty($row['progress'][$k])?'Oui':'—' ?></td><?php endif; ?></tr><?php endforeach; ?></tbody></table></div></details>
<script defer src="<?= e(asset_url('assets/JS/legion-progress.js')) ?>"></script>
<?php endif; page_footer(); ?>
