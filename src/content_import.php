<?php
declare(strict_types=1);

require_once __DIR__ . '/content_transfer_media.php';

function content_import_fields(array $data, array $fields): bool
{
    return count($data) === count($fields) && !array_diff($fields, array_keys($data));
}

function content_import_read(string $path): array
{
    if (!class_exists(ZipArchive::class) || !is_file($path) || filesize($path) > 26 * 1024 * 1024) {
        throw new RuntimeException('Archive ZIP indisponible ou supérieure à 26 Mio.');
    }
    $zip = new ZipArchive();
    if ($zip->open($path, ZipArchive::RDONLY | ZipArchive::CHECKCONS) !== true) {
        throw new RuntimeException('Archive ZIP illisible.');
    }
    try {
        $entries = [];
        $total = 0;
        if ($zip->numFiles > 501) {
            throw new RuntimeException('Trop de fichiers dans l’archive.');
        }
        for ($i = 0; $i < $zip->numFiles; $i++) {
            $entry = $zip->statIndex($i);
            $name = $entry['name'] ?? '';
            $size = $entry['size'] ?? 0;
            $total += $size;
            if (isset($entries[$name]) || $size < 1 || $total > 25 * 1024 * 1024
                || ($name === 'manifest.json' ? $size > 1024 * 1024
                    : ($size > 8 * 1024 * 1024 || !preg_match('~\Amedia/[a-f0-9]{64}\.(?:jpe?g|png|webp|gif|mp3|mp4|webm)\z~D', $name)))) {
                throw new RuntimeException('Fichier inattendu ou limite de taille dépassée.');
            }
            $entries[$name] = $size;
        }
        $json = isset($entries['manifest.json']) ? $zip->getFromName('manifest.json', $entries['manifest.json'] + 1) : false;
        $manifest = $json !== false ? json_decode($json, true, 16) : null;
        if (!is_array($manifest) || !content_import_fields($manifest, ['format','version','items','files'])
            || $manifest['format'] !== 'legacy-content' || !in_array($manifest['version'], [1, 2], true)
            || !is_array($manifest['items']) || !array_is_list($manifest['items']) || !$manifest['items']
            || count($manifest['items']) > 500 || !is_array($manifest['files'])) {
            throw new RuntimeException('Manifeste absent ou incompatible.');
        }
        unset($entries['manifest.json']);
        if (array_diff_key($entries, $manifest['files']) || array_diff_key($manifest['files'], $entries)) {
            throw new RuntimeException('Les fichiers ne correspondent pas au manifeste.');
        }
        $images = [];
        $used = [];
        $names = [];
        foreach ($manifest['items'] as $item) {
            if (is_array($item) && ($item['kind'] ?? null) === 'media') {
                if ($manifest['version'] !== 2 || !content_import_fields($item, ['kind','folder','name','image'])
                    || !is_string($item['folder']) || !is_string($item['image']) || !isset($entries[$item['image']])
                    || !($mime = content_media_type($item['folder'], $item['name']))
                    || (CONTENT_MEDIA_MIME[pathinfo($item['image'], PATHINFO_EXTENSION)] ?? null) !== $mime) {
                    throw new RuntimeException('Référence de média invalide.');
                }
                $used[$item['image']] = true;
                continue;
            }
            if (!is_array($item) || !content_import_fields($item, ['kind','name','instance','description','enabled','upcoming','position','settings','image'])
                || !in_array($item['kind'], ['raid','dungeon'], true)
                || !is_string($item['name']) || trim($item['name']) === '' || mb_strlen($item['name']) > 100
                || !is_string($item['instance']) || trim($item['instance']) === '' || mb_strlen($item['instance']) > 120
                || !is_string($item['description']) || mb_strlen($item['description']) > 1500
                || !is_bool($item['enabled']) || !is_bool($item['upcoming'])
                || !is_int($item['position']) || $item['position'] < 0 || $item['position'] > 99999
                || !is_array($item['settings'])) {
                throw new RuntimeException('Configuration d’activité invalide.');
            }
            if ($item['image'] !== null) {
                if (!is_string($item['image']) || !isset($entries[$item['image']])) {
                    throw new RuntimeException('Illustration manquante.');
                }
                if ($entries[$item['image']] > 5 * 1024 * 1024
                    || !in_array(pathinfo($item['image'], PATHINFO_EXTENSION), ['jpg','png','webp'], true)) {
                    throw new RuntimeException('Illustration d’activité invalide.');
                }
                $used[$item['image']] = true;
            }
            $key = $item['kind'] . ':' . mb_strtolower(trim($item['name']));
            if (isset($names[$key])) {
                throw new RuntimeException('L’archive contient plusieurs activités du même nom.');
            }
            $names[$key] = true;
            content_import_settings($item['kind'], $item['settings']);
        }
        if (array_diff_key($entries, $used)) {
            throw new RuntimeException('Illustration sans activité associée.');
        }
        foreach ($entries as $name => $size) {
            $meta = $manifest['files'][$name];
            $bytes = $zip->getFromName($name, $size + 1);
            if (!is_array($meta) || !content_import_fields($meta, ['sha256','bytes'])
                || $meta['bytes'] !== $size || $bytes === false || strlen($bytes) !== $size
                || $meta['sha256'] !== hash('sha256', $bytes) || !str_starts_with($name, 'media/' . $meta['sha256'] . '.')) {
                throw new RuntimeException('Intégrité de l’illustration invalide.');
            }
            $expected = CONTENT_MEDIA_MIME[pathinfo($name, PATHINFO_EXTENSION)];
            if (!content_media_valid($bytes, $expected)) {
                throw new RuntimeException('Type ou dimensions de l’illustration invalides.');
            }
            $images[$name] = $bytes;
        }
        return [$manifest['items'], $images];
    } finally {
        $zip->close();
    }
}

function content_import_settings(string $kind, array $settings): array
{
    $lists = $kind === 'raid' ? ['difficulties','connaissance','meilleure_etape','objectif'] : ['difficulties'];
    $numbers = $kind === 'raid' ? ['troop_count'] : ['group_count'];
    $switches = $kind === 'raid' ? ['helper','shot_caller','clear_semaine','shared_clears'] : [];
    $limits = $kind === 'raid' ? ['clear_limit_default','clear_limits'] : [];
    if (array_key_exists('min_cp', $settings)) {
        if (!is_int($settings['min_cp']) || $settings['min_cp'] < 1 || $settings['min_cp'] > 999999999) {
            throw new RuntimeException('CP minimum invalide.');
        }
        $limits[] = 'min_cp';
    }
    if (!content_import_fields($settings, array_merge($lists, $numbers, $switches, $limits))) {
        throw new RuntimeException('Champs de configuration inconnus ou manquants.');
    }
    foreach ($lists as $field) {
        if (!is_array($settings[$field]) || !array_is_list($settings[$field]) || count($settings[$field]) > 200) {
            throw new RuntimeException('Liste d’options invalide.');
        }
        $seen = [];
        foreach ($settings[$field] as $entry) {
            if (!is_string($entry) || trim($entry) === '' || mb_strlen($entry) > 120
                || ($field === 'difficulties' && isset($seen[mb_strtolower($entry)]))) {
                throw new RuntimeException('Option d’activité invalide ou dupliquée.');
            }
            $seen[mb_strtolower($entry)] = true;
        }
    }
    foreach ($numbers as $field) {
        if (!is_int($settings[$field]) || $settings[$field] < 1 || $settings[$field] > 8) {
            throw new RuntimeException('Nombre de groupes invalide.');
        }
    }
    foreach ($switches as $field) {
        if (!is_bool($settings[$field])) {
            throw new RuntimeException('Réglage booléen invalide.');
        }
    }
    $settings['difficulty_ids'] = [];
    if ($kind === 'raid') {
        $default = $settings['clear_limit_default'];
        $values = $settings['clear_limits'];
        if (!is_array($values) || !array_is_list($values) || count($values) !== count($settings['difficulties'])) {
            throw new RuntimeException('Limites de difficultés invalides.');
        }
        foreach (array_merge([$default], $values) as $limit) {
            if (!is_int($limit) || $limit < 1 || $limit > 999) {
                throw new RuntimeException('Limite de clears invalide.');
            }
        }
        unset($settings['clear_limit_default']);
        $settings['clear_limits'] = ['' => $default];
    }
    foreach ($settings['difficulties'] as $index => $difficulty) {
        $id = bin2hex(random_bytes(16));
        $settings['difficulty_ids'][] = $id;
        if ($kind === 'raid') {
            $settings['clear_limits'][$id] = $values[$index];
        }
    }
    return $settings;
}

function content_import_catalog_table(string $kind): string
{
    return match ($kind) {
        'raid' => 'raid_catalog',
        'dungeon' => 'dungeon_catalog',
    };
}

function content_import_conflict(array $item): array|false
{
    if ($item['kind'] === 'media') {
        return false;
    }
    $table = content_import_catalog_table($item['kind']);
    return q("SELECT id, name, description, image, position FROM $table WHERE name=? COLLATE NOCASE",
        [trim($item['name'])])->fetch(PDO::FETCH_ASSOC);
}

function content_import_copy_name(array $item): string
{
    $fingerprint = substr(hash('sha256', json_encode($item, JSON_THROW_ON_ERROR)), 0, 12);
    return rtrim(mb_substr(trim($item['name']), 0, 78)) . ' (import ' . $fingerprint . ')';
}

function content_import_instance(string $name): array|false
{
    return q("SELECT id, value FROM options WHERE list='instance' AND active=1 AND value=? COLLATE NOCASE", [trim($name)])->fetch(PDO::FETCH_ASSOC);
}

function content_import_apply(array $items, array $images, array $selected, array $decisions, array $reviewed): array
{
    $created = [];
    try {
        return tx(function () use ($items, $images, $selected, $decisions, $reviewed, &$created): array {
            $counts = ['added'=>0, 'replaced'=>0, 'skipped'=>0];
            foreach ($items as $index => $item) {
                if (!in_array((string) $index, $selected, true)) {
                    continue;
                }
                if ($item['kind'] === 'media') {
                    $bytes = $images[$item['image']];
                    $destination = content_media_destination($item, $bytes);
                    if ($destination === null) {
                        $counts['skipped']++;
                    } else {
                        content_media_write($destination, $bytes, $created);
                        $counts['added']++;
                    }
                    continue;
                }
                $table = content_import_catalog_table($item['kind']);
                $decision = $decisions[$index] ?? 'ignore';
                if (!in_array($decision, ['ignore', 'copy', 'replace_presentation'], true)) {
                    throw new RuntimeException('Décision de conflit invalide.');
                }
                $conflict = content_import_conflict($item);
                if (($reviewed[$index] ?? null) !== $conflict) {
                    throw new RuntimeException('Le catalogue a changé depuis l’analyse. Analyse à nouveau l’archive.');
                }
                $replace = $conflict && $decision === 'replace_presentation';
                $instance = content_import_instance($item['instance']);
                $name = trim($item['name']);
                if ($conflict && $decision === 'copy') {
                    $name = content_import_copy_name($item);
                }
                if (!$replace && (!$instance || ($conflict && $decision === 'ignore')
                    || q("SELECT 1 FROM $table WHERE name=? COLLATE NOCASE", [$name])->fetchColumn())) {
                    $counts['skipped']++;
                    continue;
                }
                $imagePath = '';
                if ($item['image'] !== null) {
                    $category = $item['kind'] === 'raid' ? 'raids' : 'dungeons';
                    $directory = __DIR__ . '/../public/assets/' . $category;
                    if (is_link($directory) || (!is_dir($directory) && !@mkdir($directory, 0755, true) && !is_dir($directory))) {
                        throw new RuntimeException('Dossier d’illustrations indisponible.');
                    }
                    $filename = 'import-' . bin2hex(random_bytes(16)) . '.' . pathinfo($item['image'], PATHINFO_EXTENSION);
                    $path = $directory . '/' . $filename;
                    $handle = @fopen($path, 'xb');
                    if ($handle === false) {
                        throw new RuntimeException('Impossible de créer l’illustration.');
                    }
                    $created[] = $path;
                    $bytes = $images[$item['image']];
                    try {
                        if (fwrite($handle, $bytes) !== strlen($bytes)) {
                            throw new RuntimeException('Impossible d’écrire l’illustration.');
                        }
                    } finally {
                        fclose($handle);
                    }
                    $imagePath = 'assets/' . $category . '/' . $filename;
                }
                if ($replace) {
                    q("UPDATE $table SET description=?, image=?, position=? WHERE id=?",
                        [$item['description'], $imagePath, $item['position'], (int) $conflict['id']]);
                    $counts['replaced']++;
                    continue;
                }
                $settings = content_import_settings($item['kind'], $item['settings']);
                q("INSERT INTO $table (name,subtitle,description,enabled,settings,image,position,upcoming,instance_id)
                    VALUES (?,?,?,?,?,?,?,?,?)", [$name, $instance['value'], $item['description'],
                    (int) ($item['enabled'] && !($item['kind'] === 'raid' && $item['upcoming'])),
                    json_encode($settings, JSON_THROW_ON_ERROR), $imagePath, $item['position'], (int) $item['upcoming'], (int) $instance['id']]);
                $counts['added']++;
            }
            return $counts;
        });
    } catch (Throwable $error) {
        foreach ($created as $path) {
            if (!@unlink($path)) {
                error_log('Legacy: nettoyage d’une illustration importée impossible.');
            }
        }
        throw $error;
    }
}
