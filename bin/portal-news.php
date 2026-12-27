<?php
declare(strict_types=1);

if (PHP_SAPI !== 'cli') {
    exit;
}

require __DIR__ . '/../src/bootstrap.php';
require_once __DIR__ . '/../src/portal_news_collect.php';

$result = portal_news_collect();
echo implode("\n", $result['lines']), "\n";
exit($result['failed'] ? 1 : 0);
