<?php
/** Convocations privées : file persistante et traitement après réponse. */
function bot_dm_channel(string $recipient): string
{
    $dm = discord_api('POST', '/users/@me/channels', ['recipient_id'=>$recipient]);
    if (empty($dm['id'])) throw new DiscordError('Salon privé non confirmé.');
    return (string)$dm['id'];
}

function bot_dm_send(string $channel, string $key, array $payload): string
{
    $path = '/channels/'.$channel.'/messages';
    $payload['nonce'] = substr(hash('sha256', $key), 0, 24);
    $payload['enforce_nonce'] = true;
    $msg = discord_api('POST', $path, $payload);
    if (empty($msg['id'])) throw new DiscordError('Message privé non confirmé.');
    return (string)$msg['id'];
}

function bot_roster_enabled(): bool {
    return bot_bot_enabled() && kv_get('bot_roster_enabled')==='1';
}
function bot_roster_queue(int $room, int $member): void {
    if (!bot_roster_enabled()) return;
    $key = 'bot_roster_dm_'.$room.'_'.$member;
    q('INSERT OR IGNORE INTO kv(key,value) VALUES(?,?)', [$key,
        json_encode(['channel'=>'','message'=>'','hash'=>'','retry'=>0,'reminded'=>false], JSON_THROW_ON_ERROR)]);
    discord_queue_enqueue('roster:'.$key, 'roster', 'convocation', $key, coalesce:true);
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
    return $r && $m && member_has_full_access($m) && $p ? [$r,$m,$p] : null;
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
function bot_roster_pending(string $key): ?array
{
    if (!preg_match('/^bot_roster_dm_(\d+)_(\d+)$/D', $key, $ids)) return null;
    $s = json_decode(kv_get($key), true);
    if (!is_array($s)) return null;
    $ctx = bot_roster_context((int) $ids[1], (int) $ids[2]);
    if (!$ctx) {
        q('DELETE FROM kv WHERE key=?', [$key]);
        return null;
    }
    [$room, $member, $presence] = $ctx;
    $recipient = (string) ($member['discord_id'] ?? '');
    if (!preg_match('/^\d{17,20}$/D', $recipient) || empty($member['password_hash'])
        || (int) q('SELECT COUNT(*) FROM members WHERE discord_id=?', [$recipient])->fetchColumn() !== 1
        || (!empty($s['recipient']) && $s['recipient'] !== $recipient)) return null;
    $active = $room['status'] === 'active' && (int) $room['starts_at'] > time() && !empty($presence['enrolled']);
    if (!$active && empty($s['message'])) {
        q('DELETE FROM kv WHERE key=?', [$key]);
        return null;
    }
    $payload = bot_roster_payload($room, $member, $presence);
    $hash = hash('sha256', json_encode($payload));
    $remind = $active && !empty($s['message']) && empty($s['reminded']) && $presence['status'] === 'pending'
        && kv_get('bot_roster_reminder') === '1' && (int) $room['starts_at'] - time() <= 86400;
    if ($hash === ($s['hash'] ?? '') && !$remind) return null;
    if (!empty($s['message']) && $active && !$remind && kv_get('bot_roster_updates', '1') !== '1' && ($s['presence'] ?? '') === $presence['status']) return null;
    if (!$active && $room['status'] === 'cancelled' && kv_get('bot_roster_cancel', '1') !== '1') return null;
    return [$s,$room,$presence,$recipient,$payload,$hash,$remind];
}

function bot_roster_deliver(array $job): ?string
{
    return bot_lock(static function () use ($job): ?string {
        if (!discord_queue_owns($job)) return null;
        if (!bot_roster_enabled()) {
            discord_queue_defer($job, time()+60, 'Module désactivé');
            return null;
        }
        $key = $job['target'];
        $pending = bot_roster_pending($key);
        if (!$pending) {
            discord_queue_complete($job);
            return null;
        }
        [$s,$room,$presence,$recipient,$payload,$hash,$remind] = $pending;
        if (($s['retry'] ?? 0) > time()) {
            discord_queue_defer($job, (int) $s['retry']);
            return null;
        }
        $creatingMessage = false;
        try {
            if (empty($s['channel'])) {
                $s['channel'] = bot_dm_channel($recipient);
                $s['recipient'] = $recipient;
                kv_set($key, json_encode($s, JSON_THROW_ON_ERROR));
            }
            $path = '/channels/'.$s['channel'].'/messages';
            if (empty($s['message'])) {
                $creatingMessage = true;
                $s['message'] = bot_dm_send($s['channel'], $key, $payload);
            } elseif (($s['hash'] ?? '') !== $hash) {
                discord_api('PATCH', $path.'/'.$s['message'], $payload);
            }
            $s['hash'] = $hash;
            $s['presence'] = $presence['status'];
            kv_set($key, json_encode($s, JSON_THROW_ON_ERROR));
            $creatingMessage = false;
            if ($remind) {
                $creatingMessage = true;
                $msg = discord_api('POST', $path, [
                    'content'=>'Rappel : merci de confirmer ta participation à la sortie de ton roster.',
                    'allowed_mentions'=>['parse'=>[]],
                    'nonce'=>substr(hash('sha256', 'reminder'.$key), 0, 24),
                    'enforce_nonce'=>true,
                ]);
                if (empty($msg['id'])) throw new DiscordError('Rappel non confirmé.');
                $s['reminded'] = true;
            }
            unset($s['error']);
            $s['retry'] = 0;
            tx(static function () use ($key,$s,$job): void {
                kv_set($key, json_encode($s, JSON_THROW_ON_ERROR));
                discord_queue_complete($job);
            });
        } catch (Throwable $e) {
            $s['retry'] = discord_queue_record_delivery_error($job, $e, $creatingMessage);
            $s['error'] = $e instanceof DiscordError ? discord_queue_error_label($e) : 'Erreur technique';
            kv_set($key, json_encode($s, JSON_THROW_ON_ERROR));
            try { bot_log('Convocation roster', (int) $room['id'], 'Échec', 'Bot Discord', 'error', 'rosters', true); }
            catch (Throwable $ignored) {}
            throw $e;
        }
        try { bot_log('Convocation roster', (int) $room['id'], 'Synchronisation effectuée.', 'Bot Discord', 'success', 'rosters', true); }
        catch (Throwable $ignored) {}
        return 'Convocation roster '.$room['id'].' : OK';
    });
}

function bot_roster_cron(?DiscordCronModule $progress = null, bool $retryFailed = false): array
{
    if (!bot_roster_enabled()) {
        $progress?->recordDisabled();
        return ['Convocations : module ou bot désactivé.'];
    }
    if (empty(discord_secrets()['bot_token'])) {
        $progress?->recordFailure();
        return ['Convocations : jeton absent.'];
    }
    kv_set('bot_roster_last_run', (string) time());
    if ($retryFailed) discord_queue_restart_failures('roster', 'convocation');
    $log = bot_roster_drain(3, $progress);

    foreach (q("SELECT key FROM kv WHERE key GLOB 'bot_roster_dm_[0-9]*' ORDER BY key")->fetchAll(PDO::FETCH_COLUMN) as $key) {
        if ($progress && !$progress->canContinue()) break;
        $pending = bot_roster_pending($key);
        if (!$pending) continue;
        discord_queue_enqueue('roster:'.$key, 'roster', 'convocation', $key, (int) ($pending[0]['retry'] ?? 0), coalesce:true);
    }

    return array_merge($log, bot_roster_drain(2, $progress)) ?: ['Convocations : aucun envoi effectué.'];
}

function bot_roster_drain(int $limit, ?DiscordCronModule $progress): array
{
    $log = [];
    for ($i=0; $i<$limit; $i++) {
        if ($progress && !$progress->canContinue()) break;
        $job = discord_queue_claim('roster', action:'convocation');
        if (!$job) break;
        try {
            if ($result = bot_roster_deliver($job)) $log[] = $result;
        } catch (DiscordRateLimited $e) {
            if ($e->requestSent && $job['attempts'] >= DISCORD_QUEUE_MAX_ATTEMPTS) $progress?->recordFailure();
            else $progress?->recordDeferred();
            $log[] = 'Convocation roster différée par Discord.';
        } catch (Throwable $e) {
            $progress?->recordFailure();
            $log[] = 'Convocation roster : échec ou envoi à vérifier dans le diagnostic.';
        }
    }
    return $log;
}

function bot_roster_interaction(array $in,string $custom): array {
    if (!empty($in['guild_id']) || !preg_match('/^sielroster:(\d+):(\d+):(present|uncertain|absent)$/D',$custom,$a)) throw new BotInteractionRefusal('Convocation indisponible', 'Convocation indisponible.');
    $iid = bot_interaction_id($in);
    [$r,$m,$p] = bot_roster_interaction_context($in, (int) $a[1], (int) $a[2]);
    $guard = static function () use ($in, $a, $iid, &$r, &$m, &$p): void {
        [$r,$m,$p] = bot_roster_interaction_context($in, (int) $a[1], (int) $a[2]);
        if (!discord_reserve_interaction($iid)) throw new BotInteractionRefusal('Réponse déjà traitée', 'Cette réponse a déjà été traitée.');
    };
    room_set_presence($r['slug'],$m,$a[3],$guard);
    $p['status']=$a[3];
    return ['type'=>7,'data'=>bot_roster_payload($r,$m,$p)];
}

function bot_roster_interaction_context(array $in, int $roomId, int $memberId): array
{
    if (!bot_roster_enabled() || (string) ($in['application_id'] ?? '') !== (string) dcfg('application_id')) {
        throw new BotInteractionRefusal('Convocation indisponible', 'Convocation indisponible.');
    }
    $ctx = bot_roster_context($roomId, $memberId);
    if (!$ctx) throw new BotInteractionRefusal('Sortie indisponible', 'Sortie indisponible.');
    [$r,$m,$p] = $ctx;
    $did = (string) ($in['user']['id'] ?? '');
    $s=json_decode(kv_get('bot_roster_dm_'.$roomId.'_'.$memberId),true);
    if (!preg_match('/^\d{17,20}$/D',$did)||$did!==(string)$m['discord_id']||empty($m['password_hash'])||!is_array($s)||($s['recipient']??'')!==$did||($s['channel']??'')!==(string)($in['channel_id']??'')||empty($s['message'])||$s['message']!==(string)($in['message']['id']??'')||(int)q('SELECT COUNT(*) FROM members WHERE discord_id=?',[$did])->fetchColumn()!==1||$r['status']!=='active'||(int)$r['starts_at']<=time()||empty($p['enrolled'])) throw new BotInteractionRefusal('Convocation expirée ou non autorisée', 'Convocation expirée ou non autorisée.');
    return $ctx;
}
