<?php
declare(strict_types=1);

function daeva_media_dir(): string
{
    $dir = dirname(cfg('db_path')) . '/daeva-media';
    if (!is_dir($dir) && !@mkdir($dir, 0750, true) && !is_dir($dir)) {
        throw new RuntimeException('Cache graphique Daeva inaccessible.');
    }
    return $dir;
}

function daeva_icon_path(string $url, string $dir): ?string
{
    if (!preg_match('~\Ahttps://assets\.playnccdn\.com/(?:static-aion2-gamedata/resources|static-aion2/characters/img)/[a-zA-Z0-9_./-]+\.(?:png|webp|jpe?g)\z~i', $url)
        || str_contains($url, '..')) return null;
    return $dir . '/icon-' . hash('sha256', $url) . '.img';
}

function daeva_node_icon(array $node, string $class): string
{
    $grade = strtolower((string) ($node['grade'] ?? ''));
    if (($node['type'] ?? '') === 'Start') {
        $icon = aion_class_emblem($class);
        if ($icon && preg_match('/class_icon_([a-z]+)\.png$/D', $icon, $parts)) $grade = 'start_' . $parts[1];
    } elseif (in_array($grade, ['common', 'rare', 'legend', 'unique'], true) && !empty($node['open'])) {
        $grade .= '_open';
    }
    if (preg_match('/^(?:start_[a-z]+|(?:common|rare|legend|unique)(?:_open)?)$/D', $grade)) {
        return 'https://assets.playnccdn.com/static-aion2/characters/img/daevanion/board_icon_' . $grade . '.png';
    }
    return (string) ($node['icon'] ?? '');
}

/** Téléchargement de ressources statiques lors d’une préparation explicite ou après une actualisation web. */
function daeva_prepare_icons(array $data, string $class): int
{
    if (!function_exists('curl_multi_init')) return 0;
    $dir = daeva_media_dir();
    $urls = array_column(array_merge($data['equipment'] ?? [], $data['skills'] ?? [], array_filter($data['companions'] ?? [], 'is_array')), 'icon');
    foreach ($data['boards'] ?? [] as $board) {
        foreach ($board['nodeList'] ?? [] as $node) {
            if (($node['type'] ?? '') !== 'None') $urls[] = daeva_node_icon($node, $class);
        }
    }
    $pending = [];
    foreach (array_unique(array_filter($urls, 'is_string')) as $url) {
        $path = daeva_icon_path($url, $dir);
        if ($path && !is_file($path)) $pending[$url] = $path;
    }
    if (!$pending) return 0;
    $lock = fopen($dir . '/icons.lock', 'c');
    if (!$lock) return 0;
    $saved = 0;
    try {
        if (!flock($lock, LOCK_EX | LOCK_NB)) return 0;
        $started = microtime(true);
        foreach (array_chunk($pending, 12, true) as $batch) {
            if (microtime(true) - $started > 7) break;
            $multi = curl_multi_init();
            $requests = [];
            $bytes = [];
            foreach ($batch as $url => $path) {
                if (is_file($path)) continue;
                $bytes[$url] = '';
                $request = curl_init($url);
                curl_setopt_array($request, [
                    CURLOPT_TIMEOUT => 2, CURLOPT_CONNECTTIMEOUT => 1, CURLOPT_FOLLOWLOCATION => false,
                    CURLOPT_WRITEFUNCTION => static function ($handle, string $chunk) use (&$bytes, $url): int {
                        if (strlen($bytes[$url]) + strlen($chunk) > 512 * 1024) return 0;
                        $bytes[$url] .= $chunk;
                        return strlen($chunk);
                    },
                ]);
                curl_multi_add_handle($multi, $request);
                $requests[$url] = $request;
            }
            do {
                $result = curl_multi_exec($multi, $active);
                if ($active && curl_multi_select($multi, 0.1) === -1) usleep(1000);
            } while ($active && $result === CURLM_OK);
            foreach ($requests as $url => $request) {
                if (curl_getinfo($request, CURLINFO_RESPONSE_CODE) === 200) {
                    $format = @getimagesizefromstring($bytes[$url]);
                    if ($format && $format[0] <= 512 && $format[1] <= 512 && in_array($format['mime'], ['image/png','image/webp','image/jpeg'], true)
                        && daeva_media_write($batch[$url], $bytes[$url])) $saved++;
                }
                curl_multi_remove_handle($multi, $request);
            }
            curl_multi_close($multi);
        }
    } finally {
        fclose($lock);
    }
    return $saved;
}

function daeva_media_write(string $path, string $bytes): bool
{
    $temporary = tempnam(dirname($path), 'temp-');
    if ($temporary === false) return false;
    try {
        return file_put_contents($temporary, $bytes) === strlen($bytes) && rename($temporary, $path);
    } finally {
        if (is_file($temporary)) @unlink($temporary);
    }
}
