<?php
declare(strict_types=1);

function legacy_wording(string $value): string
{
    $old = 'flu[x][\s\x{a0}]+tendu';
    return preg_replace([
        "~\bensemble en $old\b~iu",
        "~\blégendaires en $old\b~iu",
        "~\brejoins le $old\b~iu",
        "~\bdans le $old\b~iu",
        "~\ben $old\b~iu",
        "~\b$old\b~iu",
    ], ['Ensemble sous la bannière Legacy', 'légendaires ensemble', 'rejoins la Légion', 'au sein de la Légion', 'avec la Légion', 'Legacy'], $value) ?? $value;
}

/** Préserve les clés et la représentation des nombres dans les réglages JSON. */
function legacy_stored_text(string $value): string
{
    json_decode($value);
    if (json_last_error() !== JSON_ERROR_NONE) return legacy_wording($value);
    return preg_replace_callback('~"(?:[^"\\\\]++|\\\\.)*+"(\s*:)?~s', static function (array $match): string {
        if (isset($match[1])) return $match[0];
        $text = json_decode($match[0], true, flags: JSON_THROW_ON_ERROR);
        $new = legacy_wording($text);
        return $text === $new ? $match[0] : json_encode($new, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR);
    }, $value) ?? $value;
}

function migrate_legacy_wording(PDO $pdo): void
{
    $write = $pdo->prepare('UPDATE kv SET value=? WHERE key=?');
    $keys = "key IN ('bot_integration_settings','daeva_journal_settings','portal_discord_message') OR key GLOB 'portal_widget_description_*'";
    foreach ($pdo->query("SELECT key,value FROM kv WHERE $keys")->fetchAll(PDO::FETCH_ASSOC) as $row) {
        $new = legacy_stored_text($row['value']);
        if ($new === $row['value']) continue;
        $write->execute([$new, $row['key']]);
        if ($row['key'] === 'bot_integration_settings') {
            $ref = json_decode((string) $pdo->query("SELECT value FROM kv WHERE key='bot_integration_message'")->fetchColumn(), true);
            if ($ref) $pdo->exec("INSERT OR REPLACE INTO kv(key,value) VALUES ('bot_integration_refresh','1')");
        }
    }
    foreach (['draft_title','draft_body','published_title','published_body'] as $field) {
        $write = $pdo->prepare("UPDATE portal_blocks SET $field=? WHERE block_key=?");
        foreach ($pdo->query("SELECT block_key,$field FROM portal_blocks WHERE $field IS NOT NULL")->fetchAll(PDO::FETCH_ASSOC) as $row) {
            $new = legacy_stored_text($row[$field]);
            if ($new !== $row[$field]) $write->execute([$new, $row['block_key']]);
        }
    }
}
