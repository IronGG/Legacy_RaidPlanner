<?php
declare(strict_types=1);

require_once __DIR__ . '/content_transfer_media.php';

function content_export_catalog(string $kind): array
{
    $table = match ($kind) {
        'raid' => 'raid_catalog',
        'dungeon' => 'dungeon_catalog',
    };
    return q("SELECT c.id, c.name, c.description, c.enabled, c.upcoming, c.position, c.settings, c.image,
                     COALESCE(o.value, c.subtitle) AS instance
              FROM $table c LEFT JOIN options o ON o.id=c.instance_id AND o.list='instance'
              ORDER BY c.position, c.id")->fetchAll(PDO::FETCH_ASSOC);
}

function content_export_settings(string $kind, string $json): array
{
    $source = json_decode($json, true) ?: [];
    $settings = [];
    foreach ($kind === 'raid' ? ['difficulties', 'connaissance', 'meilleure_etape', 'objectif'] : ['difficulties'] as $field) {
        $values = $source[$field] ?? [];
        $settings[$field] = is_array($values) ? array_values(array_filter($values, 'is_string')) : [];
    }
    if (!empty($source['min_cp'])) $settings['min_cp'] = (int) $source['min_cp'];
    if ($kind === 'dungeon') {
        $settings['group_count'] = max(1, min(8, (int) ($source['group_count'] ?? 1)));
        return $settings;
    }
    $settings['troop_count'] = max(1, min(8, (int) ($source['troop_count'] ?? 2)));
    foreach (['helper', 'shot_caller', 'clear_semaine', 'shared_clears'] as $field) {
        $settings[$field] = (bool) ($source[$field] ?? false);
    }
    $limits = $source['clear_limits'] ?? [];
    $settings['clear_limit_default'] = max(1, min(999, (int) ($limits[''] ?? 1)));
    $settings['clear_limits'] = [];
    foreach ($settings['difficulties'] as $index => $difficulty) {
        $id = $source['difficulty_ids'][$index] ?? '';
        $settings['clear_limits'][] = max(1, min(999, (int) ($limits[$id] ?? 1)));
    }
    return $settings;
}

function content_export_folders(mixed $folders, mixed $type): string
{
    $allowed = match ($type) {
        'catalog' => ['raid'=>true, 'dungeon'=>true],
        'media' => CONTENT_MEDIA_FOLDERS,
        default => throw new RuntimeException('Type d’export invalide.'),
    };
    if (!is_array($folders) || count($folders) > count($allowed)) {
        throw new RuntimeException('Sélection de dossiers invalide.');
    }
    $selection = [];
    foreach ($folders as $folder) {
        if (!is_string($folder) || !isset($allowed[$folder])) {
            throw new RuntimeException('Dossier non autorisé.');
        }
        if ($folder === 'raid' || $folder === 'dungeon') {
            $selection[$folder] = array_map('strval', array_column(content_export_catalog($folder), 'id'));
        } else {
            $selection['media'][$folder] = content_media_inventory($folder);
        }
    }
    return content_export_archive($selection);
}

function content_export_archive(mixed $selected): string
{
    if (!class_exists(ZipArchive::class)) {
        throw new RuntimeException('L’extension PHP ZIP est nécessaire pour exporter.');
    }
    if (!is_array($selected) || array_diff_key($selected, ['raid'=>true, 'dungeon'=>true, 'media'=>true])) {
        throw new RuntimeException('Sélection invalide.');
    }
    $manifest = ['format'=>'legacy-content', 'version'=>1, 'items'=>[], 'files'=>[]];
    $images = [];
    $total = 0;
    $publicRoot = realpath(__DIR__ . '/../public');
    foreach (['raid', 'dungeon'] as $kind) {
        $ids = $selected[$kind] ?? [];
        if (!is_array($ids) || count($ids) > 250) {
            throw new RuntimeException('Sélection trop volumineuse.');
        }
        foreach (content_export_catalog($kind) as $row) {
            if (!in_array((string) $row['id'], $ids, true)) {
                continue;
            }
            $imageKey = null;
            if ($row['image']) {
                $image = $row['image'];
                if (!preg_match('~\Aassets/(?:raids|dungeons|Background)/[a-zA-Z0-9_-]+\.(?:png|jpe?g|webp)\z~i', $image)) {
                    throw new RuntimeException('Illustration hors du catalogue : ' . $row['name']);
                }
                $real = realpath($publicRoot . '/' . $image);
                if ($real === false || !str_starts_with($real, $publicRoot . DIRECTORY_SEPARATOR)) {
                    throw new RuntimeException('Illustration introuvable : ' . $row['name']);
                }
                $size = filesize($real);
                $info = $size > 0 && $size <= 5 * 1024 * 1024 ? @getimagesize($real) : false;
                $extension = $info ? (['image/jpeg'=>'jpg', 'image/png'=>'png', 'image/webp'=>'webp'][$info['mime']] ?? null) : null;
                if ($extension === null || (new finfo(FILEINFO_MIME_TYPE))->file($real) !== $info['mime']) {
                    throw new RuntimeException('Illustration invalide : ' . $row['name']);
                }
                $bytes = file_get_contents($real);
                if ($bytes === false || strlen($bytes) !== $size) {
                    throw new RuntimeException('Illustration modifiée pendant l’export.');
                }
                $hash = hash('sha256', $bytes);
                $imageKey = "media/$hash.$extension";
                if (!isset($images[$imageKey])) {
                    $total += $size;
                    if ($total > 24 * 1024 * 1024) {
                        throw new RuntimeException('Les illustrations dépassent 24 Mio. Réduis la sélection.');
                    }
                    $images[$imageKey] = $bytes;
                    $manifest['files'][$imageKey] = ['sha256'=>$hash, 'bytes'=>$size];
                }
            }
            $manifest['items'][] = [
                'kind'=>$kind, 'name'=>$row['name'], 'instance'=>$row['instance'],
                'description'=>$row['description'], 'enabled'=>(bool) $row['enabled'],
                'upcoming'=>(bool) $row['upcoming'], 'position'=>(int) $row['position'],
                'settings'=>content_export_settings($kind, $row['settings']), 'image'=>$imageKey,
            ];
        }
    }
    $mediaSelection = $selected['media'] ?? [];
    if (!is_array($mediaSelection) || array_diff_key($mediaSelection, CONTENT_MEDIA_FOLDERS)) {
        throw new RuntimeException('Sélection de médias invalide.');
    }
    foreach ($mediaSelection as $folder => $names) {
        if (!is_array($names) || count($names) > 250) {
            throw new RuntimeException('Sélection de médias trop volumineuse.');
        }
        foreach (array_unique(array_filter($names, 'is_string')) as $name) {
            $mime = content_media_type($folder, $name);
            if (!$mime) {
                throw new RuntimeException('Format de média non autorisé dans ce dossier.');
            }
            $source = content_media_path($folder, $name);
            $size = is_file($source) && !is_link($source) && !is_link(dirname($source)) ? @filesize($source) : false;
            if (!$size || $size > 8 * 1024 * 1024) {
                throw new RuntimeException('Média manquant ou trop volumineux : ' . $name);
            }
            $bytes = file_get_contents($source, false, null, 0, $size + 1);
            if ($bytes === false || strlen($bytes) !== $size || !content_media_valid($bytes, $mime)) {
                throw new RuntimeException('Média invalide : ' . $name);
            }
            $hash = hash('sha256', $bytes);
            $ext = strtolower(pathinfo($name, PATHINFO_EXTENSION));
            $key = "media/$hash.$ext";
            if (!isset($images[$key])) {
                $total += $size;
                if ($total > 24 * 1024 * 1024) {
                    throw new RuntimeException('Les médias dépassent 24 Mio. Réduis la sélection.');
                }
                $images[$key] = $bytes;
                $manifest['files'][$key] = ['sha256'=>$hash, 'bytes'=>$size];
            }
            $manifest['items'][] = ['kind'=>'media', 'folder'=>$folder, 'name'=>$name, 'image'=>$key];
            $manifest['version'] = 2;
        }
    }
    if (!$manifest['items'] || count($manifest['items']) > 500) {
        throw new RuntimeException('Sélectionne entre 1 et 500 éléments.');
    }

    $path = tempnam(dirname(cfg('db_path')), 'content-export-');
    if ($path === false) {
        throw new RuntimeException('Stockage temporaire indisponible.');
    }
    $zip = new ZipArchive();
    try {
        if ($zip->open($path, ZipArchive::OVERWRITE) !== true) {
            throw new RuntimeException('Impossible de créer l’archive.');
        }
        foreach (['manifest.json'=>json_encode($manifest, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE)] + $images as $name => $bytes) {
            if (!$zip->addFromString($name, $bytes)) {
                throw new RuntimeException('Impossible d’écrire dans l’archive.');
            }
        }
        if (!$zip->close()) {
            throw new RuntimeException('Impossible de finaliser l’archive.');
        }
        return $path;
    } catch (Throwable $error) {
        if (is_file($path)) {
            unlink($path);
        }
        throw new RuntimeException('Impossible de générer l’archive.', 0, $error);
    }
}
