<?php
declare(strict_types=1);

function migrate_portal(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS portal_blocks (
                block_key TEXT PRIMARY KEY NOT NULL,
                draft_title TEXT NOT NULL,
                draft_body TEXT NOT NULL,
                published_title TEXT,
                published_body TEXT,
                revision INTEGER NOT NULL
            )
            SQL);
        if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 41) {
            $pdo->exec('PRAGMA user_version = 41');
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function migrate_portal_media(PDO $pdo): void
{
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $schema = $pdo->query("SELECT sql FROM sqlite_master WHERE type='table' AND name='portal_media'")->fetchColumn();
        $rebuild = is_string($schema) && !str_contains($schema, "'emblem'");
        if ($rebuild) {
            $columns = $pdo->query('PRAGMA table_info(portal_media)')->fetchAll(PDO::FETCH_ASSOC);
            $source = in_array('source_file', array_column($columns, 'name'), true) ? 'source_file' : 'NULL';
            $sequence = (int) $pdo->query("SELECT seq FROM sqlite_sequence WHERE name='portal_media'")->fetchColumn();
            $pdo->exec('ALTER TABLE portal_media RENAME TO portal_media_before_emblems');
        }
        $pdo->exec(<<<'SQL'
            CREATE TABLE IF NOT EXISTS portal_media (
                id INTEGER PRIMARY KEY AUTOINCREMENT,
                kind TEXT NOT NULL CHECK (kind IN ('banner', 'gallery', 'audio', 'emblem')),
                label TEXT NOT NULL,
                mime TEXT NOT NULL,
                members_only INTEGER NOT NULL CHECK (members_only IN (0, 1)),
                content BLOB NOT NULL,
                source_file TEXT
            )
            SQL);
        $columns = $pdo->query('PRAGMA table_info(portal_media)')->fetchAll(PDO::FETCH_ASSOC);
        if (!in_array('source_file', array_column($columns, 'name'), true)) {
            $pdo->exec('ALTER TABLE portal_media ADD COLUMN source_file TEXT');
        }
        if ($rebuild) {
            $pdo->exec("INSERT INTO portal_media (id,kind,label,mime,members_only,content,source_file)
                       SELECT id,kind,label,mime,members_only,content,$source FROM portal_media_before_emblems");
            $pdo->exec('DROP TABLE portal_media_before_emblems');
            $pdo->exec("INSERT INTO sqlite_sequence (name,seq)
                        SELECT 'portal_media',0 WHERE NOT EXISTS (SELECT 1 FROM sqlite_sequence WHERE name='portal_media')");
            $pdo->prepare("UPDATE sqlite_sequence SET seq=MAX(seq,CAST(? AS INTEGER)) WHERE name='portal_media'")->execute([$sequence]);
        }
        if ((int) $pdo->query('PRAGMA user_version')->fetchColumn() < 44) {
            $pdo->exec('PRAGMA user_version = 44');
        }
        $pdo->exec('COMMIT');
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}
