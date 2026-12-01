<?php
declare(strict_types=1);

function perf_path(): string { return dirname(cfg('db_path')) . '/performance.sqlite'; }
function perf_disabled_path(): string { return dirname(cfg('db_path')) . '/performance.disabled'; }
function perf_enabled(): bool { return !is_file(perf_disabled_path()); }
function perf_db(): PDO {
    $db = new PDO('sqlite:' . perf_path(), null, null, [PDO::ATTR_ERRMODE => PDO::ERRMODE_EXCEPTION]);
    $db->exec('PRAGMA busy_timeout=20');
    $db->exec('CREATE TABLE IF NOT EXISTS samples (ts INTEGER NOT NULL, page TEXT NOT NULL, ms REAL NOT NULL, mem INTEGER NOT NULL, failed INTEGER NOT NULL)');
    $db->exec('CREATE INDEX IF NOT EXISTS samples_ts ON samples(ts)');
    return $db;
}
function perf_start(): void {
    if (PHP_SAPI === 'cli' || !perf_enabled()) return;
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    if (!in_array($page, ['index.php','profile.php','members.php','raid_progress.php','raid_legion.php','checklist.php','room.php','room_new.php','room_edit.php','war.php','admin.php','api.php'], true)) return;
    $start = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
    $sample = mt_rand(1, 20) === 1;
    register_shutdown_function(static function () use ($page, $start, $sample): void {
        $ms = max(0, (microtime(true) - $start) * 1000);
        $last = error_get_last();
        $failed = http_response_code() >= 500 || ($last && in_array($last['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR], true));
        if ((!$sample && !$failed && $ms < 500) || !perf_enabled()) return;
        try {
            $db = perf_db();
            $st = $db->prepare('INSERT INTO samples VALUES (?, ?, ?, ?, ?)');
            $st->execute([time(), $page, $ms, memory_get_peak_usage(true), (int)$failed]);
            if (mt_rand(1, 100) === 1) $db->exec('DELETE FROM samples WHERE ts < ' . (time()-30*86400));
        } catch (Throwable $e) { /* La surveillance ne doit jamais interrompre une page. */ }
    });
}
