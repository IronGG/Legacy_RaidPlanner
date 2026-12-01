<?php
$personal=personal_checklist_rows((int)$me['id'],$cid);
$frequencies=['none'=>'Sans reset','daily'=>'Quotidienne','weekly'=>'Hebdomadaire'];
$personalDone=array_sum(array_column($personal,'done'));
?>
<section class="card cl-list cl-personal" data-list>
<header class="card-header"><h2>Mes objectifs personnels</h2><span data-count><?= $personalDone ?>/<?= count($personal) ?></span></header>
<div class="card-body"><p class="muted">Tes objectifs privés pour ce personnage.</p><progress max="<?= max(1,count($personal)) ?>" value="<?= $personalDone ?>" aria-label="Objectifs personnels"></progress>
<?php if(!$personal): ?><p class="muted">Ajoute ton premier objectif.</p><?php endif; ?>
<?php foreach($personal as $t): ?>
<div class="cl-personal-row"><label class="cl-task"><input type="checkbox" data-task="<?= (int)$t['id'] ?>" data-personal="1" data-period="<?= $t['period'] ?>" <?= $t['done']?'checked':'' ?>><span><?= e($t['label']) ?><small><?= e($frequencies[$t['frequency']]) ?></small></span></label>
<details><summary>Modifier</summary><form method="post" class="cl-edit"><?= csrf_field() ?><input type="hidden" name="character_id" value="<?= $cid ?>"><input type="hidden" name="task_id" value="<?= (int)$t['id'] ?>"><input name="label" aria-label="Objectif" maxlength="160" required value="<?= e($t['label']) ?>"><select name="frequency" aria-label="Fréquence"><?php foreach($frequencies as $f=>$label): ?><option value="<?= e($f) ?>" <?= $f===$t['frequency']?'selected':'' ?>><?= e($label) ?></option><?php endforeach; ?></select><button class="btn" name="personal_action" value="edit">Enregistrer</button><button class="btn cl-remove" name="personal_action" value="delete" formnovalidate>Supprimer</button></form></details></div>
<?php endforeach; ?>
<form method="post" class="cl-edit cl-add"><?= csrf_field() ?><input type="hidden" name="character_id" value="<?= $cid ?>"><input name="label" aria-label="Nouvel objectif" placeholder="Nouvel objectif personnel…" maxlength="160" required><select name="frequency" aria-label="Fréquence"><?php foreach($frequencies as $f=>$label): ?><option value="<?= e($f) ?>"><?= e($label) ?></option><?php endforeach; ?></select><button class="btn btn-gold" name="personal_action" value="add">+ Ajouter</button></form></div></section>
