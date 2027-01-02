<?php
declare(strict_types=1);

const BOT_REGISTRATION_MODULE = 'Comptes Legacy';
const BOT_REGISTRATION_QUEUE = 'registrations';

function bot_registration_settings(): array
{
    $saved = json_decode(kv_get('bot_registration_settings'), true);
    return array_replace(['enabled'=>false, 'deletions'=>false, 'guild'=>'', 'channel'=>'', 'deletion_channel'=>'', 'role'=>'', 'generation'=>''], is_array($saved) ? $saved : []);
}

function bot_registration_enabled(bool $deletion = false): bool
{
    $settings = bot_registration_settings();
    return bot_bot_enabled() && !empty($settings[$deletion ? 'deletions' : 'enabled']) && $settings['guild'] === (string) dcfg('guild_id')
        && bot_daeva_id($settings[$deletion ? 'deletion_channel' : 'channel']) && ($deletion || $settings['generation'] !== '');
}

function bot_deletion_destination(array $settings): array
{
    $settings['channel'] = $settings['deletion_channel'];
    $settings['role'] = '';
    return $settings;
}

function bot_registration_cancel(): void
{
    q("UPDATE discord_jobs SET state='done',updated_at=?,last_result='Accueil annulé'
        WHERE module=? AND state IN ('pending','failed')", [time(),BOT_REGISTRATION_QUEUE]);
}

function bot_registration_key(array $member, array $settings): string
{
    return 'signup:' . $settings['generation'] . ':' . $member['id'] . ':' . $member['created_at'];
}

/** Point d’entrée unique après le COMMIT du formulaire public. Aucun appel réseau. */
function bot_registration_enqueue(?array $member): void
{
    try {
        if (!$member || !bot_registration_enabled()) return;
        $settings = bot_registration_settings();
        $added = discord_queue_enqueue(bot_registration_key($member, $settings), BOT_REGISTRATION_QUEUE, 'signup', (string) $member['id']);
    } catch (Throwable $e) {
        bot_registration_log('signup_queue', 'Erreur de mise en file.', 'Legacy', 'error');
        return;
    }
    if ($added) bot_registration_log('signup_queued', 'Inscription en attente du planificateur.', 'Legacy');
}

function bot_registration_log(string $action, string $message, string $actor, string $status = 'success'): void
{
    try {
        bot_log($action, 0, $message, $actor, $status, BOT_REGISTRATION_QUEUE);
    } catch (Throwable) {
        error_log('Legacy · journal des inscriptions Discord indisponible · ' . $action);
    }
}

// Le refus de lecture à @everyone est nécessaire. Seule la direction connaît la liste des rôles officiers.
function bot_registration_channel(array $settings): void
{
    $guild = (string) dcfg('guild_id');
    $channel = $settings['channel'];
    $role = $settings['role'];
    if (!bot_daeva_id($guild) || $settings['guild'] !== $guild || !bot_daeva_id($channel)
        || ($role !== '' && (!bot_daeva_id($role) || $role === $guild))) {
        throw new UserError('Vérifie le serveur, le salon privé et le rôle de notification.');
    }
    if (!bot_bot_enabled() || empty(discord_secrets()['bot_token'])) throw new UserError('Active Bunny et configure son jeton.');
    $room = discord_api('GET', '/channels/' . $channel);
    if (($room['id'] ?? '') !== $channel || ($room['guild_id'] ?? '') !== $guild || !in_array($room['type'] ?? null, [0,5], true)) {
        throw new UserError('Choisis un salon textuel du serveur configuré.');
    }
    $hidden = false;
    foreach ($room['permission_overwrites'] ?? [] as $rule) {
        if (($rule['id'] ?? '') !== $guild || ($rule['type'] ?? null) !== 0) continue;
        $hidden = ((int) ($rule['deny'] ?? 0) & 1024) !== 0 && ((int) ($rule['allow'] ?? 0) & 1024) === 0;
    }
    if (!$hidden) throw new UserError('Le salon doit explicitement refuser « Voir le salon » à @everyone.');
    if ($role !== '') {
        $roles = discord_api('GET', '/guilds/' . $guild . '/roles');
        if (!in_array($role, array_column($roles,'id'), true)) throw new UserError('Le rôle sélectionné est introuvable.');
    }
}

function bot_registration_text(string $text): string
{
    $plain = preg_replace('/[\p{Cc}\p{Cf}]+/u', ' ', $text) ?? '';
    return trim($plain) === '' ? 'Non renseigné' : discord_escape(mb_substr(trim($plain), 0, 100));
}

function bot_deletion_payload(string $target, string $actor, int $at): array
{
    return [
        'allowed_mentions' => ['parse'=>[]],
        'embeds' => [[
            'title' => '🗑️ Compte Legacy supprimé',
            'color' => 0xD5B971,
            'fields' => [
                ['name'=>'Compte supprimé', 'value'=>bot_registration_text($target)],
                ['name'=>'Supprimé par', 'value'=>bot_registration_text($actor)],
                ['name'=>'Suppression', 'value'=>'<t:' . $at . ':F>'],
            ],
        ]],
    ];
}

/** Après validation de la transaction, les deux pseudos ne vivent que le temps de cette requête. */
function bot_registration_after_delete(string $target, string $actor, int $at): void
{
    try {
        if (!bot_registration_enabled(true)) return;
        $destination = bot_registration_settings();
        discord_after_response(static function () use ($destination, $target, $actor, $at): void {
            try {
                if (!bot_registration_enabled(true) || bot_registration_settings() !== $destination) return;
                 $destination = bot_deletion_destination($destination);
                bot_registration_channel($destination);
                $payload = bot_deletion_payload($target, $actor, $at);
                $result = discord_api('POST', '/channels/' . $destination['channel'] . '/messages', $payload);
                if (!bot_daeva_id($result['id'] ?? null)) throw new DiscordError('Envoi non confirmé.');
                bot_registration_log('deletion_sent', 'Suppression signalée aux officiers.', 'Legacy');
            } catch (Throwable $e) {
                bot_registration_failure('deletion', $e, 'Legacy');
            }
        });
    } catch (Throwable $e) {
        bot_registration_failure('deletion', $e, 'Legacy');
    }
}

function bot_registration_failure(string $event, Throwable $e, string $actor): void
{
    $reason = $e instanceof DiscordError && $e->getCode() === 403 ? 'forbidden' : 'error';
    bot_registration_log($event . '_' . $reason, 'Échec de la notification.', $actor, 'error');
}

function bot_registration_payload(array $member, string $role = '', bool $test = false): array
{
    $character = empty($member['character_removed']) ? trim((string) ($member['perso'] ?? '')) : '';
    $fields = [
        ['name'=>'Pseudo Legacy', 'value'=>bot_registration_text($member['pseudo'])],
        ['name'=>'Inscription', 'value'=>'<t:' . (int) $member['created_at'] . ':F>'],
    ];
    if ($character !== '') $fields[] = ['name'=>'Personnage principal', 'value'=>bot_registration_text($character)];
    $fields[] = ['name'=>'Discord', 'value'=>empty($member['discord_id']) ? 'Non associé' : 'Associé', 'inline'=>true];
    $fields[] = ['name'=>'Compte', 'value'=>empty($member['verifie']) ? 'À vérifier' : 'Vérifié', 'inline'=>true];
    $mention = !$test && $role !== '';
    return [
        'content'=>$mention ? '<@&' . $role . '>' : '',
        'allowed_mentions'=>['parse'=>[], 'roles'=>$mention ? [$role] : []],
        'embeds'=>[['title'=>($test ? 'TEST · ' : '') . 'Nouvelle inscription sur Legacy', 'color'=>0xD5B971, 'fields'=>$fields]],
        'components'=>[['type'=>1, 'components'=>[bot_site_button('verification.php','Comptes à vérifier','registrations:review')]]],
    ];
}

function bot_registration_demo(): array
{
    return ['pseudo'=>'DaevaDémo','perso'=>'AilesDorées','created_at'=>time(),'discord_id'=>null,'verifie'=>0];
}

function bot_registration_deliver(array $settings, ?array $job = null, ?bool &$posting = null): void
{
    if (!bot_site_notification_ready('verification.php')) throw new UserError('Configure une adresse publique HTTPS pour le bouton de vérification.');
    bot_registration_channel($settings);
    $member = bot_registration_demo();
    if ($job) {
        $member = q('SELECT id,pseudo,perso,created_at,character_removed,discord_id,verifie FROM members WHERE id=?',[(int) $job['target']])->fetch();
        if (!$member || !hash_equals(bot_registration_key($member,$settings), $job['job_key']) || !bot_registration_enabled()
            || bot_registration_settings() !== $settings || !discord_queue_owns($job)) {
            throw new UserError('Compte supprimé ou configuration modifiée.');
        }
    }
    $payload = bot_registration_payload($member, $settings['role'], !$job);
    $payload['nonce'] = substr(hash('sha256', $job['job_key'] ?? bin2hex(random_bytes(12))), 0, 24);
    $payload['enforce_nonce'] = true;
    $posting = true;
    $result = discord_api('POST', '/channels/' . $settings['channel'] . '/messages', $payload);
    if (!bot_daeva_id($result['id'] ?? null)) throw new DiscordError('Envoi non confirmé.');
}

function bot_registration_cron(DiscordCronModule $progress): array
{
    if (!bot_registration_enabled()) {
        $progress->recordDisabled();
        return [];
    }
    for ($i=0; $i<5 && $progress->canContinue(); $i++) {
        $job = discord_queue_claim(BOT_REGISTRATION_QUEUE, action:'signup');
        if (!$job) break;
        $posting = false;
        try {
            bot_registration_deliver(bot_registration_settings(), $job, $posting);
            discord_queue_complete($job);
            bot_registration_log('signup_sent', 'Inscription communiquée aux officiers.', 'CRON');
        } catch (Throwable $e) {
            if ($e instanceof UserError && !($e instanceof DiscordError)) {
                discord_queue_stop($job, result:$e->getMessage());
                $retry = 0;
            } else {
                $retry = discord_queue_record_delivery_error($job, $e, $posting);
            }
            bot_registration_failure('signup', $e, 'CRON');
            if ($retry) $progress->recordDeferred();
            else $progress->recordFailure();
            if ($e instanceof DiscordRateLimited) break;
        }
    }
    return [];
}
