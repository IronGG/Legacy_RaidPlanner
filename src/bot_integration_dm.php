<?php
declare(strict_types=1);

require_once __DIR__ . '/bot_integration.php';

const INTEGRATION_DM = 'integration';

function integration_scope(array $settings): string
{
    return dcfg('guild_id') . ':' . dcfg('application_id') . ':' . $settings['role'];
}

function integration_reset_watch(): void
{
    kv_set('bot_integration_watch', '{}');
    q("UPDATE discord_jobs SET state='done',updated_at=?,last_result='Accueil suspendu'
        WHERE module=? AND state IN ('pending','failed')", [time(), INTEGRATION_DM]);
}

function integration_welcome_key(string $id): string
{
    return 'welcome:' . dcfg('guild_id') . ':' . $id;
}

function integration_member_id(array $member, string $role = ''): ?string
{
    $id = $member['user']['id'] ?? null;
    if (!bot_daeva_id($id) || !is_array($member['roles'] ?? null)) throw new DiscordError('Liste des membres incomplète.');
    if (!empty($member['user']['bot']) || !empty($member['pending'])) return null;
    return $role === '' || in_array($role, $member['roles'], true) ? $id : null;
}

/** Un relevé partiel ne doit jamais être utilisé comme référence. */
function integration_scan(array $settings, DiscordCronModule $progress): string
{
    $guild = (string) dcfg('guild_id');
    $role = $settings['role'];
    $scope = integration_scope($settings);
    $watch = json_decode(kv_get('bot_integration_watch'), true);
    if (($watch['scope'] ?? '') !== $scope) $watch = ['scope'=>$scope];
    if (!isset($watch['after'])) {
        $roles = discord_api('GET', '/guilds/' . $guild . '/roles');
        if (!in_array($role, array_column($roles, 'id'), true)) throw new UserError('Rôle d’accueil introuvable.');
    }
    $after = $watch['after'] ?? '0';
    if (!$progress->canContinue()) return 'Lecture des membres reportée.';
    $page = discord_api('GET', '/guilds/' . $guild . '/members?limit=1000&after=' . $after);
    if (!array_is_list($page) || count($page) > 1000 || (!$page && $after === '0')) throw new DiscordError('Réponse membres incorrecte.');
    foreach ($page as $member) {
        $id = integration_member_id($member, $role);
        $cursor = $member['user']['id'];
        if (strlen($cursor) < strlen($after) || (strlen($cursor) === strlen($after) && strcmp($cursor, $after) <= 0)) {
            throw new DiscordError('Pagination des membres incohérente.');
        }
        $after = $cursor;
        if ($id !== null) $watch['current'][] = $id;
    }
    $full = count($page) < 1000;
    $watch['after'] = $after;
    $first = !isset($watch['previous']);
    $current = $watch['current'] ?? [];
    $arrivals = $full && !$first ? array_diff($current, $watch['previous']) : [];
    if ($full) {
        $watch['previous'] = $current;
        unset($watch['after'], $watch['current']);
    } else {
        $progress->recordDeferred();
    }
    tx(function () use ($watch, $arrivals, $scope): void {
        $latest = bot_integration_settings();
        if (!bot_integration_enabled() || !$latest['auto_dm'] || integration_scope($latest) !== $scope) return;
        foreach ($arrivals as $id) {
            discord_queue_enqueue(integration_welcome_key($id), INTEGRATION_DM, 'welcome', $id);
        }
        kv_set('bot_integration_watch', json_encode($watch, JSON_THROW_ON_ERROR));
    });
    return !$full ? 'Recensement en cours.' : ($first ? 'Référence initialisée.' : count($arrivals) . ' attribution(s) détectée(s).');
}

function integration_send_dm(string $id, array $settings, string $key, bool $test = false, ?DiscordCronModule $progress = null): void
{
    $guild = (string) dcfg('guild_id');
    if (!bot_daeva_id($id) || !bot_daeva_id($guild) || !bot_integration_enabled()) throw new UserError('Vérifie le membre, le serveur et l’activation du module.');
    $member = discord_api('GET', '/guilds/' . $guild . '/members/' . $id);
    if (integration_member_id($member, $progress ? $settings['role'] : '') !== $id) {
        throw new UserError('Membre absent, en attente ou sans le rôle demandé.');
    }
    if (!bot_site_notification_ready('journal.php')) throw new UserError('Configure une adresse publique HTTPS pour les boutons.');
    if ($progress && !$progress->canContinue()) {
        throw new DiscordRateLimited(time() + 1, false);
    }
    $dm = bot_dm_channel($id);
    $settings['buttons'] = array_keys(bot_integration_buttons());
    $payload = bot_integration_payload($settings, $test);
    $url = bot_public_site_url('journal.php');
    if ($url !== null) $payload['embeds'][0]['url'] = $url;
    if ($progress && !$progress->canContinue()) {
        throw new DiscordRateLimited(time() + 1, false);
    }
    $latest = bot_integration_settings();
    if (!bot_integration_enabled() || ($progress && (!$latest['auto_dm'] || integration_scope($latest) !== integration_scope($settings)))) throw new UserError('Envoi désactivé.');
    if (!bot_daeva_id($dm)) throw new DiscordError('Salon privé invalide.');
    kv_set('integration_dm_' . $dm, $id);
    bot_dm_send($dm, $key, $payload);
}

function integration_dm_error(Throwable $e): string
{
    if ($e instanceof DiscordError && $e->getCode() === 403 && str_contains($e->getMessage(), '50007')) return 'MP indisponibles (50007).';
    if ($e instanceof DiscordRateLimited) return 'Limite Discord atteinte. Attends avant de réessayer.';
    if ($e instanceof DiscordError) return discord_queue_error_label($e);
    return $e instanceof UserError ? $e->getMessage() : 'Erreur technique pendant l’accueil.';
}

function integration_cron(DiscordCronModule $progress): array
{
    $settings = bot_integration_settings();
    if (!bot_integration_enabled() || !$settings['auto_dm']) {
        $progress->recordDisabled();
        return [];
    }
    if (!bot_site_notification_ready('journal.php')) {
        $progress->recordFailure();
        return ['Accueil : configure l’adresse publique HTTPS avant les envois.'];
    }
    if (!bot_daeva_id($settings['role']) || $settings['role'] === (string) dcfg('guild_id') || !bot_daeva_id((string) dcfg('guild_id'))
        || !bot_daeva_id((string) dcfg('application_id')) || empty(discord_secrets()['bot_token'])) {
        $progress->recordFailure();
        return ['Accueil : vérifie les identifiants Discord et le rôle.'];
    }
    $lock = fopen(dirname(cfg('db_path')) . '/bot-integration.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        $progress->recordDeferred();
        return [];
    }
    try {
        $summary = [];
        $settings = bot_integration_settings();
        if (!bot_integration_enabled() || !$settings['auto_dm']) return [];
        if ((int) kv_get('bot_integration_after') <= time()) {
            try {
                $summary[] = integration_scan($settings, $progress);
            } catch (DiscordRateLimited $e) {
                kv_set('bot_integration_after', (string) $e->retryAt);
                $progress->recordDeferred();
                return ['Accueil : recensement reporté (429).'];
            } catch (Throwable $e) {
                $progress->recordFailure();
                $label = integration_dm_error($e);
                $action = $e instanceof DiscordError && $e->getCode() === 403 ? 'integration_scan_forbidden' : 'integration_scan';
                bot_log($action, 0, $label, 'CRON', 'error', INTEGRATION_DM);
                $summary[] = $label;
            }
        } else {
            $progress->recordDeferred();
        }
        for ($i = 0; $i < 5 && $progress->canContinue(); $i++) {
            $job = discord_queue_claim(INTEGRATION_DM, action:'welcome');
            if (!$job) break;
            $id = (string) $job['target'];
            if ($job['job_key'] !== integration_welcome_key($id)) {
                discord_queue_stop($job, result:'Serveur modifié');
                continue;
            }
            try {
                integration_send_dm($id, $settings, $job['job_key'], false, $progress);
                discord_queue_complete($job);
                bot_log('integration_dm', 0, 'Accueil privé envoyé · …' . substr($id, -5), 'CRON', 'success', INTEGRATION_DM);
            } catch (Throwable $e) {
                if ($e instanceof UserError && !($e instanceof DiscordError)) {
                    discord_queue_stop($job, result:integration_dm_error($e));
                    $retry = 0;
                } else {
                    $retry = discord_queue_record_delivery_error($job, $e, true);
                }
                $action = 'integration_dm';
                if ($e instanceof DiscordError && $e->getCode() === 403) {
                    $action = str_contains($e->getMessage(), '50007') ? 'integration_dm_closed' : 'integration_dm_forbidden';
                }
                bot_log($action, 0, integration_dm_error($e), 'CRON', 'error', INTEGRATION_DM);
                if ($retry) $progress->recordDeferred();
                else $progress->recordFailure();
                if ($e instanceof DiscordRateLimited) break;
            }
        }
        if (q("SELECT 1 FROM discord_jobs WHERE module=? AND state='pending' LIMIT 1", [INTEGRATION_DM])->fetchColumn()) $progress->recordDeferred();
        return $summary;
    } finally {
        fclose($lock);
    }
}
