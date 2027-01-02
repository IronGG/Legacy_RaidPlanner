<?php
declare(strict_types=1);
require_once __DIR__ . '/bot_integration_dm.php';
require_once __DIR__ . '/bot_admin_directory.php';

function bot_integration_reference(): array
{
    $reference = json_decode(kv_get('bot_integration_message'), true);
    return is_array($reference) ? $reference : [];
}

function bot_integration_save(array $input): string
{
    $channel = is_string($input['channel'] ?? null) ? trim($input['channel']) : '';
    $title = is_string($input['title'] ?? null) ? trim($input['title']) : '';
    $message = is_string($input['message'] ?? null) ? trim($input['message']) : '';
    $buttons = array_values(array_intersect(array_keys(bot_integration_buttons()), array_filter((array) ($input['buttons'] ?? []), 'is_string')));
    $enabled = isset($input['enabled']);
    $auto = isset($input['auto_dm']);
    $role = is_string($input['role'] ?? null) ? trim($input['role']) : '';
    $roles = bot_admin_discord_directory()['roles'] ?? [];
    if (($role !== '' && (!bot_daeva_id($role) || $role === (string) dcfg('guild_id')))
        || ($auto && ($role === '' || !isset($roles[$role]) || empty($input['consent'])))) {
        throw new UserError('Charge les rôles dans Configuration, choisis un rôle dédié et confirme l’accord des membres.');
    }
    if (($channel !== '' && !bot_daeva_id($channel)) || ($enabled && $channel !== '' && !$buttons)
        || $title === '' || mb_strlen($title) > 160 || $message === '' || mb_strlen($message) > 1800) {
        throw new UserError('Vérifie le titre, le message et les boutons du salon facultatif.');
    }
    tx(function () use ($enabled, $channel, $title, $message, $buttons, $auto, $role): void {
        $old = bot_integration_settings();
        if ($old['enabled'] !== $enabled || $old['auto_dm'] !== $auto || $old['role'] !== $role) integration_reset_watch();
        if ($old['title'] !== $title || $old['message'] !== $message || $old['buttons'] !== $buttons) {
            if (bot_integration_reference()) kv_set('bot_integration_refresh', '1');
        }
        kv_set('bot_integration_settings', json_encode([
            'enabled' => $enabled, 'command' => $old['command'], 'auto_dm' => $auto, 'role' => $role, 'channel' => $channel,
            'title' => $title, 'message' => $message, 'buttons' => $buttons,
        ], JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    });
    return 'Configuration de l’intégration enregistrée.';
}

function bot_integration_admin_action(string $action, array $input, array $actor = []): string
{
    $save = $action === 'save_integration';
    if (!$save && !in_array($action, ['test_integration', 'test_dm', 'send_dm', 'publish_integration', 'remove_integration', 'resolve_integration'], true)) {
        throw new UserError('Action d’intégration inconnue.');
    }
    if (!$save && !isset($input['confirm'])) throw new UserError('Confirme cette action Discord.');
    $guild = (string) dcfg('guild_id');
    $app = (string) dcfg('application_id');
    if (!$save && (!bot_daeva_id($guild) || !bot_daeva_id($app) || empty(discord_secrets()['bot_token']))) {
        throw new UserError('Renseigne les identifiants généraux du bot et le serveur Discord.');
    }
    $lock = fopen(dirname(cfg('db_path')) . '/bot-integration.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        throw new UserError('Une action d’intégration est déjà en cours.');
    }
    try {
        if ($save) return bot_integration_save($input);
        $retryKey = 'bot_integration_retry_' . $action;
        if ((int) kv_get($retryKey) > time()) throw new UserError('Attends 30 secondes entre deux demandes.');
        kv_set($retryKey, (string) (time() + 30));
        $settings = bot_integration_settings();
        if (in_array($action, ['test_dm','send_dm'], true)) {
            $test = $action === 'test_dm';
            if (!bot_integration_enabled()) throw new UserError('Active le bot, le journal et l’intégration avant cet envoi.');
            if (!$test && !isset($input['consent'])) throw new UserError('Le membre doit avoir demandé cet accueil privé.');
            $id = $test ? ($actor['discord_id'] ?? '') : in_str('recipient', 20, $input);
            if (!bot_daeva_id($id)) throw new UserError($test ? 'Associe ton compte Discord pour recevoir le test.' : 'Identifiant Discord invalide.');
            $key = integration_welcome_key($id);
            if (!$test) {
                $state = q('SELECT state FROM discord_jobs WHERE job_key=?', [$key])->fetchColumn();
                if (in_array($state, ['pending', 'running'], true)) throw new UserError('Accueil déjà en attente.');
                if ($state && !isset($input['resend'])) throw new UserError('Une tentative existe. Vérifie le journal puis confirme le renvoi.');
            }
            try {
                integration_send_dm($id, $settings, $key . ':' . $action . ':' . time(), $test);
            } catch (Throwable $e) {
                throw new UserError('MP · …' . substr($id, -5) . ' · ' . integration_dm_error($e));
            }
            if (!$test) {
                discord_queue_enqueue($key, INTEGRATION_DM, 'welcome', $id);
                q("UPDATE discord_jobs SET state='done',updated_at=?,last_result='Envoi manuel' WHERE job_key=?", [time(), $key]);
            }
            return $test ? 'Test envoyé dans tes MP.' : 'Message privé envoyé au membre.';
        }
        $reference = bot_integration_reference();
        if ($reference && (($reference['guild'] ?? '') !== $guild || ($reference['app'] ?? '') !== $app)) {
            throw new UserError('Le message enregistré appartient à une autre configuration Discord.');
        }
        if ($action === 'resolve_integration') {
            if (empty($reference['pending']) || !bot_daeva_id($reference['channel'] ?? null)) throw new UserError('Aucune publication à vérifier.');
            $id = is_string($input['message_id'] ?? null) ? trim($input['message_id']) : '';
            if ($id === '') {
                kv_set('bot_integration_message', '{}');
                return 'Réservation libérée après vérification du salon.';
            }
            if (!bot_daeva_id($id)) throw new UserError('Identifiant de message invalide.');
            $message = discord_api('GET', '/channels/' . $reference['channel'] . '/messages/' . $id);
            if (($message['author']['id'] ?? '') !== $app || ($message['embeds'][0]['footer']['text'] ?? '') !== 'Légion Legacy · Journal du Daeva') {
                throw new UserError('Le message ne correspond pas à l’accueil du bot.');
            }
            unset($reference['pending']);
            $reference['id'] = $id;
            kv_set('bot_integration_message', json_encode($reference, JSON_THROW_ON_ERROR));
            return 'Message permanent rattaché.';
        }
        if ($action === 'remove_integration') {
            if (empty($reference['id'])) throw new UserError('Aucun message permanent enregistré.');
            try {
                discord_api('DELETE', '/channels/' . $reference['channel'] . '/messages/' . $reference['id']);
            } catch (DiscordError $error) {
                if ($error->getCode() !== 404) throw $error;
            }
            kv_set('bot_integration_message', '{}');
            return 'Message permanent retiré.';
        }
        if (!bot_bot_enabled() || !site_feature_enabled('journal')) throw new UserError('Active le bot Discord et le Journal du Daeva.');
        if ($action === 'publish_integration' && !$settings['enabled']) throw new UserError('Active d’abord le module d’intégration.');
        if (empty($settings['buttons'])) throw new UserError('Sélectionne au moins un bouton pour le salon.');
        $channel = $settings['channel'];
        if (!bot_daeva_id($channel)) throw new UserError('Enregistre un salon d’accueil.');
        $discordChannel = discord_api('GET', '/channels/' . $channel);
        if (($discordChannel['guild_id'] ?? '') !== $guild || !in_array($discordChannel['type'] ?? null, [0,5], true)) {
            throw new UserError('Choisis un salon textuel du serveur configuré.');
        }
        if ($action === 'test_integration') {
            discord_api('POST', '/channels/' . $channel . '/messages', bot_integration_payload($settings, true));
            return 'Message de test envoyé.';
        }
        if (!empty($reference['pending'])) throw new UserError('Vérifie la publication précédente avant de réessayer.');
        if (!empty($reference['id'])) {
            if ($reference['channel'] !== $channel) throw new UserError('Retire d’abord le message permanent de l’ancien salon.');
            discord_api('PATCH', '/channels/' . $channel . '/messages/' . $reference['id'], bot_integration_payload($settings));
            kv_set('bot_integration_refresh', '0');
            return 'Message permanent actualisé.';
        }
        $reference = ['guild' => $guild, 'app' => $app, 'channel' => $channel, 'pending' => true];
        kv_set('bot_integration_message', json_encode($reference, JSON_THROW_ON_ERROR));
        $payload = bot_integration_payload($settings);
        $payload['nonce'] = bin2hex(random_bytes(12));
        $payload['enforce_nonce'] = true;
        try {
            $message = discord_api('POST', '/channels/' . $channel . '/messages', $payload);
        } catch (DiscordError $error) {
            if ($error->getCode() >= 400 && $error->getCode() < 500) kv_set('bot_integration_message', '{}');
            throw $error;
        }
        if (!bot_daeva_id($message['id'] ?? null)) throw new UserError('Discord n’a pas confirmé le message. Vérifie le salon.');
        unset($reference['pending']);
        $reference['id'] = $message['id'];
        kv_set('bot_integration_message', json_encode($reference, JSON_THROW_ON_ERROR));
        kv_set('bot_integration_refresh', '0');
        return 'Message permanent publié.';
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
