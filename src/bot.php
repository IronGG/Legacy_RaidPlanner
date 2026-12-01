<?php
declare(strict_types=1);
function bot_lock(callable $fn): mixed {
    $f=fopen(APP_ROOT.'/data/bot.lock','c');
    if (!$f || !flock($f,LOCK_EX)) throw new DiscordError('Verrou Discord indisponible.');
    try { return $fn(); } finally { flock($f,LOCK_UN); fclose($f); }
}
const BOT_LOG_LIMIT = 50;
function bot_log_prepare(): void {
    q('CREATE TABLE IF NOT EXISTS bot_log (id INTEGER PRIMARY KEY, at INTEGER, action TEXT, war_id INTEGER, result TEXT, actor TEXT)');
    q('CREATE TABLE IF NOT EXISTS bot_log_meta (log_id INTEGER PRIMARY KEY, module TEXT NOT NULL, status TEXT NOT NULL)');
}
function bot_log_trim(): void {
    q('DELETE FROM bot_log WHERE id NOT IN (SELECT id FROM bot_log ORDER BY id DESC LIMIT ?)',[BOT_LOG_LIMIT]);
    q('DELETE FROM bot_log_meta WHERE log_id NOT IN (SELECT id FROM bot_log)');
}
function bot_log(string $action,int $id,string $result,string $actor='Bot Discord',string $status='success',string $module='wars',bool $detail=false): void {
    if ($detail && $status==='success' && kv_get('bot_log_verbose')!=='1') return;
    bot_log_prepare();
    // Never persist raw Discord error responses or credentials.
    if ($status==='error') $result='Échec de l’action. Consulte le diagnostic du module.';
    tx(function() use($action,$id,$result,$actor,$module,$status){
    q('INSERT INTO bot_log(at,action,war_id,result,actor) VALUES(?,?,?,?,?)',[time(),$action,$id,mb_substr($result,0,500),$actor]);
    $logId=(int)db()->lastInsertId();
    q('INSERT OR REPLACE INTO bot_log_meta(log_id,module,status) VALUES(?,?,?)',[$logId,$module,$status]);
    bot_log_trim();
    });
}
function bot_reminder(int $id,int $minutes,bool $force,bool $ping=false): void {
    if (!bot_bot_enabled()) throw new DiscordError('Le bot Discord est désactivé.');
    bot_lock(function() use($id,$minutes,$force,$ping) {
        $war=war_by_id($id); if (!$war || $war['cancelled'] || $war['starts_at']<=time()) throw new DiscordError('War non disponible.');
        $key='bot_reminder_'.$id.'_'.$minutes;
        if (!$force && kv_get($key,'')!=='') return;
        [$mention,$allowed]=(!$force || $ping)?bot_war_mention():['',['parse'=>[]]];
        $start=(int)$war['starts_at'];
        $remaining=$start-time();
        if (!$force && $minutes===1440) {
            $title='⚔️ La War, c’est demain !';
            $body='Pensez à confirmer votre disponibilité.';
        } elseif ($remaining<=900) {
            $title='⚔️ War <t:'.$start.':R> !';
            $body='Rejoignez vos groupes, le départ approche !';
        } elseif ($remaining<=3600) {
            $title='⏰ War <t:'.$start.':R> !';
            $body='Préparez-vous et consultez votre composition.';
        } else {
            $title='⚔️ War <t:'.$start.':R> !';
            $body='Pensez à confirmer votre disponibilité.';
        }
        $parts=[['type'=>10,'content'=>'## '.$title."\n📅 <t:".$start.':F>'."\n".$body]];
        $url=bot_public_war_url($id);
        if ($url !== null) {
            $button=['type'=>2,'style'=>5,'label'=>'Consulter la War','url'=>$url];
        } else {
            $button=['type'=>2,'style'=>2,'label'=>'Consulter la War','custom_id'=>'bot:reminder:'.$id,'disabled'=>true];
        }
        $parts[]=['type'=>1,'components'=>[$button]];
        $components=[['type'=>17,'accent_color'=>0xE3B866,'components'=>$parts]];
        if ($mention!=='') array_unshift($components,['type'=>10,'content'=>$mention]);
        $msg=discord_api('POST','/channels/'.dcfg('war_channel_id').'/messages',[
            'flags'=>32768,'allowed_mentions'=>$allowed,'components'=>$components]);
        if (empty($msg['id'])) throw new DiscordError('Rappel non confirmé par Discord.');
        if (!$force) kv_set($key,(string)time());
        bot_log($force?'Rappel manuel':'Rappel '.$minutes.' min',$id,'OK');
    });
}
/** Convertit une ancienne copie officielle textuelle sans consulter le brouillon. */
function bot_compo_snapshot_decode(string $raw): array {
    $data=json_decode($raw,true,512,JSON_THROW_ON_ERROR);
    if (isset($data['troops']) && is_array($data['troops'])) return $data;
    if (!is_array($data) || !array_is_list($data)) throw new DiscordError('Copie officielle invalide.');
    $troops=[]; $t=-1; $g=-1;
    $unescape=static fn(string $s): string => str_replace(array_map(static fn($c)=>chr(92).$c, str_split(chr(92).' *_~`|>#[]()-')), str_split(chr(92).' *_~`|>#[]()-'), $s);
    foreach ($data as $line) {
        if (!is_string($line)) throw new DiscordError('Copie officielle invalide.');
        if (preg_match('/^\*\*(.+)\*\*$/u',$line,$m)) {
            $troops[]=['name'=>$unescape($m[1]),'groups'=>[]]; $t++; $g=-1;
        } elseif ($t>=0 && preg_match('/^Groupe [0-9]+$/D',$line)) {
            $troops[$t]['groups'][]=['name'=>$line,'slots'=>[]]; $g++;
        } elseif ($g>=0 && preg_match('/^([0-9]+)\. (.+)$/u',$line,$m)) {
            $slots=&$troops[$t]['groups'][$g]['slots'];
            if ((int)$m[1]!==count($slots)+1) throw new DiscordError('Ordre des places invalide.');
            if ($m[2]==='—') $slots[]=null;
            elseif (preg_match('/^(.+) · ([^·]+)$/u',$m[2],$r)) $slots[]=['name'=>$unescape($r[1]),'role'=>trim($r[2]),'class'=>'','cp'=>null];
            else throw new DiscordError('Personnage de la copie officielle invalide.');
            unset($slots);
        } else throw new DiscordError('Ancienne copie officielle non reconnue.');
    }
    if (!$troops) throw new DiscordError('Aucune troupe officielle enregistrée.');
    return ['troops'=>$troops];
}

function bot_compo(int $id, bool $force=false): void {
    if (!bot_bot_enabled() || (!$force && !discord_enabled())) return;
    bot_lock(function() use($id) {
        $war=war_by_id($id); if (!$war || !$war['published_at'] || $war['cancelled'] || $war['starts_at'] <= time()) throw new DiscordError('Composition non disponible.');
        $key='bot_compo_pending_'.$id; $raw=kv_get($key); if ($raw==='') return;
        $snapshot=bot_compo_snapshot_decode($raw);
        require_once __DIR__.'/bot_compo_image.php';
        $chunks=[];
        foreach ($snapshot['troops'] as $troop) foreach (array_chunk($troop['groups'],4) as $groups) $chunks[]=['name'=>$troop['name'],'groups'=>$groups];
        if (!$chunks) throw new DiscordError('Aucun groupe à publier.');
        $stateKey='bot_compo_messages_'.$id; $state=json_decode(kv_get($stateKey,'[]'),true)?:[];
        $channel=(string)(dcfg('compo_channel_id')?:dcfg('war_channel_id'));
        foreach ($chunks as $i=>$troop) {
            $file=bot_compo_image($troop,$war);
            try {
                $parts=[['type'=>10,'content'=>'# ⚔️ Composition officielle · '.discord_escape($troop['name'])."\n<t:".$war['starts_at'].':F> · '.($i+1).'/'.count($chunks)],['type'=>12,'items'=>[['media'=>['url'=>'attachment://composition.png']]]]];
                $parts[]=['type'=>1,'components'=>[bot_site_button('war.php?w='.$id,'Consulter la War','bot:compo:'.$id.':'.$i.':site')]];
                $payload=['flags'=>32768,'content'=>null,'embeds'=>[],'allowed_mentions'=>['parse'=>[]],'components'=>[['type'=>17,'accent_color'=>0xE3B866,'components'=>$parts]],'_bot_compo_image'=>$file];
                $old=$state[$i]??null;
                if ($old) { try { discord_api('PATCH','/channels/'.$old['channel'].'/messages/'.$old['id'],$payload); continue; } catch(DiscordError $e) { if($e->getCode()!==404) throw $e; } }
                $msg=discord_api('POST','/channels/'.$channel.'/messages',$payload); if(empty($msg['id'])) throw new DiscordError('Composition non confirmée.');
                $state[$i]=['channel'=>$channel,'id'=>$msg['id']]; kv_set($stateKey,json_encode($state));
            } finally { @unlink($file); }
        }
        foreach ($state as $i=>$old) if ($i>=count($chunks)) { try { discord_api('DELETE','/channels/'.$old['channel'].'/messages/'.$old['id']); } catch(DiscordError $e) { if($e->getCode()!==404) throw $e; } unset($state[$i]); kv_set($stateKey,json_encode($state)); }
        if(kv_get($key)===$raw) kv_set($key,''); bot_log('Composition',$id,'OK','Bot Discord','success','wars',true);
    });
}

/** Retire uniquement les messages Discord de la composition officielle. */
function bot_delete_compo(int $id): void {
    bot_lock(function() use($id) {
        $key='bot_compo_messages_'.$id;
        $state=json_decode(kv_get($key,'[]'),true,512,JSON_THROW_ON_ERROR);
        if (!is_array($state)) throw new DiscordError('État de publication invalide.');
        // Annule les envois en attente pour éviter une republication par le cron.
        kv_set('bot_compo_pending_'.$id,'');
        foreach ($state as $i=>$old) {
            try { discord_api('DELETE','/channels/'.$old['channel'].'/messages/'.$old['id']); }
            catch (DiscordError $e) { if ($e->getCode()!==404) throw $e; }
            unset($state[$i]);
            kv_set($key,json_encode($state,JSON_THROW_ON_ERROR));
        }
        kv_set($key,'[]');
    });
}
