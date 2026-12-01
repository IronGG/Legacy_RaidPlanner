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
    $db->exec('CREATE TABLE IF NOT EXISTS profile_samples (ts INTEGER NOT NULL, action TEXT NOT NULL, total REAL NOT NULL, bootstrap REAL NOT NULL, sql_ms REAL NOT NULL, sql_n INTEGER NOT NULL, aion_ms REAL NOT NULL, aion_n INTEGER NOT NULL, render_ms REAL)');
    $db->exec('CREATE INDEX IF NOT EXISTS profile_samples_ts ON profile_samples(ts)');
    return $db;
}
function perf_start(): void {
    if (PHP_SAPI === 'cli' || !perf_enabled()) return;
    $page = basename($_SERVER['SCRIPT_NAME'] ?? '');
    $profile = in_array($page, ['profile.php','account_settings.php'], true);
    if (!$profile && !in_array($page, ['index.php','profile.php','members.php','raid_progress.php','raid_legion.php','checklist.php','room.php','room_new.php','room_edit.php','war.php','admin.php','api.php'], true)) return;
    if ($page === 'profile.php' && ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'POST') $page = 'profile.php (POST)';
    $start = (float) ($_SERVER['REQUEST_TIME_FLOAT'] ?? microtime(true));
    $sample = $profile || mt_rand(1, 20) === 1;
    if ($profile) {
        $form = $_POST['form'] ?? '';
        $allowed = ['alt_search','alt_link','alt_refresh','sync','hero_role','avatar_upload','avatar_remove','character_save','character_delete','character_remove_main','account_permissions','make_leader','delete','discord','password'];
        $action = ($_SERVER['REQUEST_METHOD'] ?? 'GET') === 'GET' ? 'GET' : (in_array($form, $allowed, true) ? $form : 'autre');
        $GLOBALS['perf_profile'] = ['action'=>$action,'start'=>$start,'bootstrap'=>0.0,'sql_ms'=>0.0,'sql_n'=>0,'aion_ms'=>0.0,'aion_n'=>0,'render_start'=>null,'render_ms'=>null];
    }
    register_shutdown_function(static function () use ($page, $start, $sample, $profile): void {
        $ms = max(0, (microtime(true) - $start) * 1000);
        $last = error_get_last();
        $failed = http_response_code() >= 500 || ($last && in_array($last['type'], [E_ERROR,E_PARSE,E_CORE_ERROR,E_COMPILE_ERROR,E_USER_ERROR], true));
        if ((!$sample && !$failed && $ms < 500) || !perf_enabled()) return;
        try {
            $db = perf_db();
            $st = $db->prepare('INSERT INTO samples VALUES (?, ?, ?, ?, ?)');
            $st->execute([time(), $page, $ms, memory_get_peak_usage(true), (int)$failed]);
            if ($profile) {
                $d = $GLOBALS['perf_profile'];
                $db->prepare('INSERT INTO profile_samples VALUES (?,?,?,?,?,?,?,?,?)')->execute([time(),$page.' / '.$d['action'],$ms,$d['bootstrap'],$d['sql_ms'],$d['sql_n'],$d['aion_ms'],$d['aion_n'],$d['render_ms']]);
            }
            if (mt_rand(1, 100) === 1) {
                $db->exec('DELETE FROM samples WHERE ts < ' . (time()-30*86400));
                $db->exec('DELETE FROM profile_samples WHERE ts < ' . (time()-30*86400));
            }
        } catch (Throwable $e) { /* La surveillance ne doit jamais interrompre une page. */ }
    });
}

function perf_profile_timer(): ?int { return isset($GLOBALS['perf_profile']) ? hrtime(true) : null; }
function perf_profile_add(string $kind, ?int $start): void {
    if ($start === null) return;
    $GLOBALS['perf_profile'][$kind.'_ms'] += (hrtime(true)-$start)/1e6;
    $GLOBALS['perf_profile'][$kind.'_n']++;
}
function perf_profile_mark(string $stage): void {
    if (!isset($GLOBALS['perf_profile'])) return;
    $d =& $GLOBALS['perf_profile'];
    if ($stage === 'bootstrap') $d['bootstrap'] = (microtime(true)-$d['start'])*1000;
    if ($stage === 'render_start') $d['render_start'] = hrtime(true);
    if ($stage === 'render_end' && $d['render_start'] !== null) $d['render_ms'] = (hrtime(true)-$d['render_start'])/1e6;
}
