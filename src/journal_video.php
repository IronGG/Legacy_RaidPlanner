<?php
declare(strict_types=1);

// Le contrôleur a déjà vérifié le tutoriel, ou la permission de prévisualisation.
$name = $tutorial['video'] ?? journal_default_video($tutorial);
if (!journal_video_exists($name)) { http_response_code(404); exit; }
$path = journal_video_directory() . '/' . $name;
session_write_close();
$size = filesize($path);
if (!$size || !is_readable($path)) { http_response_code(404); exit; }
header('Content-Type: ' . (str_ends_with(strtolower($name), '.mp4') ? 'video/mp4' : 'video/webm'));
header('X-Content-Type-Options: nosniff');
header('Accept-Ranges: bytes');
$start = 0;
$end = $size - 1;
$range = $_SERVER['HTTP_RANGE'] ?? '';
if ($range !== '') {
    if (preg_match('/^bytes=(\d*)-(\d+)?$/D', $range, $parts) && ($parts[1] !== '' || isset($parts[2]))) {
        $start = $parts[1] === '' ? max(0, $size - (int)$parts[2]) : (int)$parts[1];
        if ($parts[1] !== '' && isset($parts[2])) $end = min($end, (int)$parts[2]);
    } else {
        $start = $size;
    }
    if ($start > $end) {
        header("Content-Range: bytes */$size");
        http_response_code(416);
        exit;
    }
    http_response_code(206);
    header("Content-Range: bytes $start-$end/$size");
}
$left = $end - $start + 1;
header('Content-Length: ' . $left);
if ($_SERVER['REQUEST_METHOD'] === 'HEAD') return;
$stream = fopen($path, 'rb');
fseek($stream, $start);
while ($left > 0 && !connection_aborted()) {
    $chunk = fread($stream, min(65536, $left));
    if ($chunk === false || $chunk === '') break;
    echo $chunk;
    $left -= strlen($chunk);
}
fclose($stream);
