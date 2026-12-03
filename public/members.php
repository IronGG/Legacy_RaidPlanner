<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_login();
$canView = can_lead($me); // officiers et raid leads : accès aux profils et aux signalements

$f = [
    'classe'      => in_choice('classe', opts('classe', null, true), null, $_GET),
    'role'        => in_choice('role', opts('role', null, true), null, $_GET),
    'inscription' => in_choice('inscription', INSCRIPTION, null, $_GET),
    'q'           => in_str('q', 40, $_GET),
];
$sorts = ['pseudo' => 'pseudo COLLATE NOCASE', 'gs' => 'gs IS NULL, gs DESC', 'cp' => 'cp IS NULL, cp DESC', 'classe' => 'classe, pseudo COLLATE NOCASE'];
$sort = array_key_exists($_GET['tri'] ?? '', $sorts) ? $_GET['tri'] : 'pseudo';

$raids=q('SELECT * FROM raid_catalog WHERE enabled=1 OR upcoming=1 ORDER BY position,id')->fetchAll();
$raidId=in_int('raid_id',0,PHP_INT_MAX,$_GET)??0;
$raid=null;
foreach($raids as $r) if((int)$r['id']===$raidId && $r['enabled'] && !$r['upcoming']) $raid=$r;
$settings=$raid?(json_decode($raid['settings'],true)?:[]):[];
$fields=array_filter(['connaissance'=>'Connaissance','meilleure_etape'=>'Meilleure étape','objectif'=>'Objectif'],fn($k)=>!empty($settings[$k]),ARRAY_FILTER_USE_KEY);
$flags=array_filter(['helper'=>'Helper','shot_caller'=>'Shot caller'],fn($k)=>!empty($settings[$k]),ARRAY_FILTER_USE_KEY);
$modes=[]; $progress=[]; $clears=[]; $legacy=[];
if($raid){
 foreach(q('SELECT member_id,character_id,data,clear_semaine FROM raid_progress WHERE raid_id=?',[$raid['id']])->fetchAll() as $r){
  if((int)$r['character_id']===0) $progress[$r['member_id']]=json_decode($r['data']??'{}',true)?:[];
  $legacy[$r['member_id']][$r['character_id']]=(int)$r['clear_semaine'];
 }
 if(!empty($settings['clear_semaine'])){
  foreach($settings['difficulty_ids']??[] as $i=>$id) if(isset($settings['difficulties'][$i])) $modes[$id]=$settings['difficulties'][$i];
  if(!$modes) $modes['']='Clear';
  if(raid_shared_clears($settings)) $modes=[''=>'Toutes difficultés'];
  foreach(q('SELECT member_id,character_id,difficulty_id,clear_count FROM raid_difficulty_clears WHERE raid_id=?',[$raid['id']])->fetchAll() as $r) $clears[$r['member_id']][$r['character_id']][$r['difficulty_id']]=(int)$r['clear_count'];
 }
}
$count=fn($mid,$cid,$mode)=>raid_clear_tally($settings,$mode,$clears[$mid][$cid]??[],$legacy[$mid][$cid]??0);
$done=fn($mid,$cid,$mode)=>$count($mid,$cid,$mode)>=raid_clear_limit($settings,$mode);
$clearFilter=in_choice('clear_status',['clear','non_clear'],null,$_GET);
$modeFilter=in_str('difficulty',120,$_GET);
if(!array_key_exists($modeFilter,$modes)) $modeFilter=array_key_first($modes)??'';
$flagFilter=in_choice('raid_flag',array_keys($flags),null,$_GET);
$members=[];
foreach(q('SELECT * FROM members ORDER BY '.$sorts[$sort])->fetchAll() as $m){
 if($f['inscription'] && $m['inscription']!==$f['inscription']) continue;
 $chars=character_choices($m); $matched=array_filter($chars,fn($c)=>(!$f['classe']||$c['classe']===$f['classe'])&&(!$f['role']||$c['role']===$f['role'])&&($f['q']===''||mb_stripos($m['pseudo'],$f['q'])!==false||mb_stripos($c['character_name'],$f['q'])!==false));
 if(!$matched && ($f['classe']||$f['role']||($f['q']!==''&&mb_stripos($m['pseudo'],$f['q'])===false))) continue;
 if($raid && $flagFilter && empty($progress[$m['id']][$flagFilter])) continue;
 if($raid && $modes && $clearFilter){
  $chars=array_filter($matched,fn($c,$cid)=>$done($m['id'],$cid,$modeFilter)===($clearFilter==='clear'),ARRAY_FILTER_USE_BOTH);
  if(!$chars) continue;
 }
 $m['characters']=$chars; $members[]=$m;
}

page_header('Membres', 'members', true);
?>
<section class="page-head">
  <div>
    <h1>Membres de la légion</h1>
    <p class="lede"><?= count($members) ?> membre<?= count($members) > 1 ? 's' : '' ?><?= array_filter($f) ? ' avec ces filtres' : '' ?>.</p>
  </div>
</section>

<form class="member-view-form" method="get" action="members.php">
  <label for="member-raid-view">Mode d’affichage</label>
  <select id="member-raid-view" name="raid_id" data-member-raid-view aria-label="Vue des membres"><option value="0">Vue générale</option><?php foreach($raids as $r): ?><option value="<?= (int)$r['id'] ?>"<?= $raid && $raid['id']===$r['id']?' selected':'' ?><?= !$r['enabled']||$r['upcoming']?' disabled':'' ?>><?= e($r['name'].($r['upcoming']?' — Prochainement':'')) ?></option><?php endforeach; ?></select>
  <?php foreach ($f + ['tri'=>$sort] as $key=>$value): if ($value === null || $value === '') continue; ?>
    <input type="hidden" name="<?= e($key) ?>" value="<?= e($value) ?>">
  <?php endforeach; ?>
  <noscript><button type="submit" class="btn">Afficher</button></noscript>
</form>
<script src="assets/JS/member-view.js"></script>

<form class="filters" method="get">
  <input type="hidden" name="raid_id" value="<?= $raid ? (int)$raid['id'] : 0 ?>">
  <input type="search" name="q" value="<?= e($f['q']) ?>" placeholder="Pseudo ou personnage" aria-label="Rechercher un pseudo">
  <?= select_field('classe', opts('classe', null, true), $f['classe'], 'Toutes les classes') ?>
  <?= select_field('role', opts('role', null, true), $f['role'], 'Tous les rôles') ?>
  <?= select_field('inscription', INSCRIPTION, $f['inscription'], 'Toutes les disponibilités') ?>
  <select name="tri" aria-label="Trier les membres"><?php foreach (['pseudo'=>'Pseudo','classe'=>'Classe','gs'=>'Gear Score','cp'=>'CP'] as $key=>$label): ?><option value="<?= e($key) ?>"<?= $sort===$key?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
  <?php if($raid && $modes): ?>
  <select name="difficulty" aria-label="Difficulté du filtre"><?php foreach($modes as $id=>$label): ?><option value="<?= e($id) ?>"<?= $modeFilter===$id?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select>
  <select name="clear_status" aria-label="Statut de clear"><option value="">Tous les clears</option><option value="clear"<?= $clearFilter==='clear'?' selected':'' ?>>Clear</option><option value="non_clear"<?= $clearFilter==='non_clear'?' selected':'' ?>>Non clear</option></select>
  <?php endif; ?>
  <?php if($flags): ?><select name="raid_flag" aria-label="Fonction raid"><option value="">Toutes les fonctions</option><?php foreach($flags as $k=>$label): ?><option value="<?= e($k) ?>"<?= $flagFilter===$k?' selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><?php endif; ?>
  <button class="btn btn-ghost" type="submit">Filtrer</button>
  <?php if (array_filter($f)||$raid): ?><a href="members.php">Effacer</a><?php endif; ?>
</form>

<?php if($raid): ?><section class="member-raid-banner">
<?php if($raid['image']): ?><img src="<?= e($raid['image']) ?>" alt=""><?php endif; ?>
<div><h2><?= e($raid['name']) ?></h2><p><?= e($raid['subtitle']) ?> · Progression et clears hebdomadaires</p></div></section><?php endif; ?>
<div class="member-list<?= $raid?' member-list-raid':'' ?>">
<?php foreach ($members as $m):
    $days = member_days($m);
    $age = time() - (int)($m['last_seen_at'] ?? 0);
    $presence = $age < 300 ? 'online' : ($age < 900 ? 'away' : 'offline');
    $presenceLabel = ['online'=>'En ligne','away'=>'Absent','offline'=>'Hors ligne'][$presence];
?>
<article class="member-card">
  <details>
    <summary class="member-heading<?= $raid ? ' member-heading-raid' : '' ?>">
      <span class="member-identity">
        <span class="member-presence <?= e($presence) ?>" title="<?= e($presenceLabel) ?>" aria-label="<?= e($presenceLabel) ?>" role="img"></span>
        <strong class="member-name"><?= e($m['pseudo']) ?></strong>
        <?= member_rank($m) ? '<span class="badge badge-'.e(member_rank($m)==='raid_lead'?'lead':member_rank($m)).'">'.e(['leader'=>'Admin','officer'=>'Officier','raid_lead'=>'Raid lead'][member_rank($m)]).'</span>' : '<span class="muted small">Membre</span>' ?>
        <?php if ((int)$m['verifie']): ?><span class="ok-mark" title="Compte vérifié" aria-label="Compte vérifié">✓</span><?php endif; ?>
        <span class="insc <?= e(insc_class($m['inscription'])) ?>"><?= e($m['inscription']) ?></span>
      </span>
      <?php if($raid): $data=$progress[$m['id']]??[];
        $icons=['connaissance'=>'<path d="M12 7v14M3 4h5a4 4 0 0 1 4 4 4 4 0 0 1 4-4h5v15h-5a4 4 0 0 0-4 2 4 4 0 0 0-4-2H3z"/>','meilleure_etape'=>'<path d="M5 21V3m0 1c5-4 9 4 15 0v11c-6 4-10-4-15 0"/>','objectif'=>'<circle cx="12" cy="12" r="9"/><circle cx="12" cy="12" r="5"/><circle cx="12" cy="12" r="1"/>','helper'=>'<path d="M12 10 7 5a3 3 0 0 1 5-3 3 3 0 0 1 5 3zM2 14h4l4-3h4a2 2 0 0 1 0 4h-3m3 0 5-3a2 2 0 0 1 2 3l-8 6H6l-4-3z"/>','shot_caller'=>'<rect x="9" y="2" width="6" height="13" rx="3"/><path d="M5 10v2a7 7 0 0 0 14 0v-2M12 19v3m-4 0h8"/>']; ?>
      <span class="member-raid-progress">
        <?php foreach($fields as $k=>$label): ?><span class="member-raid-field"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons[$k] ?></svg><span><span class="muted small"><?= e($label) ?></span><strong><?= e(($data[$k]??'')?:'Non renseigné') ?></strong></span></span><?php endforeach; ?>
        <?php foreach($flags as $k=>$label): $active=!empty($data[$k]); ?><span class="member-raid-flag<?= $active?' is-active':'' ?>" title="<?= e($label.($active?' : Oui':' : Non')) ?>"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><?= $icons[$k] ?></svg><span><?= e($label) ?><span class="member-raid-state"> · <?= $active?'Oui':'Non' ?></span></span></span><?php endforeach; ?>
      </span>
      <?php else: ?>
      <span class="member-availability"><span class="days" aria-label="<?= e($days ? implode(', ', $days) : 'Non renseigné') ?>"><?php foreach (DAYS as $d): ?><i class="<?= in_array($d,$days,true)?'on':'' ?>" title="<?= e($d) ?>"><?= e(mb_substr($d,0,1)) ?></i><?php endforeach; ?></span><span class="muted small"><?= e($m['creneau'] ?? '') ?></span></span>
      <?php endif; ?>
      <span class="member-chevron" aria-hidden="true"></span>
      <span class="member-count muted small"><?= count($m['characters']) ?> personnage<?= count($m['characters'])!==1?'s':'' ?><?= !(int)$m['verifie']?' · Compte non vérifié':'' ?></span>
    </summary>
    <div class="member-body">
      <?php foreach ($m['characters'] as $cid=>$c): ?>
      <div class="member-character">
        <?= character_avatar($c,56) ?>
        <div class="member-character-info"><strong><?= $cid===0?'★ ':'' ?><?= e($c['character_name']) ?></strong><div class="muted small"><?= e($c['classe']) ?> · <?= e($c['role'] ?? 'Non défini') ?></div><?php if(!$raid): ?><?= armory_links_html($c) ?><?php endif; ?></div>
        <div class="member-character-stats"><strong><?= e(fmt_gs($c['gs'])) ?></strong><span class="muted small">Gear Score</span><span><?= e(fmt_cp($c['cp'])) ?> CP</span></div>
        <?php if($raid && $modes): ?><div class="member-raid-clears"><?php foreach($modes as $id=>$label): $isDone=$done($m['id'],$cid,$id); ?><div class="<?= $isDone?'is-done':'' ?>"><strong><?= e($label) ?></strong><span><?= $isDone?'✓ ':'' ?><?= min(raid_clear_limit($settings,$id),$count($m['id'],$cid,$id)) ?> / <?= raid_clear_limit($settings,$id) ?></span></div><?php endforeach; ?></div><?php endif; ?>
      </div>
      <?php endforeach; ?>
      <?php if ($m['notes']): ?><p class="muted small"><?= e($m['notes']) ?></p><?php endif; ?>
      <?php if ($canView || (int)$me['id']===(int)$m['id']): ?><a href="profile.php?id=<?= (int)$m['id'] ?>">Voir le profil ↗</a><?php endif; ?>
    </div>
  </details>
  <?php if (is_leader($me) && can_act_on($me,$m)): ?><a class="member-delete" href="profile.php?id=<?= (int)$m['id'] ?>#account-delete" title="Supprimer le compte" aria-label="Supprimer le compte"><svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="M3 6h18M9 6V3h6v3M5 6l1 15h12l1-15M10 10v7M14 10v7"/></svg></a><?php endif; ?>
</article>
<?php endforeach; ?>
</div>
<?php if (!$members): ?><p class="empty">Aucun membre ne correspond à ces filtres.</p><?php endif; ?>
<?php page_footer();
