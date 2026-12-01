<?php
require __DIR__.'/../src/bootstrap.php';
if (!current_member()) { http_response_code(404); exit; }
$member = member_by_id((int)($_GET['id'] ?? 0));
$key = (string)($member['avatar_key'] ?? '');
if (!$member || !preg_match('/\A[a-f0-9]{32}\z/', $key) || !hash_equals($key,(string)($_GET['v'] ?? ''))) { http_response_code(404); exit; }
$path = account_avatar_path($key);
if (!is_file($path)) { http_response_code(404); exit; }
session_write_close();
header('Content-Type: image/webp');
header('X-Content-Type-Options: nosniff');
header('Cache-Control: private, max-age=86400');
readfile($path);
