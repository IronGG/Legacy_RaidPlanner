<?php
declare(strict_types=1);

function bot_portal_modules(): array
{
    return ['aion_news' => 'Actualités AION 2', 'legion_news' => 'Annonces de la légion'];
}

function bot_portal_settings(string $module): array
{
    $saved = json_decode(kv_get('bot_portal_' . $module), true);
    return array_replace(['enabled' => false, 'channel' => '', 'mention' => 'none', 'role' => ''], is_array($saved) ? $saved : []);
}

function bot_portal_save(string $module, bool $enabled, string $channel, string $mention = 'none', string $role = ''): void
{
    if ($module !== 'legion_news') $mention = 'none';
    if (!isset(bot_portal_mention_modes()[$mention]) || ($mention === 'role' && !preg_match('/^\d{17,20}$/D', $role))) {
        throw new UserError('Mention invalide. Vérifie l’identifiant du rôle Discord.');
    }
    tx(static function () use ($module, $enabled, $channel, $mention, $role): void {
        $previous = bot_portal_settings($module);
        kv_set('bot_portal_' . $module, json_encode(['enabled' => $enabled, 'channel' => $channel, 'mention' => $mention, 'role' => $mention === 'role' ? $role : ''], JSON_THROW_ON_ERROR));
        if ($module === 'aion_news' && !$enabled && $previous['enabled']) {
            foreach (['notice', 'update', 'events'] as $kind) {
                kv_set('bot_portal_aion_baseline_' . $kind, '');
            }
        }
    });
}

function bot_portal_mention_modes(): array
{
    return ['none' => 'Aucune', 'everyone' => '@everyone', 'here' => '@here', 'role' => 'Rôle personnalisé'];
}

function bot_portal_mention_payload(array $settings): array
{
    return match ($settings['mention']) {
        'everyone', 'here' => ['content' => '@' . $settings['mention'], 'allowed_mentions' => ['parse' => ['everyone']]],
        'role' => preg_match('/^\d{17,20}$/D', $settings['role'])
            ? ['content' => '<@&' . $settings['role'] . '>', 'allowed_mentions' => ['parse' => [], 'roles' => [$settings['role']]]]
            : [],
        default => [],
    };
}

function bot_portal_queue(string $module, string $key): void
{
    discord_queue_enqueue($module . ':' . $key, $module, 'sync', $key, coalesce: true);
}

/** Appelée dans la transaction de collecte qui enregistre les actualités. */
function bot_portal_collect_aion(string $kind, array $entries): void
{
    if (!bot_portal_settings('aion_news')['enabled'] || !$entries) return;
    $baselineKey = 'bot_portal_aion_baseline_' . $kind;
    $ready = kv_get($baselineKey) === '1';
    $category = ['notice' => 'Annonce', 'update' => 'Mise à jour', 'events' => 'Événement'][$kind];
    foreach (array_reverse($entries) as $entry) {
        $key = hash('sha256', $kind . ':' . $entry['id']);
        $payload = $ready ? json_encode($entry + ['category' => $category], JSON_THROW_ON_ERROR) : null;
        $inserted = q("INSERT OR IGNORE INTO portal_discord_announcements(module,item_key,payload) VALUES('aion_news',?,?)",
            [$key, $payload])->rowCount();
        if ($ready && $inserted) bot_portal_queue('aion_news', $key);
    }
    kv_set($baselineKey, '1');
}

/** Conserve le lien Discord quand une annonce est modifiée ou retirée. */
function bot_portal_change_legion(string $action, string $id, ?array $entry): void
{
    if ($action === 'publish' && !bot_portal_settings('legion_news')['enabled']) return;
    $payload = $entry === null ? null : json_encode($entry, JSON_THROW_ON_ERROR);
    $updated = $action === 'publish'
        ? q("INSERT INTO portal_discord_announcements(module,item_key,payload) VALUES('legion_news',?,?)", [$id, $payload])
        : q("UPDATE portal_discord_announcements SET payload=? WHERE module='legion_news' AND item_key=?", [$payload, $id]);
    if ($updated->rowCount()) bot_portal_queue('legion_news', $id);
}

function bot_portal_message(string $module, string $key, array $data): array
{
    if ($module === 'aion_news') {
        $embed = [
            'author' => ['name' => 'AION 2 · ' . $data['category']],
            'title' => $data['title'],
            'url' => $data['url'],
            'color' => 0x8065A2,
        ];
    } else {
        require_once __DIR__ . '/portal_visibility.php';
        $public = portal_can_view('actualites', null);
        $embed = [
            'author' => ['name' => 'Légion Legacy'],
            'title' => $public ? $data['title'] : 'Nouvelle annonce de la légion',
            'description' => $public ? mb_strimwidth($data['body'], 0, 900, '…') : 'Connecte-toi au portail pour lire cette annonce.',
            'color' => 0xE3BA70,
        ];
        $url = bot_public_site_url('annonce.php?id=' . rawurlencode($key));
        if ($url !== null) $embed['url'] = $url;
    }
    return ['embeds' => [$embed], 'allowed_mentions' => ['parse' => []]];
}

function bot_portal_deliver(array $job, string $configuredChannel, callable $send): void
{
    $item = q('SELECT payload,channel_id,message_id FROM portal_discord_announcements WHERE module=? AND item_key=?',
        [$job['module'], $job['target']])->fetch();
    $creating = false;
    try {
        if (!discord_queue_owns($job)) return;
        if (!$item) {
            discord_queue_complete($job);
            return;
        }
        $channel = $item['channel_id'] ?? $configuredChannel;
        $message = $item['message_id'];
        $path = '/channels/' . $channel . '/messages';
        if ($item['payload'] === null) {
            if ($message) {
                try {
                    $send('DELETE', $path . '/' . $message);
                } catch (DiscordError $exception) {
                    if ($exception->getCode() !== 404) throw $exception;
                }
            }
        } else {
            $data = json_decode($item['payload'], true, flags: JSON_THROW_ON_ERROR);
            $payload = bot_portal_message($job['module'], $job['target'], $data);
            if ($message) {
                $send('PATCH', $path . '/' . $message, $payload);
            } else {
                if ($job['module'] === 'legion_news') {
                    $payload = array_replace($payload, bot_portal_mention_payload(bot_portal_settings('legion_news')));
                }
                $payload['nonce'] = substr(hash('sha256', $job['job_key']), 0, 24);
                $payload['enforce_nonce'] = true;
                $creating = true;
                $response = $send('POST', $path, $payload);
                $message = $response['id'] ?? '';
                if (!is_string($message) || !preg_match('/^\d{17,20}$/D', $message)) {
                    throw new DiscordTransportError('Identifiant du message absent.');
                }
            }
        }
        tx(static function () use ($job, $item, $channel, $message): void {
            if (!discord_queue_owns($job)) return;
            q('UPDATE portal_discord_announcements SET channel_id=?,message_id=? WHERE module=? AND item_key=?',
                $item['payload'] === null ? [null, null, $job['module'], $job['target']]
                    : [$channel, $message, $job['module'], $job['target']]);
            discord_queue_complete($job);
        });
    } catch (Throwable $exception) {
        discord_queue_record_delivery_error($job, $exception, $creating);
        throw $exception;
    }
}

function bot_portal_automation_enabled(string $module, ?array $settings = null): bool
{
    $settings ??= bot_portal_settings($module);
    return $settings['enabled'] && bot_bot_enabled() && preg_match('/^\d{17,20}$/D', $settings['channel'])
        && ($module !== 'legion_news' || site_feature_enabled('legion_announcements'));
}

function bot_portal_cron(string $module, DiscordCronModule $progress, ?callable $send = null): array
{
    $settings = bot_portal_settings($module);
    if (!bot_portal_automation_enabled($module, $settings)) {
        $progress->recordDisabled();
        return [];
    }
    $processed = 0;
    for (; $processed < 5 && $progress->canContinue(); $processed++) {
        $job = discord_queue_claim($module);
        if (!$job) break;
        try {
            bot_portal_deliver($job, $settings['channel'], $send ?? 'discord_api');
            bot_log('portal_announcement_sync', 0, 'Annonce synchronisée.', module: $module, detail: true);
        } catch (DiscordRateLimited) {
            $progress->recordDeferred();
            break;
        } catch (Throwable) {
            $progress->recordFailure();
        }
    }
    return [$processed . ' annonce(s) traitée(s).'];
}
