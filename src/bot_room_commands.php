<?php
declare(strict_types=1);

require_once __DIR__ . '/room_form.php';

const BOT_ROOM_COMMANDS = [
    'raid' => ['module' => 'raids', 'label' => 'Créer un raid', 'description' => 'Crée une salle de raid depuis le catalogue Legacy.'],
    'donjon' => ['module' => 'dungeons', 'label' => 'Créer un donjon', 'description' => 'Crée une salle de donjon depuis le catalogue Legacy.'],
];

function bot_room_commands_selected(): array
{
    $saved = json_decode(kv_get('bot_room_commands', '[]'), true);
    return is_array($saved) ? array_values(array_intersect(array_keys(BOT_ROOM_COMMANDS), $saved)) : [];
}

function bot_room_command_module(string $name): string
{
    return $name === 'raid' ? 'raid' : 'dungeon';
}

function bot_room_command_active(string $name): bool
{
    return $name === 'raid' ? bot_raid_enabled() : bot_dungeon_enabled();
}

function bot_room_command_matches(array $in): bool
{
    $name = $in['data']['name'] ?? null;
    return in_array((int) ($in['type'] ?? 0), [2, 4], true)
        && is_string($name) && isset(BOT_ROOM_COMMANDS[$name]);
}

function bot_room_command_access(array $in, string $name): array
{
    if (!bot_room_command_active($name) || !in_array($name, bot_room_commands_selected(), true)) {
        throw new BotInteractionRefusal('Création Discord désactivée', 'Cette commande de création de salle est désactivée.');
    }
    $guild = (string) dcfg('guild_id');
    $app = (string) dcfg('application_id');
    if (!bot_daeva_id($guild) || !bot_daeva_id($app) || ($in['guild_id'] ?? '') !== $guild || ($in['application_id'] ?? '') !== $app) {
        throw new BotInteractionRefusal('Serveur non autorisé', 'Serveur Discord non autorisé.');
    }
    $module = bot_room_command_module($name);
    if (($in['channel_id'] ?? '') !== (string) dcfg($module . '_channel_id')) {
        throw new BotInteractionRefusal('Salon de création non autorisé', 'Utilise le salon configuré pour ce type de salle.');
    }
    $required = array_map('strval', (array) dcfg('member_role_ids'));
    $roles = array_map('strval', (array) ($in['member']['roles'] ?? []));
    $roles[] = $guild;
    if ($required && !array_intersect($required, $roles)) {
        throw new BotInteractionRefusal('Rôle Discord manquant', 'Rôle Discord requis.');
    }
    $id = $in['member']['user']['id'] ?? null;
    $member = bot_daeva_id($id) ? bot_daeva_linked_member($id) : null;
    if (!$member) throw new BotInteractionRefusal('Compte non lié ou inactif', 'Associe un compte Legacy actif pour créer une salle.');
    if (!member_has_full_access($member)) throw new BotInteractionRefusal('Compte non vérifié', UNVERIFIED_NOTICE);
    if (!can_create_room($member)) throw new BotInteractionRefusal('Création de salle interdite', 'Ton rang Legacy ne permet pas de créer une salle.');
    return $member;
}

function bot_room_command_options(string $name): array
{
    $options = [
        ['type' => 3, 'name' => 'activite', 'description' => 'Activité et difficulté du catalogue', 'required' => true, 'autocomplete' => true],
        ['type' => 3, 'name' => 'titre', 'description' => 'Nom personnalisé de la salle', 'max_length' => 80],
        ['type' => 3, 'name' => 'depart', 'description' => 'Date et heure locales AAAA-MM-JJ HH:MM (facultatif)', 'max_length' => 16],
        ['type' => 3, 'name' => 'cp', 'description' => 'CP minimum (par exemple 174k), valeur du catalogue par défaut', 'max_length' => 24],
        ['type' => 4, 'name' => 'reserve', 'description' => 'Nombre de places en réserve', 'min_value' => 0, 'max_value' => 30],
        ['type' => 3, 'name' => 'notes', 'description' => 'Informations utiles pour les participants', 'max_length' => 600],
    ];
    if ($name === 'raid') {
        $windows = [['name' => 'Jusqu’au départ', 'value' => 'start']];
        foreach (cfg('join_windows') as $minutes => $label) $windows[] = ['name' => $label, 'value' => (string) $minutes];
        $options[] = ['type' => 3, 'name' => 'inscriptions', 'description' => 'Durée des inscriptions', 'choices' => $windows];
        $options[] = ['type' => 3, 'name' => 'etape', 'description' => 'Étape du raid', 'autocomplete' => true];
        $options[] = ['type' => 3, 'name' => 'objectif', 'description' => 'Objectif du raid', 'autocomplete' => true];
        $options[] = ['type' => 5, 'name' => 'deja_clear', 'description' => 'Accepter les personnages ayant déjà atteint leur limite de clears'];
    }
    return $options;
}

function bot_room_command_activities(string $name): array
{
    $rows = $name === 'raid'
        ? q('SELECT * FROM raid_catalog WHERE enabled=1 AND upcoming=0 ORDER BY position,id')->fetchAll()
        : q("SELECT d.* FROM dungeon_catalog d JOIN options o ON o.id=d.instance_id AND o.list='instance' AND o.active=1 WHERE d.enabled=1 AND d.upcoming=0 ORDER BY d.position,d.id")->fetchAll();
    $activities = [];
    foreach ($rows as $row) {
        $modes = room_raid_modes($row) ?: ['' => ''];
        foreach ($modes as $mode => $label) {
            $value = $row['id'] . ':' . $mode;
            $activities[$value] = $row['name'] . ($label === '' ? '' : ' · ' . $label);
        }
    }
    return $activities;
}

function bot_room_command_autocomplete(array $in, string $name): array
{
    $choices = [];
    foreach ($in['data']['options'] ?? [] as $option) {
        if (empty($option['focused'])) continue;
        $field = $option['name'] ?? '';
        $search = aion_fold(mb_substr((string) ($option['value'] ?? ''), 0, 100));
        $values = [];
        if ($field === 'activite') {
            $values = bot_room_command_activities($name);
        } elseif ($name === 'raid' && in_array($field, ['etape', 'objectif'], true)) {
            $items = opts($field);
            $values = array_combine($items, $items);
        }
        foreach ($values as $value => $label) {
            if ($search !== '' && !str_contains(aion_fold($label), $search)) continue;
            $choices[] = ['name' => mb_substr($label, 0, 100), 'value' => (string) $value];
            if (count($choices) === 25) break;
        }
        break;
    }
    return ['type' => 8, 'data' => ['choices' => $choices]];
}

function bot_room_command_input(string $name, array $options): array
{
    $activity = $options['activite'] ?? '';
    $activities = bot_room_command_activities($name);
    if (!is_string($activity) || !isset($activities[$activity])) {
        throw new RoomError('Choisis une activité et sa difficulté dans les suggestions du catalogue.');
    }
    [$id, $mode] = explode(':', $activity, 2);
    $input = room_form_values(null);
    $input['kind'] = $name;
    $input['title'] = in_str('titre', 80, $options) ?: mb_substr($activities[$activity], 0, 80);
    $input['notes'] = in_str('notes', 600, $options);
    $input['min_cp'] = $options['cp'] ?? '';
    if (isset($options['reserve'])) {
        if (!is_int($options['reserve']) || $options['reserve'] < 0 || $options['reserve'] > 30) throw new RoomError('Nombre de places en réserve invalide.');
        $input['reserve_capacity'] = $options['reserve'];
    }
    if (isset($options['depart'])) {
        $raw = $options['depart'];
        $date = is_string($raw) ? DateTimeImmutable::createFromFormat('!Y-m-d H:i', $raw, new DateTimeZone(cfg('timezone'))) : false;
        if (!$date || $date->format('Y-m-d H:i') !== $raw || $date->getTimestamp() <= time()) {
            throw new RoomError('Indique une date de départ future au format AAAA-MM-JJ HH:MM.');
        }
        $input['starts_at'] = $date->format('Y-m-d\TH:i');
    }
    if ($name === 'raid') {
        $input['raid_id'] = (int) $id;
        $input['difficulty_id'] = $mode;
        $input['window'] = $options['inscriptions'] ?? $input['window'];
        $input['allow_cleared'] = ($options['deja_clear'] ?? false) === true;
        foreach (['etape', 'objectif'] as $field) {
            if (isset($options[$field]) && !in_array($options[$field], opts($field), true)) throw new RoomError('Choisis une option du catalogue pour ' . $field . '.');
            if (isset($options[$field])) $input[$field] = $options[$field];
        }
    } else {
        $input['dungeon_id'] = (int) $id;
        $input['dungeon_mode'] = $mode;
    }
    return $input;
}

function bot_room_command_interaction(array $in): array
{
    $name = $in['data']['name'];
    $member = bot_room_command_access($in, $name);
    if ((int) $in['type'] === 4) return bot_room_command_autocomplete($in, $name);
    $options = array_column($in['data']['options'] ?? [], 'value', 'name');
    try {
        $input = bot_room_command_input($name, $options);
    } catch (RoomError $error) {
        throw new BotInteractionRefusal('Paramètres de salle invalides', $error->getMessage());
    }
    [, $errors, $data] = room_form_read(null, $input);
    if ($errors) throw new BotInteractionRefusal('Paramètres de salle invalides', implode("\n", $errors));
    $id = bot_interaction_id($in);
    $guard = static function () use ($id, $in, $name, $member, $input, $data): void {
        $fresh = bot_room_command_access($in, $name);
        if ((int) $fresh['id'] !== (int) $member['id']) throw new BotInteractionRefusal('Liaison modifiée', 'Relance la commande.');
        if (!discord_reserve_interaction($id)) throw new BotInteractionRefusal('Création déjà traitée', 'Cette demande a déjà été traitée.');
        $key = 'bot_room_create_cooldown_' . $member['id'];
        $now = time();
        $allowed = q('INSERT INTO kv(key,value) VALUES(?,?) ON CONFLICT(key) DO UPDATE SET value=excluded.value WHERE CAST(kv.value AS INTEGER)<=?', [$key, (string) ($now + 15), $now])->rowCount();
        if (!$allowed) throw new BotInteractionRefusal('Délai création actif', 'Patiente 15 secondes entre deux créations de salle.');
        [, $errors, $current] = room_form_read(null, $input);
        foreach (['capacity', 'dungeon_name', 'dungeon_instance', 'dungeon_difficulty'] as $field) {
            if (($current[$field] ?? null) !== ($data[$field] ?? null)) $errors[] = 'Catalogue modifié.';
        }
        if ($errors) throw new RoomError('Le catalogue a changé. Relance la commande.');
    };
    $slug = room_create($data, $member, false, guard: $guard);
    $GLOBALS['bot_room_after_response'] = true;
    $text = '✅ Salle créée : **' . $data['title'] . '** · ' . $data['capacity'] . ' places.';
    if ($data['starts_at']) $text .= "\nDépart : <t:" . $data['starts_at'] . ':F>.';
    $text .= "\nL’annonce est traitée par le module Discord configuré. Tu peux rejoindre la salle depuis son annonce ou sur Legacy.";
    return bot_private_menu($text, [['type' => 1, 'components' => [bot_site_button('room.php?r=' . $slug, 'Voir la salle', 'room:create:' . $slug)]]]);
}
