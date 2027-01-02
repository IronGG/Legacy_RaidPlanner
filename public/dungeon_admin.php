<?php
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/activity_image_library.php';
$me=require_site_permission('manage_dungeon_admin');
if(is_post()) {
 $id=(int)($_POST['dungeon_id']??0);
 if (($_POST['dungeon_action']??'') === 'delete') {
   if ($id<=0) { flash('error','Donjon introuvable.'); redirect('dungeon_admin.php'); }
   $pdo=db();
   try {
     $pdo->beginTransaction();
     if (q('DELETE FROM dungeon_catalog WHERE id=?',[$id])->rowCount()!==1) throw new RuntimeException('Donjon introuvable.');
     $pdo->commit();
     flash('ok','Donjon supprimé.');
   } catch (Throwable $ex) {
     if ($pdo->inTransaction()) $pdo->rollBack();
     flash('error','Impossible de supprimer le donjon. Aucune suppression effectuée.');
   }
   redirect('dungeon_admin.php');
 }
 $name=in_str('name',100); $settings=[];
 try {
   $settings['min_cp'] = room_parse_min_cp($_POST['min_cp'] ?? null) ?: null;
 } catch (RoomError $exception) {
   flash('error', $exception->getMessage());
   redirect('dungeon_admin.php');
 }
 $settings['group_count']=in_int('group_count',1,8)??1;
 $settings['difficulties']=[]; $settings['difficulty_ids']=[];
 $previous=$id?q('SELECT settings FROM dungeon_catalog WHERE id=?',[$id])->fetchColumn():false;
 $previousIds=(json_decode($previous?:'{}',true)?:[])['difficulty_ids']??[];
 $postedIds=(array)($_POST['difficulty_ids']??[]);
 $raw=$_POST['difficulties']??[];
 if(!is_array($raw)){flash('error','Liste des difficultés invalide.');redirect('dungeon_admin.php');}
 $seen=[];
 foreach($raw as $index=>$value){
   if(!is_string($value)){flash('error','Difficulté invalide.');redirect('dungeon_admin.php');}
   $value=trim($value);
   if($value==='') continue;
   $value=mb_substr($value,0,120);
   $key=mb_strtolower($value);
   if(isset($seen[$key])){flash('error','Les difficultés doivent avoir des noms distincts.');redirect('dungeon_admin.php');}
   $seen[$key]=true;
   $settings['difficulties'][]=$value;
   $key=$postedIds[$index]??'';
   $settings['difficulty_ids'][]=is_string($key)&&in_array($key,$previousIds,true)&&!in_array($key,$settings['difficulty_ids'],true)?$key:bin2hex(random_bytes(16));
 }
 if($name==='' || q('SELECT id FROM dungeon_catalog WHERE name=? COLLATE NOCASE AND id<>?',[$name,$id])->fetch()) { flash('error','Nom vide ou déjà utilisé.'); redirect('dungeon_admin.php'); }
 $existing=$id?q('SELECT * FROM dungeon_catalog WHERE id=?',[$id])->fetch():null;
 if($id&&!$existing){flash('error','Donjon introuvable.');redirect('dungeon_admin.php');}
 $instanceId=in_int('instance_id',1,PHP_INT_MAX);
 $instance=$instanceId?q("SELECT * FROM options WHERE id=? AND list='instance'",[$instanceId])->fetch():false;
 if(!$instance || (!(int)$instance['active'] && (int)($existing['instance_id']??0)!==$instanceId)) {flash('error','Sélectionne une instance proposée.');redirect('dungeon_admin.php');}
 $image=$existing['image']??'';
 if(in_bool('remove_image')) $image='';
 $upload=$_FILES['image']??null;
 $pickedImage = $_POST['existing_image'] ?? '';
 if ($pickedImage !== '' && (!$upload || $upload['error'] === UPLOAD_ERR_NO_FILE)) {
   $pickedPath = activity_image_from_library('dungeon', $pickedImage);
   if ($pickedPath === null) {
     flash('error', 'Illustration indisponible dans le dossier.');
     redirect('dungeon_admin.php');
   }
   $image = $pickedPath;
 }
 if($upload && $upload['error']!==UPLOAD_ERR_NO_FILE){
   $types=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'];
   $info=$upload['error']===UPLOAD_ERR_OK && $upload['size']<=5*1024*1024 ? @getimagesize($upload['tmp_name']):false;
   if(!$info || !isset($types[$info['mime']]) || $info[0]>6000 || $info[1]>6000){flash('error','Image JPG, PNG ou WebP valide, 5 Mo maximum.');redirect('dungeon_admin.php');}
   $dir=__DIR__.'/assets/dungeons';
   if(!is_dir($dir)) @mkdir($dir,0755,true);
   $file=bin2hex(random_bytes(16)).'.'.$types[$info['mime']];
   if(!move_uploaded_file($upload['tmp_name'],$dir.'/'.$file)){flash('error','Impossible de stocker l’image. Vérifie les droits du dossier assets/dungeons.');redirect('dungeon_admin.php');}
   $image='assets/dungeons/'.$file;
 }
 $upcoming=in_bool('upcoming');
 $v=[$name,$instance['value'],in_str('description',1500),in_bool('enabled'),json_encode($settings,JSON_THROW_ON_ERROR),$image,in_int('position',0,99999)??0,$upcoming,$instanceId];
 if($id) q('UPDATE dungeon_catalog SET name=?,subtitle=?,description=?,enabled=?,settings=?,image=?,position=?,upcoming=?,instance_id=? WHERE id=?',[...$v,$id]); else q('INSERT INTO dungeon_catalog(name,subtitle,description,enabled,settings,image,position,upcoming,instance_id) VALUES(?,?,?,?,?,?,?,?,?)',$v);
 flash('ok','Donjon enregistré.'); redirect('dungeon_admin.php');
}
$imageLibrary = activity_image_library('dungeon');
page_header('Gestion des donjons','admin'); admin_tabs('dungeon_admin');
$instances=all_options()['instance']; $dungeons=q('SELECT d.*, COALESCE(o.value,d.subtitle) AS subtitle FROM dungeon_catalog d LEFT JOIN options o ON o.id=d.instance_id ORDER BY d.position,d.id')->fetchAll(); $dungeons[]=['id'=>0,'name'=>'','subtitle'=>'','description'=>'','enabled'=>1,'settings'=>json_encode(['group_count'=>1])]; ?>
<h1>Gestion des donjons</h1><p class="hint">Personnalise les donjons et les options proposées aux membres. Prépare le catalogue des futurs donjons.</p>
<?php
function dungeon_admin_switch($key,$title,$desc,$checked) { ?>
<label class="ra-switch"><span><strong><?= e($title) ?></strong><small><?= e($desc) ?></small></span><input type="checkbox" name="<?= e($key) ?>" value="1"<?= $checked?' checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<?php }
foreach($dungeons as $dungeon): $s=json_decode($dungeon['settings'],true) ?: []; ?>
<details class="panel ra-panel"><summary><strong><?= e($dungeon['name']?:'+ Ajouter un donjon') ?></strong><span class="ra-status"><?= !$dungeon['enabled']?'Désactivé':(!empty($dungeon['upcoming'])?'Prochainement':'Actif') ?></span></summary>
<form method="post" enctype="multipart/form-data" class="ra-form" data-preview-fallback="Nom du donjon"><?= csrf_field() ?><input type="hidden" name="dungeon_id" value="<?= (int)$dungeon['id'] ?>">
<?php dungeon_admin_switch('upcoming','Prochainement (non sélectionnable)','Annonce un futur donjon : sera visible dans le catalogue, mais non sélectionnable.',!empty($dungeon['upcoming'])); ?>
<section class="ra-section"><h2>Informations générales</h2><div class="ra-grid"><label>Nom du donjon<input name="name" required maxlength="100" value="<?= e($dungeon['name']) ?>"></label><label>Instance<select name="instance_id" required><option value="">Choisir une instance</option><?php foreach($instances as $instance): $selected=(int)($dungeon['instance_id']??0)===(int)$instance['id']; if(!$instance['active']&&!$selected) continue; ?><option value="<?= (int)$instance['id'] ?>"<?= $selected?' selected':'' ?>><?= e($instance['value']) ?><?= !$instance['active']?' (masquée)':'' ?></option><?php endforeach; ?></select></label></div><label>Description<textarea name="description" maxlength="1500" rows="3"><?= e($dungeon['description']) ?></textarea></label><label>CP minimum par défaut<input name="min_cp" maxlength="24" placeholder="174k" value="<?= e($s['min_cp'] ?? '') ?>"><small class="hint">Appliqué aux nouvelles salles de cette activité.</small></label><label>Position d’affichage<input type="number" name="position" min="0" max="99999" value="<?= (int)($dungeon['position']??999) ?>"></label></section>
<section class="ra-section"><h2>Illustration de l’onglet</h2><div class="ra-preview"><img data-preview src="<?= e($dungeon['image']??'') ?>" alt=""<?= empty($dungeon['image'])?' hidden':'' ?>><div class="ra-overlay"><strong data-preview-name><?= e($dungeon['name']?:'Nom du donjon') ?></strong><small data-preview-subtitle><?= e($dungeon['subtitle']) ?></small></div></div><?php if ($imageLibrary): ?><label>Choisir une image déjà dans le dossier
<select name="existing_image">
  <option value="">Conserver le choix actuel</option>
  <?php foreach ($imageLibrary as $name => $url): ?>
    <option value="<?= e($name) ?>" data-image-url="<?= e($url) ?>"><?= e($name) ?></option>
  <?php endforeach; ?>
</select></label><?php endif; ?><label>Importer une nouvelle image<input type="file" name="image" accept="image/jpeg,image/png,image/webp"></label><small>JPG, PNG ou WebP · 5 Mo maximum</small><?php if(!empty($dungeon['image'])): ?><label class="ra-remove-image"><input type="checkbox" name="remove_image" value="1"> Retirer l’image actuelle</label><?php endif; ?></section>
<section class="ra-section"><h2>Composition du donjon</h2><label>Nombre de groupes<select name="group_count"><?php for($n=1;$n<=8;$n++): ?><option value="<?= $n ?>"<?= $n===(int)($s['group_count']??1)?' selected':'' ?>><?= $n ?> groupe<?= $n>1?'s':'' ?> · <?= $n*5 ?> joueurs</option><?php endfor; ?></select></label><p class="hint">Chaque groupe : 1 Tank · 1 Soin · 1 Support · 2 DPS. Les salles existantes conservent leurs places et leurs rôles.</p></section>
<section class="ra-section"><h2>Modes de difficulté</h2><p class="hint">Configure les difficultés de ce donjon dans leur ordre d’affichage. Une liste vide correspond à un donjon sans difficulté distincte. </p>
<div class="ra-list" data-list="difficulties"><h3>Difficultés</h3><div data-rows><?php foreach($s['difficulties']??[] as $index=>$v): ?><div class="ra-option"><input type="hidden" name="difficulty_ids[]" value="<?= e($s['difficulty_ids'][$index]??'') ?>"><input name="difficulties[]" maxlength="120" aria-label="Difficulté" value="<?= e($v) ?>"><button type="button" data-action="up" aria-label="Monter">↑</button><button type="button" data-action="down" aria-label="Descendre">↓</button><button type="button" data-action="remove" aria-label="Retirer">×</button></div><?php endforeach; ?></div><button type="button" data-action="add" class="ra-add">＋ Ajouter une difficulté</button></div></section>
<section class="ra-section"><h2>Visibilité</h2><?php dungeon_admin_switch('enabled','Donjon actif','Rend le donjon accessible aux membres.  Un donjon désactivé est masqué, même en mode Prochainement.',!empty($dungeon['enabled'])); ?></section><div class="ra-actions"><?php if((int)$dungeon['id']>0): ?><button class="ra-delete" type="submit" name="dungeon_action" value="delete" formnovalidate data-confirm="Supprimer définitivement ce donjon et sa configuration ? Cette action est irréversible.">Supprimer le donjon</button><?php endif; ?><button class="ra-save" type="submit" name="dungeon_action" value="save">Enregistrer le donjon</button></div></form></details>
<?php endforeach; page_footer(); ?>
