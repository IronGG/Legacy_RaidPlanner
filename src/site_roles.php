<?php
declare(strict_types=1);

function site_role_labels(): array
{
    $labels = ['member' => 'Membre', 'raid_lead' => 'Raid lead', 'officer' => 'Officier'];
    foreach (site_custom_roles() as $key => $role) {
        if (empty($role['archived'])) {
            $labels[$key] = $role['label'];
        }
    }
    return $labels;
}

function site_custom_roles(): array
{
    return json_decode(kv_get('site_custom_roles', '{}'), true) ?: [];
}

function site_member_role_keys(array $member): array
{
    $keys = [site_role_key($member)];
    foreach (site_custom_roles() as $key => $role) {
        if (empty($role['archived']) && in_array((int) $member['id'], $role['members'], true)) {
            $keys[] = $key;
        }
    }
    return $keys;
}

function site_save_custom_role(array $input): void
{
    tx(function () use ($input): void {
        $roles = site_custom_roles();
        $key = $input['role_key'] ?? '';
        $action = $input['action'] ?? '';
        if (!is_string($key) || !in_array($action, ['add', 'rename', 'archive', 'restore', 'assign', 'remove'], true)
            || ($action !== 'add' && !isset($roles[$key]))) {
            throw new InvalidArgumentException('Action ou rôle invalide.');
        }
        if ($action === 'add' || $action === 'rename') {
            $label = is_string($input['label'] ?? null) ? trim($input['label']) : '';
            if ($label === '' || !mb_check_encoding($label, 'UTF-8') || mb_strlen($label) > 40) {
                throw new InvalidArgumentException('Le nom doit contenir de 1 à 40 caractères.');
            }
            $used = array_diff_key(site_role_labels() + ['leader' => 'Admin', 'guest' => 'Visiteur'], [$key => true]);
            if (in_array(mb_strtolower($label), array_map('mb_strtolower', $used), true)) {
                throw new InvalidArgumentException('Ce rôle existe déjà.');
            }
            if ($action === 'add') {
                $key = 'custom_' . bin2hex(random_bytes(8));
                $roles[$key] = ['members' => [], 'archived' => false];
            }
            $roles[$key]['label'] = $label;
        } elseif ($action === 'archive' || $action === 'restore') {
            if ($action === 'restore' && in_array(mb_strtolower($roles[$key]['label']), array_map('mb_strtolower', site_role_labels() + ['leader' => 'Admin', 'guest' => 'Visiteur']), true)) {
                throw new InvalidArgumentException('Un rôle actif utilise déjà ce nom.');
            }
            $roles[$key]['archived'] = $action === 'archive';
        } else {
            $memberId = filter_var($input['member_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]);
            if (!$memberId || !member_by_id($memberId) || !empty($roles[$key]['archived'])) {
                throw new InvalidArgumentException('Membre ou rôle indisponible.');
            }
            $members = $roles[$key]['members'];
            $roles[$key]['members'] = $action === 'assign'
                ? array_values(array_unique([...$members, $memberId]))
                : array_values(array_diff($members, [$memberId]));
        }
        kv_set('site_custom_roles', json_encode($roles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    });
}

function site_role_key(array $member): string
{
    return member_rank($member) ?? 'member';
}
