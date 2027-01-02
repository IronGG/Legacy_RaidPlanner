<?php
declare(strict_types=1);

define('SKIP_WEEKLY_RESET', true);
require __DIR__ . '/../src/bootstrap.php';
require __DIR__ . '/../src/portal_media.php';
require __DIR__ . '/../src/portal_visibility.php';

$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';
if (!in_array($method, ['GET', 'HEAD'], true)) {
    header('Allow: GET, HEAD');
    http_response_code(405);
    exit;
}
$id = filter_input(INPUT_GET, 'id', FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
$me = current_member();
session_write_close();
header('Cache-Control: private, no-store');
$media = false;
if (isset($_GET['preview'])) {
    $kind = $_GET['kind'] ?? null;
    $name = $_GET['file'] ?? null;
    if ($me && site_has_permission($me, 'manage_portal_layout') && in_array($kind, ['banner', 'audio', 'emblem'], true)
        && is_string($name) && in_array($name, portal_media_files($kind), true)) {
        $path = portal_media_file_path($kind, $name);
        try {
            $mime = portal_media_validate($kind, $path);
            $content = @file_get_contents($path);
            if ($content !== false) {
                $media = ['mime' => $mime, 'content' => $content];
            }
        } catch (InvalidArgumentException $e) {
            http_response_code(415);
            exit;
        }
    }
} elseif ($id) {
    $media = q(
        "SELECT kind, mime, content, source_file FROM portal_media WHERE id = ? AND kind IN ('banner', 'audio', 'emblem') AND members_only <= ?",
        [$id, (int) ($me !== null)]
    )->fetch();
    $editor = ($_GET['editor'] ?? null) === '1' && $me && site_has_permission($me, 'manage_portal_layout');
    if ($media && !$editor && !portal_can_view($media['kind'], $me)) {
        $media = false;
    }
}
if (!$media) {
    http_response_code(404);
    exit;
}

$content = $media['content'];
if (($name = $media['source_file'] ?? null) !== null) {
    if ($name !== basename($name) || str_contains($name, chr(92)) || str_contains($name, ':')
        || $name === '.' || $name === '..' || str_contains($name, chr(0))) {
        http_response_code(404);
        exit;
    }
    $path = portal_media_file_path($media['kind'], $name);
    $content = is_file($path) && !is_link($path) ? @file_get_contents($path) : false;
    if ($content === false) {
        http_response_code(404);
        exit;
    }
}
$size = strlen($content);
header('Content-Type: ' . $media['mime']);
$range = $_SERVER['HTTP_RANGE'] ?? '';
if ($media['mime'] === 'audio/mpeg') {
    header('Accept-Ranges: bytes');
    if ($range !== '' && preg_match('/^bytes=(\d*)-(\d*)$/D', $range, $matches)) {
        $start = $matches[1] === '' ? max(0, $size - (int) $matches[2]) : (int) $matches[1];
        $end = $matches[1] === '' || $matches[2] === '' ? $size - 1 : min($size - 1, (int) $matches[2]);
        if ($start > $end) {
            http_response_code(416);
            header("Content-Range: bytes */$size");
            exit;
        }
        http_response_code(206);
        header("Content-Range: bytes $start-$end/$size");
        $content = substr($content, $start, $end - $start + 1);
    }
}
header('Content-Length: ' . strlen($content));
if ($method === 'GET') {
    echo $content;
}
