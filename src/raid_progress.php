<?php
if (is_post() && ($_POST['form'] ?? '') === 'raid_progress') {
    $cid=(int)($_POST['character_id']??-1); $rid=(int)($_POST['raid_id']??0);
    $raid=q('SELECT * FROM raid_catalog WHERE id=? AND enabled=1 AND upcoming=0',[$rid])->fetch();
    if (!$raid) { progress_reply(false,'Raid introuvable.',$selfUrl); }
    $cid=0;
    $settings=json_decode($raid['settings'],true); $old=q('SELECT * FROM raid_progress WHERE member_id=? AND character_id=? AND raid_id=?',[$id,$cid,$rid])->fetch();
    $data=json_decode($old['data']??'{}',true) ?: []; $clear=(int)($old['clear_semaine']??0);
    foreach (['connaissance','meilleure_etape','objectif'] as $k) if (!empty($settings[$k])) { $v=in_str($k,120); if ($v!=='' && !in_array($v,$settings[$k],true) && $v!==($data[$k]??null)) { progress_reply(false,'Option invalide.',$selfUrl); } $data[$k]=$v; }
    foreach (['helper','shot_caller'] as $k) if (!empty($settings[$k])) $data[$k]=in_bool($k);
    $characters=character_choices($m); $chosen=[];
    $rawClears=$_POST['clears']??[];
    if (!is_array($rawClears)) progress_reply(false,'Sélection invalide.',$selfUrl);
    foreach ($rawClears as $value) {
        if (!is_string($value) || !preg_match('/\A(?:0|[1-9][0-9]*)\z/', $value) || !isset($characters[$value])) progress_reply(false,'Personnage invalide.',$selfUrl);
        $chosen[]=(int)$value;
    }
    $modes=$settings['difficulty_ids']??[];
    $modeClears=$_POST['difficulty_clears']??[];
    if (!is_array($modeClears)) progress_reply(false,'Sélection invalide.',$selfUrl);
    foreach ($modeClears as $charId=>$values) {
        if (!isset($characters[$charId]) || !is_array($values)) progress_reply(false,'Personnage invalide.',$selfUrl);
        foreach ($values as $mode) if (!is_string($mode) || !in_array($mode,$modes,true)) progress_reply(false,'Difficulté invalide.',$selfUrl);
    }
    if (!$modes && !empty($settings['clear_semaine']) && isset($characters[0])) $clear=(int)in_array(0,$chosen,true);
    tx(function() use($id,$cid,$rid,$data,$clear,$isOfficer,$m,$characters,$chosen,$settings,$modes,$modeClears) {
        if ($modes && !empty($settings['clear_semaine'])) foreach($characters as $charId=>$character) foreach($modes as $mode) {
            $selected=in_array($mode,(array)($modeClears[$charId]??[]),true);
            if($selected) q('INSERT OR IGNORE INTO raid_difficulty_clears VALUES(?,?,?,?)',[$id,$charId,$rid,$mode]);
            else q('DELETE FROM raid_difficulty_clears WHERE member_id=? AND character_id=? AND raid_id=? AND difficulty_id=?',[$id,$charId,$rid,$mode]);
        }
        q('INSERT INTO raid_progress VALUES(?,?,?,?,?) ON CONFLICT(member_id,character_id,raid_id) DO UPDATE SET data=excluded.data,clear_semaine=excluded.clear_semaine',[$id,$cid,$rid,json_encode($data,JSON_THROW_ON_ERROR),$clear]);
        if (!$modes && !empty($settings['clear_semaine'])) foreach($characters as $charId=>$character) if($charId!==0) q('INSERT INTO raid_progress VALUES(?,?,?,?,?) ON CONFLICT(member_id,character_id,raid_id) DO UPDATE SET clear_semaine=excluded.clear_semaine',[$id,$charId,$rid,'{}',(int)in_array($charId,$chosen,true)]);
        if ($cid===0 && $rid===1) q('UPDATE members SET connaissance=?,meilleure_etape=?,objectif=?,helper=?,shot_caller=?,clear_semaine=?,verifie=?,updated_at=? WHERE id=?',[$data['connaissance']??null,$data['meilleure_etape']??null,$data['objectif']??null,$data['helper']??0,$data['shot_caller']??0,$clear,$isOfficer?$m['verifie']:0,time(),$id]);
    });
    progress_reply(true,'Progression enregistrée.',$selfUrl . (str_contains($selfUrl, '?') ? '&' : '?') . 'raid_id=' . $rid);
}
