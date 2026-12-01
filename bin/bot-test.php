<?php
declare(strict_types=1);
if (PHP_SAPI !== 'cli') { exit(1); }
require __DIR__ . '/../src/bootstrap.php';
$channel = (string) ($argv[1] ?? dcfg('war_channel_id'));
try {
    if (empty(discord_secrets()['bot_token'])) throw new RuntimeException('Configure le jeton avec bin/discord.php setup.');
    $me = discord_api('GET', '/users/@me');
    $application = (string) dcfg('application_id');
    if ($application === '' || (string) ($me['id'] ?? '') !== $application) throw new RuntimeException('Le jeton ne correspond pas à l’Application ID configuré.');
    if (!preg_match('/^[0-9]{17,20}$/D', $channel)) throw new RuntimeException('Configurer le salon War ou fournir son identifiant en argument.');
    $ch = discord_api('GET', '/channels/' . $channel);
    if ((string) dcfg('guild_id') === '' || (string) ($ch['guild_id'] ?? '') !== (string) dcfg('guild_id')) throw new RuntimeException('Le salon ne correspond pas au serveur Discord configuré.');
    discord_api('POST', '/channels/' . $channel . '/messages', [
        'content' => '✨ Bot Discord — test de connexion du RaidPlanner.',
        'allowed_mentions' => ['parse' => []],
    ]);
    echo "Message de test envoyé dans le salon configuré.\n";
} catch (Throwable $e) {
    fwrite(STDERR, "Échec du test : " . $e->getMessage() . "\n");
    exit(1);
}
