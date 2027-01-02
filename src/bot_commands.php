<?php
declare(strict_types=1);

require_once __DIR__ . '/bot_daeva.php';
require_once __DIR__ . '/bot_integration.php';
require_once __DIR__ . '/bot_room_commands.php';

const BOT_COMMANDS_MODULE = 'Commandes Discord';

function bot_commands_catalog(): array
{
    $catalog = [
        'help' => ['module' => 'general', 'label' => 'Aide', 'description' => 'Liste les commandes Legacy accessibles et leur utilisation.'],
    ];
    foreach (BOT_DAEVA_COMMANDS as $name => $definition) {
        $catalog[$name] = $definition + ['module' => 'daeva'];
    }
    $catalog['integration'] = ['module' => 'integration', 'label' => 'Mon intégration', 'description' => 'Consulte ton parcours et les prochaines missions Legacy.'];
    return $catalog + BOT_ROOM_COMMANDS;
}

function bot_commands_help_enabled(): bool
{
    $stored = kv_get('bot_commands_help_enabled');
    if ($stored !== '') return $stored === '1';

    $legacy = json_decode(kv_get('bot_daeva_settings'), true);
    return is_array($legacy) && !empty($legacy['enabled'])
        && in_array('help', (array) ($legacy['commands'] ?? ['help']), true);
}

function bot_commands_selected(): array
{
    $selected = bot_commands_help_enabled() ? ['help'] : [];
    $selected = array_merge($selected, array_intersect(array_keys(BOT_DAEVA_COMMANDS), bot_daeva_settings()['commands']));
    if (bot_integration_settings()['command']) $selected[] = 'integration';
    return array_merge($selected, bot_room_commands_selected());
}

function bot_commands_desired(): array
{
    if (!bot_bot_enabled()) return [];
    $daeva = bot_daeva_settings();
    $integration = bot_integration_enabled();
    return array_values(array_filter(bot_commands_selected(), static fn(string $name): bool => match ($name) {
        'help' => true,
        'integration' => $integration,
        'raid', 'donjon' => bot_room_command_active($name),
        default => (bool) $daeva['enabled'],
    }));
}

function bot_commands_matches(array $in): bool
{
    return (int) ($in['type'] ?? 0) === 2 && ($in['data']['name'] ?? '') === 'help';
}

function bot_commands_help(array $in): array
{
    if (!bot_bot_enabled() || !bot_commands_help_enabled()) {
        throw new BotInteractionRefusal('Commande aide désactivée', 'La commande /help est désactivée.');
    }
    $guild = (string) dcfg('guild_id');
    $app = (string) dcfg('application_id');
    if (!bot_daeva_id($guild) || !bot_daeva_id($app) || ($in['guild_id'] ?? '') !== $guild || ($in['application_id'] ?? '') !== $app) {
        throw new BotInteractionRefusal('Serveur non autorisé', 'Serveur Discord non autorisé.');
    }
    $discordId = $in['member']['user']['id'] ?? null;
    if (!bot_daeva_id($discordId)) throw new BotInteractionRefusal('Compte Discord inconnu', 'Compte Discord inconnu.');

    $settings = bot_daeva_settings();
    $member = bot_daeva_linked_member($discordId);
    if ($member) {
        bot_daeva_take_turn($in, (int) $member['id'], (int) $settings['gap'], false);
    } elseif (!tx(fn() => discord_reserve_interaction(bot_interaction_id($in)))) {
        throw new BotInteractionRefusal('Interaction rejouée', 'Cette interaction a déjà été traitée.');
    }
    $catalog = bot_commands_catalog();
    $lines = ['**Commandes Legacy**', '', '**/help** · ' . $catalog['help']['description']];
    $daevaCommands = array_values(array_intersect(array_keys(BOT_DAEVA_COMMANDS), $settings['commands']));
    if ($daevaCommands && $member) {
        try {
            bot_daeva_access($in, $settings, $daevaCommands[0]);
            $lines[] = '';
            $lines[] = '**Équipement Daeva**';
            foreach ($daevaCommands as $name) {
                $lines[] = '**/' . $name . '** · ' . $catalog[$name]['description'];
            }
            $lines[] = 'Utilise l’option **personnage** pour choisir un alt.';
            if (site_has_permission($member, 'bot_view_other_daevas')) $lines[] = 'Utilise **membre** pour choisir un autre joueur lié.';
        } catch (BotInteractionRefusal) {
            // Les commandes Daeva restent filtrées selon les accès du salon et du membre.
        }
    }
    $integration = bot_integration_settings();
    if (bot_integration_enabled() && $integration['command'] && ($in['channel_id'] ?? '') === $integration['channel']) {
        $lines[] = '';
        $lines[] = '**Intégration des membres**';
        $lines[] = '**/integration** · ' . $catalog['integration']['description'];
    }
    $roomCommands = [];
    foreach (bot_room_commands_selected() as $name) {
        try {
            bot_room_command_access($in, $name);
            $roomCommands[] = '**/' . $name . '** · ' . $catalog[$name]['description'];
        } catch (BotInteractionRefusal) {}
    }
    if ($roomCommands) {
        $lines = array_merge($lines, ['', '**Création de salles**'], $roomCommands);
    }
    if (count($lines) === 3) $lines[] = 'Aucune autre commande n’est disponible pour toi dans ce salon.';
    return bot_private_menu(implode("\n", $lines), []);
}
