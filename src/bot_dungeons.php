<?php
declare(strict_types=1);

function bot_dungeon_enabled(): bool {
    return bot_bot_enabled() && (bool)dcfg('dungeon_enabled') && preg_match('/^\d{17,20}$/D',(string)dcfg('dungeon_channel_id')) && !empty(discord_secrets()['bot_token']);
}

function bot_room_interactions_enabled(string $module): bool {
    if (!in_array($module,['raid','dungeon'],true)) return false;
    return ($module==='raid'?bot_raid_enabled():bot_dungeon_enabled()) && (bool)dcfg($module.'_interactions') && (string)dcfg('application_id')!=='' && (string)dcfg('guild_id')!=='';
}

/** Le catalogue reste la source de l'illustration, même en local. */
function bot_dungeon_image(array $room): ?array {
    $raid=room_is_raid($room);
    $image=(string)q($raid?'SELECT image FROM raid_catalog WHERE id=?':'SELECT image FROM dungeon_catalog WHERE id=?',[(int)($room[$raid?'raid_id':'dungeon_id']??0)])->fetchColumn();
    $root=realpath(APP_ROOT.'/public/assets');
    $path=realpath(APP_ROOT.'/public/'.$image);
    if (!$root || !$path || !str_starts_with($path,$root.DIRECTORY_SEPARATOR) || !is_file($path) || filesize($path)>5*1024*1024) return null;
    $mime=@getimagesize($path)['mime']??'';
    $ext=['image/jpeg'=>'jpg','image/png'=>'png','image/webp'=>'webp'][$mime]??null;
    return $ext ? ['path'=>$path,'mime'=>$mime,'name'=>($raid?'raid.':'donjon.').$ext] : null;
}

function bot_dungeon_payload(array $room, bool $new): array {
    $raid=room_is_raid($room); $module=$raid?'raid':'dungeon';
    $catalog=$raid?room_raid_catalog((int)$room['raid_id']):null;
    $id=(int)$room['id']; $members=room_members_of([$id])[$id];
    $counts=slot_counts($members); $occupied=occupied_positions($members); $roles=[];
    $holds = room_holds($id);
    foreach(room_slot_roles($room) as $pos=>$role) {
        if (isset($holds[$pos])) continue;
        $role=$role??'Libre'; $roles[$role]??=[0,0]; $roles[$role][0]++; if(isset($occupied[$pos])) $roles[$role][1]++;
    }
    $safe=static fn($v)=>discord_escape(mb_substr((string)$v,0,180));
    $leader=$room['leader_pseudo']??'Non renseigné';
    foreach($members as $m) if((int)$m['id']===(int)$room['leader_id']) $leader=$m['character_name']??$m['perso']??$leader;
    $lines=['# '.$safe($raid?($catalog['name']??$room['title']):($room['dungeon_name']?:$room['title']))];
    if($raid) {
        $mode=$catalog? (room_raid_modes($catalog)[$room['difficulty_id']??'']??''):'';
        foreach(['Difficulté'=>$mode,'Étape'=>$room['etape']??'', 'Objectif'=>$room['objectif']??''] as $label=>$detail) if($detail!=='') $lines[]='**'.$label.' :** '.$safe($detail);
        if(empty($room['allow_cleared'])) $lines[]='**Restriction :** Clear de la semaine non autorisé';
        if(!empty($room['join_until'])) $lines[]='**Fin des inscriptions :** <t:'.(int)$room['join_until'].':F>';
    }
    if(!$raid && ($room['dungeon_instance'] || $room['dungeon_difficulty'])) $lines[]=$safe(trim(($room['dungeon_instance']??'').' '.$room['dungeon_difficulty']));
    if($room['starts_at']) $lines[]='📅 <t:'.(int)$room['starts_at'].':F>'; else $lines[]='📅 Départ dès que possible';
    $lines[]='👑 Créateur : '.$safe($leader);
    if (!empty($room['min_cp'])) $lines[] = 'CP minimum : ' . fmt_cp($room['min_cp']);
    if($room['notes']) $lines[]=$safe($room['notes']);
    if($room['status']!=='active') $lines[]=$room['status']==='cancelled'?'**Salle annulée**':'**Salle terminée**';
    $text=static fn($v)=>['type'=>10,'content'=>$v];
    $parts=[$text(implode("\n",$lines))];
    $image=bot_dungeon_image($room);
    if($image) $parts[]=['type'=>12,'items'=>[['media'=>['url'=>'attachment://'.$image['name']]]]];
    $parts[]=['type'=>14,'divider'=>true,'spacing'=>1];
    $lines=['**Groupe : '.$counts['main'].'/'.(int)$room['capacity'].'**'];
    if($room['reserve_capacity']) $lines[]='Réserve : '.$counts['reserve'].'/'.(int)$room['reserve_capacity'];
    if ($holds) $lines[]='Places indisponibles : '.count($holds);
    $lines[]='**Rôles demandés**';
    foreach($roles as $role=>[$total,$used]) {
        $mark=['Tank'=>'🔵','Soin'=>'🟢','DPS'=>'🟠','Support'=>'🟣'][$role]??'⚪';
        $lines[]=$mark.' '.$safe($role).' — '.$used.'/'.$total.' · '.($used===$total?'Complet':($total-$used).(($total-$used)===1?' recherché':' recherchés'));
    }
    $parts[]=$text(implode("\n",$lines));
    $buttons=[];
    foreach(['join'=>['Rejoindre',3],'leave'=>['Quitter',4],'manage'=>['Gérer la salle',2]] as $key=>[$label,$style]) $buttons[]=['type'=>2,'style'=>$style,'label'=>$label,'custom_id'=>'bot:'.$module.':'.$room['slug'].':'.$key,'disabled'=>!bot_room_interactions_enabled($module) || $room['status']!=='active'];
    $buttons[]=bot_site_button('room.php?r='.rawurlencode($room['slug']),'Ouvrir la salle','bot:'.$module.':'.$room['slug'].':site');
    $parts[]=['type'=>1,'components'=>$buttons];
    $parts[]=$text((bot_room_interactions_enabled($module) ? '-# Choisis ton personnage pour rejoindre la salle.' : '-# Inscriptions depuis Discord désactivées.'));
    $payload=['flags'=>32768,'allowed_mentions'=>['parse'=>[]],'components'=>[['type'=>17,'accent_color'=>0xE3B866,'components'=>$parts]],'attachments'=>[]];
    if($image) $payload['_bot_dungeon_image']=$image;
    if($new) {
        $mode=dcfg($module.'_mention'); $role=(string)dcfg($module.'_mention_role'); $mention='';
        if(in_array($mode,['everyone','here'],true)) { $mention='@'.$mode; $payload['allowed_mentions']=['parse'=>['everyone']]; }
        elseif($mode==='role' && preg_match('/^\d{17,20}$/D',$role)) { $mention='<@&'.$role.'>'; $payload['allowed_mentions']=['parse'=>[],'roles'=>[$role]]; }
        if($mention) array_unshift($payload['components'],$text($mention));
    }
    return $payload;
}

/** Une seule annonce par salle ; les modifications ne renvoient jamais de mention. */
function bot_raid_enabled(): bool {
    return bot_bot_enabled() && (bool)dcfg('raid_enabled') && preg_match('/^\d{17,20}$/D',(string)dcfg('raid_channel_id')) && !empty(discord_secrets()['bot_token']);
}

function bot_room_announcement_current(array $state, array $room, bool $interactive, ?string $navigation, bool $private): bool
{
    return isset($state['version'], $state['interactive']) && (int) $state['version'] === (int) $room['version']
        && $state['interactive'] === $interactive && array_key_exists('navigation', $state)
        && $state['navigation'] === $navigation && ($state['private'] ?? false) === $private
        && ($state['manage_menu'] ?? false) === true;
}

function bot_dungeon_sync(string $slug, string $module='dungeon', ?string $expectedMessage=null, ?array $creationJob=null, bool &$creatingMessage=false): ?int {
    $raid=$module==='raid';
    if(!($raid?bot_raid_enabled():bot_dungeon_enabled())) return $expectedMessage === null && $creationJob === null ? null : time() + 60;
    return bot_lock(function() use($slug,$module,$raid,$expectedMessage,$creationJob,&$creatingMessage): ?int {
        $key='bot_'.$module.'_message_'.$slug;
        $state=json_decode(kv_get($key,'{}'),true)?:[];
        if ($expectedMessage !== null && (string) ($state['message'] ?? '') !== $expectedMessage) return null;
        if ($creationJob !== null && (!discord_queue_owns($creationJob) || !empty($state['message']))) return null;
        $room=room_by_slug($slug);
        if(!$room || $room['kind']!==($raid?'raid':'donjon')) {
            if(!empty($state['message'])) {
                try { discord_api('DELETE','/channels/'.$state['channel'].'/messages/'.$state['message']); }
                catch(DiscordError $e) { if($e->getCode()!==404) throw $e; }
            }
            q('DELETE FROM kv WHERE key=?',[$key]); return null;
        }
        $link = room_roster_link($room);
        $private = $link && ($link['visibility'] !== 'recruitment' || $link['roster_id'] === null);
        if ($private && empty($state['message'])) return null;
        if(!$state && $room['status']!=='active') return null;
        $interactive=bot_room_interactions_enabled($module);
        $navigation=bot_public_site_url('room.php?r='.rawurlencode($slug));
        if (bot_room_announcement_current($state, $room, $interactive, $navigation, (bool) $private)) return null;
        $channel=$state['channel']??(string)dcfg($module.'_channel_id');
        $new=empty($state['message']);
        // Le regroupement concerne les actualisations ordinaires des salles ouvertes.
        $routineUpdate = !$new && !$private && $room['status'] === 'active'
            && ($state['status'] ?? '') === 'active' && ($state['private'] ?? false) === false
            && ($state['interactive'] ?? null) === $interactive && ($state['navigation'] ?? null) === $navigation;
        $due = (int) ($state['synced_at'] ?? 0) + DISCORD_SYNC_GAP;
        if ($routineUpdate && $due > time()) return $due;
        $payload=$private ? ['flags'=>32768,'allowed_mentions'=>['parse'=>[]],'attachments'=>[], 'components'=>[['type'=>17,'accent_color'=>0xE3B866,'components'=>[['type'=>10,'content'=>'**Recrutement fermé — salle privée.**']]]]] : bot_dungeon_payload($room,$new);
        if($new) {
            $payload['nonce']=substr(hash('sha256',$module.':'.$slug),0,24); $payload['enforce_nonce']=true;
            $creatingMessage = true;
            $result=discord_api('POST','/channels/'.$channel.'/messages',$payload);
            if(empty($result['id'])) throw new DiscordError('Annonce de salle sans identifiant Discord.');
            $state=['channel'=>$channel,'message'=>$result['id']];
        } else {
            discord_api('PATCH','/channels/'.$channel.'/messages/'.$state['message'],$payload);
        }
        $state['version']=(int)$room['version'];
        $state['status']=$room['status'];
        $state['synced_at']=time();
        $state['interactive']=$interactive;
        $state['navigation']=$navigation;
        $state['private']=(bool)$private;
        $state['manage_menu']=true;
        kv_set($key,json_encode($state,JSON_THROW_ON_ERROR));
        $creatingMessage = false;
        return null;
    });
}

function bot_dungeon_queue_refresh(string $slug, string $module, array $state): void
{
    $room = room_by_slug($slug);
    if ($room && $room['kind'] === ($module === 'raid' ? 'raid' : 'donjon')) {
        $link = room_roster_link($room);
        $private = $link && ($link['visibility'] !== 'recruitment' || $link['roster_id'] === null);
        $url = bot_public_site_url('room.php?r='.rawurlencode($slug));
        if (bot_room_announcement_current($state, $room, bot_room_interactions_enabled($module), $url, $private)) return;
    }
    discord_queue_enqueue($module.':refresh:'.$state['message'], $module, 'refresh', $slug,
        coalesce:true, replaySafe:true);
}

function bot_dungeon_drain_refreshes(string $module, int $limit, ?DiscordCronModule $progress = null): void
{
    discord_queue_drain_refreshes($module, $limit, static function (array $job) use ($module): ?int {
        $messageId = substr($job['job_key'], strlen($module.':refresh:'));
        return bot_dungeon_sync($job['target'], $module, $messageId);
    }, $progress);
}

function bot_dungeon_queue_creation(string $slug, string $module): void
{
    discord_queue_enqueue($module.':publish:'.$slug, $module, 'publish', $slug, coalesce:true, replaceRunning:false);
}

function bot_dungeon_drain_creations(string $module, int $limit, ?DiscordCronModule $progress = null, ?string $slug = null): void
{
    $key = $slug === null ? null : $module.':publish:'.$slug;
    for ($i = 0; $i < $limit; $i++) {
        if ($progress && !$progress->canContinue()) return;
        $job = discord_queue_claim($module, action:'publish', key:$key);
        if (!$job) return;
        $creatingMessage = false;
        try {
            $defer = bot_dungeon_sync($job['target'], $module, creationJob:$job, creatingMessage:$creatingMessage);
            if ($defer === null) discord_queue_complete($job);
            else discord_queue_defer($job, $defer);
        } catch (Throwable $e) {
            $next = discord_queue_record_delivery_error($job, $e, $creatingMessage);
            if ($next > 0) $progress?->recordDeferred();
            else $progress?->recordFailure();
        }
    }
}

function bot_dungeon_queue(string $slug, string $module='dungeon'): void {
    $state = json_decode(kv_get('bot_'.$module.'_message_'.$slug, '{}'), true) ?: [];
    if (!empty($state['message'])) {
        // Si l'appelant est en transaction, le travail est validé avec la modification de la salle.
        discord_queue_enqueue($module.':refresh:'.$state['message'], $module, 'refresh', $slug,
            coalesce:true, replaySafe:true);
    } elseif ($module === 'raid' ? bot_raid_enabled() : bot_dungeon_enabled()) {
        bot_dungeon_queue_creation($slug, $module);
    }
    static $queued=[];
    if(isset($queued[$module][$slug])) return;
    $queued[$module][$slug]=true;
    discord_after_response(static function () use ($slug, $module): void {
        if (!($module === 'raid' ? bot_raid_enabled() : bot_dungeon_enabled())) return;
        $state = json_decode(kv_get('bot_'.$module.'_message_'.$slug, '{}'), true) ?: [];
        if (empty($state['message'])) {
            bot_dungeon_drain_creations($module, 1, slug:$slug);
            return;
        }
        bot_dungeon_drain_refreshes($module, 1);
    });
}

/** Rattrapage des annonces existantes, notamment après archivage automatique. */
function bot_dungeon_cron(string $module='dungeon', ?DiscordCronModule $progress=null): array {
    if (!($module==='raid'?bot_raid_enabled():bot_dungeon_enabled())) {
        $progress?->recordDisabled();
        return [];
    }
    $log=[];
    bot_dungeon_drain_creations($module, 2, $progress);
    bot_dungeon_drain_refreshes($module, 4, $progress);
    $prefix = 'bot_'.$module.'_message_';
    foreach (q("SELECT key,value FROM kv WHERE key LIKE ?", [$prefix.'%'])->fetchAll() as $row) {
        if ($progress && !$progress->canContinue()) break;
        $slug = substr($row['key'], strlen($prefix));
        $state = json_decode($row['value'], true) ?: [];
        try {
            if (empty($state['message'])) bot_dungeon_queue_creation($slug, $module);
            else bot_dungeon_queue_refresh($slug, $module, $state);
        } catch (Throwable $e) {
            $progress?->recordFailure();
            $log[] = $module.' : '.$e->getMessage();
            try { bot_log('Synchronisation',0,'Échec','Bot Discord','error',$module==='raid'?'raids':'dungeons'); } catch(Throwable $ignored) {}
        }
    }
    bot_dungeon_drain_creations($module, 2, $progress);
    bot_dungeon_drain_refreshes($module, 4, $progress);
    return $log;
}
