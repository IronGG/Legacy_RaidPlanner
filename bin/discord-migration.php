<?php
declare(strict_types=1);
// À exécuter sur la destination restaurée, avant ouverture du site ou démarrage des tâches.
if (PHP_SAPI !== 'cli') { http_response_code(404); exit; }
if (($argv[1] ?? '') !== '--confirm') {
    fwrite(STDERR, "Usage : php bin/discord-migration.php --confirm\nÀ lancer uniquement sur la destination restaurée, hors ligne.\n");
    exit(2);
}
require __DIR__ . '/../src/bootstrap.php';
try {
    tx(function () {
        $settings = json_decode(kv_get('bot_settings', '{}'), true, 512, JSON_THROW_ON_ERROR);
        if (!is_array($settings)) throw new RuntimeException('Configuration Discord invalide.');
        foreach (['bot_enabled','enabled','war_interactions','raid_enabled','raid_interactions','raid_create','dungeon_enabled','dungeon_interactions','dungeon_create','announce_compo'] as $key) {
            $settings[$key] = false;
        }
        kv_set('bot_settings', json_encode($settings, JSON_THROW_ON_ERROR));
        site_save_feature('discord', false);
        kv_set('bot_room_commands', '[]');
        foreach (['bot_roster_enabled','bot_roster_updates','bot_roster_cancel','bot_roster_reminder','discord_oauth_enabled'] as $key) kv_set($key, '0');
    });
    echo "Modules Discord et OAuth2 désactivés. Identifiants, salons et données conservés.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Échec de la mise en sécurité : ne pas ouvrir le site ni démarrer les tâches.\n");
    exit(1);
}
