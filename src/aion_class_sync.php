<?php
declare(strict_types=1);

const AION_CLASS_INTERVAL = 86400;
const AION_CLASS_COOLDOWN = 300;

function aion_class_sync_state(): array
{
    return json_decode(kv_get('aion_class_sync', '{}'), true) ?: [];
}

function aion_class_sync_wait(array $state, bool $manual): int
{
    return max(
        (int) kv_get('aion_rate_limit_until', '0'),
        (int) ($state['retry'] ?? 0),
        (int) ($state['locked_until'] ?? 0),
        (int) ($state['last_attempt'] ?? 0) + AION_CLASS_COOLDOWN,
        $manual ? 0 : (int) ($state['next'] ?? 0)
    );
}

function aion_class_sync_due(): bool
{
    return aion_enabled() && aion_class_sync_wait(aion_class_sync_state(), false) <= time();
}

/** Une entrée par classe NC. Les pcId identifient les variantes du personnage. */
function aion_parse_classes(array $fr, array $en, array $variants): array
{
    $classes = $codes = $pcIds = [];
    foreach ([$fr, $en] as $language => $response) {
        $rows = $response['classList'] ?? null;
        if (!is_array($rows) || !$rows || !array_is_list($rows)) throw new AionError('Catalogue de classes vide ou invalide.');
        $seen = [];
        foreach ($rows as $row) {
            $id = $row['id'] ?? null;
            $code = $row['name'] ?? null;
            $label = $row['text'] ?? null;
            if (!is_int($id) || $id <= 0 || isset($seen[$id]) || !is_string($code)
                || !preg_match('/^[a-z][a-z0-9_-]{0,39}$/iD', $code)
                || !is_string($label) || !aion_valid_class($label)) {
                throw new AionError('Classe NC invalide ou répétée.');
            }
            $seen[$id] = true;
            $slug = strtolower($code);
            if ($language === 0) {
                if (isset($codes[$slug])) throw new AionError('Code de classe NC ambigu.');
                $codes[$slug] = $id;
                $classes[$id] = ['slug' => $slug, 'names' => [$label, $code], 'variants' => []];
            } elseif (($codes[$slug] ?? null) !== $id) {
                throw new AionError('Identifiants NC incohérents entre les langues.');
            } else {
                $classes[$id]['names'][] = $label;
            }
        }
        if (count($seen) !== count($classes)) throw new AionError('Traductions des classes incomplètes.');
    }

    $rows = $variants['pcDataList'] ?? null;
    if (!is_array($rows) || !$rows || !array_is_list($rows)) throw new AionError('Variantes de classe indisponibles.');
    foreach ($rows as $row) {
        $pcId = $row['id'] ?? null;
        $code = $row['className'] ?? null;
        $id = is_string($code) ? ($codes[strtolower($code)] ?? null) : null;
        if (!$id || !is_int($pcId) || $pcId <= 0 || isset($pcIds[$pcId])) throw new AionError('Variante de classe NC invalide.');
        $pcIds[$pcId] = true;
        $classes[$id]['variants'][] = $pcId;
    }
    foreach ($classes as $class) {
        if (!$class['variants']) throw new AionError('Catalogue des variantes incomplet.');
    }
    return $classes;
}

/** Dans la transaction finale seulement. Les identifiants locaux restent les clés des rôles et du recrutement. */
function aion_apply_classes(array $incoming): array
{
    $stored = aion_class_metadata(true);
    $local = $owners = $aliases = $variants = $conflicts = [];
    foreach (all_options(true)['classe'] as $row) {
        $local[aion_fold($row['value'])][] = (int) $row['id'];
    }
    foreach ($stored as $id => $entry) {
        $owners[$entry['local']] = $id;
        foreach ($entry['names'] as $name) $aliases[aion_fold($name)][$id] = true;
        foreach ($entry['variants'] as $pcId) $variants[$pcId] = $id;
    }
    foreach ($incoming as $id => $entry) {
        $old = $stored[$id] ?? null;
        $incoming[$id]['names'] = array_values(array_unique(array_merge($entry['names'], $old['names'] ?? [])));
        foreach ($entry['names'] as $name) {
            $aliases[aion_fold($name)][$id] = true;
        }
        foreach ($entry['variants'] as $pcId) {
            if (isset($variants[$pcId]) && $variants[$pcId] !== $id) throw new AionError('Une variante NC a changé de classe.');
        }
    }
    $added = 0;
    foreach ($incoming as $id => $entry) {
        $matches = [];
        if (isset($stored[$id])) $matches[$stored[$id]['local']] = true;
        foreach ($entry['names'] as $name) {
            $key = aion_fold($name);
            foreach ($local[$key] ?? [] as $optionId) $matches[$optionId] = true;
            if (count($aliases[$key]) > 1) $conflicts[$id] = $entry['names'][0];
        }
        $optionId = array_key_first($matches);
        if (count($matches) > 1 || (isset($owners[$optionId]) && $owners[$optionId] !== $id)) {
            $conflicts[$id] = $entry['names'][0];
        }
        if (isset($conflicts[$id])) continue;
        if (!$optionId) {
            $optionId = aion_insert_class($entry['names'][0]);
            $added++;
        }
        $owners[$optionId] = $id;
        $stored[$id] = ['local' => $optionId] + $entry;
    }
    kv_set('aion_class_metadata', json_encode($stored, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    return ['added' => $added, 'conflicts' => array_values($conflicts)];
}

function aion_sync_classes(bool $manual = false): string
{
    if (!aion_enabled()) {
        if ($manual) throw new AionError('La synchronisation AION 2 est désactivée.');
        return '';
    }
    if (!$manual && !aion_class_sync_due()) return '';
    $claim = tx(static function () use ($manual): array {
        $state = aion_class_sync_state();
        $now = time();
        $until = aion_class_sync_wait($state, $manual);
        if ($until > $now) {
            if ($manual) throw new AionError('Actualisation déjà lancée ou en attente. Prochain essai à partir du ' . date('d/m/Y à H:i:s', $until) . '.');
            return [];
        }
        $state['last_attempt'] = $now;
        $state['locked_until'] = $now + 120;
        $state['token'] = bin2hex(random_bytes(12));
        kv_set('aion_class_sync', json_encode($state, JSON_THROW_ON_ERROR));
        return $state;
    });
    if (!$claim) return '';

    try {
        $settings = aion_settings();
        $fetch = static function (string $language, string $resource) use ($settings): array {
            $url = 'https://aion2.plaync.com/' . strtolower($language) . '/api/gameinfo/' . $resource;
            return aion_get($url, ['lang' => $language, 'region' => $settings['region']], min(6, (int) $settings['info_timeout']));
        };
        $fr = $fetch('fr-FR', 'classes');
        if (empty($fr['classList'])) throw new AionError('Catalogue de classes indisponible.');
        aion_pause();
        $en = $fetch('en-US', 'classes');
        aion_pause();
        $pc = $fetch('fr-FR', 'pcdata');
        $classes = aion_parse_classes($fr, $en, $pc);
        $result = tx(static function () use ($claim, $classes): array {
            if ((aion_class_sync_state()['token'] ?? null) !== $claim['token']) throw new AionError('Actualisation expirée.');
            $result = aion_apply_classes($classes);
            $now = time();
            kv_set('aion_class_sync', json_encode([
                'last_attempt' => $claim['last_attempt'], 'success' => $now, 'next' => $now + AION_CLASS_INTERVAL,
                'conflicts' => $result['conflicts'],
            ], JSON_THROW_ON_ERROR));
            return $result;
        });
        all_options(true);
        aion_class_metadata(true);
        return 'Catalogue AION 2 actualisé. Nouvelles classes : ' . $result['added'] . '.';
    } catch (Throwable $e) {
        tx(static function () use ($claim): void {
            $state = aion_class_sync_state();
            if (($state['token'] ?? null) !== $claim['token']) return;
            unset($state['token'], $state['locked_until']);
            $state['retry'] = max(time() + AION_RETRY_ERR, (int) kv_get('aion_rate_limit_until', '0'));
            kv_set('aion_class_sync', json_encode($state, JSON_THROW_ON_ERROR));
        });
        all_options(true);
        aion_class_metadata(true);
        error_log('Catalogue AION 2 : ' . get_class($e) . ' (' . (int) $e->getCode() . ')');
        throw new AionError('Catalogue AION 2 indisponible. Les classes enregistrées sont conservées.', (int) $e->getCode());
    }
}
