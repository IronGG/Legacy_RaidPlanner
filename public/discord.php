<?php
// Point d’entrée HTTP des interactions signées par Discord.
define('NO_SESSION', true);
define('DISCORD_INTERACTION_REQUEST', true);
require __DIR__ . '/../src/bootstrap.php';
$GLOBALS['bot_diag_module']='Non authentifiée';
$GLOBALS['bot_diag_outcome']='Réponse';

header('Content-Type: application/json; charset=utf-8');
header('Cache-Control: no-store');

function discord_reply(array $payload, int $code = 200): void
{
    http_response_code($code);
    $json = json_encode($payload, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_INVALID_UTF8_SUBSTITUTE);
    $deferred = !empty($GLOBALS['bot_daeva_after_response']) || !empty($GLOBALS['bot_room_after_response']) || in_array($payload['type'] ?? null, [5, 6], true);
    if ($deferred) header('Content-Length: ' . strlen($json));
    echo $json;
    if ($deferred && !function_exists('fastcgi_finish_request')) {
        if (ob_get_level()) ob_flush();
        flush();
    }
    bot_diag_queue('interaction', $GLOBALS['bot_diag_module'], max(0,(microtime(true)-(float)($_SERVER['REQUEST_TIME_FLOAT']??microtime(true)))*1000), $code, $code===401?'Signature refusée':$GLOBALS['bot_diag_outcome']);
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
try {
    $verified = discord_verify((string) ($_SERVER['HTTP_X_SIGNATURE_ED25519'] ?? ''), (string) ($_SERVER['HTTP_X_SIGNATURE_TIMESTAMP'] ?? ''), $body);
} catch (PDOException $e) {
    if (!db_is_busy($e)) throw $e;
    $GLOBALS['bot_diag_outcome']='Base temporairement occupée';
    discord_reply(['error' => 'temporarily unavailable'], 503);
    exit;
}
if (!$verified) {
    discord_reply(['error' => 'invalid request signature'], 401);
    exit;
}
$in = json_decode($body, true);
if (!is_array($in)) {
    discord_reply(['error' => 'bad json'], 400);
    exit;
}

$GLOBALS['bot_diag_module']=bot_diag_module($in);
// 1 = PING : Discord vérifie l'adresse quand on l'enregistre dans le portail
if ((int) ($in['type'] ?? 0) === 1) {
    discord_reply(['type' => 1]);
    exit;
}

require __DIR__ . '/../src/bot_interactions.php';
$failureReply = static fn(string $text): array => (int) ($in['type'] ?? 0) === 4
    ? ['type' => 8, 'data' => ['choices' => []]]
    : discord_private($text);
try {
    discord_reply(bot_handle_interaction($in));
} catch (UserError $e) {
    $GLOBALS['bot_diag_outcome'] = $e->diagnosticReason !== null
        ? 'Refus applicatif · ' . $e->diagnosticReason
        : 'Refus applicatif';
    discord_reply($failureReply($e->getMessage()));
} catch (Throwable $e) {
    if ($e instanceof PDOException && db_is_busy($e)) {
        $GLOBALS['bot_diag_outcome']='Base temporairement occupée';
        discord_reply($failureReply('Legacy est temporairement occupé. Réessaie dans un instant.'));
    } else {
        $GLOBALS['bot_diag_outcome']='Erreur technique';
        error_log('Interactions Discord : '.get_class($e));
        discord_reply($failureReply('Erreur technique. Réessaie depuis le RaidPlanner.'));
    }
}
