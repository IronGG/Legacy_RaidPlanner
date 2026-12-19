<?php
// Point d’entrée HTTPS du planificateur : tâches Discord et collecte des flux AION 2.
define('NO_SESSION', true);
require __DIR__ . '/../src/bootstrap.php';

header('Content-Type: text/plain; charset=utf-8');
header('Cache-Control: no-store');

$key = (string) (discord_secrets()['cron_key'] ?? '');
if (!in_array($_SERVER['REQUEST_METHOD'] ?? '', ['GET', 'POST'], true)) {
    header('Allow: GET, POST');
    http_response_code(405);
    exit;
}
$provided = $_SERVER['HTTP_X_CRON_KEY'] ?? $_GET['key'] ?? '';
if ($key === '' || !is_string($provided) || !hash_equals($key, $provided)) {
    http_response_code(403);
    exit("Clé absente ou fausse.\n");
}
if (function_exists('set_time_limit')) @set_time_limit(60);
echo implode("\n", discord_cron()), "\n";
