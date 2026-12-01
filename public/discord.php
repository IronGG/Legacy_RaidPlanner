<?php
// Point d'entrée des interactions Discord (« Interactions Endpoint URL » du portail développeur).
// Discord y envoie chaque clic sur un bouton du message d'une war, signé avec la clé de l'application.
// Pas de session ni de jeton CSRF ici : c'est la signature Ed25519 qui prouve que la requête vient de Discord.
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function discord_reply(array $payload, int $code = 200): void
{
    http_response_code($code);
    echo json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
}

/** Réponse visible seulement par la personne qui a cliqué. */
function discord_private(string $text): array
{
    return ['type' => 4, 'data' => ['content' => $text, 'flags' => DISCORD_EPHEMERAL, 'allowed_mentions' => ['parse' => []]]];
}

if (($_SERVER['REQUEST_METHOD'] ?? '') !== 'POST') {
    discord_reply(['error' => 'POST only'], 405);
    exit;
}
$body = (string) file_get_contents('php://input');
if (!discord_verify((string) ($_SERVER['HTTP_X_SIGNATURE_ED25519'] ?? ''), (string) ($_SERVER['HTTP_X_SIGNATURE_TIMESTAMP'] ?? ''), $body)) {
    discord_reply(['error' => 'invalid request signature'], 401);
    exit;
}
$in = json_decode($body, true);
if (!is_array($in)) {
    discord_reply(['error' => 'bad json'], 400);
    exit;
}

// 1 = PING : Discord vérifie l'adresse quand on l'enregistre dans le portail
if ((int) ($in['type'] ?? 0) === 1) {
    discord_reply(['type' => 1]);
    exit;
}

require __DIR__ . '/../src/bot_interactions.php';
try {
    discord_reply(bot_handle_interaction($in));
} catch (UserError $e) {
    discord_reply(discord_private($e->getMessage()));
} catch (Throwable $e) {
    error_log('Interactions Discord : '.$e->getMessage());
    discord_reply(discord_private('Erreur technique. Réessaie depuis le RaidPlanner.'));
}
