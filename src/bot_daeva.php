<?php
declare(strict_types=1);

require_once __DIR__ . '/aion_equipment.php';

const BOT_DAEVA_MODULE = 'Équipement Daeva';
const BOT_DAEVA_COMMANDS = [
    'stuff' => ['label' => 'Équipement', 'description' => 'Consulte les armes, armures, accessoires, ailes et familier.'],
    'stats' => ['label' => 'Statistiques', 'description' => 'Affiche les statistiques globales du personnage.'],
    'arcanas' => ['label' => 'Arcanas', 'description' => 'Affiche les Arcanas équipées.'],
    'skills' => ['label' => 'Compétences', 'description' => 'Affiche les compétences actives, passives et les Stigmas.'],
    'daevanion' => ['label' => 'Daevanion', 'description' => 'Consulte les tableaux et les bonus de Daevanion.'],
    'progression' => ['label' => 'Progression', 'description' => 'Affiche les informations de progression du personnage.'],
];

function bot_daeva_settings(): array
{
    $saved = json_decode(kv_get('bot_daeva_settings'), true) ?: [];
    return array_replace([
        'enabled' => false, 'commands' => array_keys(BOT_DAEVA_COMMANDS), 'channels' => [],
        'roles' => [], 'role_filter' => !empty($saved['roles']), 'access' => 'member', 'public' => false, 'gap' => 5,
    ], $saved);
}

function bot_daeva_id(mixed $value): bool
{
    return is_string($value) && preg_match('/^\d{17,20}$/D', $value) === 1;
}

function bot_daeva_linked_member(string $discordId): ?array
{
    $members = q('SELECT * FROM members WHERE discord_id=? LIMIT 2', [$discordId])->fetchAll();
    return count($members) === 1 && !empty($members[0]['password_hash']) ? $members[0] : null;
}

function bot_daeva_matches(array $interaction): bool
{
    $data = $interaction['data'] ?? [];
    $name = $data['name'] ?? null;
    $type = (int) ($interaction['type'] ?? 0);
    return (in_array($type, [2, 4], true) && is_string($name) && isset(BOT_DAEVA_COMMANDS[$name]))
        || ($type === 3 && str_starts_with((string) ($data['custom_id'] ?? ''), 'daeva:'));
}

function bot_daeva_access(array $in, array $settings, string $view): array
{
    if (!$settings['enabled'] || !bot_bot_enabled() || !in_array($view === 'stigmas' ? 'skills' : $view, $settings['commands'], true)) {
        throw new BotInteractionRefusal('Commande Daeva désactivée', 'Cette commande Daeva est désactivée.');
    }
    $guild = (string) dcfg('guild_id');
    $application = (string) dcfg('application_id');
    if (!bot_daeva_id($guild) || !bot_daeva_id($application) || ($in['guild_id'] ?? '') !== $guild
        || ($in['application_id'] ?? '') !== $application) {
        throw new BotInteractionRefusal('Serveur non autorisé', 'Serveur Discord non autorisé.');
    }
    if (!in_array((string) ($in['channel_id'] ?? ''), $settings['channels'], true)) {
        throw new BotInteractionRefusal('Salon Daeva non autorisé', 'Ce salon ne permet pas de consulter les fiches Daeva.');
    }
    $roles = array_map('strval', (array) ($in['member']['roles'] ?? []));
    $roles[] = $guild; // Le rôle @everyone a le même identifiant que le serveur.
    if ($settings['role_filter'] && !array_intersect($settings['roles'], $roles)) {
        throw new BotInteractionRefusal('Rôle Discord manquant', 'Un rôle Discord autorisé est requis.');
    }
    $discordId = $in['member']['user']['id'] ?? null;
    if (!bot_daeva_id($discordId)) throw new BotInteractionRefusal('Compte Discord inconnu', 'Compte Discord inconnu.');
    $member = bot_daeva_linked_member($discordId);
    if (!$member) {
        throw new BotInteractionRefusal('Compte non lié ou inactif', 'Associe un compte Legacy actif pour consulter ta fiche.');
    }
    if (!member_has_full_access($member)) {
        throw new BotInteractionRefusal('Compte non vérifié', UNVERIFIED_NOTICE);
    }
    if (($settings['access'] === 'staff' && !can_lead($member))
        || ($settings['access'] === 'admin' && !is_leader($member))) {
        throw new BotInteractionRefusal('Permission Legacy manquante', 'Ton rang Legacy ne permet pas cette consultation.');
    }
    return $member;
}

function bot_daeva_subject(array $member, ?int $memberId, mixed $discordId): array
{
    if (($memberId === null && $discordId === null) || $memberId === (int) $member['id']
        || ($discordId !== null && $discordId === $member['discord_id'])) {
        return $member;
    }
    if (!site_has_permission($member, 'bot_view_other_daevas')) {
        throw new BotInteractionRefusal('Consultation Daeva réservée aux responsables', 'Tu n’as pas l’autorisation de consulter la fiche d’un autre membre.');
    }
    $subject = $memberId !== null
        ? member_by_id($memberId)
        : (bot_daeva_id($discordId) ? bot_daeva_linked_member($discordId) : null);
    if (!$subject || !member_has_full_access($subject) || empty($subject['password_hash']) || !bot_daeva_id($subject['discord_id'] ?? null)) {
        throw new BotInteractionRefusal('Membre Daeva non lié ou inactif', 'Ce membre doit avoir un compte Legacy actif associé à Discord.');
    }
    return $subject;
}

function bot_daeva_take_turn(array $in, int $memberId, int $gap, bool $component): void
{
    $id = bot_interaction_id($in);
    $now = time();
    $key = 'bot_daeva_cooldown_' . $memberId;
    $result = tx(static function () use ($id, $now, $key, $gap, $component): string {
        if (!discord_reserve_interaction($id)) return 'replay';
        $allowed = q('INSERT INTO kv(key,value) VALUES(?,?)
            ON CONFLICT(key) DO UPDATE SET value=excluded.value WHERE CAST(kv.value AS INTEGER)<=?',
            [$key, (string) ($now + ($component ? min(DISCORD_SYNC_GAP, $gap) : $gap)), $now])->rowCount();
        return $allowed ? 'ok' : 'cooldown';
    });
    if ($result === 'replay') throw new BotInteractionRefusal('Interaction rejouée', 'Cette interaction a déjà été traitée.');
    if ($result === 'cooldown') throw new BotInteractionRefusal('Délai Daeva actif', 'Patiente quelques secondes avant de continuer.');
}

function bot_daeva_snapshot(array $character): array
{
    $id = (string) ($character['aion_char_id'] ?? '');
    return preg_match('/^[A-Za-z0-9_-]+=*$/D', $id) ? aion_character_equipment($id) : [];
}

function bot_daeva_schedule_icons(string $characterId, string $class): bool
{
    if (!bot_daeva_settings()['enabled']) return false;
    discord_after_response(static function () use ($characterId, $class): void {
        require_once __DIR__ . '/daeva_media.php';
        daeva_prepare_icons(aion_character_equipment($characterId), $class);
    });
    return true;
}

function bot_daeva_interaction(array $in): array
{
    $type = (int) $in['type'];
    $data = $in['data'];
    $settings = bot_daeva_settings();
    $view = (string) ($data['name'] ?? '');
    $page = 0;
    $targetId = null;
    $action = null;
    $options = $type === 3 ? [] : array_column($data['options'] ?? [], 'value', 'name');
    if ($type === 3) {
        if (!preg_match('/^daeva:(\d{1,10}):(\d{1,10}):(\d{10}):([a-z]+):(\d{1,4})(?::(\d{1,10}))?(?::(board|arcana|item))?$/D',
            (string) ($data['custom_id'] ?? ''), $parts, PREG_UNMATCHED_AS_NULL)) {
            throw new BotInteractionRefusal('Bouton Daeva invalide', 'Ce bouton est invalide.');
        }
        [, $owner, $characterId, $expires, $view, $page] = $parts;
        $targetId = isset($parts[6]) ? (int) $parts[6] : null;
        $action = $parts[7] ?? null;
        if ((int) $expires < time()) throw new BotInteractionRefusal('Menu Daeva expiré', 'Relance une commande Daeva pour ouvrir une nouvelle fiche.');
    }
    try {
        $member = bot_daeva_access($in, $settings, $view);
        $account = (int) $member['id'];
        if ($type === 3 && (int) $owner !== $account) {
            throw new BotInteractionRefusal('Fiche Daeva d’un autre compte', 'Seule la personne qui a ouvert cette fiche peut utiliser ses boutons.');
        }
        if ($targetId !== null && (((int) ($in['message']['flags'] ?? 0) & DISCORD_EPHEMERAL) === 0)) {
            throw new BotInteractionRefusal('Fiche Daeva privée requise', 'Relance la commande pour ouvrir une fiche privée.');
        }
        $subject = bot_daeva_subject($member, $targetId, $options['membre'] ?? null);
    } catch (BotInteractionRefusal $error) {
        if ($type !== 4) throw $error;
        $GLOBALS['bot_diag_outcome'] = 'Refus applicatif · ' . $error->diagnosticReason;
        return ['type' => 8, 'data' => ['choices' => []]];
    }
    $choices = character_choices($subject);
    if ($type === 4) {
        $search = aion_fold(mb_substr((string) ($options['personnage'] ?? ''), 0, 100));
        $options = [];
        foreach ($choices as $id => $character) {
            if ($search !== '' && !str_contains(aion_fold($character['character_name']), $search)) continue;
            $options[] = ['name' => mb_substr($character['character_name'], 0, 100), 'value' => (string) $id];
            if (count($options) === 25) break;
        }
        return ['type' => 8, 'data' => ['choices' => $options]];
    }
    $subjectId = (int) $subject['id'] === $account ? null : (int) $subject['id'];
    $characterId ??= $options['personnage'] ?? (string) (array_key_first($choices) ?? '');
    if (!is_string($characterId) || !preg_match('/^(?:0|[1-9]\d{0,9})$/D', $characterId) || !isset($choices[(int) $characterId])) {
        throw new BotInteractionRefusal('Personnage Daeva non accessible', 'Ce personnage ne fait pas partie du compte Legacy sélectionné.');
    }
    $character = $choices[(int) $characterId];
    bot_daeva_take_turn($in, $account, (int) $settings['gap'], $type === 3);
    $snapshot = bot_daeva_snapshot($character);
    if (!$snapshot) $GLOBALS['bot_diag_outcome'] = 'Fiche locale absente';
    require_once __DIR__ . '/bot_daeva_card.php';
    if (($action === 'item' && $view === 'stuff') || ($action === 'arcana' && $view === 'arcanas')) {
        return bot_daeva_item_response($snapshot, $view, $data['values'][0] ?? null);
    }
    if ($action === 'board' && $view === 'daevanion') {
        $boards = array_values($snapshot['info']['daevanion']['boardList'] ?? []);
        $ids = array_map('strval', array_column($boards, 'id'));
        $page = array_search($data['values'][0] ?? null, $ids, true);
        if ($page === false) {
            throw new BotInteractionRefusal('Tableau Daevanion indisponible', 'Ce tableau est indisponible. Rouvre la fiche Daevanion et fais une nouvelle sélection.');
        }
    }
    $payload = bot_daeva_card($character, $snapshot, $settings, $account, (int) $characterId, $view, (int) $page,
        isset($expires) ? (int) $expires : time() + 900, $subjectId);
    if ($snapshot && isset($payload['image'])) {
        $token = $in['token'] ?? null;
        if (is_string($token) && preg_match('/^[A-Za-z0-9._-]{1,512}$/D', $token)) {
            bot_daeva_defer($in, $character, $snapshot, $payload);
            $GLOBALS['bot_daeva_after_response'] = true;
            if ($type === 3) return ['type' => 6];
        }
    }
    $message = $payload['message'];
    if ($type === 2 && ($subjectId !== null || !$settings['public'])) $message['flags'] = DISCORD_EPHEMERAL;
    return ['type' => $type === 3 ? 7 : 4, 'data' => $message];
}

function bot_daeva_defer(array $in, array $character, array $snapshot, array $payload): void
{
    $path = '/webhooks/' . $in['application_id'] . '/' . rawurlencode($in['token']) . '/messages/@original';
    discord_after_response(static function () use ($path, $character, $snapshot, $payload): void {
        $start = hrtime(true);
        $message = $payload['message'];
        $outcome = 'Fiche texte';
        try {
            require_once __DIR__ . '/bot_daeva_image.php';
            $image = bot_daeva_image($character, $snapshot, $payload['image']);
            if ($image) {
                $message['_bot_attachment'] = ['path' => $image, 'name' => 'daeva.png', 'mime' => 'image/png'];
                $message['embeds'][0]['image'] = ['url' => 'attachment://daeva.png'];
                $outcome = 'Image et fiche';
            }
        } catch (Throwable) {
            $outcome = 'Rendu indisponible · fiche texte';
        }
        $code = 200;
        try {
            discord_api('PATCH', $path, $message, auth: false);
        } catch (DiscordRateLimited $error) {
            $code = 429;
            $outcome = 'Limite Discord · mise à jour différée interrompue';
            $wait = $error->retryAt - time();
            if ($wait >= 0 && $wait <= 3) {
                if ($wait > 0) usleep($wait * 1000000);
                try {
                    discord_api('PATCH', $path, $message, auth: false);
                    $code = 200;
                    $outcome = 'Mise à jour après HTTP 429';
                } catch (Throwable) {}
            }
        } catch (Throwable $error) {
            $code = (int) $error->getCode();
            $outcome = 'Envoi de la fiche indisponible';
        }
        bot_diag_record('rendu', BOT_DAEVA_MODULE, (hrtime(true) - $start) / 1e6, $code, $outcome);
    });
}
