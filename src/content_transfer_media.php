<?php
declare(strict_types=1);

const CONTENT_MEDIA_FOLDERS = [
    'raids' => ['Images de raids', 'assets/raids', 'image'],
    'dungeons' => ['Images de donjons', 'assets/dungeons', 'image'],
    'backgrounds' => ['Décors', 'assets/Background', 'image'],
    'classes' => ['Classes', 'assets/classes', 'image'],
    'icons' => ['Icônes personnalisées', 'assets/classes/custom', 'image'],
    'docs' => ['Images doc', 'assets/docs', 'image'],
    'banners' => ['Bannières', 'assets/portal/bannieres', 'image'],
    'emblems' => ['Emblèmes', 'assets/portal/emblemes', 'image'],
    'news' => ['Actualités', 'assets/portal/actualites', 'image'],
    'gallery' => ['Galerie', 'assets/portal/galerie', 'image'],
    'anthems' => ['Hymnes', 'assets/portal/hymnes', 'audio'],
    'videos' => ['Vidéos', 'assets/portal/videos', 'video'],
];

const CONTENT_MEDIA_MIME = [
    'jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp',
    'gif'=>'image/gif', 'mp3'=>'audio/mpeg', 'mp4'=>'video/mp4', 'webm'=>'video/webm',
];

function content_media_type(string $folder, mixed $name): ?string
{
    if (!isset(CONTENT_MEDIA_FOLDERS[$folder]) || !is_string($name)
        || !preg_match('/\A[a-z0-9_-]{1,120}\.[a-z0-9]{2,5}\z/iD', $name)) {
        return null;
    }
    $mime = CONTENT_MEDIA_MIME[strtolower(pathinfo($name, PATHINFO_EXTENSION))] ?? '';
    return str_starts_with($mime, CONTENT_MEDIA_FOLDERS[$folder][2] . '/') ? $mime : null;
}

function content_media_path(string $folder, string $name): string
{
    return __DIR__ . '/../public/' . CONTENT_MEDIA_FOLDERS[$folder][1] . '/' . $name;
}

function content_media_inventory(string $folder): array
{
    $files = [];
    foreach (glob(content_media_path($folder, '') . '*') ?: [] as $path) {
        $name = basename($path);
        if (content_media_type($folder, $name) && is_file($path) && !is_link($path)) {
            $files[] = $name;
        }
    }
    natcasesort($files);
    return $files;
}

function content_media_valid(string $bytes, string $mime): bool
{
    if ((new finfo(FILEINFO_MIME_TYPE))->buffer($bytes) !== $mime) {
        return false;
    }
    if (!str_starts_with($mime, 'image/')) {
        return true;
    }
    $image = @getimagesizefromstring($bytes);
    return $image && $image['mime'] === $mime && $image[0] <= 6000 && $image[1] <= 6000;
}

function content_media_destination(array $item, string $bytes): ?string
{
    $path = content_media_path($item['folder'], $item['name']);
    if (!file_exists($path) && !is_link($path)) {
        return $path;
    }
    if (is_file($path) && !is_link($path) && hash_file('sha256', $path) === hash('sha256', $bytes)) {
        return null;
    }
    $name = pathinfo($item['name'], PATHINFO_FILENAME);
    $ext = pathinfo($item['name'], PATHINFO_EXTENSION);
    $suffix = substr(hash('sha256', $bytes), 0, 12);
    $alternative = content_media_path($item['folder'], substr($name, 0, 100) . '-' . $suffix . '.' . $ext);
    return file_exists($alternative) || is_link($alternative) ? null : $alternative;
}

function content_media_write(string $path, string $bytes, array &$created): void
{
    $directory = dirname($path);
    if (is_link($directory) || is_link(dirname($directory))
        || (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory))) {
        throw new RuntimeException('Dossier de destination indisponible.');
    }
    $handle = @fopen($path, 'xb');
    if ($handle === false) {
        throw new RuntimeException('Impossible de créer le média.');
    }
    $created[] = $path;
    try {
        if (fwrite($handle, $bytes) !== strlen($bytes)) {
            throw new RuntimeException('Écriture incomplète du média.');
        }
    } finally {
        fclose($handle);
    }
}
