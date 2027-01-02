<?php
declare(strict_types=1);

function journal_admin_item(string $id): array
{
    foreach (journal_sources() as $group => $items) {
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

function journal_add_item(array $input, ?array $source = null): string
{
    $group = $source[0] ?? $input['group'] ?? '';
    if (!is_string($group) || !isset(journal_default_catalog()[$group])) throw new InvalidArgumentException('Section inconnue.');
    $id = 'custom-' . bin2hex(random_bytes(6));
    $item = [
        'id' => $id, 'title' => in_str('title', 100, $input), 'objective' => 'Découvrir cette activité',
        'link' => 'journal.php', 'instruction' => '', 'art' => 'journal-aventure.webp', 'tutorial' => $id,
    ];
    if ($group === 'missions') $item += ['description' => '', 'check' => 'manual', 'validation' => journal_checks()['manual']];
    if ($source) {
        $item = array_column(journal_catalog()[$group], null, 'id')[$source[1]['id']] ?? null;
        if (!$item) throw new InvalidArgumentException('Élément archivé.');
        unset($item['priority'], $item['enabled']);
        if (!empty($source[1]['priority'])) unset($item['access'], $item['show_locked']);
        $item['id'] = $id;
        $item['title'] = mb_substr('Copie de ' . $item['title'], 0, 100);
        if (!empty($source[1]['priority'])) $item['link'] = 'journal.php';
        if ($group === 'missions' && !isset(journal_checks()[$item['check']])) {
            $item['check'] = 'manual';
            $item['validation'] = journal_checks()['manual'];
        }
    }
    if ($item['title'] === '') throw new InvalidArgumentException('Indique un titre.');
    $settings = journal_configuration();
    $settings['added'][$group][$id] = $item;
    $settings['items'][$id] = ['enabled' => false];
    kv_set('daeva_journal_settings', json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    return $id;
}

function journal_admin_change(array $input, array $file): string
{
    $id = $input['id'] ?? null;
    $action = $input['action'] ?? null;
    if ($action === 'create') return tx(fn() => journal_add_item($input));
    if (!is_string($id) || !in_array($action, ['save', 'reset', 'up', 'down', 'duplicate', 'archive', 'restore'], true)) {
        throw new InvalidArgumentException('Action inconnue.');
    }
    [$group, $default] = journal_admin_item($id);
    if ($action === 'duplicate') return tx(fn() => journal_add_item($input, [$group, $default]));
    if (!empty($default['priority']) && !in_array($action, ['save', 'reset'], true)) {
        throw new InvalidArgumentException('Mission prioritaire protégée.');
    }
    $values = [];
    $uploaded = null;
    if ($action === 'save') {
        foreach (['title' => 100, 'instruction' => 2400] + ($group === 'missions' ? ['description' => 600] : []) as $field => $limit) {
            $value = in_str($field, $limit, $input);
            if ($value === '') throw new InvalidArgumentException('Le titre et les textes sont obligatoires.');
            $values[$field] = $value;
        }
        if (empty($default['priority'])) {
            $access = $input['access'] ?? null;
            if ($access !== null) {
                if (!is_string($access) || !isset(journal_access_levels()[$access])) {
                    throw new InvalidArgumentException('Niveau d’accès inconnu.');
                }
                $values['access'] = $access;
                $values['show_locked'] = ($input['show_locked'] ?? '') === '1';
            }
        }
        if (isset($input['objective'])) {
            $values['objective'] = in_str('objective', 240, $input);
            if ($values['objective'] === '') throw new InvalidArgumentException('Indique un objectif.');
        }
        if (empty($default['priority']) && $id !== 'reglement') {
            if (isset($input['link'])) {
                $values['link'] = in_str('link', 200, $input);
                if (!isset(journal_destinations()[$values['link']])) throw new InvalidArgumentException('Destination invalide.');
            }
            if ($group === 'missions' && isset($input['check'])) {
                $values['check'] = in_str('check', 60, $input);
                if (!isset(journal_checks()[$values['check']])) throw new InvalidArgumentException('Validation inconnue.');
            }
        }
        if ($group === 'missions' && isset($input['required'])) $values['required'] = $input['required'] === '1';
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
            if ($action === 'restore') {
                unset($settings['archived'][$id]);
            } elseif (!empty($settings['archived'][$id])) {
                throw new InvalidArgumentException('Restaure cet élément avant modification.');
            } elseif ($action === 'archive') {
                $settings['archived'][$id] = true;
            } elseif ($action === 'save') {
                if (!array_key_exists('video', $values)) unset($settings['items'][$id]['video']);
                $settings['items'][$id] = array_replace($settings['items'][$id] ?? [], $values);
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
                $order = array_column(journal_catalog(true)[$group], 'id');
                $active = array_fill_keys($positions, true);
                $index = 0;
                foreach ($order as $slot => $key) {
                    if (isset($active[$key])) $order[$slot] = $positions[$index++];
                }
                $settings['order'][$group] = $order;
            }
            kv_set('daeva_journal_settings', json_encode($settings, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        });
    } catch (Throwable $exception) {
        if ($uploaded !== null) @unlink(journal_video_directory() . '/' . $uploaded);
        throw $exception;
    }
    return $action === 'archive' ? '' : $id;
}
