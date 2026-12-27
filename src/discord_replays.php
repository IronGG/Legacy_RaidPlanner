<?php
declare(strict_types=1);

/** À appeler dans la même transaction d'écriture que l'action. */
function discord_reserve_interaction(string $id): bool
{
    $now = time();
    // Respecte les interactions enregistrées dans l'ancien stockage jusqu'à leur expiration.
    $legacy = kv_get('bot_replay_'.$id);
    if ($legacy !== '' && (int) $legacy >= $now - 600) return false;
    return q(<<<'SQL'
        INSERT INTO discord_interaction_replays(interaction_id,expires_at) VALUES(?,?)
        ON CONFLICT(interaction_id) DO UPDATE SET expires_at=excluded.expires_at
        WHERE discord_interaction_replays.expires_at<=?
        SQL, [$id,$now+900,$now])->rowCount() === 1;
}

function discord_prune_interaction_replays(int $now): void
{
    q('DELETE FROM discord_interaction_replays WHERE interaction_id IN (
        SELECT interaction_id FROM discord_interaction_replays WHERE expires_at<=? ORDER BY expires_at LIMIT 500
    )', [$now]);
    q("DELETE FROM kv WHERE key IN (SELECT key FROM kv WHERE key GLOB 'bot_replay_[0-9]*'
        AND CAST(value AS INTEGER)<? LIMIT 500)", [$now-600]);
}
