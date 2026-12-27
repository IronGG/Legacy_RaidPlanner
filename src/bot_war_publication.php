<?php
declare(strict_types=1);

function bot_war_publication_due(int $startsAt): int
{
    $timezone = new DateTimeZone(cfg('timezone'));
    [$hour, $minute] = explode(':', (string) (dcfg('post_time') ?: '18:00'), 2);
    return (new DateTimeImmutable('@'.$startsAt))->setTimezone($timezone)
        ->modify('-2 days')->setTime((int) $hour, (int) $minute)->getTimestamp();
}

function bot_war_publication_key(int $warId): string
{
    return 'war:publish:'.$warId;
}

function bot_war_publication_state(int $warId): string
{
    return (string) q('SELECT state FROM discord_jobs WHERE job_key=?', [bot_war_publication_key($warId)])->fetchColumn();
}

function bot_war_enqueue_publication(int $warId): void
{
    discord_queue_enqueue(bot_war_publication_key($warId), 'war', 'publish', (string) $warId);
}

/** À appeler avec le verrou bot, après confirmation d'un envoi ou d'un rapprochement. */
function bot_war_save_announcement(array $war, string $channel, string $message, string $mention, ?array $job): void
{
    $id = (int) $war['id'];
    tx(function () use ($war, $channel, $message, $mention, $job, $id): void {
        q('UPDATE wars SET discord_channel_id=?,discord_message_id=?,discord_dirty=CASE WHEN version=? AND ?=0 THEN 0 ELSE 1 END,
            discord_synced_at=?,discord_error=NULL WHERE id=?', [$channel,$message,$war['version'],$job===null,time(),$id]);
        kv_set('bot_war_ping_'.$id, $mention);
        kv_set('bot_suppressed_'.$id, '');
        q('DELETE FROM kv WHERE key=?', ['bot_war_dispatch_'.$id]);
        $completed = $job !== null ? discord_queue_complete($job) : q(
            "UPDATE discord_jobs SET state='done',updated_at=?,last_result=NULL WHERE job_key=? AND state='uncertain'",
            [time(),bot_war_publication_key($id)]
        )->rowCount() === 1;
        if (!$completed) throw new DiscordError('La réservation a changé. Vérifie le salon avant de republier.');
    });
}

function bot_war_log_publication(int $id, array $message, string $mention, bool $automatic): void
{
    try {
        if ($automatic) bot_log('Publication automatique', $id, 'OK');
        if ($mention !== '' && $message) bot_log('Mention annonce', $id, bot_mention_result($message, $mention));
    } catch (Throwable $e) {
        error_log('Legacy Discord · journal de publication War · '.get_class($e));
    }
}

/** Envoi commun aux boutons manuels et au planificateur. Le verrou bot est déjà acquis. */
function bot_war_deliver_announcement(array $war, array $job, bool $ping, bool $automatic): string
{
    $id = (int) $war['id'];
    if (!discord_queue_owns($job)) {
        throw new DiscordError('La réservation de l’annonce a expiré. Réessaie après vérification.');
    }

    $requestStarted = false;
    try {
        $channel = (string) dcfg('war_channel_id');
        if (!preg_match('/^\d{17,20}$/D', $channel)) throw new DiscordError('Le salon Discord des Wars est invalide.');
        kv_set('bot_war_ping_'.$id, '');
        $payload = discord_war_message($war);
        unset($payload['content'], $payload['embeds']);
        [$mention, $allowed] = $ping ? bot_war_mention() : ['', ['parse'=>[]]];
        if ($mention !== '') {
            array_unshift($payload['components'], ['type'=>10, 'content'=>$mention]);
            $payload['allowed_mentions'] = $allowed;
        }
        $payload['nonce'] = substr(hash('sha256', $job['job_key'].':'.$job['revision']), 0, 24);
        $payload['enforce_nonce'] = true;
        kv_set('bot_war_dispatch_'.$id, json_encode([
            'channel' => $channel, 'mention' => $mention, 'at' => time(), 'automatic' => $automatic,
        ], JSON_THROW_ON_ERROR));
        $requestStarted = true;
        $message = discord_api('POST', '/channels/'.$channel.'/messages', $payload);
        if (empty($message['id'])) throw new DiscordError('Discord n’a pas confirmé le message.');
        bot_war_save_announcement($war, $channel, (string) $message['id'], $mention, $job);
    } catch (Throwable $e) {
        discord_queue_record_delivery_error($job, $e, $requestStarted);
        if (bot_war_publication_state($id) === 'uncertain') {
            q('UPDATE wars SET discord_error=? WHERE id=?',
                ['Envoi à vérifier dans le salon Discord avant toute republication.', $id]);
        }
        throw $e;
    }

    bot_war_log_publication($id, $message, $mention, $automatic);
    return 'Annonce publiée.';
}

function bot_war_message_has_buttons(array $components, int $warId): bool
{
    foreach ($components as $component) {
        if (!is_array($component)) continue;
        if (str_starts_with((string) ($component['custom_id'] ?? ''), 'bot:war:'.$warId.':status:')) return true;
        if (bot_war_message_has_buttons((array) ($component['components'] ?? []), $warId)) return true;
    }
    return false;
}

/** Rattache une annonce reconnue dans le salon d'origine. Une absence dans l'historique reste incertaine. */
function bot_war_reconcile_publication(array $war): bool
{
    $id = (int) $war['id'];
    $dispatch = json_decode(kv_get('bot_war_dispatch_'.$id), true);
    if (!is_array($dispatch) || empty($dispatch['channel']) || empty($dispatch['at'])) return false;
    $channel = (string) $dispatch['channel'];
    $bot = discord_api('GET', '/users/@me');
    if (empty($bot['id'])) throw new DiscordError('Identité du bot indisponible pour vérifier l’annonce.');
    $messages = discord_api('GET', '/channels/'.$channel.'/messages?limit=100');
    $matches = array_values(array_filter($messages, static function (array $message) use ($bot, $dispatch, $id): bool {
        return !empty($message['id']) && ($message['author']['id'] ?? null) === $bot['id']
            && strtotime((string) ($message['timestamp'] ?? '')) >= (int) $dispatch['at'] - 1
            && bot_war_message_has_buttons((array) ($message['components'] ?? []), $id);
    }));
    if (count($matches) > 1) throw new DiscordError('Plusieurs annonces correspondent dans Discord. Vérifie le salon avant de continuer.');
    if (!$matches) return false;

    bot_war_save_announcement($war, $channel, (string) $matches[0]['id'], (string) ($dispatch['mention'] ?? ''), null);
    bot_war_log_publication($id, $matches[0], (string) ($dispatch['mention'] ?? ''), !empty($dispatch['automatic']));
    return true;
}

function bot_war_publish_manual(array $war, bool $ping, bool $confirmRetry): string
{
    $id = (int) $war['id'];
    $key = bot_war_publication_key($id);
    bot_war_enqueue_publication($id);
    $job = discord_queue_claim('war', action:'publish', key:$key, ignoreSchedule:true);
    if ($job === null) {
        $state = bot_war_publication_state($id);
        if ($state === 'uncertain') {
            if (bot_war_reconcile_publication($war)) return 'Annonce existante retrouvée et rattachée.';
            if (!$confirmRetry) {
                throw new DiscordError('Envoi à vérifier dans Discord. Si tu as confirmé son absence, utilise l’option de nouvelle publication dans l’administration du bot.');
            }
        }
        if (in_array($state, ['done', 'failed', 'uncertain'], true)) {
            q("UPDATE discord_jobs SET state='pending',available_at=?,attempts=0,revision=revision+1,updated_at=?,enqueued_at=?,last_result=NULL
                WHERE job_key=? AND state=?", [time(),time(),time(),$key,$state]);
            $job = discord_queue_claim('war', action:'publish', key:$key, ignoreSchedule:true);
        }
        if ($job === null) throw new DiscordError('Une publication est en cours ou attend sa prochaine tentative.');
    }
    return bot_war_deliver_announcement($war, $job, $ping, false);
}

function bot_war_publication_cron(int $now, DiscordCronModule $progress): array
{
    $wars = q('SELECT id,starts_at FROM wars WHERE starts_at>? AND cancelled=0 AND COALESCE(discord_message_id,\'\')=\'\' ORDER BY starts_at', [$now])->fetchAll();
    foreach ($wars as $war) {
        if (!$progress->canContinue()) break;
        if (bot_war_publication_due((int) $war['starts_at']) <= $now && kv_get('bot_suppressed_'.$war['id']) === '') {
            bot_war_enqueue_publication((int) $war['id']);
        }
    }

    $log = [];
    for ($i = 0; $i < 4 && $progress->canContinue(); $i++) {
        $job = discord_queue_claim('war', action:'publish');
        if (!$job) break;
        $id = (int) $job['target'];
        try {
            $result = bot_lock(static function () use ($job, $id): ?string {
                $war = war_by_id($id);
                if (!$war || $war['cancelled'] || $war['starts_at'] <= time()) {
                    // Conserve la possibilité de publier une War future si son annulation est levée.
                    if ($war && $war['cancelled'] && $war['starts_at'] > time()) discord_queue_defer($job, time()+60);
                    else discord_queue_complete($job);
                    return null;
                }
                if ($war['discord_message_id']) {
                    discord_queue_complete($job);
                    return null;
                }
                if (!discord_enabled() || kv_get('bot_suppressed_'.$id) !== '') {
                    discord_queue_defer($job, time()+60);
                    return null;
                }
                $due = bot_war_publication_due((int) $war['starts_at']);
                if ($due > time()) {
                    discord_queue_defer($job, $due);
                    return null;
                }
                return bot_war_deliver_announcement($war, $job, true, true);
            });
            if ($result !== null) $log[] = 'War '.$id.' : '.$result;
        } catch (DiscordRateLimited $e) {
            if (bot_war_publication_state($id) === 'failed') $progress->recordFailure();
            else $progress->recordDeferred();
            $log[] = 'War '.$id.' : publication différée par Discord.';
        } catch (Throwable $e) {
            $progress->recordFailure();
            $state = bot_war_publication_state($id);
            $log[] = 'War '.$id.($state === 'uncertain' ? ' : envoi à vérifier dans Discord.' : ' : échec de publication.');
            error_log('Legacy Discord · publication War · '.get_class($e));
        }
    }
    return $log;
}
