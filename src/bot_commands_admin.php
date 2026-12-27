<?php
declare(strict_types=1);

require_once __DIR__ . '/bot_commands.php';

function bot_commands_save(array $input): string
{
    $raw = $input['commands'] ?? [];
    if (!is_array($raw) || array_filter($raw, 'is_string') !== $raw
        || array_diff($raw, array_keys(bot_commands_catalog()))) {
        throw new UserError('Sélection de commandes invalide.');
    }
    $selected = array_values(array_unique($raw));
    tx(function () use ($selected): void {
        $daeva = bot_daeva_settings();
        $daeva['commands'] = array_values(array_intersect(array_keys(BOT_DAEVA_COMMANDS), $selected));
        $integration = bot_integration_settings();
        $integration['command'] = in_array('integration', $selected, true);
        kv_set('bot_daeva_settings', json_encode($daeva, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        kv_set('bot_integration_settings', json_encode($integration, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
        kv_set('bot_commands_help_enabled', in_array('help', $selected, true) ? '1' : '0');
        kv_set('bot_room_commands', json_encode(array_values(array_intersect(array_keys(BOT_ROOM_COMMANDS), $selected)), JSON_THROW_ON_ERROR));
    });
    return 'Commandes enregistrées.';
}

function bot_commands_owned_key(string $app, string $guild): string
{
    return 'bot_commands_owned_' . $app . '_' . $guild;
}

function bot_commands_owned(string $app, string $guild): array
{
    $stored = kv_get(bot_commands_owned_key($app, $guild));
    if ($stored !== '') {
        $owned = json_decode($stored, true) ?: [];
    } else {
        $owned = json_decode(kv_get('bot_daeva_commands_' . $app . '_' . $guild), true) ?: [];
        $integrationId = kv_get('bot_integration_command_' . $app . '_' . $guild);
        if (bot_daeva_id($integrationId)) $owned['integration'] = $integrationId;
    }
    return array_intersect_key(array_filter((array) $owned, 'bot_daeva_id'), bot_commands_catalog());
}

function bot_commands_definition(string $name, array $command): array
{
    $options = $command['module'] === 'daeva' ? [
        ['type' => 6, 'name' => 'membre', 'description' => 'Membre Discord à consulter (raid leads, officiers et admins)'],
        ['type' => 3, 'name' => 'personnage', 'description' => 'Personnage principal ou alt du compte sélectionné', 'autocomplete' => true],
    ] : (isset(BOT_ROOM_COMMANDS[$name]) ? bot_room_command_options($name) : []);
    return ['name' => $name, 'type' => 1, 'description' => $command['description'], 'options' => $options];
}

function bot_commands_definition_matches(array $remote, array $definition): bool
{
    if (($remote['description'] ?? null) !== $definition['description']) return false;
    $options = $remote['options'] ?? [];
    if (count($options) !== count($definition['options'])) return false;
    foreach ($definition['options'] as $index => $expected) {
        $actual = $options[$index];
        foreach (['type', 'name', 'description'] as $key) {
            if (($actual[$key] ?? null) !== $expected[$key]) return false;
        }
        foreach (['min_value', 'max_value', 'min_length', 'max_length'] as $key) {
            if (($actual[$key] ?? null) != ($expected[$key] ?? null)) return false;
        }
        $actualChoices = array_map(static fn(array $choice): array => [$choice['name'], $choice['value']], $actual['choices'] ?? []);
        $expectedChoices = array_map(static fn(array $choice): array => [$choice['name'], $choice['value']], $expected['choices'] ?? []);
        if ($actualChoices !== $expectedChoices) return false;
        foreach (['required', 'autocomplete'] as $key) {
            if ((bool) ($actual[$key] ?? false) !== (bool) ($expected[$key] ?? false)) return false;
        }
    }
    return true;
}

function bot_commands_synchronize(string $app, string $guild, ?callable $api = null): string
{
    $api ??= 'discord_api';
    $path = '/applications/' . $app . '/guilds/' . $guild . '/commands';
    $catalog = bot_commands_catalog();
    $desired = bot_commands_desired();
    $ownedKey = bot_commands_owned_key($app, $guild);
    $owned = bot_commands_owned($app, $guild);
    $listed = array_column(array_filter($api('GET', $path), static fn(array $command): bool => (int) ($command['type'] ?? 1) === 1), null, 'name');

    foreach ($desired as $name) {
        $id = $listed[$name]['id'] ?? null;
        if (bot_daeva_id($id) && ($owned[$name] ?? null) !== $id) {
            throw new UserError('La commande /' . $name . ' existe déjà et appartient à un autre module.');
        }
    }
    kv_set($ownedKey, json_encode($owned, JSON_THROW_ON_ERROR));
    foreach ($catalog as $name => $command) {
        $id = $listed[$name]['id'] ?? null;
        if (!in_array($name, $desired, true)) {
            if (bot_daeva_id($id) && ($owned[$name] ?? null) === $id) $api('DELETE', $path . '/' . $id);
            unset($owned[$name]);
        } else {
            $definition = bot_commands_definition($name, $command);
            if (!bot_daeva_id($id)) {
                $registered = $api('POST', $path, $definition);
            } elseif (bot_commands_definition_matches($listed[$name], $definition)) {
                $registered = $listed[$name];
            } else {
                $registered = $api('PATCH', $path . '/' . $id, array_diff_key($definition, ['type' => 1]));
            }
            if (!bot_daeva_id($registered['id'] ?? null)) throw new UserError('Discord n’a pas confirmé la commande /' . $name . '.');
            $owned[$name] = $registered['id'];
        }
        kv_set($ownedKey, json_encode($owned, JSON_THROW_ON_ERROR));
    }
    return count($owned) . ' commande(s) Legacy synchronisée(s).';
}

function bot_commands_admin_action(string $action, array $input): string
{
    if ($action === 'save_commands') return bot_commands_save($input);
    if ($action !== 'register_commands' || !isset($input['confirm'])) throw new UserError('Confirme la synchronisation Discord.');
    $guild = (string) dcfg('guild_id');
    $app = (string) dcfg('application_id');
    if (!bot_daeva_id($guild) || !bot_daeva_id($app) || empty(discord_secrets()['bot_token'])) {
        throw new UserError('Renseigne le serveur et les identifiants généraux du bot avant la synchronisation.');
    }
    $lock = @fopen(dirname(cfg('db_path')) . '/bot-commands.lock', 'c');
    if (!$lock || !flock($lock, LOCK_EX | LOCK_NB)) {
        if ($lock) fclose($lock);
        throw new UserError('Synchronisation des commandes déjà en cours.');
    }
    try {
        $retryKey = 'bot_commands_sync_retry';
        if ((int) kv_get($retryKey) > time()) throw new UserError('Attends 30 secondes entre deux synchronisations.');
        kv_set($retryKey, (string) (time() + 30));
        return bot_commands_synchronize($app, $guild);
    } finally {
        flock($lock, LOCK_UN);
        fclose($lock);
    }
}
