<?php
declare(strict_types=1);

function journal_admin_item(string $id): array
{
    foreach (journal_default_catalog() as $group => $items) {
        foreach ($items as $item) {
            if ($item['id'] === $id) return [$group, $item];
        }
    }
    throw new InvalidArgumentException('Mission ou tutoriel introuvable.');
}

function journal_upload_video(array $file, string $id): string
{
    $path = $file['tmp_name'] ?? null;
    if (($file['error'] ?? null) !== UPLOAD_ERR_OK || !is_string($path) || !is_uploaded_file($path)) {
        throw new InvalidArgumentException('Choisis une vidéo valide ou vérifie la limite d’envoi de l’hébergement.');
    }
    $size = filesize($path);
    if ($size === false || $size < 1 || $size > 24 * 1024 * 1024) {
        throw new InvalidArgumentException('La vidéo doit faire au maximum 24 Mio.');
    }
    $mime = (new finfo(FILEINFO_MIME_TYPE))->file($path);
    $extensions = ['video/webm' => 'webm', 'video/mp4' => 'mp4'];
    if (!isset($extensions[$mime])) throw new InvalidArgumentException('Formats acceptés : WebM et MP4.');
    $directory = journal_video_directory();
    if (is_link($directory) || !is_dir($directory) || !is_writable($directory)) {
        throw new InvalidArgumentException('Le dossier public/assets/journal est indisponible en écriture.');
    }
    $name = 'personnalise-' . $id . '-' . bin2hex(random_bytes(6)) . '.' . $extensions[$mime];
    if (!move_uploaded_file($path, $directory . '/' . $name)) {
        throw new InvalidArgumentException('Impossible d’enregistrer la vidéo.');
    }
    return $name;
}

function journal_admin_change(array $input, array $file): void
{
    $id = $input['id'] ?? null;
    $action = $input['action'] ?? null;
    if (!is_string($id) || !in_array($action, ['save', 'reset', 'up', 'down'], true)) {
        throw new InvalidArgumentException('Action inconnue.');
    }
    [$group, $default] = journal_admin_item($id);
    $values = [];
    $uploaded = null;
    if ($action === 'save') {
        foreach (['title' => 100, 'instruction' => 2400] + ($group === 'missions' ? ['description' => 600] : []) as $field => $limit) {
            $value = in_str($field, $limit, $input);
            if ($value === '') throw new InvalidArgumentException('Le titre et les textes sont obligatoires.');
            $values[$field] = $value;
        }
        $art = $input['art'] ?? null;
        if (!is_string($art) || !in_array($art, journal_art_inventory(), true)) throw new InvalidArgumentException('Illustration indisponible.');
        $values['art'] = $art;
        $values['enabled'] = !empty($default['priority']) || ($input['enabled'] ?? null) === '1';
        $video = $input['video'] ?? null;
        if (($file['error'] ?? UPLOAD_ERR_NO_FILE) !== UPLOAD_ERR_NO_FILE) {
            $uploaded = journal_upload_video($file, $id);
            $values['video'] = $uploaded;
        } elseif ($video === '@none') {
            $values['video'] = '';
        } elseif ($video !== '@default') {
            if (!is_string($video) || !journal_video_exists($video)) throw new InvalidArgumentException('Vidéo sélectionnée introuvable.');
            $values['video'] = $video;
        }
    }
    try {
        tx(function () use ($id, $group, $action, $values): void {
            $settings = journal_configuration();
            if ($action === 'save') {
                $settings['items'][$id] = $values;
            } elseif ($action === 'reset') {
                $settings['items'][$id] = ['enabled' => $settings['items'][$id]['enabled'] ?? true];
            } else {
                $items = journal_catalog()[$group];
                $positions = array_column($items, 'id');
                $from = array_search($id, $positions, true);
                $to = $from + ($action === 'up' ? -1 : 1);
                if (!isset($items[$to]) || !empty($items[$from]['priority']) || !empty($items[$to]['priority'])) {
                    throw new InvalidArgumentException('Cette position est réservée ou indisponible.');
                }
                [$positions[$from], $positions[$to]] = [$positions[$to], $positions[$from]];
                $settings['order'][$group] = $positions;
            }
            kv_set('daeva_journal_settings', json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        });
    } catch (Throwable $exception) {
        if ($uploaded !== null) @unlink(journal_video_directory() . '/' . $uploaded);
        throw $exception;
    }
}
