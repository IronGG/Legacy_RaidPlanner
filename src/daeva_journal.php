<?php
declare(strict_types=1);

function journal_default_catalog(): array
{
    static $catalog;
    return $catalog ??= json_decode((string) file_get_contents(__DIR__ . '/journal_catalog.json'), true, flags: JSON_THROW_ON_ERROR);
}

function journal_art_inventory(): array
{
    $directory = APP_ROOT . '/public/assets/Background';
    $files = [];
    foreach (glob($directory . '/*') ?: [] as $path) {
        $name = basename($path);
        if (is_file($path) && !is_link($path) && preg_match('/\A[a-z0-9_-]{1,120}\.(?:jpg|jpeg|png|webp)\z/iD', $name)
            && !str_starts_with($name, 'tutoriel-') && $name !== 'journal-embleme.webp') $files[] = $name;
    }
    natcasesort($files);
    return array_values($files);
}

function journal_configuration(): array
{
    $settings = json_decode(kv_get('daeva_journal_settings', '{}'), true);
    return is_array($settings) ? $settings : [];
}

function journal_catalog(): array
{
    $settings = journal_configuration();
    $catalog = journal_default_catalog();
    $illustrations = journal_art_inventory();
    foreach ($catalog as $group => &$entries) {
        $byId = array_column($entries, null, 'id');
        $priority = array_column(array_filter($entries, static fn(array $item): bool => !empty($item['priority'])), 'id');
        $savedOrder = $settings['order'][$group] ?? [];
        $savedOrder = is_array($savedOrder) ? array_values(array_filter($savedOrder, static fn($id): bool => is_string($id) && isset($byId[$id]))) : [];
        $order = array_unique([...$priority, ...$savedOrder, ...array_keys($byId)]);
        $entries = [];
        foreach ($order as $id) {
            $item = $byId[$id];
            $custom = $settings['items'][$id] ?? [];
            $item['enabled'] = !empty($item['priority']) || ($custom['enabled'] ?? true) === true;
            foreach (['title', 'description', 'instruction', 'art', 'video'] as $field) {
                if (isset($custom[$field]) && is_string($custom[$field])) $item[$field] = $custom[$field];
            }
            $legacyArt = [
                'abysses.webp' => 'abyss-background.webp', 'aventuriers.webp' => 'rooms-daevas.webp',
                'dragon.jpg' => 'raid-ludra.jpg', 'expedition.webp' => 'war-army.webp',
                'citadelle.jpg' => 'Legacy-frontend.webp', 'aventure.webp' => 'journal-aventure.webp',
            ];
            $item['art'] = $legacyArt[$item['art']] ?? $item['art'];
            if (!in_array($item['art'], $illustrations, true)) $item['art'] = $byId[$id]['art'];
            $entries[] = $item;
        }
    }
    unset($entries);
    return $catalog;
}

function journal_available_missions(array $member): array
{
    require_once __DIR__ . '/portal_visibility.php';
    $rules = portal_can_view('reglement', $member) ? (portal_blocks(false)['reglement'] ?? []) : [];
    $available = ['reglement' => !empty($rules['title']) && !empty($rules['body']), 'stuff' => site_feature_enabled('stuff')];
    return array_values(array_filter(journal_catalog()['missions'], static fn(array $mission): bool => $available[$mission['id']] ?? true));
}

function journal_missions(array $member): array
{
    return array_values(array_filter(journal_available_missions($member), static fn(array $mission): bool => $mission['enabled']));
}

function journal_mark(int $memberId, string $mission): void
{
    q('INSERT OR IGNORE INTO daeva_journal_progress (member_id, mission, completed_at) VALUES (?, ?, ?)', [$memberId, $mission, time()]);
}

function journal_record_activity(int $memberId, string $mission): void
{
    if (site_feature_enabled('journal')) journal_mark($memberId, $mission);
}

function journal_progress(array $member): array
{
    $id = (int) $member['id'];
    $missions = journal_missions($member);
    $completed = array_fill_keys(q('SELECT mission FROM daeva_journal_progress WHERE member_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN), true);
    $verified = ['creation-compte' => true, 'discord' => !empty($member['discord_id']), 'profil' => empty($member['character_removed']) && !empty($member['aion_char_id'])];
    if (!isset($completed['stuff']) && site_feature_enabled('stuff')) {
        require_once __DIR__ . '/aion_equipment.php';
        foreach (character_choices($member) as $character) {
            if (!empty($character['aion_char_id']) && (int) (aion_character_equipment((string) $character['aion_char_id'])['at'] ?? 0) > 0) {
                $verified['stuff'] = true;
                break;
            }
        }
    }
    if (!isset($completed['inscription'])) {
        $verified['inscription'] = (bool) q('SELECT 1 FROM room_members WHERE member_id=? LIMIT 1', [$id])->fetchColumn()
            || (bool) q("SELECT 1 FROM war_signups WHERE member_id=? AND status <> 'absent' LIMIT 1", [$id])->fetchColumn();
    }
    foreach ($verified as $mission => $done) {
        if ($done && !isset($completed[$mission])) {
            journal_mark($id, $mission);
            $completed[$mission] = true;
        }
    }
    if (!$verified['discord']) unset($completed['discord']);
    $pending = array_values(array_filter($missions, static fn(array $mission): bool => !isset($completed[$mission['id']])));
    return ['missions' => $missions, 'completed' => $completed, 'next' => $pending[0] ?? null,
        'done' => count($missions) - count($pending), 'total' => count($missions)];
}

function journal_video_directory(): string
{
    return APP_ROOT . '/public/assets/journal';
}

function journal_video_exists(string $name): bool
{
    if (!preg_match('/\A[a-z0-9_-]{1,120}\.(?:webm|mp4)\z/iD', $name)) return false;
    $path = journal_video_directory() . '/' . $name;
    return is_file($path) && !is_link($path) && !is_link(journal_video_directory());
}

function journal_video_inventory(): array
{
    $files = array_map('basename', glob(journal_video_directory() . '/*') ?: []);
    $videos = array_values(array_filter($files, 'journal_video_exists'));
    natcasesort($videos);
    return array_values($videos);
}

function journal_default_video(array $tutorial): string
{
    return ($tutorial['media'] ?? 'video') === 'video' ? 'tutoriel-' . $tutorial['tutorial'] . '.webm' : '';
}

function journal_media_url(array $tutorial, bool $poster = false): string
{
    $name = $tutorial['video'] ?? journal_default_video($tutorial);
    $available = journal_video_exists($name);
    if (!$poster) return $available ? 'assets/journal/' . rawurlencode($name) : '';
    if ($available) {
        $thumbnail = pathinfo($name, PATHINFO_FILENAME) . '.webp';
        $shared = [
            'tutoriel-alts.webp' => 'tutoriel-principal.webp',
            'tutoriel-disponibilites.webp' => 'tutoriel-stuff.webp',
            'tutoriel-raid.webp' => 'tutoriel-salles.webp',
            'tutoriel-donjon.webp' => 'tutoriel-salles.webp',
        ];
        $thumbnail = $shared[$thumbnail] ?? $thumbnail;
        $path = APP_ROOT . '/public/assets/Background/' . $thumbnail;
        if (is_file($path) && !is_link($path)) return 'assets/Background/' . rawurlencode($thumbnail);
    }
    return 'assets/Background/' . rawurlencode($tutorial['art']);
}

function journal_media_label(array $tutorial): string
{
    if (!journal_media_url($tutorial)) return 'Guide écrit';
    return isset($tutorial['video']) ? 'Vidéo · Tutoriel sélectionné' : ($tutorial['mediaNote'] ?? 'Vidéo · Captures de Legacy');
}

function journal_meter(array $progress): void
{
    $percent = $progress['total'] ? (int) round(100 * $progress['done'] / $progress['total']) : 0;
    ?>
    <div class="journal-meter"><div><span><?= $progress['done'] ?> / <?= $progress['total'] ?> missions accomplies</span><strong><?= $percent ?> %</strong></div><progress max="100" value="<?= $percent ?>" aria-label="Progression du parcours"></progress></div>
    <?php
}

function journal_tutorial_cards(array $tutorials): void
{
    ?>
    <div class="journal-tutorial-grid">
      <?php foreach ($tutorials as $tutorial): ?>
      <article class="card journal-tutorial-card"><img src="<?= e(journal_media_url($tutorial, true)) ?>" alt="" loading="lazy"><div><h3><?= e($tutorial['title']) ?></h3><p><?= e($tutorial['objective']) ?></p><a class="btn btn-ghost" href="journal_aide.php?tutorial=<?= e($tutorial['id']) ?>">Voir le tutoriel</a></div></article>
      <?php endforeach; ?>
    </div>
    <?php
}
