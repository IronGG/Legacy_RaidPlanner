<?php
declare(strict_types=1);

const BOT_INVITE_OPTIONS = [
    'enabled'=>'Activer les notifications privées des invitations',
    'raid'=>'Raids', 'donjon'=>'Donjons', 'abyss'=>'Abysses',
];

function bot_invite_enabled(string $kind): bool
{
    return isset(BOT_INVITE_OPTIONS[$kind]) && $kind !== 'enabled' && bot_bot_enabled()
        && kv_get('bot_invite_enabled') === '1' && kv_get('bot_invite_'.$kind) === '1';
}

function bot_invite_save(array $input): void
{
    tx(function () use ($input) {
        foreach (array_keys(BOT_INVITE_OPTIONS) as $key) {
            kv_set('bot_invite_'.$key, isset($input['invite_'.$key]) ? '1' : '0');
        }
        foreach (room_all_holds() as $items) foreach ($items as $hold) {
            if (isset($hold['member']) && !bot_invite_enabled($hold['kind'])) {
                bot_invite_delivery_failed($hold, 'notifications désactivées');
            }
        }
    });
}

/** Un incident Discord ne décide jamais de la disponibilité de la place. Appel sous tx(). */
function bot_invite_delivery_failed(array $h, string $reason): void
{
    $key = room_hold_key($h['room'], $h['position']);
    $current = room_hold_read($h['room'], $h['position']);
    if (!$current || $current['token'] !== $h['token'] || isset($current['delivery'])) return;
    $current['delivery'] = 'MP indisponible · '.$reason;
    kv_set($key, json_encode($current, JSON_THROW_ON_ERROR));
    log_room(db(), $h['room'], 'Place '.($h['position']+1).' · notification Discord indisponible · '.$reason.' · invitation maintenue sur Legacy.');
}

function bot_invite_linked(array $member): bool
{
    $id = (string)($member['discord_id'] ?? '');
    return member_has_full_access($member) && preg_match('/^\d{17,20}$/D', $id)
        && (int)q('SELECT COUNT(*) FROM members WHERE discord_id=?', [$id])->fetchColumn() === 1;
}

function bot_invite_room(int $id): ?array
{
    return q('SELECT r.*, m.pseudo AS leader_pseudo FROM rooms r LEFT JOIN members m ON m.id=r.leader_id WHERE r.id=?', [$id])->fetch() ?: null;
}

function bot_invite_payload(array $r, array $h, string $result = ''): array
{
    $pos = $h['position'] + 1;
    $date = $r['starts_at'] ? '<t:'.(int)$r['starts_at'].':F>' : 'Dès que possible';
    $activity = BOT_INVITE_OPTIONS[$h['kind']];
    $lines = [discord_escape($r['title']), "$activity · $date", 'Responsable : '.discord_escape($r['leader_pseudo'] ?? '—'),
        'Personnage : '.discord_escape($h['name']), 'Place '.$pos.' · '.discord_escape($h['assigned'])];
    if ($r['kind'] === 'raid' && !empty($r['raid_id'])) {
        $catalog = room_raid_catalog((int)$r['raid_id']);
        if ($catalog) {
            $mode = room_raid_modes($catalog)[$r['difficulty_id'] ?? ''] ?? '';
            $lines[] = 'Raid : '.discord_escape(trim($catalog['name'].' '.$mode));
        }
    } elseif (!empty($r['dungeon_instance']) || !empty($r['dungeon_name'])) {
        $lines[] = 'Donjon : '.discord_escape(trim(($r['dungeon_name'] ?? '').' '.($r['dungeon_instance'] ?? '').' '.($r['dungeon_difficulty'] ?? '')));
    } elseif ($r['kind'] === 'abyss') {
        $names = q('SELECT activity_name FROM room_abyss_activities WHERE room_id=?', [$r['id']])->fetchAll(PDO::FETCH_COLUMN);
        if ($names) $lines[] = 'Activités : '.discord_escape(mb_substr(implode(', ', $names),0,1000));
    }
    if ($result !== '') $lines[] = '**'.$result.'**';
    $buttons = [];
    if ($result === '') {
        $prefix = 'roomdm:'.$h['room'].':'.$h['position'].':'.$h['token'].':';
        foreach (['yes'=>[3,'Accepter'], 'no'=>[4,'Refuser']] as $choice => [$style,$label]) {
            $buttons[] = ['type'=>2,'style'=>$style,'label'=>$label,'custom_id'=>$prefix.$choice];
        }
    }
    $url = bot_public_site_url('room.php?r='.rawurlencode($r['slug']));
    if ($url) $buttons[] = ['type'=>2,'style'=>5,'label'=>'Voir la salle','url'=>$url];
    return ['content'=>'','allowed_mentions'=>['parse'=>[]], 'components'=>$buttons ? [['type'=>1,'components'=>$buttons]] : [],
        'embeds'=>[['title'=>'Invitation individuelle · Legacy', 'color'=>0xA855F7,'description'=>mb_substr(implode("\n",$lines),0,4000)]]];
}

function bot_invite_schedule(): void
{
    static $scheduled = false;
    if ($scheduled) return;
    $scheduled = true;
    discord_after_response(static fn()=>bot_invite_drain(4));
}

function bot_invite_queue(string $key, array $hold): bool
{
    $reason = null;
    if (!bot_invite_enabled($hold['kind'])) $reason = 'notifications désactivées';
    elseif (!bot_invite_linked(member_by_id($hold['member']))) $reason = 'compte Discord non lié ou ambigu';
    elseif (empty(discord_secrets()['bot_token']) || !dcfg('application_id') || !dcfg('public_key')) $reason = 'configuration Discord incomplète';
    if ($reason !== null) {
        $hold['delivery'] = 'Legacy uniquement · '.$reason;
        kv_set($key, json_encode($hold, JSON_THROW_ON_ERROR));
        return false;
    }
    discord_queue_enqueue('invite:'.$hold['token'], 'invite', 'send', $key, coalesce:true);
    bot_invite_schedule();
    return true;
}

/** Annulation côté site : la place est déjà libérée même si Discord retarde le PATCH. */
function bot_invite_close_dm(array $h, string $reason = ''): void
{
    $state = str_starts_with($reason, 'Invitation acceptée') ? 'yes' : (str_starts_with($reason,'Invitation refusée') ? 'no' : 'closed');
    $target = $h['channel'].':'.$h['message'].':'.$state;
    discord_queue_enqueue('close:'.$target, 'invite', 'close', $target, coalesce:true, replaySafe:true);
    bot_invite_schedule();
}

function bot_invite_recipient(array $h): array
{
    $member = room_invitee($h['member']);
    if (!bot_invite_linked($member) || (string)$member['discord_id'] !== $h['recipient']) throw new RoomError('Compte Discord modifié.');
    return $member;
}

/** Le réseau reste hors de la transaction. Un envoi ambigu ne doit jamais recréer un MP. */
function bot_invite_send(array $job): void
{
    $key = $job['target'];
    $h = json_decode(kv_get($key, 'null'), true, flags: JSON_THROW_ON_ERROR);
    if (!$h || $job['job_key'] !== 'invite:'.$h['token'] || isset($h['message']) || isset($h['delivery'])) return;
    $r = bot_invite_room($h['room']);
    if (!$r || $r['status'] !== 'active' || !bot_invite_enabled($r['kind']) || time()-$h['created'] >= 180) {
        tx(fn()=>bot_invite_delivery_failed($h, 'notification expirée ou désactivée'));
        return;
    }
    bot_invite_recipient($h);
    room_invited_character($h);
    $h['channel'] = bot_dm_channel($h['recipient']);
    if (!discord_queue_owns($job) || (room_hold_read($h['room'],$h['position'])['token'] ?? '') !== $h['token']) return;
    $h['message'] = bot_dm_send($h['channel'], $job['job_key'], bot_invite_payload($r, $h));
    tx(function () use ($key, $h, $job, $r) {
        if (!discord_queue_owns($job) || (room_hold_read($h['room'],$h['position'])['token'] ?? '') !== $h['token']) {
            bot_invite_close_dm($h);
            return;
        }
        if (!bot_invite_enabled($r['kind']) || isset(room_hold_read($h['room'],$h['position'])['delivery'])) {
            bot_invite_close_dm($h);
            return;
        }
        kv_set($key, json_encode($h, JSON_THROW_ON_ERROR));
        log_room(db(), $h['room'], 'Place '.($h['position']+1).' · invitation envoyée en MP, en attente de confirmation.');
        $when = (int)$r['starts_at'] - 86400;
        if ($when > time() && kv_get('bot_roster_reminder') === '1') {
            discord_queue_enqueue('remind:'.$h['token'], 'invite', 'remind', $key, $when, coalesce:true);
        }
    });
}

function bot_invite_drain(int $limit, ?DiscordCronModule $progress = null): array
{
    $lines = [];
    for ($i=0; bot_bot_enabled() && $i<$limit && (!$progress || $progress->canContinue()); $i++) {
        $job = discord_queue_claim('invite');
        if (!$job) break;
        try {
            bot_lock(function () use ($job) {
                if (!discord_queue_owns($job)) return;
                if ($job['action'] === 'send') {
                    bot_invite_send($job);
                } elseif ($job['action'] === 'close' && bot_bot_enabled()) {
                    if (!preg_match('/^(\d{17,20}):(\d{17,20}):(yes|no|closed)$/D', $job['target'], $ids)) throw new DiscordError('MP invalide.');
                    $label = match ($ids[3]) {
                        'yes'=>'Invitation acceptée · inscription confirmée sur Legacy.',
                        'no'=>'Invitation refusée sur Legacy.',
                        default=>'Invitation annulée ou expirée.'
                    };
                    discord_api('PATCH', '/channels/'.$ids[1].'/messages/'.$ids[2],
                        ['content'=>$label,'embeds'=>[], 'components'=>[], 'allowed_mentions'=>['parse'=>[]]]);
                } elseif ($job['action'] === 'remind' && kv_get('bot_roster_reminder') === '1') {
                    $h = json_decode(kv_get($job['target'], 'null'), true);
                    if ($h && !isset($h['delivery']) && $job['job_key'] === 'remind:'.$h['token'] && bot_invite_enabled($h['kind'])) {
                        $room = q("SELECT * FROM rooms WHERE id=? AND status='active' AND starts_at>?", [$h['room'],time()])->fetch();
                        if ($room) {
                            bot_invite_recipient($h);
                            bot_dm_send($h['channel'], $job['job_key'], ['content'=>'Rappel : une invitation attend ta réponse pour '.discord_escape($room['title']).'.','allowed_mentions'=>['parse'=>[]]]);
                        }
                    }
                }
                discord_queue_complete($job);
            });
            $lines[] = 'Invitation privée traitée.';
        } catch (Throwable $e) {
            if ($job['action'] === 'send') {
                tx(function () use ($job, $e) {
                    if (!discord_queue_owns($job)) return;
                    $h = json_decode(kv_get($job['target'], 'null'), true);
                    $label = $e instanceof DiscordRateLimited ? 'Discord limité (429)' : 'vérifier le compte lié et les MP Discord';
                    if ($h && $job['job_key'] === 'invite:'.$h['token'] && !isset($h['message'])) {
                        bot_invite_delivery_failed($h, $label);
                    }
                    discord_queue_complete($job);
                });
            } else {
                discord_queue_record_delivery_error($job, $e, $job['action'] === 'remind');
            }
            $progress?->recordFailure();
            $lines[] = 'Invitation privée : échec Discord, voir journal de salle.';
        }
    }
    return $lines;
}

function bot_invite_cron(DiscordCronModule $progress): array
{
    room_cleanup_holds();
    if (!bot_bot_enabled()) {
        $progress->recordDisabled();
        return ['Invitations désactivées.'];
    }
    return bot_invite_drain(5, $progress) ?: ['Aucune invitation à traiter.'];
}

/** Le jeton, l'identité et le message sont revérifiés dans la transaction de room_join. */
function bot_invite_context(array $in, int $id, int $pos, string $token): array
{
    $h = room_hold_read($id, $pos);
    $r = bot_invite_room($id);
    if (!$h || isset($h['delivery']) || !isset($h['message']) || !hash_equals($h['token'], $token) || !$r || $r['status'] !== 'active'
        || !bot_invite_enabled($r['kind']) || $r['kind'] !== $h['kind']
        || (string)dcfg('application_id') === '' || (string)($in['application_id'] ?? '') !== (string)dcfg('application_id')
        || ($in['user']['id'] ?? '') !== $h['recipient'] || ($in['channel_id'] ?? '') !== $h['channel']
        || ($in['message']['id'] ?? '') !== $h['message']) {
        throw new BotInteractionRefusal('Invitation invalide', 'Invitation déjà traitée, annulée ou indisponible.');
    }
    try {
        $member = room_invitee($h['member']);
        if ((string)($member['discord_id'] ?? '') !== $h['recipient'] || !bot_invite_linked($member)) {
            throw new RoomError('Compte modifié.');
        }
    } catch (RoomError $e) {
        throw new BotInteractionRefusal('Compte Discord modifié', 'Réponds depuis ton compte Legacy.');
    }
    return [$r, $h];
}

function bot_invite_interaction(array $in, string $custom): array
{
    if (!empty($in['guild_id']) || !preg_match('/^roomdm:(\d+):(\d+):([a-f0-9]{24}):(yes|no)$/D', $custom, $a)) {
        throw new BotInteractionRefusal('Invitation invalide', 'Invitation privée indisponible.');
    }
    $iid = bot_interaction_id($in);
    $args = [$in, (int)$a[1], (int)$a[2], $a[3]];
    [$room, $h] = bot_invite_context(...$args);
    $answer = $a[4] === 'yes';
    $result = room_answer_invite($room, $h, $answer, static function () use ($args, $iid) {
        bot_invite_context(...$args);
        if (!discord_reserve_interaction($iid)) throw new BotInteractionRefusal('Réponse déjà traitée', 'Réponse déjà traitée.');
    });
    return ['type'=>7,'data'=>bot_invite_payload($room, $h, $result)];
}
