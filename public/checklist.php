<?php
require __DIR__.'/../src/bootstrap.php';
require __DIR__.'/../src/checklist.php';
$me=require_login(); $chars=character_choices($me); $cid=(int)($_GET['character_id']??array_key_first($chars)??0);
// Période d'une coche : horodatage du dernier reset (10 chiffres), hors de portée de in_int (9 chiffres max).
$postedPeriod=static fn(): ?int => is_string($_POST['period']??null) && preg_match('/^\d{1,12}$/',$_POST['period']) ? (int)$_POST['period'] : null;
if(is_post()) {
    $action=in_choice('personal_action',['add','edit','delete','toggle']);
    if ($action!==null) {
        $cid=in_int('character_id',0); $owner=(int)$me['id'];
        $url='checklist.php?character_id='.(int)$cid;
        $ok=false;
        if ($cid!==null && isset($chars[$cid])) {
            $tid=in_int('task_id',1);
            $label=in_str('label',160);
            $freq=in_choice('frequency',['daily','weekly','none']);
            $task=$tid?q('SELECT * FROM personal_checklist_tasks WHERE id=? AND member_id=? AND character_id=?',[$tid,$owner,$cid])->fetch():false;
            if ($action==='add' && $label!=='' && $freq!==null) {
                $ok=tx(function() use($owner,$cid,$label,$freq) {
                    if ((int)q('SELECT COUNT(*) FROM personal_checklist_tasks WHERE member_id=? AND character_id=?',[$owner,$cid])->fetchColumn()>=100) return false;
                    q('INSERT INTO personal_checklist_tasks(member_id,character_id,label,frequency) VALUES(?,?,?,?)',[$owner,$cid,$label,$freq]); return true;
                });
            } elseif ($task && $action==='edit' && $label!=='' && $freq!==null) {
                q('UPDATE personal_checklist_tasks SET label=?,frequency=?,done_period=CASE WHEN frequency=? THEN done_period ELSE NULL END WHERE id=? AND member_id=? AND character_id=?',[$label,$freq,$freq,$tid,$owner,$cid]); $ok=true;
            } elseif ($task && $action==='delete') {
                q('DELETE FROM personal_checklist_tasks WHERE id=? AND member_id=? AND character_id=?',[$tid,$owner,$cid]); $ok=true;
            } elseif ($task && $action==='toggle' && $postedPeriod()===checklist_period($task['frequency'])) {
                q('UPDATE personal_checklist_tasks SET done_period=? WHERE id=? AND member_id=? AND character_id=? AND frequency=?',[in_bool('done')?checklist_period($task['frequency']):null,$tid,$owner,$cid,$task['frequency']]); $ok=true;
            }
        }
        if ($action==='toggle') { header('Content-Type: application/json; charset=utf-8'); http_response_code($ok?200:409); echo json_encode(['ok'=>$ok]); exit; }
        flash($ok?'ok':'error',$ok?'Objectifs personnels mis à jour.':'Modification impossible (100 objectifs maximum par personnage).'); redirect($url);
    }
    header('Content-Type: application/json; charset=utf-8');
    $cid=in_int('character_id',0); $tid=in_int('task_id',1); $period=$postedPeriod();
    $task=q('SELECT * FROM checklist_tasks WHERE id=?',[$tid])->fetch();
    if($cid===null||!isset($chars[$cid])||!$task||$period!==checklist_period($task['frequency'])) {http_response_code(409);echo json_encode(['ok'=>false]);exit;}
    if(in_bool('done')) q('INSERT INTO checklist_checks(member_id,character_id,task_id,period) VALUES(?,?,?,?) ON CONFLICT(member_id,character_id,task_id) DO UPDATE SET period=excluded.period',[$me['id'],$cid,$tid,$period]);
    else q('DELETE FROM checklist_checks WHERE member_id=? AND character_id=? AND task_id=? AND period=?',[$me['id'],$cid,$tid,$period]);
    echo json_encode(['ok'=>true]);exit;
}
if(!isset($chars[$cid])) $cid=array_key_first($chars);
page_header('Ma checklist','progression'); ?>
<section class="page-head"><div><h1>Ma checklist</h1><p class="lede">Tes activités journalières, hebdomadaires et personnelles, par personnage.</p></div></section>
<div class="cl-characters"><?php foreach($chars as $id=>$c): ?><a class="cl-character <?= $id===$cid?'selected':'' ?>" href="checklist.php?character_id=<?= $id ?>"><?= character_avatar($c,48) ?><span><strong><?= e($c['character_name']) ?></strong><small><?= e($c['classe']??'') ?> · <?= e($c['role']??'—') ?></small></span></a><?php endforeach; ?></div>
<?php if($cid===null): ?><p>Aucun personnage disponible. Ajoute un personnage dans ton profil.</p><?php else: ?>
<div class="cl-grid" data-checklist data-character="<?= $cid ?>" data-csrf="<?= e(csrf_token()) ?>">
<?php foreach(['daily'=>'☀ Journalières','weekly'=>'▦ Hebdomadaires'] as $freq=>$title): $period=checklist_period($freq); $tasks=q('SELECT t.*, CASE WHEN c.period=? THEN 1 ELSE 0 END AS done FROM checklist_tasks t LEFT JOIN checklist_checks c ON c.task_id=t.id AND c.member_id=? AND c.character_id=? WHERE t.frequency=? ORDER BY t.position,t.id',[$period,$me['id'],$cid,$freq])->fetchAll(); $done=array_sum(array_column($tasks,'done')); ?>
<section class="card cl-list" data-list><header class="card-header"><h2><?= e($title) ?></h2><span data-count><?= $done ?>/<?= count($tasks) ?></span></header><div class="card-body"><progress max="<?= max(1,count($tasks)) ?>" value="<?= $done ?>"></progress>
<?php if(!$tasks): ?><p class="muted">Aucune activité configurée par les officiers.</p><?php endif; ?>
<?php foreach($tasks as $t): ?><label class="cl-task"><input type="checkbox" data-task="<?= (int)$t['id'] ?>" data-period="<?= $period ?>" <?= $t['done']?'checked':'' ?>><span><?= e($t['label']) ?></span></label><?php endforeach; ?>
<p class="muted"><?= $freq==='daily'?'Reset quotidien à '.e(kv_get('checklist_daily_time','10:00')):(weekly_reset_enabled()?'Reset hebdomadaire : '.e(fmt_dt(weekly_reset_next())):'Reset hebdomadaire désactivé') ?></p><?php if($next=checklist_next($freq)): ?><p class="cl-countdown" data-reset="<?= $next ?>"></p><?php endif; ?></div></section>
<?php endforeach; ?>
<?php require __DIR__.'/../src/personal_checklist_view.php'; ?><p class="cl-save" role="status" data-status>Enregistrement automatique</p></div>
<script type="module" src="<?= e(asset_url('assets/JS/checklist.js')) ?>"></script><?php endif; page_footer(); ?>
