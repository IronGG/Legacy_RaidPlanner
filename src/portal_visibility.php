<?php
declare(strict_types=1);

require_once __DIR__ . '/site_roles.php';
require_once __DIR__ . '/portal_content.php';
require_once __DIR__ . '/portal_layout.php';

function portal_visibility_labels(): array
{
    return portal_layout_labels() + [
        'reglement' => 'Règlement',
        'banner' => 'Image de la bannière', 'audio' => 'Audio', 'emblem' => 'Emblème de la légion',
        'stats' => 'La Légion en chiffres',
        'discord' => 'Discord', 'signups' => 'Mes inscriptions',
    ];
}

function portal_visibility_choices(string $block): array
{
    return (in_array($block, ['events', 'signups'], true) ? [] : ['guest' => 'Visiteur']) + site_role_labels();
}

function portal_visibility_roles(string $block): array
{
    $choices = array_keys(portal_visibility_choices($block));
    $stored = json_decode(kv_get('portal_visibility_' . $block), true);
    return is_array($stored) ? array_values(array_intersect($choices, $stored)) : array_values(array_diff($choices, array_keys(site_custom_roles())));
}

function portal_can_view(string $block, ?array $member): bool
{
    if ($block === 'actualites' && !site_feature_enabled('legion_announcements')) return false;
    if ($member && is_leader($member)) {
        return true;
    }
    return (bool) array_intersect($member ? site_member_role_keys($member) : ['guest'], portal_visibility_roles($block));
}

function portal_save_visibility(mixed $block, mixed $roles): void
{
    if (!is_string($block) || !isset(portal_visibility_labels()[$block]) || !is_array($roles)) {
        throw new InvalidArgumentException('Réglage de visibilité invalide.');
    }
    $allowed = array_keys(portal_visibility_choices($block));
    foreach ($roles as $role) {
        if (!in_array($role, $allowed, true)) {
            throw new InvalidArgumentException('Rôle de visibilité invalide.');
        }
    }
    // Keep archived assignments so restoring a role restores its portal access.
    $saved = json_decode(kv_get('portal_visibility_' . $block), true) ?: [];
    $archived = array_keys(array_filter(site_custom_roles(), static fn(array $role): bool => !empty($role['archived'])));
    $roles = array_merge($roles, array_intersect($saved, $archived));
    kv_set('portal_visibility_' . $block, json_encode(array_values(array_unique($roles)), JSON_THROW_ON_ERROR));
}
