<?php
declare(strict_types=1);

require_once __DIR__ . '/bot_daeva.php';

const BOT_INTEGRATION_MODULE = 'Intégration des membres';

function bot_integration_buttons(): array
{
    return [
        'register' => ['Créer mon compte', 'journal_aide.php?tutorial=creation-compte'],
        'link' => ['Associer mon compte Discord', 'journal_aide.php?tutorial=discord'],
        'tutorials' => ['Consulter les tutoriels', 'journal.php#tutoriels'],
        'progress' => ['Consulter mon intégration', null],
    ];
}

function bot_integration_settings(): array
{
    $saved = json_decode(kv_get('bot_integration_settings'), true);
    return array_replace([
        'enabled' => false, 'auto_dm' => false, 'role' => '', 'command' => false, 'channel' => '',
        'title' => 'Bienvenue dans la Légion Legacy !',
        'message' => 'Prêt à prendre ton envol ? Crée ton compte, associe Discord et découvre les missions du Journal du Daeva. Unis dans le chaos, légendaires ensemble !',
        'buttons' => array_keys(bot_integration_buttons()),
    ], is_array($saved) ? $saved : []);
}

function bot_integration_enabled(): bool
{
    return bot_integration_settings()['enabled'] && bot_bot_enabled() && site_feature_enabled('journal');
}

function bot_integration_matches(array $in): bool
{
    return ((int) ($in['type'] ?? 0) === 2 && ($in['data']['name'] ?? '') === 'integration')
        || ((int) ($in['type'] ?? 0) === 3 && ($in['data']['custom_id'] ?? '') === 'integration:progress');
}

function bot_integration_rows(array $settings): array
{
    $buttons = [];
    foreach (bot_integration_buttons() as $key => [$label, $page]) {
        if (!in_array($key, $settings['buttons'], true)) continue;
        $buttons[] = $page === null
            ? ['type' => 2, 'style' => 1, 'label' => $label, 'custom_id' => 'integration:progress']
            : bot_site_button($page, $label, 'integration:link:' . $key);
    }
    return $buttons ? [['type' => 1, 'components' => $buttons]] : [];
}

function bot_integration_payload(array $settings, bool $test = false): array
{
    $image = 'journal-aventure.webp';
    $path = APP_ROOT . '/public/assets/Background/' . $image;
    $embed = [
        'title' => ($test ? 'TEST · ' : '') . $settings['title'],
        'description' => $settings['message'],
        'color' => 0xD5B971,
        'footer' => ['text' => 'Légion Legacy · Journal du Daeva'],
    ];
    $payload = ['embeds' => [$embed], 'components' => bot_integration_rows($settings),
        'allowed_mentions' => ['parse' => []]];
    if (is_file($path)) {
        $payload['embeds'][0]['image'] = ['url' => 'attachment://' . $image];
        $payload['_bot_attachment'] = ['path' => $path, 'name' => $image, 'mime' => 'image/webp'];
    }
    return $payload;
}

function bot_integration_interaction(array $in): array
{
    $settings = bot_integration_settings();
    $component = (int) ($in['type'] ?? 0) === 3;
    $private = $component && empty($in['guild_id']) && ($in['data']['custom_id'] ?? '') === 'integration:progress';
    if (!bot_integration_enabled() || (!$component && !$settings['command'])
        || ($component && !$private && !in_array('progress', $settings['buttons'], true))) {
        throw new BotInteractionRefusal('Intégration désactivée', 'Le parcours d’intégration est actuellement désactivé.');
    }
    if (!bot_daeva_id((string) dcfg('guild_id')) || !bot_daeva_id((string) dcfg('application_id'))
        || (!$private && ($in['guild_id'] ?? '') !== (string) dcfg('guild_id'))
        || ($in['application_id'] ?? '') !== (string) dcfg('application_id')) {
        throw new BotInteractionRefusal('Serveur non autorisé', 'Serveur Discord non autorisé.');
    }
    if (!$private && ($settings['channel'] === '' || ($in['channel_id'] ?? '') !== $settings['channel'])) {
        throw new BotInteractionRefusal('Salon intégration non autorisé', 'Utilise le salon d’accueil de la Légion.');
    }
    $discordId = $private ? ($in['user']['id'] ?? null) : ($in['member']['user']['id'] ?? null);
    if ($private && (!bot_daeva_id($in['channel_id'] ?? null)
        || ($in['message']['author']['id'] ?? '') !== (string) dcfg('application_id')
        || !bot_daeva_id($discordId) || kv_get('integration_dm_' . $in['channel_id']) !== $discordId)) {
        throw new BotInteractionRefusal('MP non autorisé', 'Utilise ton propre message d’accueil.');
    }
    if (!bot_daeva_id($discordId)) throw new BotInteractionRefusal('Compte Discord inconnu', 'Compte Discord inconnu.');
    $member = bot_daeva_linked_member($discordId);
    if ($member) {
        $turn = tx(function () use ($in, $member): string {
            if (!discord_reserve_interaction(bot_interaction_id($in))) return 'replay';
            $now = time();
            $key = 'bot_integration_cooldown_' . $member['id'];
            $allowed = q('INSERT INTO kv(key,value) VALUES(?,?)
                ON CONFLICT(key) DO UPDATE SET value=excluded.value WHERE CAST(kv.value AS INTEGER)<=?',
                [$key, (string) ($now + 5), $now])->rowCount();
            return $allowed ? 'ok' : 'cooldown';
        });
        if ($turn === 'replay') throw new BotInteractionRefusal('Interaction rejouée', 'Cette interaction a déjà été traitée.');
        if ($turn === 'cooldown') throw new BotInteractionRefusal('Délai intégration actif', 'Patiente quelques secondes avant de continuer.');
    } elseif (!tx(fn() => discord_reserve_interaction(bot_interaction_id($in)))) {
        throw new BotInteractionRefusal('Interaction rejouée', 'Cette interaction a déjà été traitée.');
    }
    if (!$member) {
        $buttons = [
            bot_site_button('journal_aide.php?tutorial=creation-compte', 'Créer mon compte', 'integration:guest:register'),
            bot_site_button('journal_aide.php?tutorial=discord', 'Associer mon compte Discord', 'integration:guest:link'),
            bot_site_button('journal.php#tutoriels', 'Tutoriels', 'integration:guest:tutorials'),
        ];
        return bot_private_menu("**Bienvenue en Atréia !**\nTon compte Discord n’est pas encore associé à un compte Legacy actif.\nSi tu possèdes déjà un compte, connecte-toi puis associe Discord. Sinon, commence par le tutoriel Les premiers pas en Atréia.", [['type' => 1, 'components' => $buttons]]);
    }

    $progress = journal_progress($member);
    $total = $progress['total'];
    $done = $progress['done'];
    $percent = $total ? (int) round(100 * $done / $total) : 100;
    $filled = (int) round($percent / 10);
    $lines = ['**Ton Journal du Daeva**', str_repeat('▰', $filled) . str_repeat('▱', 10 - $filled) . ' **' . $percent . '%** · ' . $done . '/' . $total . ' missions', ''];
    foreach ($progress['missions'] as $mission) {
        if (mb_strlen(implode("\n", $lines)) > 1300) { $lines[] = '… Suite dans ton journal.'; break; }
        $lines[] = (isset($progress['completed'][$mission['id']]) ? '✓ ' : '○ ') . mb_substr($mission['title'], 0, 100);
    }
    if (!member_has_full_access($member) && ($progress['next'] || $progress['waiting'] !== UNVERIFIED_NOTICE)) {
        $lines[] = UNVERIFIED_NOTICE;
    }
    $next = $progress['next'];
    $lines[] = '';
    if (!$next && $progress['waiting']) $lines[] = '🔒 **Prochaine étape** · ' . $progress['waiting'];
    else $lines[] = $next ? '**Prochaine mission :** ' . mb_substr($next['title'], 0, 100) : '**Parcours terminé !** Bien joué, Daeva !';
    $buttons = [bot_site_button('journal.php', 'Mon journal', 'integration:member:journal'),
        bot_site_button('journal.php#tutoriels', 'Tutoriels', 'integration:member:tutorials')];
    if ($next) {
        $buttons[] = bot_site_button('journal_aide.php?tutorial=' . rawurlencode($next['id']), 'Tutoriel de la mission', 'integration:member:next');
        if ($next['link']) $buttons[] = bot_site_button($next['link'], 'Ouvrir la mission', 'integration:member:action');
    }
    return bot_private_menu(implode("\n", $lines), [['type' => 1, 'components' => $buttons]]);
}
