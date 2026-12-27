<?php
declare(strict_types=1);

function portal_widget_options(string $block): array
{
    return match ($block) {
        'stats' => ['members' => 'Membres', 'characters' => 'Personnages', 'raids' => 'Raids actifs'],
        default => [],
    };
}

function portal_widget_enabled(string $block): array
{
    $keys = array_keys(portal_widget_options($block));
    $stored = json_decode(kv_get('portal_widget_' . $block), true);
    return is_array($stored) ? array_intersect($keys, $stored) : $keys;
}

function portal_widget_save(mixed $block, array $input): void
{
    $shown = ($input['shown'] ?? null) === '1' ? '1' : '0';
    $description = is_string($input['description'] ?? null) ? trim($input['description']) : '';
    if (!mb_check_encoding($description, 'UTF-8') || mb_strlen($description) > 160) {
        throw new InvalidArgumentException('La description doit contenir au maximum 160 caractères.');
    }
    if ($block === 'discord') {
        $url = is_string($input['discord_url'] ?? null) ? trim($input['discord_url']) : '';
        $message = is_string($input['discord_message'] ?? null) ? trim($input['discord_message']) : '';
        if (($url !== '' && !preg_match('~\Ahttps://(?:discord\.gg/|discord\.com/invite/)[a-zA-Z0-9_-]{1,100}/?\z~', $url))
            || !mb_check_encoding($message, 'UTF-8') || mb_strlen($message) > 250) {
            throw new InvalidArgumentException('Vérifie le lien d’invitation Discord et limite le message à 250 caractères.');
        }
        tx(function () use ($url, $message, $shown): void {
            kv_set('portal_discord_url', $url);
            kv_set('portal_discord_message', $message);
            kv_set('portal_widget_shown_discord', $shown);
        });
        return;
    }
    if ($block === 'signups') {
        $limit = filter_var($input['limit'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1, 'max_range' => 8]]);
        if ($limit === false) {
            throw new InvalidArgumentException('Choisis entre 1 et 8 inscriptions à afficher.');
        }
        tx(function () use ($limit, $shown, $description): void {
            kv_set('portal_signups_limit', (string) $limit);
            kv_set('portal_widget_shown_signups', $shown);
            kv_set('portal_widget_description_signups', $description);
        });
        return;
    }
    $options = $block === 'stats' ? portal_widget_options($block) : [];
    $enabled = $input['enabled'] ?? [];
    if (!$options || !is_array($enabled)) {
        throw new InvalidArgumentException('Réglage invalide.');
    }
    foreach ($enabled as $key) {
        if (!is_string($key) || !isset($options[$key])) {
            throw new InvalidArgumentException('Option invalide.');
        }
    }
    tx(function () use ($block, $enabled, $shown): void {
        kv_set('portal_widget_' . $block, json_encode(array_values(array_unique($enabled)), JSON_THROW_ON_ERROR));
        kv_set('portal_widget_shown_' . $block, $shown);
    });
}

function portal_widget_description(string $block): string
{
    return kv_get('portal_widget_description_' . $block);
}

function portal_widget_discord_message(): string
{
    $previous = 'Discussions, annonces, événements et entraide avec la légion.';
    $message = kv_get('portal_discord_message', $previous);
    return $message === $previous
        ? 'Retrouve ta bande de cassos, partage tes aventures et rejoins le flux tendu !'
        : $message;
}

function portal_widget_stats(?array $viewer, array $enabled): array
{
    $stats = [];
    if (in_array('members', $enabled, true)) {
        $stats['members'] = (int) q('SELECT COUNT(*) FROM members WHERE password_hash IS NOT NULL')->fetchColumn();
    }
    if (in_array('characters', $enabled, true)) {
        $stats['characters'] = (int) q('SELECT
            (SELECT COUNT(*) FROM members WHERE character_removed = 0 AND aion_char_id IS NOT NULL) +
            (SELECT COUNT(*) FROM member_characters)')->fetchColumn();
    }
    if (in_array('raids', $enabled, true)) {
        $raids = q("SELECT id FROM rooms WHERE status = 'active' AND kind = 'raid' AND (starts_at IS NULL OR starts_at >= ?)", [time()])->fetchAll();
        $stats['raids'] = count(array_filter($raids, static fn(array $raid): bool => room_visible($raid, $viewer)));
    }
    return $stats;
}
