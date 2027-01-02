<?php
if (is_post() && ($_POST['form'] ?? '') === 'raid_progress') {
    if (!$self && !can_manage_member($me,$m,'manage_progress')) { http_response_code(403); exit('Modification non autorisée.'); }
    $cid=(int)($_POST['character_id']??-1); $rid=(int)($_POST['raid_id']??0);
    $raid=q('SELECT * FROM raid_catalog WHERE id=? AND enabled=1 AND upcoming=0',[$rid])->fetch();
    if (!$raid) { progress_reply(false,'Raid introuvable.',$selfUrl); }
    $cid=0;
    $settings=json_decode($raid['settings'],true); $old=q('SELECT * FROM raid_progress WHERE member_id=? AND character_id=? AND raid_id=?',[$id,$cid,$rid])->fetch();
    $data=json_decode($old['data']??'{}',true) ?: []; $clear=(int)($old['clear_semaine']??0);
    foreach (['connaissance','meilleure_etape','objectif'] as $k) if (!empty($settings[$k])) { $v=in_str($k,120); if ($v!=='' && !in_array($v,$settings[$k],true) && $v!==($data[$k]??null)) { progress_reply(false,'Option invalide.',$selfUrl); } $data[$k]=$v; }
    foreach (['helper','shot_caller'] as $k) if (!empty($settings[$k])) $data[$k]=in_bool($k);
    $characters=character_choices($m);
    $modes=$settings['difficulty_ids']??[];
    $counts=$_POST['clear_counts']??[];
    if (!is_array($counts)) progress_reply(false,'Compteurs invalides.',$selfUrl);
    if (!empty($settings['clear_semaine'])) foreach($characters as $charId=>$character) {
        foreach($modes?:[''] as $mode) {
            $raw=$counts[$charId][$mode===''?'default':$mode]??null;
            if (!is_string($raw) || filter_var($raw,FILTER_VALIDATE_INT,['options'=>['min_range'=>0,'max_range'=>raid_clear_limit($settings,$mode)]])===false) progress_reply(false,'Compteur invalide. Actualise la page.',$selfUrl);
        }
        // Clears communs : la somme des difficultés ne dépasse pas la limite du personnage.
        // (tolérant si l'ancien total dépassait déjà, p. ex. juste après l'activation des clears communs, tant qu'il ne monte pas).
        if ($modes && raid_shared_clears($settings) && ($sum=array_sum(array_map(fn($mode)=>(int)$counts[$charId][$mode],$modes)))>raid_clear_limit($settings,'')
            && $sum>raid_clear_count($id,(int)$charId,$rid,'',$settings))
            progress_reply(false,($character['character_name']??'Ce personnage').' dépasse sa limite de clears de la semaine (toutes difficultés confondues).',$selfUrl);
    }
    if (!$modes && !empty($settings['clear_semaine'])) $clear=(int)$counts[0]['default'];
    $released=tx(function(PDO $pdo) use($id,$cid,$rid,$data,$clear,$isOfficer,$me,$m,$characters,$settings,$modes,$counts) {
        if ($modes && !empty($settings['clear_semaine'])) foreach($characters as $charId=>$character) foreach($modes as $mode) {
            $n=(int)$counts[$charId][$mode];
            if($n>0) q('INSERT INTO raid_difficulty_clears(member_id,character_id,raid_id,difficulty_id,clear_count) VALUES(?,?,?,?,?) ON CONFLICT(member_id,character_id,raid_id,difficulty_id) DO UPDATE SET clear_count=excluded.clear_count',[$id,$charId,$rid,$mode,$n]);
            else q('DELETE FROM raid_difficulty_clears WHERE member_id=? AND character_id=? AND raid_id=? AND difficulty_id=?',[$id,$charId,$rid,$mode]);
        }
        q('INSERT INTO raid_progress VALUES(?,?,?,?,?) ON CONFLICT(member_id,character_id,raid_id) DO UPDATE SET data=excluded.data,clear_semaine=excluded.clear_semaine',[$id,$cid,$rid,json_encode($data,JSON_THROW_ON_ERROR),$clear]);
        if (!$modes && !empty($settings['clear_semaine'])) foreach($characters as $charId=>$character) if($charId!==0) q('INSERT INTO raid_progress VALUES(?,?,?,?,?) ON CONFLICT(member_id,character_id,raid_id) DO UPDATE SET clear_semaine=excluded.clear_semaine',[$id,$charId,$rid,'{}',(int)$counts[$charId]['default']]);
        if ($cid===0 && $rid===1) q('UPDATE members SET connaissance=?,meilleure_etape=?,objectif=?,helper=?,shot_caller=?,clear_semaine=?,verifie=?,updated_at=? WHERE id=?',[$data['connaissance']??null,$data['meilleure_etape']??null,$data['objectif']??null,$data['helper']??0,$data['shot_caller']??0,(int)($clear>=raid_clear_limit($settings,'')),($isOfficer || (int)$m['id'] !== (int)$me['id'])?$m['verifie']:0,time(),$id]);
        // Personnage arrivé à sa limite : il quitte les salles de ce contenu prévues cette semaine.
        $released=0;
        if (!empty($settings['clear_semaine'])) foreach($characters as $charId=>$character) foreach(raid_shared_clears($settings)?['']:($modes?:['']) as $mode)
            $released+=raid_release_cleared($pdo,$id,(int)$charId,$rid,$mode,$settings);
        return $released;
    });
    progress_reply(true,'Progression enregistrée.'.($released?' '.$released.' inscription(s) retirée(s) des salles de ce contenu cette semaine.':''),$selfUrl . (str_contains($selfUrl, '?') ? '&' : '?') . 'raid_id=' . $rid);
}
