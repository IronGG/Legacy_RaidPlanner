<?php
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/roadmap.php';
$me=require_login(); if(!is_leader($me)){http_response_code(403);exit('Accès réservé aux administrateurs.');}
header('Cache-Control: no-store');
if(is_post()) {
    try {
        tx(function(){
            [$d,$rev]=roadmap_load();
            if(($_POST['revision']??null)!==(string)$rev) throw new InvalidArgumentException('La roadmap a changé. Rechargez la page.');
            $a=$_POST['do']??'';
            if($a==='phase_add'){if(count($d['phases'])>=100) throw new InvalidArgumentException('Limite atteinte.'); $d['phases'][]=['title'=>roadmap_text($_POST['title']??null,200),'tasks'=>[],'future'=>($_POST['future']??'0')==='1'];}
            else {
                $i=roadmap_index($_POST['p']??null,$d['phases']); $p=&$d['phases'][$i];
                if($a==='phase_save') { $p['title']=roadmap_text($_POST['title']??null,200); $p['future']=($_POST['future']??'0')==='1'; }
                elseif($a==='phase_delete'){if($p['tasks']) throw new InvalidArgumentException('Supprimez les tâches avant la phase.'); array_splice($d['phases'],$i,1);}
                elseif(in_array($a,['phase_up','phase_down'],true)) roadmap_move_phase($d['phases'],$i,$a==='phase_up'?-1:1);
                elseif($a==='task_add'){if(count($p['tasks'])>=100) throw new InvalidArgumentException('Limite atteinte.'); $p['tasks'][]=['title'=>roadmap_text($_POST['title']??null,200),'status'=>'todo','visible'=>true,'notes'=>'','finished'=>null];}
                else {
                    $j=roadmap_index($_POST['t']??null,$p['tasks']); $t=&$p['tasks'][$j];
                    if($a==='task_save'){
                        $status=$_POST['status']??''; if(!is_string($status)||!isset(roadmap_labels()[$status])) throw new InvalidArgumentException('Statut invalide.');
                        $t=['title'=>roadmap_text($_POST['title']??null,200),'status'=>$status,'visible'=>isset($_POST['visible']),'notes'=>roadmap_text($_POST['notes']??'',4000,false),'finished'=>$status==='done'?($t['finished']??date('Y-m-d')):null];
                        $dest=roadmap_index($_POST['destination']??(string)$i,$d['phases']);
                        if($dest!==$i){
                            if(count($d['phases'][$dest]['tasks'])>=100) throw new InvalidArgumentException('Limite atteinte.');
                            $d['phases'][$dest]['tasks'][]=$t; array_splice($p['tasks'],$j,1);
                        }
                    } elseif($a==='task_delete') array_splice($p['tasks'],$j,1);
                    elseif(in_array($a,['task_up','task_down'],true)) roadmap_move($p['tasks'],$j,$a==='task_up'?-1:1);
                    else throw new InvalidArgumentException('Action inconnue.');
                }
            }
            q('INSERT INTO roadmap_state(id,content,revision) VALUES(1,?,?) ON CONFLICT(id) DO UPDATE SET content=excluded.content, revision=excluded.revision',[json_encode($d,JSON_THROW_ON_ERROR|JSON_UNESCAPED_UNICODE),$rev+1]);
        }); flash('ok','Roadmap enregistrée.');
    } catch(InvalidArgumentException $e){flash('error',$e->getMessage());} catch(Throwable $e){flash('error','Enregistrement impossible.');}
    redirect('roadmap_admin.php');
}
[$d,$rev]=roadmap_load(); $labels=roadmap_labels();
function road_fields(int $rev,?int $p=null,?int $t=null): void {echo csrf_field(); ?><input type="hidden" name="revision" value="<?= $rev ?>"><?php if($p!==null): ?><input type="hidden" name="p" value="<?= $p ?>"><?php endif; if($t!==null): ?><input type="hidden" name="t" value="<?= $t ?>"><?php endif; }
page_header('Gestion de la roadmap','admin',true); admin_tabs('roadmap_admin');
?>
<div class="legacy-roadmap roadmap-admin"><h1>Gestion de la roadmap</h1><p>Les notes internes et les tâches masquées ne sont pas affichées aux membres.</p><p><a href="roadmap.php">Voir la roadmap</a></p>

<?php foreach([false,true] as $future): ?><h2><?= $future?'Évolutions futures':'Les grandes étapes' ?></h2><?php if($future): ?><p>Hors du calcul d’avancement de la release.</p><?php endif; ?><?php foreach($d['phases'] as $i=>$p): if(!empty($p['future'])!==$future) continue; ?><?php $total=count($p['tasks']); $counts=array_count_values(array_column($p['tasks'],'status')); $done=$counts['done']??0; $doing=$counts['doing']??0; $later=$counts['later']??0; $todo=$counts['todo']??0; $percent=$total?(int)round(100*$done/$total):0; $state=$total && $done===$total?'done':(($done||$doing)?'current':($later && !$todo?'later':'future')); $stateLabel=['done'=>'Terminé','current'=>'En cours','later'=>'Reporté','future'=>'Non débuté'][$state]; ?>
<details class="roadmap-side roadmap-admin-phase"><summary><strong><?= e($p['title']) ?></strong> <span class="roadmap-status <?= e($state) ?>"><?= e($stateLabel) ?></span> <span><?= $done ?>/<?= $total ?> · <?= $percent ?> %</span><div><svg class="roadmap-status-track" viewBox="0 0 <?= max(1,$total) ?> 1" preserveAspectRatio="none" role="img" aria-label="<?= $done ?> terminées, <?= $doing ?> en cours, <?= $later ?> reportées, <?= $todo ?> prévues"><?php $offset=0; foreach(['done'=>$done,'doing'=>$doing,'later'=>$later,'todo'=>$todo] as $segment=>$count): if(!$count) continue; ?><rect class="roadmap-segment-<?= e($segment) ?>" x="<?= $offset ?>" y="0" width="<?= (int)$count ?>" height="1"/><?php $offset+=(int)$count; endforeach; ?></svg><small><?= $done ?> terminées · <?= $doing ?> en cours · <?= $todo ?> prévues · <?= $later ?> reportées</small></div></summary><form method="post"><?php road_fields($rev,$i); ?><label>Phase <input name="title" required maxlength="200" value="<?= e($p['title']) ?>"></label><label>Destination <select name="future"><option value="0" <?= !$future?'selected':'' ?>>Roadmap</option><option value="1" <?= $future?'selected':'' ?>>Évolutions futures</option></select></label><button class="btn btn-gold" name="do" value="phase_save">Enregistrer</button><button class="btn" name="do" value="phase_up" aria-label="Monter">↑</button><button class="btn" name="do" value="phase_down" aria-label="Descendre">↓</button><?php if(!$p['tasks']): ?><button class="btn" name="do" value="phase_delete">Supprimer la phase vide</button><?php endif; ?></form>
<?php foreach($p['tasks'] as $j=>$t): ?><form method="post" class="roadmap-task"><?php road_fields($rev,$i,$j); ?><label>Tâche <input name="title" required maxlength="200" value="<?= e($t['title']) ?>"></label><label>Statut <select name="status"><?php foreach($labels as $k=>$v): ?><option value="<?= e($k) ?>" <?= $k===$t['status']?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label><label><input type="checkbox" name="visible" <?= $t['visible']?'checked':'' ?>> Visible aux membres</label><label>Destination <select name="destination"><?php foreach($d['phases'] as $di=>$dp): ?><option value="<?= $di ?>" <?= $di===$i?'selected':'' ?>><?= e((!empty($dp['future'])?'Futur · ':'Roadmap · ').$dp['title']) ?></option><?php endforeach; ?></select></label><label>Notes internes <textarea name="notes" maxlength="4000"><?= e($t['notes']) ?></textarea></label><?php if($t['finished']): ?><small>Terminée le <?= e($t['finished']) ?></small><?php endif; ?><div><button class="btn btn-gold" name="do" value="task_save">Enregistrer</button> <button class="btn" name="do" value="task_up">↑</button> <button class="btn" name="do" value="task_down">↓</button> <button class="btn" name="do" value="task_delete">Supprimer</button></div></form><?php endforeach; ?>
<form method="post"><?php road_fields($rev,$i); ?><label>Nouvelle tâche <input name="title" required maxlength="200"></label><button class="btn btn-gold" name="do" value="task_add">Ajouter</button></form></details><?php endforeach; ?>
<section class="roadmap-side"><form method="post"><?php road_fields($rev); ?><input type="hidden" name="future" value="<?= $future?1:0 ?>"><label>Nouvelle phase <input name="title" required maxlength="200"></label><button class="btn btn-gold" name="do" value="phase_add">Ajouter</button></form></section><?php endforeach; ?>
</div>
<?php page_footer();
