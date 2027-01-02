<?php
declare(strict_types=1);

function aion_valid_class(string $class): bool
{
    return $class !== 'Autre' && preg_match("/^[\\p{L}][\\p{L}\\p{M}\\p{N} ’'-]{0,39}$/uD", $class) === 1;
}

function aion_class_catalog(): array
{
    return array_filter(all_options()['classe'], static fn(array $class): bool =>
        (int) $class['active'] === 1 && aion_valid_class($class['value']));
}

function aion_class_metadata(bool $refresh = false): array
{
    static $metadata;
    if ($refresh || $metadata === null) {
        $metadata = json_decode(kv_get('aion_class_metadata', '{}'), true, 32, JSON_THROW_ON_ERROR);
    }
    return $metadata;
}

function aion_class_lookup(string $name, int $pcId = 0): ?array
{
    static $indexed, $names, $variants;
    $metadata = aion_class_metadata();
    if ($metadata !== $indexed) {
        $names = $variants = [];
        foreach ($metadata as $id => $entry) {
            foreach ($entry['names'] as $alias) $names[aion_fold($alias)] = $id;
            foreach ($entry['variants'] as $variant) $variants[$variant] = $id;
        }
        $indexed = $metadata;
    }
    $byName = $names[aion_fold($name)] ?? null;
    $byVariant = $variants[$pcId] ?? null;
    if ($byName && $byVariant && $byName !== $byVariant) return null;
    return $metadata[$byVariant ?? $byName] ?? null;
}

function aion_profile_class(string $name, int $pcId = 0): string
{
    $key = aion_fold($name);
    foreach (all_options()['classe'] as $option) {
        if (aion_fold($option['value']) === $key) {
            return $option['value'];
        }
    }
    $entry = aion_class_lookup($name, $pcId);
    if ($entry) {
        foreach (all_options()['classe'] as $option) {
            if ((int) $option['id'] === $entry['local']) return $option['value'];
        }
    }
    return $name;
}

function aion_insert_class(string $class): int
{
    q(
        "INSERT OR IGNORE INTO options(list,value,position,updated_at)
         SELECT 'classe', ?, COALESCE(MAX(position), -1) + 1, ? FROM options WHERE list = 'classe'",
        [$class, time()]
    );
    $id = q("SELECT id FROM options WHERE list='classe' AND value=?", [$class])->fetchColumn();
    if (!$id) throw new AionError('Impossible de référencer la classe AION 2.');
    return (int) $id;
}

function aion_remember_class(string $class): string
{
    $class = aion_profile_class($class);
    if (!opt_row('classe', $class)) {
        aion_insert_class($class);
        all_options(true);
    }
    return $class;
}

function aion_class_role_settings(string $class): array
{
    $classOption = opt_row('classe', $class);
    $setting = $classOption ? kv_get('aion_class_role_' . $classOption['id'], 'default') : 'default';
    if ($setting !== 'default') {
        $decoded = json_decode($setting, true);
        if (is_array($decoded)) {
            return array_is_list($decoded) ? $decoded : array_merge([$decoded['primary']], $decoded['extra']);
        }
        return $setting === '' ? [] : [$setting];
    }
    $role = match ($class) {
        'Gladiateur', 'Templier' => 'Tank',
        'Clerc' => 'Soin',
        'Aède' => 'Support',
        'Assassin', 'Rôdeur', 'Sorcier', 'Spiritualiste' => 'DPS',
        default => null,
    };
    return isset(opt_row('role', $role)['id']) ? [(string) opt_row('role', $role)['id']] : [];
}

function aion_class_role(string $class): ?string
{
    return aion_character_roles(['classe' => $class])[0] ?? null;
}

function aion_character_roles(array $character): array
{
    $ids = aion_class_role_settings($character['classe']);
    $roles = [];
    foreach (all_options()['role'] as $option) {
        if ((int) $option['active'] === 1 && in_array((string) $option['id'], $ids, true)) {
            $roles[] = $option['value'];
        }
    }
    return $roles;
}

function aion_save_class_role(int $id, mixed $ids): string
{
    $class = q("SELECT value FROM options WHERE list = 'classe' AND id = ?", [$id])->fetchColumn();
    $available = array_map(
        static fn(array $role): string => (string) $role['id'],
        array_filter(all_options()['role'], static fn(array $role): bool => (int) $role['active'] === 1)
    );
    if (!$class || $class === 'Autre' || !is_array($ids)) {
        throw new UserError('Classe ou rôle invalide.');
    }
    foreach ($ids as $option) {
        if (!in_array($option, $available, true)) {
            throw new UserError('Rôle invalide.');
        }
    }
    tx(function () use ($id, $class, $ids): void {
        kv_set('aion_class_role_' . $id, json_encode(array_values(array_unique($ids)), JSON_THROW_ON_ERROR));
        $role = aion_class_role($class);
        q('UPDATE members SET role = ?, updated_at = ? WHERE classe = ? AND role IS NOT ?', [$role, time(), $class, $role]);
        q('UPDATE member_characters SET role = ? WHERE classe = ? AND role IS NOT ?', [$role, $class, $role]);
    });
    return 'Attribution automatique enregistrée.';
}
