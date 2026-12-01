<?php
declare(strict_types=1);

// La clé est propre à cette installation et ne doit jamais être distribuée.
function discord_credential_key(bool $create = false): string
{
    $path = APP_ROOT . '/data/discord.key';
    if (!is_file($path) && $create) {
        $key = random_bytes(32);
        discord_private_write($path, bin2hex($key));
    }
    $hex = is_file($path) ? @file_get_contents($path) : false;
    if (!is_string($hex) || strlen($hex) !== 64 || !ctype_xdigit($hex)) {
        throw new DiscordError('Clé de chiffrement Discord absente ou invalide.');
    }
    return hex2bin($hex);
}

function discord_private_write(string $path, string $contents): void
{
    $tmp = tempnam(dirname($path), '.discord-');
    if ($tmp === false) throw new DiscordError('Stockage privé Discord indisponible.');
    try {
        if (!chmod($tmp, 0600) || file_put_contents($tmp, $contents) !== strlen($contents) || !rename($tmp, $path)) {
            throw new DiscordError('Impossible d’enregistrer la configuration privée Discord.');
        }
        if (function_exists('opcache_invalidate')) @opcache_invalidate($path, true);
    } finally {
        if (is_file($tmp)) @unlink($tmp);
    }
}

function discord_credentials_read(): array
{
    $file = APP_ROOT . '/data/discord.php';
    $data = is_file($file) ? (array) require $file : [];
    if (isset($data['bot_token_encrypted'])) {
        if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_decrypt')) throw new DiscordError('Extension Sodium indisponible.');
        $raw = base64_decode((string)$data['bot_token_encrypted'], true);
        if ($raw === false || strlen($raw) < 40) throw new DiscordError('Jeton chiffré invalide.');
        $token = sodium_crypto_aead_xchacha20poly1305_ietf_decrypt(substr($raw,24), 'legacy-discord-token', substr($raw,0,24), discord_credential_key());
        if ($token === false) throw new DiscordError('Impossible de déchiffrer le jeton Discord.');
        $data['bot_token'] = $token;
    }
    return $data;
}

function discord_credentials_save(array $changes): void
{
    if (!function_exists('sodium_crypto_aead_xchacha20poly1305_ietf_encrypt')) throw new DiscordError('Extension Sodium indisponible.');
    $lock = @fopen(APP_ROOT . '/data/discord.lock', 'c');
    if (!$lock) throw new DiscordError('Stockage privé Discord indisponible.');
    try {
        @chmod(APP_ROOT . '/data/discord.lock',0600);
        if (!flock($lock, LOCK_EX)) throw new DiscordError('Configuration Discord occupée.');
        $data = array_replace(discord_credentials_read(), $changes);
        $token = (string)($data['bot_token'] ?? '');
        if ($token === '') throw new DiscordError('Renseigne le jeton Discord.');
        $nonce = random_bytes(24);
        $data['bot_token_encrypted'] = base64_encode($nonce . sodium_crypto_aead_xchacha20poly1305_ietf_encrypt($token, 'legacy-discord-token', $nonce, discord_credential_key(true)));
        unset($data['bot_token']);
        $data['cron_key'] ??= bin2hex(random_bytes(24));
        discord_private_write(APP_ROOT . '/data/discord.php', "<?php\nreturn " . var_export($data,true) . ";\n");
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
    discord_secrets(true);
}
