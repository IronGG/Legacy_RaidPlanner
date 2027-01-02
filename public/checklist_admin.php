<?php
require __DIR__.'/../src/bootstrap.php';
require_site_permission('manage_checklist_admin');
if(is_post()) {
    $action=in_str('action'); $id=in_int('id',1); $freq=in_choice('frequency',['daily','weekly']); $label=in_str('label',160);
    if($action==='reset') { $time=in_str('daily_time',5); if(preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$time)) kv_set('checklist_daily_time',$time); }
    elseif($action==='add'&&$freq&&$label!=='') q('INSERT INTO checklist_tasks(frequency,label,position) SELECT ?,?,COALESCE(MAX(position),0)+1 FROM checklist_tasks WHERE frequency=?',[$freq,$label,$freq]);
    elseif($action==='edit'&&$id&&$label!=='') q('UPDATE checklist_tasks SET label=? WHERE id=?',[$label,$id]);
    elseif($action==='remove'&&$id) q('DELETE FROM checklist_tasks WHERE id=?',[$id]);
    elseif(in_array($action,['up','down'],true)&&$id) tx(function()use($id,$action){$t=q('SELECT * FROM checklist_tasks WHERE id=?',[$id])->fetch();if(!$t)return; $rows=q('SELECT id FROM checklist_tasks WHERE frequency=? ORDER BY position,id',[$t['frequency']])->fetchAll(PDO::FETCH_COLUMN);$i=array_search($id,array_map('intval',$rows),true);$j=$i+($action==='up'?-1:1);if(!isset($rows[$j]))return;[$rows[$i],$rows[$j]]=[$rows[$j],$rows[$i]];foreach($rows as $p=>$rid)q('UPDATE checklist_tasks SET position=? WHERE id=?',[$p,$rid]);});
    redirect('checklist_admin.php');
}
page_header('Gestion des checklists','admin');admin_tabs('checklist_admin'); ?>
<h1>Gestion des checklists</h1><p class="lede">Configure les activités communes à tous les membres. Les cases sont propres à chaque personnage.</p>
<div class="cl-grid"><?php foreach(['daily'=>'☀ Journalières','weekly'=>'▦ Hebdomadaires'] as $freq=>$title): ?><section class="card cl-list"><header class="card-header"><h2><?= e($title) ?></h2></header><div class="card-body">
<?php foreach(q('SELECT * FROM checklist_tasks WHERE frequency=? ORDER BY position,id',[$freq])->fetchAll() as $t): ?><form method="post" class="cl-edit"><?= csrf_field() ?><input type="hidden" name="id" value="<?= (int)$t['id'] ?>"><input name="label" required maxlength="160" aria-label="Activité" value="<?= e($t['label']) ?>"><button class="btn" name="action" value="edit" title="Enregistrer">✓</button><button class="btn" name="action" value="up" aria-label="Monter">↑</button><button class="btn" name="action" value="down" aria-label="Descendre">↓</button><button class="btn cl-remove" name="action" value="remove" aria-label="Supprimer" formnovalidate>×</button></form><?php endforeach; ?>
<form method="post" class="cl-edit"><?= csrf_field() ?><input type="hidden" name="frequency" value="<?= $freq ?>"><input name="label" required maxlength="160" placeholder="Nouvelle activité" aria-label="Nouvelle activité"><button class="btn btn-gold" name="action" value="add">+ Ajouter</button></form></div></section><?php endforeach; ?></div>
<section class="card cl-reset"><header class="card-header"><h2>Réinitialisations</h2></header><div class="card-body"><form method="post" class="cl-edit"><?= csrf_field() ?><label>Reset journalier <input type="time" name="daily_time" required value="<?= e(kv_get('checklist_daily_time','10:00')) ?>"></label><button class="btn" name="action" value="reset">Enregistrer</button></form><p>Fuseau : <?= e(cfg('timezone')) ?>. Le reset hebdomadaire suit le réglage existant dans config.php. Les listes restent intactes.</p></div></section>
<script type="module" src="<?= e(asset_url('assets/JS/checklist.js')) ?>"></script><?php page_footer(); ?>
