<?php
/** Convocations privées : file persistante et traitement après réponse. */
function bot_roster_enabled(): bool {
    return bot_bot_enabled() && kv_get('bot_roster_enabled')==='1';
}
function bot_roster_queue(int $room, int $member): void {
    if (!bot_roster_enabled()) return;
    kv_set('bot_roster_dm_'.$room.'_'.$member, json_encode(['channel'=>'','message'=>'','hash'=>'','retry'=>0,'reminded'=>false], JSON_THROW_ON_ERROR));
}
/** À appeler uniquement après validation et commit de l'action web. */
function bot_roster_schedule(): void {
    if (!bot_roster_enabled()) return;
    discord_after_response(static function (): void { bot_roster_cron(); });
}
function bot_roster_payload(array $r, array $m, array $p, bool $reminder=false): array {
    $labels=['pending'=>'En attente','present'=>'Présent','uncertain'=>'Incertain','absent'=>'Absent'];
    $active=$r['status']==='active' && (int)$r['starts_at']>time() && !empty($p['enrolled']);
    $character=selected_character($m,(int)($p['character_id']??0));
    $text=($reminder?'Rappel : ':'').'Convocation de roster — Légion Legacy';
    $description=discord_escape((string)$r['title'])."\nDate : <t:".(int)$r['starts_at'].":F>\nRaid Leader : ".discord_escape((string)$r['leader_pseudo'])."\nPersonnage : ".discord_escape((string)($character['character_name']??'—'))."\nParticipation : ".($labels[$p['status']]??'En attente');
    if (!$active) $description.="\nSortie annulée, terminée ou participation fermée.";
    $buttons=[];
    if ($active) foreach (['present'=>3,'uncertain'=>2,'absent'=>4] as $status=>$style) $buttons[]=['type'=>2,'style'=>$style,'label'=>$labels[$status],'custom_id'=>'sielroster:'.$r['id'].':'.$m['id'].':'.$status];
    $url=bot_public_site_url('room.php?r='.rawurlencode($r['slug']));
    if ($url) $buttons[]=['type'=>2,'style'=>5,'label'=>'Voir la sortie sur Legacy','url'=>$url];
    return ['content'=>'','embeds'=>[['title'=>$text,'description'=>mb_substr($description,0,4000),'color'=>0xA855F7]],'components'=>$buttons?[['type'=>1,'components'=>$buttons]]:[],'allowed_mentions'=>['parse'=>[]]];
}
function bot_roster_context(int $room,int $member): ?array {
    $r=q('SELECT r.*,m.pseudo AS leader_pseudo FROM rooms r LEFT JOIN members m ON m.id=r.leader_id JOIN roster_raids rr ON rr.room_id=r.id WHERE r.id=?',[$room])->fetch();
    $m=member_by_id($member);
    $p=q('SELECT p.*,rm.member_id AS enrolled,rm.character_id FROM roster_raid_presence p LEFT JOIN room_members rm ON rm.room_id=p.room_id AND rm.member_id=p.member_id WHERE p.room_id=? AND p.member_id=?',[$room,$member])->fetch();
    return $r && $m && $p ? [$r,$m,$p] : null;
}
/** Diagnostic local, sans appel Discord ni modification de la file. */
function bot_roster_diagnostic(): array {
    $rows=[];
    foreach(q("SELECT key,value FROM kv WHERE key LIKE 'bot_roster_dm_%' ORDER BY key")->fetchAll() as $row){
        if (!preg_match('/^bot_roster_dm_(\d+)_(\d+)$/D',$row['key'],$a)) continue;
        $s=json_decode($row['value'],true); $ctx=bot_roster_context((int)$a[1],(int)$a[2]);
        $reason='En attente'; $name='Membre #'.$a[2];
        if (!is_array($s)) $reason='État invalide';
        elseif (!$ctx) $reason='Sortie ou inscription introuvable';
        else {
            [$r,$m,$p]=$ctx; $name=$m['pseudo']; $did=(string)($m['discord_id']??'');
            if (!preg_match('/^\d{17,20}$/D',$did)) $reason='Discord non lié';
            elseif (empty($m['password_hash'])) $reason='Compte sans mot de passe';
            elseif ((int)q('SELECT COUNT(*) FROM members WHERE discord_id=?',[$did])->fetchColumn()!==1) $reason='Liaison Discord non unique';
            elseif (!empty($s['recipient']) && $s['recipient']!==$did) $reason='Destinataire modifié';
            elseif (!empty($s['error'])) $reason=$s['error'];
            elseif (!empty($s['message'])) $reason='Envoyée';
            elseif ($r['status']!=='active'||(int)$r['starts_at']<=time()||empty($p['enrolled'])) $reason='Sortie fermée ou passée';
            elseif (($s['retry']??0)>time()) $reason='Nouvel essai différé';
        }
        $rows[]=['room'=>(int)$a[1],'name'=>$name,'state'=>$reason];
    }
    return $rows;
}
function bot_roster_cron(): array {
    if (!bot_roster_enabled()) return ['Convocations : module ou bot désactivé.'];
    if (empty(discord_secrets()['bot_token'])) return ['Convocations : jeton absent.'];
    return bot_lock(function(){
        $log=[]; $count=0; kv_set('bot_roster_last_run',(string)time());
        foreach(q("SELECT key,value FROM kv WHERE key LIKE 'bot_roster_dm_%' ORDER BY key")->fetchAll() as $row){
            if (!bot_roster_enabled() || $count>=5) break;
            if (!preg_match('/^bot_roster_dm_(\d+)_(\d+)$/D',$row['key'],$a)) continue;
            $s=json_decode($row['value'],true); if (!is_array($s)||($s['retry']??0)>time()) continue;
            $ctx=bot_roster_context((int)$a[1],(int)$a[2]);
            if (!$ctx) { q('DELETE FROM kv WHERE key=?',[$row['key']]); continue; }
            [$r,$m,$p]=$ctx; $did=(string)($m['discord_id']??'');
            if (!preg_match('/^\d{17,20}$/D',$did)||empty($m['password_hash'])||(int)q('SELECT COUNT(*) FROM members WHERE discord_id=?',[$did])->fetchColumn()!==1) continue;
            if (!empty($s['recipient']) && $s['recipient']!==$did) continue;
            $active=$r['status']==='active' && (int)$r['starts_at']>time() && !empty($p['enrolled']);
            if (!$active && empty($s['message'])) { q('DELETE FROM kv WHERE key=?',[$row['key']]); continue; }
            $payload=bot_roster_payload($r,$m,$p); $hash=hash('sha256',json_encode($payload));
            $remind=$active && !empty($s['message']) && empty($s['reminded']) && $p['status']==='pending' && kv_get('bot_roster_reminder')==='1' && (int)$r['starts_at']-time()<=86400;
            if ($hash===($s['hash']??'') && !$remind) continue;
            if (!empty($s['message']) && $active && !$remind && kv_get('bot_roster_updates','1')!=='1' && ($s['presence']??'')===$p['status']) continue;
            if (!$active && $r['status']==='cancelled' && kv_get('bot_roster_cancel','1')!=='1') continue;
            $count++;
            try {
                if (!bot_roster_enabled()) break;
                if (empty($s['channel'])) { $dm=discord_api('POST','/users/@me/channels',['recipient_id'=>$did]); $s['channel']=(string)$dm['id']; $s['recipient']=$did; kv_set($row['key'],json_encode($s)); }
                $path='/channels/'.$s['channel'].'/messages';
                if (empty($s['message'])) { $payload['nonce']=substr(hash('sha256',$row['key']),0,24); $payload['enforce_nonce']=true; $msg=discord_api('POST',$path,$payload); $s['message']=(string)$msg['id']; }
                else discord_api('PATCH',$path.'/'.$s['message'],$payload);
                $s['hash']=$hash; $s['presence']=$p['status'];
                if ($remind) { discord_api('POST',$path,['content'=>'Rappel : merci de confirmer ta participation à la sortie de ton roster.','allowed_mentions'=>['parse'=>[]],'nonce'=>substr(hash('sha256','reminder'.$row['key']),0,24),'enforce_nonce'=>true]); $s['reminded']=true; }
                unset($s['error']); $s['retry']=0; $log[]='Convocation roster '.$r['id'].' : OK';
            } catch(Throwable $e) { $s['retry']=time()+($e->getCode()===403?3600:300); $s['error']=$e instanceof DiscordError ? $e->getMessage() : 'Erreur technique : '.get_class($e); $log[]='Convocation roster '.$r['id'].' : '.$s['error']; }
            kv_set($row['key'],json_encode($s));
            try { bot_log('Convocation roster',(int)$r['id'],empty($s['error'])?'Synchronisation effectuée.':'Échec', 'Bot Discord',empty($s['error'])?'success':'error','rosters',true); } catch(Throwable $ignored) {}
        }
        if (!$log) $log[]='Convocations : aucun envoi effectué.';
        return $log;
    });
}
function bot_roster_interaction(array $in,string $custom): array {
    if (!bot_roster_enabled() || !empty($in['guild_id']) || (string)($in['application_id']??'')!==(string)dcfg('application_id') || !preg_match('/^sielroster:(\d+):(\d+):(present|uncertain|absent)$/D',$custom,$a)) throw new DiscordError('Convocation indisponible.');
    $ctx=bot_roster_context((int)$a[1],(int)$a[2]); if (!$ctx) throw new DiscordError('Sortie indisponible.');
    [$r,$m,$p]=$ctx; $did=(string)($in['user']['id']??'');
    $s=json_decode(kv_get('bot_roster_dm_'.$a[1].'_'.$a[2]),true);
    if (!preg_match('/^\d{17,20}$/D',$did)||$did!==(string)$m['discord_id']||empty($m['password_hash'])||!is_array($s)||($s['recipient']??'')!==$did||($s['channel']??'')!==(string)($in['channel_id']??'')||empty($s['message'])||$s['message']!==(string)($in['message']['id']??'')||(int)q('SELECT COUNT(*) FROM members WHERE discord_id=?',[$did])->fetchColumn()!==1||$r['status']!=='active'||(int)$r['starts_at']<=time()||empty($p['enrolled'])) throw new DiscordError('Convocation expirée ou non autorisée.');
    room_set_presence($r['slug'],$m,$a[3]);
    $p['status']=$a[3];
    return ['type'=>7,'data'=>bot_roster_payload($r,$m,$p)];
}
