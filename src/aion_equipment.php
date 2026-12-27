<?php
declare(strict_types=1);

const AION_EQUIPMENT_URL = 'https://aion2.plaync.com/api/character/equipment';

function aion_equipment_items(array $response): array
{
    $equipment = $response['equipment']['equipmentList'] ?? null;
    if (!is_array($equipment) || !array_is_list($equipment)) {
        throw new AionError('Le format de l’équipement AION 2 a changé.');
    }
    $items = [];
    foreach (array_slice($equipment, 0, 100) as $row) {
        if (!is_array($row) || !is_string($row['name'] ?? null) || trim($row['name']) === '') continue;
        $items[] = [
            'id' => (int) ($row['id'] ?? 0),
            'position' => (int) ($row['slotPos'] ?? 0),
            'slot' => is_string($row['slotPosName'] ?? null) ? mb_substr($row['slotPosName'], 0, 60) : '',
            'name' => mb_substr(trim($row['name']), 0, 160),
            'grade' => is_string($row['grade'] ?? null) ? mb_substr($row['grade'], 0, 35) : '',
            'icon' => aion_safe_portrait($row['icon'] ?? null),
            'enchant' => max(0, (int) ($row['enchantLevel'] ?? 0)),
            'exceed' => max(0, (int) ($row['exceedLevel'] ?? 0)),
        ];
    }
    if ($equipment && !$items) throw new AionError('Aucun objet exploitable dans la réponse AION 2.');
    return $items;
}

function aion_equipment_cache_key(string $characterId): string
{
    $settings = aion_settings();
    return 'aion_equipment_' . hash('sha256', implode(':', [
        $settings['region'], $settings['server_id'], cfg('aion_lang'), $characterId,
    ]));
}

/** Relevé local en lecture seule, y compris les équipements enregistrés avant l’ajout des détails. */
function aion_character_equipment(string $characterId): array
{
    $snapshot = json_decode(kv_get(aion_equipment_cache_key($characterId)), true) ?: [];
    if (!isset($snapshot['equipment']) && isset($snapshot['items']) && is_array($snapshot['items'])) {
        $snapshot['equipment'] = array_map(static fn(array $item): array => [
            'slotPosName' => $item['slot'],
            'name' => $item['name'],
            'grade' => $item['grade'],
            'icon' => aion_safe_portrait($item['icon']),
            'enchantLevel' => $item['enchant'],
            'exceedLevel' => $item['exceed'],
        ], $snapshot['items']);
        unset($snapshot['items']);
    }
    return $snapshot;
}

function aion_equipment_wait(string $key, int $accountId): int
{
    return max(
        (int) kv_get($key . '_retry', '0'),
        (int) kv_get('aion_equipment_account_' . $accountId, '0'),
        (int) kv_get('aion_rate_limit_until', '0'),
    );
}

function aion_equipment_slot_identity(array $item): array
{
    return [(int) ($item['id'] ?? 0), (int) ($item['slotPos'] ?? 0),
        (int) ($item['enchantLevel'] ?? 0), (int) ($item['exceedLevel'] ?? 0)];
}

/** Point d’entrée commun à toute actualisation manuelle d’un personnage déjà autorisé par l’appelant. */
function aion_refresh_equipment(string $characterId, int $accountId, ?string $token = null, bool $withDetails = true): array
{
    $settings = aion_settings();
    $key = aion_equipment_cache_key($characterId);
    $jobKey = $key . '_job';
    $now = time();
    $wait = aion_equipment_wait($key, $accountId);
    if (!$settings['enabled']) return ['status' => 'blocked', 'until' => $wait, 'notice' => 'La synchronisation AION 2 est désactivée.'];
    if ((int) kv_get('aion_rate_limit_until', '0') > $now) {
        return ['status' => 'blocked', 'until' => $wait, 'notice' => 'AION 2 limite temporairement les consultations.'];
    }

    $claim = tx(function () use ($key, $jobKey, $accountId, $token, $settings): array {
        $now = time();
        $wait = aion_equipment_wait($key, $accountId);
        $job = json_decode(kv_get($jobKey), true) ?: [];
        if ($token === null) {
            if ($wait > $now || ($job['expires'] ?? 0) > $now || ($job['busyUntil'] ?? 0) > $now) {
                return ['status' => 'blocked', 'until' => max($wait, $job['busyUntil'] ?? 0), 'notice' => 'Une actualisation récente ou en cours limite les nouvelles demandes.'];
            }
            $wait = $now + (int) $settings['equipment_character_seconds'];
            kv_set($key . '_retry', (string) $wait);
            kv_set('aion_equipment_account_' . $accountId, (string) ($now + (int) $settings['equipment_account_seconds']));
            $job = ['owner' => $accountId, 'token' => bin2hex(random_bytes(16)), 'expires' => $now + 300,
                'tasks' => [], 'index' => 0, 'missing' => 0, 'nextAt' => 0];
        } elseif (($job['expires'] ?? 0) <= $now || ($job['owner'] ?? null) !== $accountId
            || !hash_equals($job['token'], $token) || !isset($job['tasks'][$job['index']])) {
            return ['status' => 'blocked', 'until' => $wait, 'notice' => 'Cette actualisation a expiré ou est déjà terminée.'];
        } elseif ($job['busyUntil'] > $now || $job['nextAt'] > microtime(true)) {
            $delay = $job['busyUntil'] > $now ? 800 : (int) ceil(($job['nextAt'] - microtime(true)) * 1000);
            return ['status' => 'wait', 'delay' => max(100, $delay), 'until' => $wait];
        }
        $job['busyUntil'] = $now + 25;
        $job['lease'] = bin2hex(random_bytes(12));
        kv_set($jobKey, json_encode($job, JSON_THROW_ON_ERROR));
        return ['job' => $job, 'until' => $wait];
    });
    if (!isset($claim['job'])) return $claim;
    $job = $claim['job'];
    $snapshot = aion_character_equipment($characterId);
    $query = ['lang' => cfg('aion_lang'), 'region' => $settings['region'],
        'serverId' => (int) $settings['server_id'], 'characterId' => $characterId];
    $timeout = min(6, (int) $settings['info_timeout']);
    $status = 'done';
    $notice = '';
    try {
        if ($token === null) {
            $data = aion_get(AION_EQUIPMENT_URL, $query, $timeout);
            $items = aion_equipment_items($data);
            $previous = array_column($snapshot['equipment'] ?? [], null, 'slotPosName');
            $kept = [];
            $snapshot['equipment'] = [];
            foreach ($items as $item) {
                $slot = $item['slot'];
                $row = ['slotPosName' => $slot, 'slotPos' => $item['position'], 'id' => $item['id'],
                    'name' => $item['name'], 'grade' => $item['grade'], 'icon' => $item['icon'],
                    'enchantLevel' => $item['enchant'], 'exceedLevel' => $item['exceed']];
                $snapshot['equipment'][] = $row;
                if (isset($snapshot['details'][$slot], $previous[$slot])
                    && aion_equipment_slot_identity($previous[$slot]) === aion_equipment_slot_identity($row)) {
                    $kept[$slot] = $snapshot['details'][$slot];
                }
                if ($withDetails && $item['id'] && $item['position'] && $slot !== '') {
                    $job['tasks'][] = ['slot' => $slot, 'id' => $item['id'], 'position' => $item['position'],
                        'level' => $item['enchant'] + $item['exceed']];
                }
            }
            $snapshot['details'] = $kept;
            foreach (['appearances' => $data['equipment']['skinList'] ?? null,
                'skills' => $data['skill']['skillList'] ?? null, 'companions' => $data['petwing'] ?? null] as $section => $rows) {
                if (is_array($rows)) $snapshot[$section] = $rows;
            }
            aion_pause();
            $info = aion_get($settings['info_url'], $query, $timeout);
            if (!is_string($info['profile']['characterId'] ?? null)
                || rawurldecode($info['profile']['characterId']) !== rawurldecode($characterId)
                || !is_array($info['stat']['statList'] ?? null)) {
                throw new AionError('Fiche de personnage AION 2 inattendue.');
            }
            $info = array_filter(array_intersect_key($info, array_flip(['profile', 'stat', 'title', 'daevanion'])), 'is_array');
            $snapshot['info'] = array_replace($snapshot['info'] ?? [], $info);
            $boards = array_column($snapshot['info']['daevanion']['boardList'] ?? [], null, 'id');
            $snapshot['boards'] = array_intersect_key($snapshot['boards'] ?? [], $boards);
            if ($withDetails) {
                $boardTasks = array_map(static fn($id) => ['board' => (int) $id], array_keys($boards));
                $job['tasks'] = array_merge($boardTasks, $job['tasks']);
            }
        } else {
            $task = $job['tasks'][$job['index']];
            try {
                if (isset($task['board'])) {
                    $board = aion_get('https://aion2.plaync.com/api/character/daevanion/detail', $query + ['boardId' => $task['board']], $timeout);
                    if (!is_array($board['nodeList'] ?? null)) throw new AionError('Tableau AION 2 inattendu.');
                    $snapshot['boards'][$task['board']] = $board;
                } else {
                    $item = aion_get(AION_EQUIPMENT_URL . '/item', $query + [
                        'slotPos' => $task['position'], 'id' => $task['id'], 'enchantLevel' => $task['level'],
                    ], $timeout);
                    if ((int) ($item['id'] ?? 0) !== $task['id'] || !is_string($item['name'] ?? null)) {
                        throw new AionError('Fiche d’objet AION 2 inattendue.');
                    }
                    $snapshot['details'][$task['slot']] = $item;
                }
            } catch (AionError $error) {
                if ($error->getCode() !== 404) throw $error;
                $job['missing']++;
            }
            $job['index']++;
        }
        if ($job['index'] < count($job['tasks'])) {
            $status = 'progress';
        } elseif ($job['missing']) {
            $status = 'partial';
            $notice = 'Certaines fiches AION 2 sont indisponibles. Les derniers détails valides restent affichés.';
        } else {
            $snapshot['at'] = time();
        }
    } catch (AionError $error) {
        $status = $error->getCode() === 429 ? 'limited' : 'error';
        $notice = $error->getCode() === 429
            ? 'AION 2 limite temporairement les consultations. Les dernières données valides restent affichées.'
            : 'AION 2 est temporairement indisponible. Les dernières données valides restent affichées.';
    }

    $snapshot['notice'] = $notice;
    $reply = tx(function () use ($key, $jobKey, $job, $snapshot, $status, $notice, $settings, $accountId): array {
        $current = json_decode(kv_get($jobKey), true);
        $wait = aion_equipment_wait($key, $accountId);
        if (($current['lease'] ?? null) !== $job['lease']) {
            return ['status' => 'blocked', 'until' => $wait, 'notice' => 'Cette actualisation a expiré.'];
        }
        kv_set($key, json_encode($snapshot, JSON_THROW_ON_ERROR | JSON_INVALID_UTF8_SUBSTITUTE));
        if ($status !== 'progress') {
            q('DELETE FROM kv WHERE key=?', [$jobKey]);
            return ['status' => $status, 'until' => $wait, 'notice' => $notice];
        }
        $delay = max(400, (int) $settings['pause_ms']);
        $job['busyUntil'] = 0;
        $job['nextAt'] = microtime(true) + $delay / 1000;
        kv_set($jobKey, json_encode($job, JSON_THROW_ON_ERROR));
        return ['status' => $status, 'token' => $job['token'], 'completed' => $job['index'],
            'total' => count($job['tasks']), 'delay' => $delay, 'until' => $wait];
    });
    return $reply;
}
