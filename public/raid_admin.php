<?php
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/activity_image_library.php';
$me=require_site_permission('manage_raid_admin');
if(is_post()) {
 $id=(int)($_POST['raid_id']??0);
 if (($_POST['raid_action']??'') === 'delete') {
   if ($id<=0) { flash('error','Raid introuvable.'); redirect('raid_admin.php'); }
   $pdo=db();
   try {
     $pdo->beginTransaction();
     q('DELETE FROM raid_weekly_signups WHERE raid_id=?',[$id]);
     q('DELETE FROM raid_progress WHERE raid_id=?',[$id]);
     if (q('DELETE FROM raid_catalog WHERE id=?',[$id])->rowCount()!==1) throw new RuntimeException('Raid introuvable.');
     $pdo->commit();
     flash('ok','Raid supprimé.');
   } catch (Throwable $ex) {
     if ($pdo->inTransaction()) $pdo->rollBack();
     flash('error','Impossible de supprimer le raid. Aucune suppression effectuée.');
   }
   redirect('raid_admin.php');
 }
 $name=in_str('name',100); $settings=[];
 try {
   $settings['min_cp'] = room_parse_min_cp($_POST['min_cp'] ?? null) ?: null;
 } catch (RoomError $exception) {
   flash('error', $exception->getMessage());
   redirect('raid_admin.php');
 }
 foreach(['connaissance','meilleure_etape','objectif'] as $k) { $raw=$_POST[$k]??''; if(is_array($raw)) $raw=implode("\n",array_filter($raw,'is_string')); $settings[$k]=is_string($raw)?array_values(array_unique(array_filter(array_map(fn($v)=>mb_substr(trim($v),0,120),explode("\n",$raw)),fn($v)=>$v!==''))):[]; }
 foreach(['helper','shot_caller','clear_semaine','shared_clears'] as $k) $settings[$k]=in_bool($k);
 $settings['troop_count']=in_int('troop_count',1,8)??2;
 $settings['difficulties']=[]; $settings['difficulty_ids']=[];
 $previous=$id?q('SELECT settings FROM raid_catalog WHERE id=?',[$id])->fetchColumn():false;
 $previousIds=(json_decode($previous?:'{}',true)?:[])['difficulty_ids']??[];
 $postedIds=(array)($_POST['difficulty_ids']??[]);
 $raw=$_POST['difficulties']??[];
 if(!is_array($raw)){flash('error','Liste des difficultés invalide.');redirect('raid_admin.php');}
 $seen=[]; $settings['clear_limits']=[];
 $limits=$_POST['clear_limits']??[];
 if(!is_array($limits)){flash('error','Limites invalides.');redirect('raid_admin.php');}
 $parseLimit=function($v){ $n=filter_var($v,FILTER_VALIDATE_INT,['options'=>['min_range'=>1,'max_range'=>999]]); if($n===false){flash('error','Nombre de clears invalide (1 à 999).');redirect('raid_admin.php');} return $n; };
 foreach($raw as $index=>$value){
   if(!is_string($value)){flash('error','Difficulté invalide.');redirect('raid_admin.php');}
   $value=trim($value);
   if($value==='') continue;
   $value=mb_substr($value,0,120);
   $key=mb_strtolower($value);
   if(isset($seen[$key])){flash('error','Les difficultés doivent avoir des noms distincts.');redirect('raid_admin.php');}
   $seen[$key]=true;
   $settings['difficulties'][]=$value;
   $key=$postedIds[$index]??'';
   $settings['difficulty_ids'][]=is_string($key)&&in_array($key,$previousIds,true)&&!in_array($key,$settings['difficulty_ids'],true)?$key:bin2hex(random_bytes(16));
   $settings['clear_limits'][end($settings['difficulty_ids'])]=$parseLimit($limits[$index]??1);
 }
 // Limite du raid sans difficulté, et limite commune quand les clears sont partagés entre les difficultés.
 $settings['clear_limits']['']=$parseLimit($_POST['clear_limit_default']??1);
 if($name==='' || q('SELECT id FROM raid_catalog WHERE name=? COLLATE NOCASE AND id<>?',[$name,$id])->fetch()) { flash('error','Nom vide ou déjà utilisé.'); redirect('raid_admin.php'); }
 $existing=$id?q('SELECT * FROM raid_catalog WHERE id=?',[$id])->fetch():null;
 if($id&&!$existing){flash('error','Raid introuvable.');redirect('raid_admin.php');}
 $instanceId=in_int('instance_id',1,PHP_INT_MAX);
 $instance=$instanceId?q("SELECT * FROM options WHERE id=? AND list='instance'",[$instanceId])->fetch():false;
 if(!$instance || (!(int)$instance['active'] && (int)($existing['instance_id']??0)!==$instanceId)) {flash('error','Sélectionne une instance proposée.');redirect('raid_admin.php');}
 $image=$existing['image']??'';
 if(in_bool('remove_image')) $image='';
 $upload=$_FILES['image']??null;
 $pickedImage = $_POST['existing_image'] ?? '';
 if ($pickedImage !== '' && (!$upload || $upload['error'] === UPLOAD_ERR_NO_FILE)) {
   $pickedPath = activity_image_from_library('raid', $pickedImage);
   if ($pickedPath === null) {
     flash('error', 'Illustration indisponible dans le dossier.');
     redirect('raid_admin.php');
   }
   $image = $pickedPath;
 }
 if($upload && $upload['error']!==UPLOAD_ERR_NO_FILE){
   $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
   $info=$upload['error']===UPLOAD_ERR_OK && $upload['size']<=5*1024*1024 ? @getimagesize($upload['tmp_name']):false;
   if(!$info || !isset($types[$info['mime']]) || $info[0]>6000 || $info[1]>6000){flash('error','Image JPG, PNG ou WebP valide, 5 Mo maximum.');redirect('raid_admin.php');}
   $dir=__DIR__.'/assets/raids';
   if(!is_dir($dir)) @mkdir($dir,0755,true);
   $file=bin2hex(random_bytes(16)).'.'.$types[$info['mime']];
   if(!move_uploaded_file($upload['tmp_name'],$dir.'/'.$file)){flash('error','Impossible de stocker l’image. Vérifie les droits du dossier assets/raids.');redirect('raid_admin.php');}
   $image='assets/raids/'.$file;
 }
 $upcoming=in_bool('upcoming');
 $v=[$name,$instance['value'],in_str('description',1500),$upcoming?0:in_bool('enabled'),json_encode($settings,JSON_THROW_ON_ERROR),$image,in_int('position',0,99999)??0,$upcoming,$instanceId];
 if($id) q('UPDATE raid_catalog SET name=?,subtitle=?,description=?,enabled=?,settings=?,image=?,position=?,upcoming=?,instance_id=? WHERE id=?',[...$v,$id]); else q('INSERT INTO raid_catalog(name,subtitle,description,enabled,settings,image,position,upcoming,instance_id) VALUES(?,?,?,?,?,?,?,?,?)',$v);
 flash('ok','Raid enregistré.'); redirect('raid_admin.php');
}
$imageLibrary = activity_image_library('raid');
page_header('Gestion des raids','admin'); admin_tabs('raid_admin');
$instances=all_options()['instance']; $raids=q('SELECT * FROM raid_catalog ORDER BY position,id')->fetchAll(); $raids[]=['id'=>0,'name'=>'','subtitle'=>'','description'=>'','enabled'=>1,'settings'=>json_encode(['connaissance'=>DEFAULT_OPTIONS['connaissance'],'meilleure_etape'=>['Découverte','Clear'],'objectif'=>DEFAULT_OPTIONS['objectif'],'helper'=>true,'shot_caller'=>true,'clear_semaine'=>true])]; ?>
<h1>Gestion des raids</h1><p class="hint">Personnalise les raids et les options proposées aux membres. Les progressions existantes sont conservées.</p>
<?php
function raid_admin_switch($key,$title,$desc,$checked) { ?>
<label class="ra-switch"><span><strong><?= e($title) ?></strong><small><?= e($desc) ?></small></span><input type="checkbox" name="<?= e($key) ?>" value="1"<?= $checked?' checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<?php }
foreach($raids as $raid): $s=json_decode($raid['settings'],true) ?: []; ?>
<details class="panel ra-panel"><summary><strong><?= e($raid['name']?:'+ Ajouter un raid') ?></strong><span class="ra-status"><?= !empty($raid['upcoming'])?'Prochainement':($raid['enabled']?'Actif':'Désactivé') ?></span></summary>
<form method="post" enctype="multipart/form-data" class="ra-form"><?= csrf_field() ?><input type="hidden" name="raid_id" value="<?= (int)$raid['id'] ?>">
<?php raid_admin_switch('upcoming','Prochainement (non sélectionnable)','Annonce un futur raid : son onglet illustré est visible, mais les membres ne peuvent pas encore le sélectionner ni renseigner leur progression.',!empty($raid['upcoming'])); ?>
<section class="ra-section"><h2>Informations générales</h2><div class="ra-grid"><label>Nom du raid<input name="name" required maxlength="100" value="<?= e($raid['name']) ?>"></label><label>Instance<select name="instance_id" required><option value="">Choisir une instance</option><?php foreach($instances as $instance): $selected=(int)($raid['instance_id']??0)===(int)$instance['id']; if(!$instance['active']&&!$selected) continue; ?><option value="<?= (int)$instance['id'] ?>"<?= $selected?' selected':'' ?>><?= e($instance['value']) ?><?= !$instance['active']?' (masquée)':'' ?></option><?php endforeach; ?></select></label></div><label>Description<textarea name="description" maxlength="1500" rows="3"><?= e($raid['description']) ?></textarea></label><label>CP minimum par défaut<input name="min_cp" maxlength="24" placeholder="174k" value="<?= e($s['min_cp'] ?? '') ?>"><small class="hint">Appliqué aux nouvelles salles de cette activité.</small></label><label>Position d’affichage<input type="number" name="position" min="0" max="99999" value="<?= (int)($raid['position']??999) ?>"></label></section>
<section class="ra-section"><h2>Illustration de l’onglet</h2><div class="ra-preview"><img data-preview src="<?= e($raid['image']??'') ?>" alt=""<?= empty($raid['image'])?' hidden':'' ?>><div class="ra-overlay"><strong data-preview-name><?= e($raid['name']?:'Nom du raid') ?></strong><small data-preview-subtitle><?= e($raid['subtitle']) ?></small></div></div><?php if ($imageLibrary): ?><label>Choisir une image déjà dans le dossier
<select name="existing_image">
  <option value="">Conserver le choix actuel</option>
  <?php foreach ($imageLibrary as $name => $url): ?>
    <option value="<?= e($name) ?>" data-image-url="<?= e($url) ?>"><?= e($name) ?></option>
  <?php endforeach; ?>
</select></label><?php endif; ?><label>Importer une nouvelle image<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><small>JPG, PNG ou WebP · 5 Mo maximum</small><?php if(!empty($raid['image'])): ?><label class="ra-remove-image"><input type="checkbox" name="remove_image" value="1"> Retirer l’image actuelle</label><?php endif; ?></section>
<section class="ra-section"><h2>Composition du raid</h2><label>Nombre de troupes<select name="troop_count"><?php for($n=1;$n<=8;$n++): ?><option value="<?= $n ?>"<?= $n===(int)($s['troop_count']??2)?' selected':'' ?>><?= $n ?> troupe<?= $n>1?'s':'' ?> · <?= $n*5 ?> joueurs</option><?php endfor; ?></select></label><p class="hint">Chaque troupe : 1 Tank · 1 Soin · 1 Support · 2 DPS. Les salles existantes conservent leurs places et leurs rôles.</p></section>
<section class="ra-section"><h2>Modes de difficulté</h2><p class="hint">Configure les difficultés de ce raid dans leur ordre d’affichage. Une liste vide correspond à un raid sans difficulté distincte. Les clears actuels restent inchangés.</p>
<div class="ra-list" data-list="difficulties"><h3>Difficultés<span class="ra-limit-heading"> · Clears par semaine</span></h3><div data-rows><?php foreach($s['difficulties']??[] as $index=>$v): ?><div class="ra-option"><input type="hidden" name="difficulty_ids[]" value="<?= e($s['difficulty_ids'][$index]??'') ?>"><input name="difficulties[]" maxlength="120" aria-label="Difficulté" value="<?= e($v) ?>"><input class="ra-clear-limit" type="number" name="clear_limits[]" min="1" max="999" required aria-label="Clears par semaine" title="Clears par semaine" value="<?= max(1,min(999,(int)($s['clear_limits'][$s['difficulty_ids'][$index]??'']??1))) ?>"><button type="button" data-action="up" aria-label="Monter">↑</button><button type="button" data-action="down" aria-label="Descendre">↓</button><button type="button" data-action="remove" aria-label="Retirer">×</button></div><?php endforeach; ?></div><button type="button" data-action="add" class="ra-add">＋ Ajouter une difficulté</button></div><?php raid_admin_switch('shared_clears','Clears communs à toutes les difficultés','Un seul compteur par personnage : un clear dans n’importe quelle difficulté compte pour la limite ci-dessous.',!empty($s['shared_clears'])); ?><label><span>Clears par semaine <span class="ra-scope-single">(raid sans difficulté)</span><span class="ra-scope-shared">(toutes difficultés confondues)</span></span><input type="number" name="clear_limit_default" min="1" max="999" required value="<?= raid_clear_limit($s,'') ?>"></label></section>
<section class="ra-section"><h2>Options de progression</h2><p class="hint">Ajoute, modifie ou réorganise les options. Une liste vide masque la sélection. Les anciennes valeurs enregistrées sont conservées.</p><div class="ra-lists">
<?php foreach(['connaissance'=>['Connaissance','Niveaux de maîtrise du raid.'],'meilleure_etape'=>['Étapes','Jalons de progression.'],'objectif'=>['Objectifs','Intentions des participants.']] as $k=>[$label,$desc]): ?>
<div class="ra-list" data-list="<?= e($k) ?>"><h3><?= e($label) ?></h3><small><?= e($desc) ?></small><div data-rows><?php foreach($s[$k]??[] as $v): ?><div class="ra-option"><input name="<?= e($k) ?>[]" maxlength="120" aria-label="<?= e($label) ?>" value="<?= e($v) ?>"><button type="button" data-action="up" aria-label="Monter">↑</button><button type="button" data-action="down" aria-label="Descendre">↓</button><button type="button" data-action="remove" aria-label="Retirer">×</button></div><?php endforeach; ?></div><button type="button" data-action="add" class="ra-add">＋ Ajouter une option</button></div>
<?php endforeach; ?></div></section>
<section class="ra-section"><h2>Fonctionnalités du raid</h2><?php foreach(['helper'=>['Helper','Permet aux joueurs expérimentés de proposer leur aide aux membres moins avancés.'],'shot_caller'=>['Shot caller','Permet de signaler les joueurs capables de diriger le raid et annoncer les mécaniques.'],'clear_semaine'=>['Clear hebdomadaire','Permet aux membres d’indiquer qu’ils ont déjà terminé le raid cette semaine.']] as $k=>[$label,$desc]) raid_admin_switch($k,$label,$desc,!empty($s[$k])); ?></section>
<section class="ra-section"><h2>Visibilité</h2><?php raid_admin_switch('enabled','Raid actif','Rend le raid accessible aux membres. Le désactiver conserve les progressions. Le mode Prochainement est prioritaire.',!empty($raid['enabled'])); ?></section><div class="ra-actions"><?php if((int)$raid['id']>0): ?><button class="ra-delete" type="submit" name="raid_action" value="delete" formnovalidate data-confirm="Supprimer définitivement ce raid, ses progressions et ses inscriptions hebdomadaires ? Cette action est irréversible.">Supprimer le raid</button><?php endif; ?><button class="ra-save" type="submit" name="raid_action" value="save">Enregistrer le raid</button></div></form></details>
<?php endforeach; page_footer(); ?>
