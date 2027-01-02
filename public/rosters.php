<?php
require __DIR__ . '/../src/bootstrap.php';
$me = require_login();
$global = site_has_permission($me, 'manage_all_rosters');
$manage = $global || site_has_permission($me, 'manage_own_rosters');
$delete = $manage && site_has_permission($me, 'delete_rosters');
$roles = opts('role');
$roles = array_values(array_filter($roles, static fn($r) => $r !== ""));
$owners = $manage ? ($global ? q('SELECT * FROM members ORDER BY pseudo COLLATE NOCASE')->fetchAll() : [$me]) : [];
require __DIR__ . '/../src/rosters.php';
if (is_post()) {
    try { roster_write($me,$roles,$_POST); flash('success','Roster enregistré.'); }
    catch (DomainException $e) { flash('error',$e->getMessage()); }
    redirect('rosters.php');
}
$rosters=roster_list($me);
$pool=$manage ? q('SELECT * FROM members ORDER BY pseudo COLLATE NOCASE')->fetchAll() : [];
$characters = $classRoles = [];
foreach ($pool as $person) {
    $id = (int) $person['id'];
    $characters[$id] = character_choices($person);
    foreach ($characters[$id] as $choice) {
        $classRoles[$choice['classe']] ??= aion_character_roles($choice);
    }
}
 $planned = array_filter(q("SELECT r.*, rr.roster_name, rr.visibility FROM rooms r JOIN roster_raids rr ON rr.room_id=r.id WHERE r.status='active' ORDER BY r.starts_at,r.id")->fetchAll(), static fn($room) => room_visible($room,$me));
page_header('Rosters', 'rosters', true);
?>
<section class="page-head roster-head"><div><h1>Rosters</h1><p class="lede">Organisez vos équipes permanentes et préparez vos raids.</p></div><?php if ($manage): ?><button class="btn" type="button" data-roster-open>+ Créer un roster</button><?php endif; ?></section>
<section class="roster-preview" data-roster-preview>
<div class="roster-tabs" role="group" aria-label="Affichage des rosters"><button type="button" class="btn btn-ghost" data-roster-tab="teams" aria-pressed="true"><?= $global ? 'Tous les rosters' : 'Mes rosters' ?></button><button type="button" class="btn btn-ghost" data-roster-tab="planning" aria-pressed="false">Planning</button></div>
<div data-roster-panel="teams"><div class="roster-filters"><label>Roster<input type="search" data-filter-name placeholder="Nom du roster"></label><label>Raid Leader<input type="search" data-filter-leader placeholder="Nom du personnage"></label><label>Effectif<select data-filter-capacity><option value="">Tous</option><option value="full">Complets</option><option value="open">Places disponibles</option></select></label><button type="button" class="btn btn-ghost" data-filter-reset>Réinitialiser</button></div><p data-filter-count aria-live="polite"></p><div class="roster-grid">
<?php if (!$rosters): ?><p>Aucun roster pour le moment.</p><?php endif; ?>
<?php foreach ($rosters as $r): $editable=roster_manage($me,$r); $owner=$r['leader_id'] ? member_by_id((int)$r['leader_id']) : null; $leader=$owner ? selected_character($owner,(int)$r['character_id']) : null; $slots=q('SELECT position,role FROM roster_slots WHERE roster_id=? ORDER BY position',[(int)$r['id']])->fetchAll(PDO::FETCH_KEY_PAIR); $assigned=[]; $rosterAccounts=[]; $scores=[]; foreach(q('SELECT * FROM roster_members WHERE roster_id=?',[(int)$r['id']])->fetchAll() as $a){ $mid=(int)$a['member_id']; $rosterAccounts[]=$mid; if($a['position']===null) continue; $c=$characters[$mid][(int)$a['character_id']]??null; if(!$c && ($person=member_by_id($mid))) $c=selected_character($person,(int)$a['character_id']); $assigned[(int)$a['position']]=[$a,$c]; if($c && is_numeric($c['gs']??null) && $c['gs']>0) $scores[]=(float)$c['gs']; } ?>
<article class="roster-card" data-filter-owner="<?= e(($leader['character_name']??'').' '.($owner['pseudo']??'')) ?>" data-filter-full="<?= count($assigned)>=5*(int)$r['troops']?'full':'open' ?>" data-id="<?= (int)$r['id'] ?>" data-name="<?= e($r['name']) ?>" data-leader="<?= (int)$r['leader_id'] ?>:<?= (int)$r['character_id'] ?>" data-troops="<?= (int)$r['troops'] ?>" data-roster-accounts="<?= e(implode(',',$rosterAccounts)) ?>"><header class="roster-summary"><div><h2><?= e($r['name']) ?></h2><span class="roster-status">Privée</span><p>Raid Leader : <?= $leader ? character_avatar($leader,40).' '.e($leader['character_name']) : 'À définir' ?></p></div><div class="roster-metrics"><div><small>Effectif</small><strong><?= count($assigned) ?> / <?= 5*(int)$r['troops'] ?></strong></div><div><small>GS moyen</small><strong><?= $scores ? e(fmt_gs(round(array_sum($scores)/count($scores)))) : "—" ?></strong></div></div></header>
<details class="roster-fold" open><summary>Composition · <?= max(0,5*(int)$r['troops']-count($assigned)) ?> place(s) disponible(s)</summary><div class="roster-composition"><div class="raid-room"><section class="party">
<?php for ($t = 0; $t < (int)$r['troops']; $t++):
    $group = [];
    foreach (array_intersect_key($assigned, array_flip(range($t*5+1, $t*5+5))) as $pos => $entry) {
        $c = $entry[1];
        $available = $c ? ($classRoles[$c['classe']] ??= aion_character_roles($c)) : [];
        $want = $slots[$pos] ?? '';
        $role = $want !== '' && room_slot_priority($want, $available) !== null ? $want : ($available[0] ?? '');
        $group[$pos] = ['slot' => 'main', 'role' => $role];
    }
    $composition = array_filter(role_counts($group));
?>
<div class="party-head troop-head">
  <h3>Troupe <?= $t+1 ?> <span class="muted"><?= count($group) ?>/5</span></h3>
  <?php if ($composition): ?>
    <span class="muted"><?php foreach ($composition as $label => $count): ?>
      <span data-role="<?= e($label) ?>"><?= e($label) ?> <?= $count ?></span><?= $label === array_key_last($composition) ? '' : ' · ' ?>
    <?php endforeach; ?></span>
  <?php endif; ?>
</div><ol class="slots">
<?php for($i=1;$i<=5;$i++): $pos=$t*5+$i; $role=$slots[$pos]??''; $entry=$assigned[$pos]??null; if($entry): [$a,$c]=$entry; $want=$role; $role=$group[$pos]['role']; ?><li class="slot <?= e(role_class($role)) ?>" data-position="<?= $pos ?>" <?= $editable?'draggable="true"':'' ?>><span class="slot-num"><?= $pos ?></span><?php if($editable): ?><button type="button" class="roster-remove-member" data-remove-member title="Retirer du roster" aria-label="Retirer du roster">×</button><?php endif; ?><?= $c?character_avatar($c,40):'' ?><div class="slot-body"><strong class="slot-name"><?= e($c['character_name']??'Personnage indisponible') ?><?= (int)$a['member_id']===(int)$r['leader_id']?' ♛':'' ?></strong><div class="slot-sub"><?= role_icon($role,16) ?><?= e($role ?: 'Sans rôle') ?><?php if ($want !== '' && $role !== $want): ?> · Place <?= e($want) ?><?php endif; ?> · <?= e(fmt_gs($c['gs']??null)) ?></div><?php if($editable): ?><button type="button" class="roster-slot-action" data-move-member>Déplacer</button><?php endif; ?></div></li><?php else: ?><li class="slot slot-empty slot-wants <?= e(role_class($role)) ?>" data-position="<?= $pos ?>" data-open-role="<?= e($role) ?>"><span class="slot-num"><?= $pos ?></span><span class="raid-slot-watermark" aria-hidden="true"><?= $role!=='' ? role_icon($role,112) : '' ?></span><span class="slot-need"><?= $role!=='' ? e($role).' disponible' : 'Rôle à définir' ?></span>
<?php if($editable): ?><button type="button" class="roster-slot-action" data-add-member>+ Ajouter</button><details class="slot-role"><summary><?= $role===''?'Définir le rôle':'Changer le rôle' ?></summary><form method="post" class="slot-role-menu"><?= csrf_field() ?><input type="hidden" name="action" value="role"><input type="hidden" name="id" value="<?= (int)$r['id'] ?>"><input type="hidden" name="position" value="<?= $pos ?>"><button name="role" value="">Sans rôle</button><?php foreach($roles as $rr): ?><button name="role" value="<?= e($rr) ?>" class="<?= e(role_class($rr)) ?>"><?= role_icon($rr,18) ?><?= e($rr) ?></button><?php endforeach; ?></form></details><?php endif; ?></li><?php endif; endfor; ?></ol><?php endfor; ?></section></div></div></details>
<?php if($editable): ?><div class="roster-actions"><button class="btn btn-ghost" type="button" data-roster-edit>Modifier</button><?php if($delete): ?><button class="btn btn-ghost roster-danger" type="button" data-roster-delete>Supprimer</button><?php endif; ?><?php if (can_create_room($me)): ?><a class="btn" href="room_new.php?roster_id=<?= (int)$r['id'] ?>">Planifier un raid</a><?php endif; ?></div><?php endif; ?></article><?php endforeach; ?></div></div>
<div data-roster-panel="planning" hidden class="roster-card"><h2>Planning des rosters</h2><?php if (!$planned): ?><p>Aucun raid actif accessible pour le moment.</p><?php endif; ?><div class="roster-planned-list"><?php foreach ($planned as $raid): ?><article class="roster-planned"><div><strong><?= e($raid['title']) ?></strong><p><?= e($raid['roster_name']) ?> · <?= e(date('d/m/Y H:i',(int)$raid['starts_at'])) ?> · <?= $raid['visibility']==='recruitment'?'Recrutement':'Privé' ?></p></div><a class="btn btn-ghost" href="room.php?r=<?= e(rawurlencode($raid['slug'])) ?>">Voir le raid</a></article><?php endforeach; ?></div></div>
<?php if ($manage): ?><dialog class="roster-dialog" data-roster-dialog><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="create"><input type="hidden" name="id" value="0"><h2 data-roster-title>Créer un roster</h2><label>Nom du roster<input name="name" maxlength="60" required></label><fieldset class="roster-field"><legend>Raid Leader</legend>
<?php if ($global): ?><label>Rechercher un personnage<input type="search" data-leader-search placeholder="Nom du personnage ou du compte"></label><?php endif; ?>
<div class="roster-leader-grid">
<?php $first = true; foreach ($owners as $owner): foreach(character_choices($owner) as $cid=>$c): $key=(int)$owner['id'].':'.(int)$cid; ?>
<label class="roster-leader-choice" data-leader-name="<?= e($c['character_name'].' '.$owner['pseudo']) ?>"><input type="radio" name="leader" value="<?= e($key) ?>" required <?= $first ? 'checked' : '' ?> <?= (int)$owner['id']===(int)$me['id'] && $cid===0 ? 'data-own-main' : '' ?>><span class="roster-leader-card"><?= character_avatar($c,40) ?><span><strong><?= e($c['character_name']) ?><?= $cid===0?' ★':'' ?></strong><small><?= e($c['classe']) ?> · <?= e(implode(' / ', $classRoles[$c['classe']]) ?: 'Sans rôle') ?></small><small>GS <?= e(fmt_gs($c['gs']??null)) ?></small></span></span></label>
<?php $first=false; endforeach; endforeach; ?></div></fieldset>
<fieldset class="roster-field"><legend>Composition du roster</legend><label>Nombre de troupes<select name="troops"><?php for($n=1;$n<=8;$n++): ?><option value="<?= $n ?>" <?= $n===2?'selected':'' ?>><?= $n ?></option><?php endfor; ?></select></label><p data-roster-total aria-live="polite"></p></fieldset><p class="roster-muted">Les membres sont ajoutés directement dans les troupes.</p><div class="roster-actions"><button class="btn btn-ghost" type="button" data-close>Annuler</button><button class="btn" type="submit">Enregistrer</button></div></form></dialog><?php endif; ?>
<?php if ($delete): ?><dialog class="roster-dialog" data-roster-delete-dialog><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="delete"><input type="hidden" name="id"><h2>Supprimer le roster</h2><p>Cette action est irréversible.</p><label>Saisissez le nom exact : <strong data-delete-name></strong><input name="confirmation" required data-delete-input autocomplete="off"></label><div class="roster-actions"><button class="btn btn-ghost" type="button" data-close>Annuler</button><button class="btn roster-danger" type="submit" data-delete-submit disabled>Supprimer définitivement</button></div></form></dialog><?php endif; ?>
<?php if($manage): ?><dialog class="roster-dialog" data-member-dialog><form method="post"><?= csrf_field() ?><input type="hidden" name="action" value="assign"><input type="hidden" name="id"><input type="hidden" name="position"><h2 data-member-title>Ajouter un membre</h2><button type="button" class="btn btn-ghost" data-member-mode aria-pressed="false" hidden>Sélection multiple</button><label>Rechercher<input type="search" data-member-search></label><div class="roster-filters"><label>Classe<select data-member-class><option value="">Toutes</option><?php $classes=[]; foreach($characters as $choices) foreach($choices as $choice) if(!empty($choice['classe'])) $classes[]=$choice['classe']; foreach(array_unique($classes) as $class): ?><option><?= e($class) ?></option><?php endforeach; ?></select></label><label>Rôle<select data-member-role><option value="">Tous</option><?php foreach($roles as $rr): ?><option><?= e($rr) ?></option><?php endforeach; ?></select></label></div><p data-member-count aria-live="polite"></p><p data-member-selection aria-live="polite" hidden></p><div class="roster-leader-grid"><?php foreach($pool as $person): foreach($characters[(int)$person['id']] as $cid=>$c): $activeRoles = $classRoles[$c['classe']]; ?>
<label class="roster-leader-choice" data-member-name="<?= e($c['character_name'].' '.$person['pseudo']) ?>" data-class="<?= e($c['classe']??'') ?>" data-roles="<?= e(json_encode($activeRoles, JSON_THROW_ON_ERROR)) ?>">
  <input type="radio" name="character" required value="<?= (int)$person['id'] ?>:<?= (int)$cid ?>">
  <span class="roster-leader-card"><?= character_avatar($c,40) ?><span><strong><?= e($c['character_name']) ?></strong><small><?= e($c['classe']??'') ?> · <?= e(implode(' / ', $activeRoles) ?: 'Sans rôle') ?> · GS <?= e(fmt_gs($c['gs']??null)) ?></small></span></span></label>
<?php endforeach; endforeach; ?>
</div><div class="roster-actions"><button type="button" data-close class="btn btn-ghost">Annuler</button><button class="btn" type="submit" data-member-submit>Ajouter</button></div></form></dialog><form method="post" hidden data-slot-command><?= csrf_field() ?><input name="action"><input name="id"><input name="position"><input name="destination"></form><?php endif; ?>
</section>
<?php page_footer();
