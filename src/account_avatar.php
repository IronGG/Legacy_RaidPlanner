<?php
declare(strict_types=1);

function account_avatar_path(string $key): string {
    if (!preg_match('/\A[a-f0-9]{32}\z/', $key)) throw new InvalidArgumentException('Avatar invalide.');
    $dataDirectory = dirname(cfg('db_path'));
    $filename = $key . '.webp';
    $currentPath = $dataDirectory . '/media/avatars/' . $filename;
    $legacyPath = $dataDirectory . '/avatars/' . $filename;

    return is_file($currentPath) || !is_file($legacyPath) ? $currentPath : $legacyPath;
}
function account_avatar_url(array $member): ?string {
    $key = (string)($member['avatar_key'] ?? '');
    return preg_match('/\A[a-f0-9]{32}\z/', $key) ? 'account_avatar.php?id='.(int)$member['id'].'&v='.$key : null;
}
function account_avatar_remove_file(string $key): void {
    if ($key !== '' && preg_match('/\A[a-f0-9]{32}\z/', $key)) {
        $path = account_avatar_path($key);
        if (is_file($path) && !unlink($path)) error_log('Legacy: avatar cleanup failed');
    }
}
function account_avatar_change(int $id, ?array $upload): void {
    $key = '';
    if ($upload !== null) {
        if (!function_exists('imagewebp')) throw new UserError('Le traitement des images est indisponible (extension GD).');
        $tmp = $upload['tmp_name'] ?? '';
        if (($upload['error'] ?? -1) !== UPLOAD_ERR_OK || !is_string($tmp) || !is_uploaded_file($tmp) || filesize($tmp) > 2097152) throw new UserError('Image invalide ou supérieure à 2 Mo.');
        $info = @getimagesize($tmp);
        if (!$info || !in_array($info[2], [IMAGETYPE_JPEG, IMAGETYPE_PNG, IMAGETYPE_WEBP], true) || $info[0]<1 || $info[1]<1 || $info[0]>4096 || $info[1]>4096 || $info[0]*$info[1]>8000000) throw new UserError('Image JPEG, PNG ou WebP requise (8 mégapixels maximum).');
        $source = @imagecreatefromstring(file_get_contents($tmp));
        if (!$source) throw new UserError('Impossible de lire cette image.');
        $out = imagecreatetruecolor(256,256);
        imagealphablending($out,false); imagesavealpha($out,true);
        $side = min($info[0],$info[1]);
        imagecopyresampled($out,$source,0,0,(int)(($info[0]-$side)/2),(int)(($info[1]-$side)/2),256,256,$side,$side);
        $key = bin2hex(random_bytes(16));
        $path = account_avatar_path($key);
        if (!is_dir(dirname($path)) && !@mkdir(dirname($path),0700,true) && !is_dir(dirname($path))) throw new UserError('Stockage des avatars indisponible.');
        if (!@imagewebp($out,$path,82) || !is_file($path) || filesize($path)===0) { account_avatar_remove_file($key); throw new UserError('Impossible d’enregistrer l’avatar.'); }
    }
    try {
        $old = tx(function(PDO $pdo) use ($id,$key) {
            $member = member_by_id($id);
            if (!$member) throw new UserError('Compte introuvable.');
            q('UPDATE members SET avatar_key=? WHERE id=?',[$key,$id]);
            return (string)$member['avatar_key'];
        });
    } catch (Throwable $e) { account_avatar_remove_file($key); throw $e; }
    account_avatar_remove_file($old);
}
