<?php
declare(strict_types=1);

function aion_retry_at(array $headers, int $now): int
{
    $retryAt = $now + 3600;
    foreach ($headers as $header) {
        if (stripos($header, 'Retry-After:') !== 0) {
            continue;
        }
        $value = trim(substr($header, strlen('Retry-After:')));
        $requested = ctype_digit($value)
            ? $now + min((int) $value, PHP_INT_MAX - $now)
            : strtotime($value, $now);
        $retryAt = max($retryAt, $requested ?: 0);
    }
    return $retryAt;
}

function aion_settings(): array
{
    static $settings;
    return $settings ??= array_replace([
        'enabled' => (bool) cfg('aion_sync'),
        'region' => (string) cfg('aion_region'),
        'server_id' => (int) cfg('aion_server_id'),
        'server_name' => (string) cfg('aion_server_name'),
        'refresh_hours' => (int) cfg('aion_refresh_hours'),
        'search_url' => AION_SEARCH_URL,
        'info_url' => AION_INFO_URL,
        'search_timeout' => 10,
        'info_timeout' => 10,
        'news_timeout' => 6,
        'pause_ms' => 400,
        'equipment_character_seconds' => 300,
        'equipment_account_seconds' => 30,
    ], json_decode(kv_get('aion_settings', '{}'), true) ?: []);
}

function aion_save_equipment_limits(array $input): void
{
    $settings = aion_settings();
    foreach (['equipment_character_seconds' => [300, 3600], 'equipment_account_seconds' => [30, 600]] as $key => [$min, $max]) {
        $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($value === false) throw new InvalidArgumentException('Vérifie les délais d’actualisation de l’équipement.');
        $settings[$key] = $value;
    }
    kv_set('aion_settings', json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}

function aion_save_settings(array $input): void
{
    $settings = aion_settings();
    $settings['enabled'] = ($input['enabled'] ?? null) === '1';
    $region = $input['region'] ?? null;
    $serverName = is_string($input['server_name'] ?? null) ? trim($input['server_name']) : '';
    if (!in_array($region, ['nae', 'naw', 'eu', 'la', 'as'], true)
        || $serverName === '' || !mb_check_encoding($serverName, 'UTF-8') || mb_strlen($serverName) > 80) {
        throw new InvalidArgumentException('Vérifie la région et le nom du serveur.');
    }
    $settings['region'] = $region;
    $settings['server_name'] = $serverName;
    foreach (['server_id' => [1, 999999], 'refresh_hours' => [1, 168], 'search_timeout' => [2, 10],
        'info_timeout' => [2, 10], 'news_timeout' => [2, 10], 'pause_ms' => [400, 2000]] as $key => [$min, $max]) {
        $value = filter_var($input[$key] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => $min, 'max_range' => $max]]);
        if ($value === false) {
            throw new InvalidArgumentException('Vérifie les valeurs numériques et leurs limites.');
        }
        $settings[$key] = $value;
    }
    foreach (['search_url', 'info_url'] as $key) {
        $url = is_string($input[$key] ?? null) ? trim($input[$key]) : '';
        if (!preg_match('~\Ahttps://(?:api-search\.plaync\.com|aion2\.plaync\.com)/[a-zA-Z0-9/_-]+\z~', $url)
            || strlen($url) > 300) {
            throw new InvalidArgumentException('Utilise une adresse HTTPS officielle AION 2, sans paramètres.');
        }
        $settings[$key] = $url;
    }
    kv_set('aion_settings', json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
}
