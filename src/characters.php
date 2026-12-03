<?php
function character_choices(array $m): array {
    $out=[];
    if (empty($m['character_removed'])) $out[0]=array_merge($m,['character_name'=>aion_char_name($m),'character_id'=>0]);
    foreach(q('SELECT * FROM member_characters WHERE member_id=? ORDER BY id',[$m['id']])->fetchAll() as $c) {
        $id=(int)$c['id']; unset($c['id'],$c['member_id']);
        $out[$id]=array_merge($m,$c,['character_id'=>$id,'character_name'=>$c['name'],'perso'=>$c['name'],'sync_status'=>!empty($c['aion_char_id'])?'ok':'']);
    }
    return $out;
}
function selected_character(array $m, int $cid): ?array { return character_choices($m)[$cid]??null; }
function character_select(array $m, ?int $selected=null, ?array $allowed=null): string {
    $h='<label class="character-picker">Personnage<select name="character_id">';
    foreach(character_choices($m) as $id=>$c) { if($allowed!==null&&!in_array($id,$allowed,true)) continue;
        $h.='<option value="'.$id.'"'.($selected===$id?' selected':'').'>'.e($c['character_name'].' · '.$c['classe'].' · '.($c['role']??'—').' · GS '.fmt_gs($c['gs'])).'</option>'; }
    return $h.'</select></label>';
}
function character_avatar(array $c,int $size=48): string {
    $url=aion_safe_portrait($c['aion_avatar']??'');
    $h='<span class="character-avatar character-avatar-'.$size.'">'.class_icon($c['classe']??null,$size,'character-avatar-fallback');
    if($url!=='') $h.='<img class="character-portrait" src="'.e($url).'" alt="" width="'.$size.'" height="'.$size.'">';
    $emblem=aion_class_emblem($c['classe']??null);
    $h.='<span class="character-emblem">'.class_icon($c['classe']??null,20).($emblem?'<img class="character-emblem-official" src="'.e($emblem).'" alt="">':'').'<b>'.e($c['aion_level']??'').'</b></span>';
    return $h.'</span>';
}
function room_character_checks(array $room,array $me,array $members,array $slots): array {
    $out=[]; foreach(character_choices($me) as $id=>$c) { $check=join_check($room,$c,$members,$slots); if($check['ok']) $out[$id]=$check; } return $out;
}
