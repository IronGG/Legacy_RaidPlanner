<?php
declare(strict_types=1);

function site_features(): array
{
    return [
        'portal' => ['Portail d’accueil', 'Affiche le portail aux visiteurs et aux membres. Désactivé, l’accueil mène à la connexion ou aux salles.'],
        'legion_announcements' => ['Annonces de la Légion', 'Affiche les annonces sur le site et autorise leur publication. Désactivé, le relais automatique Discord des annonces est suspendu.'],
        'journal' => ['Journal du Daeva', 'Active le parcours d’intégration, son onglet dans Mon espace Daeva et les tutoriels.'],
        'stuff' => ['Mon stuff', 'Donne accès à la page d’équipement et à son actualisation sur le site.'],
        'discord' => ['Bot Discord', 'Autorise les modules Discord configurés à traiter les interactions et à envoyer leurs publications.'],
    ];
}

function migrate_site_features(PDO $pdo, bool $existing): void
{
    $states = array_fill_keys(array_keys(site_features()), false);
    if ($existing) {
        $saved = $pdo->query("SELECT key,value FROM kv WHERE key IN (
            'bot_settings', 'bot_roster_enabled', 'bot_daeva_settings', 'bot_portal_aion_news',
            'bot_portal_legion_news', 'portal_layout_public', 'portal_layout_members'
        )")->fetchAll(PDO::FETCH_KEY_PAIR);
        $bot = json_decode($saved['bot_settings'] ?? '{}', true) ?: [];
        $daeva = json_decode($saved['bot_daeva_settings'] ?? '{}', true) ?: [];
        $aionNews = json_decode($saved['bot_portal_aion_news'] ?? '{}', true) ?: [];
        $legionNews = json_decode($saved['bot_portal_legion_news'] ?? '{}', true) ?: [];
        $defaults = (array) cfg('discord');

        $states['discord'] = (bool) ($bot['bot_enabled'] ?? $defaults['bot_enabled'] ?? (
            !empty($bot['enabled'] ?? $defaults['enabled'] ?? false)
            || !empty($bot['raid_enabled'] ?? $defaults['raid_enabled'] ?? false)
            || !empty($bot['dungeon_enabled'] ?? $defaults['dungeon_enabled'] ?? false)
            || ($saved['bot_roster_enabled'] ?? '') === '1' || !empty($daeva['enabled'])
            || !empty($aionNews['enabled']) || !empty($legionNews['enabled'])
        ));
        $states['portal'] = !empty($saved['portal_layout_public']) || !empty($saved['portal_layout_members'])
            || (bool) $pdo->query("SELECT 1 FROM portal_blocks WHERE trim(published_title) <> '' LIMIT 1")->fetchColumn()
            || (bool) $pdo->query("SELECT 1 FROM portal_media WHERE kind IN ('banner','emblem','audio') LIMIT 1")->fetchColumn();
        $states['legion_announcements'] = !empty($legionNews['enabled'])
            || (bool) $pdo->query("SELECT 1 FROM portal_blocks
                WHERE block_key='actualites' AND trim(published_title) <> '' AND trim(published_body) <> ''")->fetchColumn();
        $states['stuff'] = (bool) $pdo->query("SELECT 1 FROM kv
            WHERE key GLOB 'aion_equipment_*' AND length(key) = length('aion_equipment_') + 64 LIMIT 1")->fetchColumn();
    }
    $insert = $pdo->prepare('INSERT OR IGNORE INTO kv (key,value) VALUES (?,?)');
    foreach ($states as $feature => $enabled) {
        $insert->execute(['site_feature_' . $feature, $enabled ? '1' : '0']);
    }
}

function site_feature_enabled(string $feature): bool
{
    $saved = kv_get('site_feature_' . $feature);
    if ($feature === 'discord' && $saved === '') return (bool) (dcfg('bot_enabled') ?? false);
    return $saved === '1';
}

function site_save_feature(mixed $feature, bool $enabled): void
{
    if (!is_string($feature) || !isset(site_features()[$feature])) {
        throw new InvalidArgumentException('Fonctionnalité inconnue.');
    }

    kv_set('site_feature_' . $feature, $enabled ? '1' : '0');
    if (!$enabled && in_array($feature, ['journal', 'discord'], true)) {
        require_once __DIR__ . '/bot_integration_dm.php';
        integration_reset_watch();
        if ($feature === 'discord') bot_registration_cancel();
    }
    if ($feature === 'discord' && !$enabled) bot_status_cancel_pending([]);
}

function site_home_url(bool $connected): string
{
    if (site_feature_enabled('portal')) return 'home.php';
    if (!$connected) return 'login.php';
    $me = current_member();
    return $me && !member_has_full_access($me) ? 'home.php' : 'index.php';
}
