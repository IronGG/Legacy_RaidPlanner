<?php
declare(strict_types=1);

function portal_media_list(bool $member): array
{
    return q(
        "SELECT id, kind, label, mime, members_only FROM portal_media
         WHERE kind IN ('banner', 'audio', 'emblem') AND members_only <= ? ORDER BY id",
        [(int) $member]
    )->fetchAll();
}

function portal_media_directory(mixed $kind): string
{
    $directories = portal_media_directories($kind);
    return $directories[0];
}

function portal_media_directories(mixed $kind): array
{
    $data = dirname(cfg('db_path'));
    $public = __DIR__ . '/../public/assets/portal';
    return match ($kind) {
        'banner' => [$public . '/bannieres', $data . '/portal/brouillons/bannieres', $data . '/portal/bannieres', $data . '/media/bannieres'],
        'audio' => [$public . '/hymnes', $data . '/portal/brouillons/hymnes', $data . '/portal/audio', $data . '/media/hymnes'],
        'emblem' => [$public . '/emblemes'],
        default => throw new InvalidArgumentException('Emplacement invalide.'),
    };
}

function portal_media_files(string $kind): array
{
    $files = [];
    foreach (array_merge(...array_map(static fn(string $directory): array => glob($directory . '/*') ?: [], portal_media_directories($kind))) as $path) {
        $extension = strtolower(pathinfo($path, PATHINFO_EXTENSION));
        if (is_file($path) && !is_link($path)
            && in_array($extension, $kind === 'audio' ? ['mp3'] : ['jpg', 'jpeg', 'png', 'webp'], true)) {
            $files[] = basename($path);
        }
    }
    $files = array_unique($files);
    natcasesort($files);
    return $files;
}

function portal_media_file_path(string $kind, string $name): string
{
    if (portal_media_is_bundled($kind, $name)) {
        return portal_media_directory($kind) . '/' . $name;
    }
    return portal_media_stored_path($kind, $name);
}

function portal_media_is_in_use(array $active, string $kind, string $name): bool
{
    if ($active['source_file'] !== null) {
        return $active['source_file'] === $name;
    }
    $hash = @hash_file('sha256', portal_media_file_path($kind, $name));
    return $hash !== false && $hash === hash('sha256', $active['content']);
}

function portal_media_is_bundled(string $kind, string $name): bool
{
    return $kind === 'banner' && in_array($name, ['portal-legacy-masthead.jpg', 'portal-legacy-citadelle.jpg'], true);
}

function portal_media_stored_path(string $kind, string $name, bool $trash = false): string
{
    $directories = $trash ? portal_media_trash_directories($kind) : portal_media_directories($kind);
    foreach ($directories as $directory) {
        $path = $directory . '/' . $name;
        if (!is_link($directory) && is_file($path) && !is_link($path)) {
            return $path;
        }
    }
    return $directories[0] . '/' . $name;
}

function portal_media_trash_directories(string $kind): array
{
    if ($kind === 'emblem') {
        return [dirname(cfg('db_path')) . '/portal/corbeille/emblemes'];
    }
    [$current, $draft, $legacy, $former] = portal_media_directories($kind);
    return [
        dirname($draft, 2) . '/corbeille/' . basename($draft),
        $legacy . '/.corbeille',
        $former . '/.corbeille',
        dirname($former) . '/corbeille/' . basename($former),
        $current . '/.corbeille',
    ];
}

function portal_media_trash_files(string $kind): array
{
    $files = [];
    foreach (array_merge(...array_map(static fn(string $directory): array =>
        is_link($directory) ? [] : (glob($directory . '/*') ?: []),
        portal_media_trash_directories($kind))) as $path) {
        if (is_file($path) && !is_link($path)) {
            $files[] = basename($path);
        }
    }
    natcasesort($files);
    return array_unique($files);
}

function portal_move_media_file(mixed $kind, mixed $name, bool $restore): void
{
    tx(static function () use ($kind, $name, $restore): void {
        portal_move_media_file_locked($kind, $name, $restore);
    });
}

function portal_move_media_file_locked(mixed $kind, mixed $name, bool $restore): void
{
    $currentDirectory = portal_media_directory($kind);
    $currentTrash = portal_media_trash_directories($kind)[0];
    $files = $restore ? portal_media_trash_files($kind) : portal_media_files($kind);
    if (!is_string($name) || !in_array($name, $files, true)) {
        throw new InvalidArgumentException('Sélectionne un fichier du dossier.');
    }
    if (portal_media_is_bundled($kind, $name)) {
        throw new InvalidArgumentException('Les images fournies avec le portail peuvent être retirées de la liste.');
    }
    $source = portal_media_stored_path($kind, $name, $restore);
    $directory = $restore ? $currentDirectory : dirname($source);
    $trash = $restore ? dirname($source) : $currentTrash;
    if (!$restore) {
        foreach (q('SELECT source_file, content FROM portal_media WHERE kind = ?', [$kind]) as $active) {
            if (portal_media_is_in_use($active, $kind, $name)) {
                throw new InvalidArgumentException('Désactive ou remplace le fichier actif avant de le déplacer.');
            }
        }
        if (!is_dir($trash) && !@mkdir($trash, 0700, true) && !is_dir($trash)) {
            throw new InvalidArgumentException('Impossible de créer la corbeille.');
        }
    }
    if ($restore && array_filter(portal_media_directories($kind), static fn(string $folder): bool =>
        file_exists($folder . '/' . $name) || is_link($folder . '/' . $name))) {
        throw new InvalidArgumentException('Un fichier du même nom existe déjà dans la bibliothèque.');
    }
    if ($restore && !is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new InvalidArgumentException('Impossible de créer le dossier de restauration.');
    }
    $target = ($restore ? $directory : $trash) . '/' . $name;
    if (is_link($trash) || is_link($source) || file_exists($target) || is_link($target)
        || !@rename($source, $target)) {
        throw new InvalidArgumentException('Impossible de déplacer ce fichier. Vérifie qu’il n’existe pas déjà à destination.');
    }
}

function portal_media_limit_label(string $kind): string
{
    return $kind === 'audio' ? '10 Mo' : '2 Mio';
}

function portal_purge_media_file(mixed $kind, mixed $name, bool $confirmed): void
{
    portal_media_directory($kind);
    if (!$confirmed || !is_string($name)
        || !in_array($name, portal_media_trash_files($kind), true)) {
        throw new InvalidArgumentException('Sélectionne un fichier dans la corbeille et confirme sa suppression.');
    }
    $path = portal_media_stored_path($kind, $name, true);
    if (!is_file($path) || is_link($path) || is_link(dirname($path)) || !@unlink($path)) {
        throw new InvalidArgumentException('Impossible de supprimer ce fichier.');
    }
}

function portal_media_validate(string $kind, string $path): string
{
    $size = filesize($path);
    $limit = $kind === 'audio' ? 10000000 : 2 * 1024 * 1024;
    if (!$size || $size > $limit) {
        throw new InvalidArgumentException('Le fichier doit peser entre 1 octet et ' . portal_media_limit_label($kind) . '.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    if ($kind === 'audio') {
        if ($mime !== 'audio/mpeg') {
            throw new InvalidArgumentException('Sélectionne un fichier MP3 valide.');
        }
    } else {
        $image = @getimagesize($path);
        if (!in_array($mime, ['image/jpeg', 'image/png', 'image/webp'], true)
            || !$image || $image['mime'] !== $mime || $image[0] * $image[1] > 16000000) {
            throw new InvalidArgumentException('Sélectionne une image JPEG, PNG ou WebP valide, de 16 mégapixels maximum.');
        }
    }
    return $mime;
}

function portal_media_upload(mixed $kind, array $file): void
{
    $directory = portal_media_directory($kind);
    $path = $file['tmp_name'] ?? null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new InvalidArgumentException('Sélectionne un fichier de ' . portal_media_limit_label($kind) . ' maximum.');
    }
    $mime = portal_media_validate($kind, $path);
    if (!is_dir($directory) && !@mkdir($directory, 0700, true) && !is_dir($directory)) {
        throw new InvalidArgumentException('Impossible de créer le dossier des médias.');
    }
    $extension = ['audio/mpeg' => 'mp3', 'image/jpeg' => 'jpg', 'image/png' => 'png', 'image/webp' => 'webp'][$mime];
    $name = pathinfo((string) ($file['name'] ?? ''), PATHINFO_FILENAME);
    $name = trim(preg_replace('/[^a-zA-Z0-9_-]+/', '-', $name), '-_');
    $target = $directory . '/' . (substr($name, 0, 70) ?: $kind) . '-' . bin2hex(random_bytes(5)) . '.' . $extension;
    if (!move_uploaded_file($path, $target)) {
        throw new InvalidArgumentException('Impossible d’ajouter le fichier au dossier.');
    }
}

function portal_media_url(array $media, bool $preview = false): string
{
    return 'portal_media.php?id=' . (int) $media['id'] . ($preview ? '&editor=1' : '');
}


function portal_media_activate(array $input): void
{
    $kind = $input['kind'] ?? null;
    $name = $input['media_file'] ?? null;
    if (!in_array($kind, ['banner', 'audio', 'emblem'], true)
        || !is_string($name) || !in_array($name, portal_media_files($kind), true)) {
        throw new InvalidArgumentException('Sélectionne un fichier du dossier.');
    }
    $label = pathinfo($name, PATHINFO_FILENAME);
    $label = preg_replace('/-[0-9a-f]{10}$/D', '', $label);
    $reserved = $kind === 'audio' && ($input['members_only'] ?? null) === '1';
    tx(function () use ($kind, $name, $label, $reserved): void {
        $path = portal_media_file_path($kind, $name);
        if (!is_file($path) || is_link($path)) {
            throw new InvalidArgumentException('Le fichier sélectionné est introuvable.');
        }
        $mime = portal_media_validate($kind, $path);
        q('DELETE FROM portal_media WHERE kind = ?', [$kind]);
        q("INSERT INTO portal_media (kind, label, mime, members_only, content, source_file)
           VALUES (?, ?, ?, ?, X'', ?)", [$kind, trim($label), $mime, (int) $reserved, $name]);
    });
}
