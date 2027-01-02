<?php
declare(strict_types=1);

function bot_registration_admin_action(string $action, array $input): string
{
    if (in_array($action, ['test_registration', 'test_deletion'], true)) {
        if (empty($input['confirm'])) throw new UserError('Confirme le test dans le salon enregistré.');
        $key = 'bot_registration_last_test';
        tx(function () use ($key): void {
            if ((int)kv_get($key)>time()) throw new UserError('Patiente 30 secondes entre deux tests.');
            kv_set($key, (string)(time()+30));
        });
        if ($action === 'test_deletion') {
            $destination = bot_deletion_destination(bot_registration_settings());
            bot_registration_channel($destination);
            $payload = bot_deletion_payload('DaevaTest', 'AdminTest', time());
            $payload['embeds'][0]['title'] = 'TEST · ' . $payload['embeds'][0]['title'];
            $result = discord_api('POST', '/channels/' . $destination['channel'] . '/messages', $payload);
            if (!bot_daeva_id($result['id'] ?? null)) throw new DiscordError('Envoi non confirmé.');
        } else {
            bot_registration_deliver(bot_registration_settings());
        }
        return 'Exemple fictif envoyé sans mention.';
    }
    if ($action !== 'save_registration') throw new UserError('Action inconnue.');
    $next = bot_registration_settings();
    $next['enabled'] = isset($input['enabled']);
    if (isset($input['deletions_present'])) $next['deletions'] = isset($input['deletions']);
    $next['guild'] = (string) dcfg('guild_id');
    foreach (['channel','role','deletion_channel'] as $field) {
        $id = $input[$field] ?? '';
        if (!is_string($id) || (trim($id) !== '' && !bot_daeva_id(trim($id)))) throw new UserError('Identifiant Discord incorrect.');
        $next[$field] = trim($id);
    }
    if ($next['enabled']) {
        if (!isset($input['private'])) throw new UserError('Confirme la confidentialité du salon des inscriptions.');
        if (!bot_site_notification_ready('verification.php')) throw new UserError('Renseigne l’adresse HTTPS publique du site dans Configuration.');
        bot_registration_channel($next);
    }
    if ($next['deletions']) {
        if (!isset($input['deletion_private'])) throw new UserError('Confirme la confidentialité du salon des suppressions.');
        bot_registration_channel(bot_deletion_destination($next));
    }
    tx(function () use ($next): void {
        $old = bot_registration_settings();
        if ($next['enabled'] !== $old['enabled'] || $next['channel'] !== $old['channel']
            || $next['role'] !== $old['role'] || $next['guild'] !== $old['guild']) {
            bot_registration_cancel();
            $next['generation'] = bin2hex(random_bytes(8));
        }
        kv_set('bot_registration_settings',json_encode($next, JSON_THROW_ON_ERROR));
    });
    if (!$next['enabled'] && $next['deletions']) return 'Notifications de suppression activées. Notifications d’inscription désactivées.';
    return $next['enabled'] ? 'Notifications des nouvelles inscriptions activées' : 'Notifications des nouvelles inscriptions désactivées';
}
