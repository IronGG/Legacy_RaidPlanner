<?php
declare(strict_types=1);

const BOT_STATUS_KINDS = ['raid'=>'Raids', 'donjon'=>'Donjons', 'abyss'=>'Abysses'];

function bot_status_settings(): array
{
    $saved = json_decode(kv_get('bot_room_status', '{}'), true);
    return (is_array($saved) ? $saved : []) + ['enabled'=>false, 'raid'=>true, 'donjon'=>false, 'abyss'=>false, 'hours'=>24];
}

function bot_status_save(array $input): void
{
    $hours = filter_var($input['status_hours'] ?? null, FILTER_VALIDATE_INT, ['options'=>['min_range'=>1,'max_range'=>8760]]);
    if ($hours === false) throw new UserError('Indique un délai entier entre 1 et 8 760 heures.');
    $settings = ['hours'=>$hours];
    foreach (['enabled', ...array_keys(BOT_STATUS_KINDS)] as $key) {
        $settings[$key] = isset($input['status_'.$key]);
    }
    tx(static function () use ($settings) {
        kv_set('bot_room_status', json_encode($settings, JSON_THROW_ON_ERROR));
        bot_status_cancel_pending($settings);
    });
}

/** Une réactivation ne doit pas réveiller des MP exclus entre-temps. */
function bot_status_cancel_pending(array $settings): void
{
    foreach (BOT_STATUS_KINDS as $kind => $label) {
        if (!empty($settings['enabled']) && !empty($settings[$kind])) continue;
        q("UPDATE discord_jobs SET state='done',updated_at=?,last_result='Notifications désactivées'
            WHERE module='room_status' AND action=? AND state='pending'", [time(), $kind]);
    }
}

function bot_status_due(array $room, array $settings, int $at): bool
{
    $start = (int)($room['starts_at'] ?? 0);
    return $room['status'] === 'active' && isset(BOT_STATUS_KINDS[$room['kind']])
        && $settings['enabled'] && $settings[$room['kind']] && $start > $at
        && $start - $at <= (int)$settings['hours'] * 3600;
}

/** L'identité et la liaison sont contrôlées à la création puis à la livraison, sans stocker le nom dans la file. */
function bot_status_target(int $id, int $memberId): ?array
{
    $cid = q('SELECT character_id FROM room_members WHERE room_id=? AND member_id=?', [$id,$memberId])->fetchColumn();
    $member = member_by_id($memberId);
    if ($cid === false || !$member || empty($member['password_hash']) || !bot_invite_linked($member)) return null;
    $c = selected_character($member, (int)$cid);
    if (!$c || empty($c['character_name'])) return null;
    $identity = [$member['discord_id'],(int)$cid,$c['aion_char_id'] ?? '',$c['character_name']];
    return ['recipient'=>(string)$member['discord_id'], 'name'=>$c['character_name'],
        'identity'=>hash('sha256',json_encode($identity, JSON_THROW_ON_ERROR))];
}

/**
 * Après l'écriture du statut, dans la transaction de salle. Seul le COMMIT rend le travail
 * visible au CRON. Une erreur de file est isolée du changement de groupe.
 */
function bot_status_changed(array $room, int $memberId, string $before): void
{
    try {
        $now = time();
        if (!bot_bot_enabled() || !bot_status_due($room, bot_status_settings(), $now)) return;
        $id = (int)$room['id'];
        $after = q('SELECT slot FROM room_members WHERE room_id=? AND member_id=?', [$id,$memberId])->fetchColumn();
        if (!in_array($after, ['main','reserve'], true) || $before === $after) return;
        $target = bot_status_target($id, $memberId);
        if (!$target) {
            discord_after_response(static fn()=>bot_status_log($id, 'Compte Discord absent, ambigu ou personnage indisponible.', 'warning'));
            return;
        }
        // La version de la salle change dans log_room, même pour deux transitions dans la même seconde.
        $key = 'status:'.$room['slug'].':'.$room['version'].':'.$memberId.':'.$after;
        $event = ['room'=>$id,'slug'=>$room['slug'],'player'=>$memberId,'identity'=>$target['identity'],
            'to'=>$after,'start'=>(int)$room['starts_at'],'changed'=>$now];
        $pdo = db();
        $pdo->exec('SAVEPOINT status_mail');
        try {
            discord_queue_enqueue($key, 'room_status', $room['kind'], json_encode($event, JSON_THROW_ON_ERROR), coalesce:true, replaceRunning:false);
            $pdo->exec('RELEASE status_mail');
        } catch (Throwable $e) {
            $pdo->exec('ROLLBACK TO status_mail');
            $pdo->exec('RELEASE status_mail');
            throw $e;
        }
    } catch (Throwable $e) {
        error_log('Legacy · file MP de statut : '.get_class($e));
        discord_after_response(static fn()=>bot_status_log((int)$room['id'], 'Échec de mise en file.', 'error'));
    }
}

function bot_status_log(int $id, string $message, string $status): void
{
    try {
        bot_log('Changement de statut', $id, $message, 'Bot Discord', $status, 'rosters');
    } catch (Throwable $e) {
        error_log('Legacy · journal MP de statut : '.get_class($e));
    }
}

function bot_status_payload(array $room, string $name, string $to, int $changed): array
{
    $main = $to === 'main';
    $start = (int)$room['starts_at'];
    $url = bot_public_site_url('room.php?r='.rawurlencode($room['slug']));
    if (!$url) throw new DiscordError('Adresse publique de Legacy absente.');
    $lines = [
        '**Activité** · '.discord_escape($room['title']),
        '**Départ** · '.date('d/m/Y à H:i T', $start),
        '**Personnage** · '.discord_escape($name),
        '**Ancien statut** · '.($main?'Réserviste':'Titulaire'),
        '**Nouveau statut** · '.($main?'Titulaire':'Réserviste'),
        '',
        $main ? 'Merci de prévoir ta présence.' : 'Tu restes disponible en cas de changement de composition.',
        '[Ouvrir la salle sur Legacy]('.$url.')',
    ];
    return ['allowed_mentions'=>['parse'=>[]], 'embeds'=>[[
        'title'=>$main?'⚔️ Tu passes titulaire !':'🛡️ Tu passes réserviste',
        'url'=>$url, 'color'=>$main?0x22C55E:0xE2B54F,
        'description'=>implode("\n",$lines),
        'footer'=>['text'=>'Legacy · Changement du '.date('d/m/Y à H:i:s T',$changed)],
    ]]];
}

function bot_status_delivery(array $job): ?array
{
    $event = json_decode($job['target'], true, flags: JSON_THROW_ON_ERROR);
    $room = room_by_slug($event['slug']);
    $settings = bot_status_settings();
    if (!$room || !bot_bot_enabled() || (int)$room['id'] !== $event['room'] || $room['kind'] !== $job['action']
        || (int)$room['starts_at'] !== $event['start'] || !bot_status_due($room,$settings,$event['changed'])
        || !bot_status_due($room,$settings,time())) return null;
    $target = bot_status_target($event['room'],$event['player']);
    if (!$target || $event['identity'] !== $target['identity']) return null;
    return [$room,$target,$event];
}

function bot_status_cron(DiscordCronModule $progress): array
{
    $report = [];
    for ($i=0; $i<12 && $progress->canContinue(); $i++) {
        $job = discord_queue_claim('room_status');
        if (!$job) break;
        $creating = false;
        $event = json_decode($job['target'], true);
        $id = (int)($event['room'] ?? 0);
        try {
            $sent = bot_lock(static function () use ($job, &$creating) {
                if (!discord_queue_owns($job)) return false;
                $context = bot_status_delivery($job);
                if (!$context) return false;
                [, $target] = $context;
                $channel = bot_dm_channel($target['recipient']);
                $fresh = bot_status_delivery($job);
                if (!$fresh || !discord_queue_owns($job)) return false;
                [$room,$target,$event] = $fresh;
                $payload = bot_status_payload($room, $target['name'], $event['to'], $event['changed']);
                $creating = true;
                bot_dm_send($channel, $job['job_key'], $payload);
                return true;
            });
            discord_queue_complete($job);
            $report[] = $sent ? 'MP de statut envoyé.' : 'Notification devenue inapplicable.';
            $action = ($event['to'] ?? null) === 'main' ? 'Passage titulaire' : 'Passage réserviste';
            bot_status_log($id, $action.' · '.end($report), $sent?'success':'warning');
        } catch (Throwable $e) {
            $next = discord_queue_record_delivery_error($job, $e, $creating);
            if ($next) $progress->recordDeferred();
            else $progress->recordFailure();
            $report[] = $next ? 'MP de statut différé.' : 'Échec du MP de statut, consulter le diagnostic.';
            bot_status_log($id, end($report), $next?'warning':'error');
            if ($e instanceof DiscordRateLimited) break;
        }
    }
    return $report ?: ['Aucun changement de statut à notifier.'];
}
