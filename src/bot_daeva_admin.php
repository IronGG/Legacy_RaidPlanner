<?php
declare(strict_types=1);

require_once __DIR__ . '/bot_daeva.php';
require_once __DIR__ . '/bot_daeva_card.php';
require_once __DIR__ . '/bot_daeva_image.php';

function bot_daeva_ids(mixed $input): array
{
    $values = is_array($input) ? $input : preg_split('/[\s,]+/', trim((string) $input), -1, PREG_SPLIT_NO_EMPTY);
    if (count($values) > 30 || count(array_filter($values, 'bot_daeva_id')) !== count($values)) {
        throw new UserError('Saisis au plus 30 identifiants Discord valides.');
    }
    return array_values(array_unique($values));
}

function bot_daeva_save(array $input): string
{
    $channels = bot_daeva_ids($input['channels'] ?? []);
    $roles = bot_daeva_ids($input['roles'] ?? []);
    $roleFilter = isset($input['role_filter']);
    if ($roleFilter && !$roles) {
        throw new UserError('Sélectionne au moins un rôle Discord pour activer le filtre.');
    }
    $access = $input['access'] ?? 'member';
    $gap = filter_var($input['gap'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 3, 'max_range' => 120]]);
    $enabled = isset($input['enabled']);
    if ($gap === false || !in_array($access, ['member', 'staff', 'admin'], true) || ($enabled && !$channels)) {
        throw new UserError('Pour activer le module, choisis au moins un salon. Le délai doit être compris entre 3 et 120 secondes.');
    }
    require_once __DIR__ . '/bot_commands.php';
    tx(function () use ($enabled, $channels, $roles, $roleFilter, $access, $gap, $input): void {
        if (kv_get('bot_commands_help_enabled') === '') {
            kv_set('bot_commands_help_enabled', bot_commands_help_enabled() ? '1' : '0');
        }
        kv_set('bot_daeva_settings', json_encode([
            'enabled' => $enabled, 'channels' => $channels, 'roles' => $roles, 'role_filter' => $roleFilter, 'access' => $access,
            'gap' => $gap, 'commands' => bot_daeva_settings()['commands'], 'public' => isset($input['public']),
        ], JSON_THROW_ON_ERROR));
    });
    return 'Paramètres Équipement Daeva enregistrés.';
}

function bot_daeva_admin_action(string $action, array $member, array $input): string
{
    if ($action === 'save_daeva') return bot_daeva_save($input);
    if ($action === 'prepare_daeva') {
        $id = filter_var($input['character_id'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]);
        $character = $id !== false ? selected_character($member, $id) : null;
        if (!$character || !($snapshot = bot_daeva_snapshot($character))) throw new UserError('Actualise d’abord ce personnage dans Mon stuff.');
        daeva_prepare_icons($snapshot, (string) ($character['classe'] ?? ''));
        $_SESSION['bot_daeva_preview'] = $id;
        return 'Aperçus prêts dans l’onglet Équipement Daeva.';
    }
    throw new UserError('Action Daeva inconnue.');
}

function bot_daeva_preview(array $member, int $id, string $view): never
{
    $character = selected_character($member, $id);
    if ($view === 'daevanion' && $character) {
        $snapshot = bot_daeva_snapshot($character);
        $variant = bot_daeva_card($character, $snapshot, bot_daeva_settings(), (int) $member['id'], $id, $view, 0, time() + 900)['image'] ?? null;
    } elseif ($character && in_array($view, ['stuff', 'arcanas', 'skills', 'stigmas'], true)) {
        $snapshot = bot_daeva_snapshot($character);
        $variant = ['view' => $view];
    }
    $file = isset($variant) ? bot_daeva_image($character, $snapshot, $variant) : null;
    if (!$file) {
        http_response_code(404);
        exit;
    }
    header('Content-Type: image/png');
    header('Cache-Control: private, no-store');
    readfile($file);
    exit;
}
