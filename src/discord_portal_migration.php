<?php
declare(strict_types=1);

function migrate_discord_portal(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS discord_jobs (
                id INTEGER PRIMARY KEY,
                job_key TEXT NOT NULL UNIQUE,
                module TEXT NOT NULL,
                action TEXT NOT NULL,
                target TEXT NOT NULL,
                state TEXT NOT NULL DEFAULT 'pending'
                    CHECK (state IN ('pending','running','done','failed','uncertain')),
                available_at INTEGER NOT NULL,
                attempts INTEGER NOT NULL DEFAULT 0,
                revision INTEGER NOT NULL DEFAULT 1,
                coalesce INTEGER NOT NULL CHECK (coalesce IN (0,1)),
                replay_safe INTEGER NOT NULL CHECK (replay_safe IN (0,1)),
                lease_token TEXT,
                lease_until INTEGER,
                updated_at INTEGER NOT NULL,
                enqueued_at INTEGER NOT NULL DEFAULT 0,
                last_result TEXT
            );
            CREATE INDEX IF NOT EXISTS discord_jobs_ready ON discord_jobs(module,state,available_at,id);
            CREATE INDEX IF NOT EXISTS discord_jobs_leases ON discord_jobs(module,state,lease_until);
            CREATE TABLE IF NOT EXISTS discord_interaction_replays (
                interaction_id TEXT PRIMARY KEY NOT NULL,
                expires_at INTEGER NOT NULL
            );
            CREATE INDEX IF NOT EXISTS discord_interaction_replay_expiry ON discord_interaction_replays(expires_at);
            CREATE TABLE IF NOT EXISTS portal_discord_announcements (
                module TEXT NOT NULL,
                item_key TEXT NOT NULL,
                payload TEXT,
                channel_id TEXT,
                message_id TEXT,
                PRIMARY KEY (module,item_key)
            ) WITHOUT ROWID;
            SQL);
        $columns = $pdo->query("PRAGMA table_info('discord_jobs')")->fetchAll();
        $columns = array_column($columns, 'name');
        if (!in_array('enqueued_at', $columns, true)) {
            $pdo->exec('ALTER TABLE discord_jobs ADD COLUMN enqueued_at INTEGER NOT NULL DEFAULT 0');
            $pdo->exec('UPDATE discord_jobs SET enqueued_at=MIN(available_at,updated_at)');
        }
        if (!in_array('last_result', $columns, true)) {
            $pdo->exec('ALTER TABLE discord_jobs ADD COLUMN last_result TEXT');
        }
        $pdo->exec('CREATE INDEX IF NOT EXISTS discord_jobs_waiting ON discord_jobs(state,available_at,enqueued_at)');
        if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 45) {
            $pdo->exec('PRAGMA user_version = 45');
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $exception) {
        $pdo->exec('ROLLBACK');
        throw $exception;
    }
}
