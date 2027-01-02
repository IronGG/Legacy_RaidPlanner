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

function site_save_custom_role(array $actor, array $input): void
{
    tx(function () use ($actor, $input): void {
        if (!is_leader($actor) || !is_leader(member_by_id((int)$actor['id']) ?? [])) throw new InvalidArgumentException('Accès réservé aux administrateurs.');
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
            $used = array_diff_key(site_role_labels() + ['leader' => 'Admin', 'guest' => 'Visiteur'], $action === 'rename' ? [$key => true] : []);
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
            if (!$memberId || ($action === 'assign' && $memberId === (int)$actor['id']) || !member_by_id($memberId) || !empty($roles[$key]['archived'])) {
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

/** Catalogue des actions effectivement raccordées aux contrôles serveur. */
function site_permission_catalog(): array
{
    return [
        'manage_portal_layout' => ['label' => 'Personnaliser le portail et ses médias (réglages existants)', 'group' => 'Portail', 'officer_default' => true],
        'manage_legion_content' => ['label' => 'Modifier les contenus de la Légion', 'group' => 'Portail', 'officer_default' => true],
        'manage_announcements' => ['label' => 'Publier et gérer les annonces', 'group' => 'Portail', 'officer_default' => true, 'raid_lead_default' => true],
        'bot_view_other_daevas' => ['label' => 'Consulter la fiche d’un autre membre via Bunny', 'group' => 'Bot Discord', 'officer_default' => true, 'raid_lead_default' => true],
        'bot_raids' => ['label' => 'Configurer les annonces Discord des raids', 'group' => 'Bot Discord'],
        'bot_dungeons' => ['label' => 'Configurer les annonces Discord des donjons', 'group' => 'Bot Discord'],
        'bot_rosters' => ['label' => 'Gérer les messages privés et convocations Discord', 'group' => 'Bot Discord'],
        'bot_aion_news' => ['label' => 'Configurer les actualités AION 2 sur Discord', 'group' => 'Bot Discord'],
        'bot_legion_news' => ['label' => 'Configurer les annonces de la Légion sur Discord', 'group' => 'Bot Discord'],
        'manage_own_rosters' => ['label' => 'Créer et gérer ses propres rosters', 'group' => 'Rosters', 'officer_default' => true, 'raid_lead_default' => true],
        'manage_all_rosters' => ['label' => 'Créer et gérer les rosters de tous les membres', 'group' => 'Rosters', 'officer_default' => true],
        'delete_rosters' => ['label' => 'Supprimer les rosters accessibles en gestion', 'group' => 'Rosters', 'officer_default' => true],
        'manage_wars' => ['label' => 'Organiser les Wars, compositions et publications', 'group' => 'Wars', 'officer_default' => true],
        'create_restricted_rooms' => ['label' => 'Créer des salles lorsque la création est restreinte', 'group' => 'Salles et activités', 'officer_default' => true, 'raid_lead_default' => true],
        'manage_other_rooms' => ['label' => 'Gérer les salles ordinaires des autres membres', 'group' => 'Salles et activités', 'officer_default' => true, 'raid_lead_default' => true],
        'manage_roster_rooms' => ['label' => 'Gérer toutes les salles privées de roster', 'group' => 'Salles et activités', 'officer_default' => true],
        'delete_rooms' => ['label' => 'Supprimer définitivement les salles accessibles', 'group' => 'Salles et activités', 'officer_default' => true],
        'view_profiles' => ['label' => 'Consulter les profils et progressions des membres', 'group' => 'Gestion des membres', 'officer_default' => true, 'raid_lead_default' => true],
        'verify_accounts' => ['label' => 'Vérifier ou retirer la vérification des comptes', 'group' => 'Gestion des membres', 'officer_default' => true],
        'sync_all_characters' => ['label' => 'Synchroniser les fiches AION 2 de toute la légion', 'group' => 'Gestion des personnages', 'officer_default' => true],
        'reset_weekly_raids' => ['label' => 'Réinitialiser la progression hebdomadaire des raids', 'group' => 'Configuration des activités', 'officer_default' => true],
        'manage_characters' => ['label' => 'Modifier les personnages des autres comptes', 'group' => 'Gestion des personnages', 'officer_default' => true],
        'manage_progress' => ['label' => 'Modifier la progression et les disponibilités des autres comptes', 'group' => 'Gestion des personnages', 'officer_default' => true],
        'manage_discord_link' => ['label' => 'Modifier la liaison Discord des autres comptes', 'group' => 'Gestion des membres', 'officer_default' => true],
        'reset_access' => ['label' => 'Réinitialiser les accès des comptes (officiers)', 'group' => 'Gestion des membres', 'officer_default' => true],
        'delete_accounts' => ['label' => 'Supprimer les comptes', 'group' => 'Gestion des membres'],
        'change_rank' => ['label' => 'Modifier le rang des comptes (hiérarchie conservée)', 'group' => 'Gestion des membres', 'officer_default' => true],
        'manage_lists' => ['label' => 'Listes, classes et rôles de combat', 'group' => 'Configuration des activités', 'officer_default' => true],
        'manage_raid_admin' => ['label' => 'Catalogue des raids', 'group' => 'Configuration des activités', 'officer_default' => true],
        'manage_dungeon_admin' => ['label' => 'Catalogue des donjons', 'group' => 'Configuration des activités', 'officer_default' => true],
        'manage_abyss_admin' => ['label' => 'Catalogue des Abysses', 'group' => 'Configuration des activités', 'officer_default' => true],
        'manage_checklist_admin' => ['label' => 'Configuration des checklists', 'group' => 'Configuration des activités', 'officer_default' => true],
        'manage_journal_admin' => ['label' => 'Missions et tutoriels du Journal', 'group' => 'Configuration des activités', 'officer_default' => true],
    ];
}

function site_permissions_for_roles(array $roles): array
{
    $catalog = site_permission_catalog();
    if (in_array('leader', $roles, true)) return array_fill_keys(array_keys($catalog), true);
    $active = site_role_labels();
    $settings = json_decode(kv_get('site_role_permissions', '{}'), true);
    $grants = [];
    foreach ($roles as $role) {
        if (!isset($active[$role])) continue;
        foreach ($catalog as $key => $definition) {
            if (($settings[$role][$key] ?? $definition[$role . '_default'] ?? false) === true) $grants[$key] = true;
        }
    }
    return $grants;
}

function site_role_permission_enabled(string $role, string $permission): bool
{
    return isset(site_permissions_for_roles([$role])[$permission]);
}

function site_effective_permissions(array $member): array
{
    if (empty($member['id']) || !member_has_full_access($member)) return [];
    return site_permissions_for_roles(site_member_role_keys($member));
}

function site_has_permission(array $member, string $permission): bool
{
    return isset(site_effective_permissions($member)[$permission]);
}

function site_has_any_permission(array $member, array $permissions): bool
{
    return (bool)array_intersect_key(site_effective_permissions($member), array_flip($permissions));
}

function site_save_role_permissions(array $actor, array $input): void
{
    if (!is_leader($actor)) throw new InvalidArgumentException('Accès réservé aux administrateurs.');
    tx(function () use ($actor, $input): void {
        $fresh = member_by_id((int) $actor['id']);
        if (!$fresh || !is_leader($fresh)) throw new InvalidArgumentException('Accès réservé aux administrateurs.');
        $key = $input['role_key'] ?? null;
        if (!is_string($key) || !isset(site_role_labels()[$key])) throw new InvalidArgumentException('Rôle non modifiable.');
        $selected = $input['permissions'] ?? [];
        if (!is_array($selected)) throw new InvalidArgumentException('Autorisations invalides.');
        $catalog = site_permission_catalog();
        foreach ($selected as $permission) {
            if (!is_string($permission) || !isset($catalog[$permission])) throw new InvalidArgumentException('Autorisation inconnue.');
        }
        $settings = json_decode(kv_get('site_role_permissions', '{}'), true);
        if (!is_array($settings)) $settings = [];
        $settings[$key] = [];
        foreach ($catalog as $permission => $definition) $settings[$key][$permission] = in_array($permission, $selected, true);
        kv_set('site_role_permissions', json_encode($settings, JSON_THROW_ON_ERROR));
    });
}
