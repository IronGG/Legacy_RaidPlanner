<?php
declare(strict_types=1);

function activity_image_directory(string $kind): string
{
    return 'assets/' . match ($kind) {
        'raid' => 'raids',
        'dungeon' => 'dungeons',
    };
}

function activity_image_from_library(string $kind, mixed $name): ?string
{
    if (!is_string($name) || !preg_match('/\A[a-z0-9_-]+\.(?:jpe?g|png|webp)\z/iD', $name)) {
        return null;
    }
    $relative = activity_image_directory($kind) . '/' . $name;
    $path = __DIR__ . '/../public/' . $relative;
    if (is_link(dirname($path)) || is_link($path) || !is_file($path) || !is_readable($path)) {
        return null;
    }
    $size = @filesize($path);
    $info = $size > 0 && $size <= 5 * 1024 * 1024 ? @getimagesize($path) : false;
    $expected = ['jpg'=>'image/jpeg', 'jpeg'=>'image/jpeg', 'png'=>'image/png', 'webp'=>'image/webp'][strtolower(pathinfo($name, PATHINFO_EXTENSION))];
    return $info && $info[0] <= 6000 && $info[1] <= 6000 && $info['mime'] === $expected
        && (new finfo(FILEINFO_MIME_TYPE))->file($path) === $expected ? $relative : null;
}

function activity_image_library(string $kind): array
{
    $files = [];
    foreach (glob(__DIR__ . '/../public/' . activity_image_directory($kind) . '/*') ?: [] as $path) {
        $name = basename($path);
        if (($url = activity_image_from_library($kind, $name)) !== null) {
            $files[$name] = $url;
        }
    }
    uksort($files, 'strnatcasecmp');
    return $files;
}
