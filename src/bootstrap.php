<?php
declare(strict_types=1);

// Les erreurs techniques restent dans les journaux, jamais dans la réponse HTTP.
if (PHP_SAPI !== 'cli') {
    ini_set('display_errors', '0');
    ini_set('log_errors', '1');
}

define('APP_ROOT', dirname(__DIR__));
$GLOBALS['config'] = require APP_ROOT . '/config.php';

require __DIR__ . '/helpers.php';
require __DIR__ . '/performance.php';
perf_start();
require __DIR__ . '/lists.php';
require __DIR__ . '/db.php';
require __DIR__ . '/site_features.php';
require __DIR__ . '/daeva_journal.php';
require __DIR__ . '/auth.php';
require __DIR__ . '/account_avatar.php';
require __DIR__ . '/rooms.php';
require __DIR__ . '/wars.php';
require __DIR__ . '/discord.php';
require __DIR__ . '/options.php';
require __DIR__ . '/aion.php';
require __DIR__ . '/characters.php';
require __DIR__ . '/backup.php';
require __DIR__ . '/privacy.php';
require __DIR__ . '/background.php';
require __DIR__ . '/weekly.php';
require __DIR__ . '/view.php';
require __DIR__ . '/room_view.php';
require __DIR__ . '/war_view.php';

date_default_timezone_set(cfg('timezone'));
mb_internal_encoding('UTF-8');

if (PHP_SAPI !== 'cli') {
    send_security_headers();
    if (!defined('NO_SESSION')) {
        start_session();
        // Toute requête POST doit porter le jeton CSRF de la session.
        if (is_post()) {
            csrf_check();
        }
        // Un compte pas encore vérifié ne voit que l'accueil et son compte.
        enforce_verified_access();
        if (!defined('SKIP_WEEKLY_RESET')) {
            // Avant tout traitement, pour que la page et les inscriptions voient déjà la nouvelle semaine.
            weekly_reset_if_due();
        }
    }
}
