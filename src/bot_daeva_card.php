<?php
declare(strict_types=1);

function bot_daeva_label(string $view): string
{
    return $view === 'stigmas' ? 'Stigmas' : BOT_DAEVA_COMMANDS[$view]['label'];
}

function bot_daeva_piece_line(array $item): string
{
    $name = (string) ($item['name'] ?? '');
    if ($name === '') return '';
    return $name . (isset($item['enchantLevel']) ? ' +' . (int) $item['enchantLevel'] : '')
        . (!empty($item['exceedLevel']) ? ' · Dép. +' . (int) $item['exceedLevel'] : '');
}

function bot_daeva_groups(array $data, string $view): array
{
    $groups = [];
    if (in_array($view, ['stuff', 'arcanas'], true)) {
        foreach ($data['equipment'] ?? [] as $item) {
            $arcana = str_starts_with((string) ($item['slotPosName'] ?? ''), 'Arcana');
            if ($arcana !== ($view === 'arcanas')) continue;
            $left = ['MainHand','SubHand','Helmet','Shoulder','Torso','Gloves','Pants','Boots','Cape','Belt'];
            $group = $arcana ? 'Arcanas équipées' : (in_array($item['slotPosName'], $left, true) ? 'Armes et armures' : 'Accessoires');
            $item['line'] = bot_daeva_piece_line($item);
            $groups[$group][] = $item;
        }
        if ($view === 'stuff') {
            foreach (['wing' => 'Ailes', 'pet' => 'Familier'] as $key => $label) {
                $item = $data['companions'][$key] ?? [];
                if (empty($item['name'])) continue;
                $item['line'] = $label . ' · ' . bot_daeva_piece_line($item)
                    . (isset($item['level']) ? ' · niv. ' . (int) $item['level'] : '');
                $groups['Ailes et familier'][] = $item;
            }
        }
    } elseif (in_array($view, ['skills', 'stigmas'], true)) {
        foreach ($data['skills'] ?? [] as $skill) {
            $stigma = in_array($skill['category'] ?? '', ['Dp', 'Stigma'], true);
            if ($stigma !== ($view === 'stigmas')) continue;
            $group = $stigma ? 'Stigmas' : match ($skill['category'] ?? '') {
                'Active' => 'Actives', 'Passive' => 'Passives', default => 'Autres compétences',
            };
            $skill['line'] = ($skill['name'] ?? '') . (!empty($skill['acquired'])
                ? ' · niv. ' . (int) ($skill['skillLevel'] ?? 0) : ' · non acquise')
                . ($stigma && !empty($skill['equip']) && !empty($skill['acquired']) ? ' · équipée' : '');
            $groups[$group][] = $skill;
        }
    }
    return array_filter($groups);
}

function bot_daeva_stat(array $snapshot, string $type): mixed
{
    foreach ($snapshot['info']['stat']['statList'] ?? [] as $stat) {
        if (($stat['type'] ?? '') === $type) return $stat['value'] ?? null;
    }
    return null;
}

function bot_daeva_lines(array $data, string $view, int $page): array
{
    $lines = [];
    foreach (bot_daeva_groups($data, $view) as $group => $items) {
        if ($lines) $lines[] = '';
        $lines[] = '**' . $group . '**';
        foreach ($items as $item) $lines[] = '• ' . discord_escape($item['line']);
    }
    if ($view === 'daevanion') {
        $board = array_values($data['info']['daevanion']['boardList'] ?? [])[$page] ?? null;
        if ($board) {
            $id = (int) $board['id'];
            $lines[] = '**' . discord_escape((string) $board['name']) . '** · '
                . (int) $board['openNodeCount'] . '/' . (int) $board['totalNodeCount'] . ' nœuds débloqués';
            $detail = $data['boards'][$id] ?? [];
            foreach (['openStatEffectList' => 'Statistiques', 'openSkillEffectList' => 'Compétences'] as $type => $label) {
                if (!empty($detail[$type])) $lines[] = "\n**" . $label . '**';
                foreach ($detail[$type] ?? [] as $bonus) {
                    if (!empty($bonus['desc'])) $lines[] = '• ' . discord_escape((string) $bonus['desc']);
                }
            }
        }
    } elseif ($view === 'stats') {
        foreach ($data['info']['stat']['statList'] ?? [] as $stat) {
            if (!isset($stat['value'])) continue;
            $name = ($stat['type'] ?? '') === 'ItemLevel' ? 'GS' : discord_escape((string) ($stat['name'] ?? ''));
            if ($name !== '') $lines[] = '**' . $name . '** · ' . discord_escape((string) $stat['value']);
        }
    } elseif ($view === 'progression') {
        $title = $data['info']['title'] ?? [];
        if (isset($title['ownedCount'], $title['totalCount'])) {
            $lines[] = '**Titres obtenus** · ' . (int) $title['ownedCount'] . '/' . (int) $title['totalCount'];
        }
        foreach ($title['titleList'] ?? [] as $entry) {
            if (empty($entry['name'])) continue;
            $lines[] = "\n**" . discord_escape((string) $entry['name']) . '**';
            foreach (['equipStatList', 'statList'] as $type) {
                foreach ($entry[$type] ?? [] as $bonus) {
                    if (!empty($bonus['desc'])) $lines[] = '• ' . discord_escape((string) $bonus['desc']);
                }
            }
        }
        $appearances = $data['appearances'] ?? [];
        if (!empty($data['companions']['wingSkin']['name'])) $appearances[] = $data['companions']['wingSkin'];
        $names = array_filter(array_column(array_filter($appearances, 'is_array'), 'name'));
        if ($names) $lines[] = "\n**Apparences équipées**\n" . implode("\n", array_map(static fn($name) => '• ' . discord_escape((string) $name), $names));
    }
    return $lines;
}

function bot_daeva_detail_items(array $data, string $view): array
{
    $choices = [];
    foreach (bot_daeva_groups($data, $view) as $group => $items) {
        if ($group === 'Ailes et familier') continue;
        foreach ($items as $item) {
            $slot = (string) ($item['slotPosName'] ?? '');
            if ($slot === '' || $item['line'] === '') continue;
            $choices[$slot] = ['item' => $item, 'detail' => $data['details'][$slot] ?? [], 'label' => $group . ' · ' . $slot];
        }
    }
    if ($view === 'stuff') {
        foreach (['wing' => 'Ailes', 'pet' => 'Familier'] as $key => $label) {
            $item = $data['companions'][$key] ?? [];
            if (empty($item['name'])) continue;
            $item['line'] = bot_daeva_piece_line($item) . (isset($item['level']) ? ' · niv. ' . (int) $item['level'] : '');
            $choices['@' . $key] = ['item' => $item, 'detail' => $data['companions'][$key . 'Detail'] ?? [], 'label' => $label];
        }
    }
    return $choices;
}

function bot_daeva_item_value(string $slot, array $item): string
{
    $identity = [(string) $item['name'], aion_equipment_slot_identity($item)];
    return $slot . ':' . substr(hash('sha256', serialize($identity)), 0, 12);
}

function bot_daeva_item_response(array $data, string $view, mixed $value): array
{
    $slot = is_string($value) ? explode(':', $value, 2)[0] : '';
    $choice = bot_daeva_detail_items($data, $view)[$slot] ?? null;
    if (!$choice || ($value !== bot_daeva_item_value($slot, $choice['item']) && !($view === 'arcanas' && $value === $slot))) {
        throw new BotInteractionRefusal('Pièce Daeva indisponible', 'Cette pièce a changé ou n’est plus disponible. Rouvre la fiche du personnage.');
    }
    $item = $choice['item'];
    $detail = $choice['detail'];
    $lines = [];
    $levels = [];
    foreach (['level' => 'Niveau d’objet', 'equipLevel' => 'Niveau requis',
        'maxEnchantLevel' => 'Enchantement max.', 'maxExceedEnchantLevel' => 'Dépassement max.'] as $key => $label) {
        if (isset($detail[$key])) $levels[] = $label . ' ' . (int) $detail[$key];
    }
    if ($levels) $lines[] = implode(' · ', $levels);
    if (isset($detail['soulBindRate'])) {
        $lines[] = '**Lien d’âme** · ' . discord_escape((string) $detail['soulBindRate']) . ' %';
    }
    foreach (['mainStats' => 'Statistiques principales', 'subStats' => 'Statistiques secondaires', 'subSkills' => 'Compétences'] as $key => $label) {
        $stats = [];
        foreach ($detail[$key] ?? [] as $stat) {
            $value = $key === 'subSkills' && isset($stat['level']) ? '+' . $stat['level'] : ($stat['value'] ?? null);
            if (empty($stat['name']) || $value === null) continue;
            $value = isset($stat['minValue']) ? $stat['minValue'] . '–' . $value : (string) $value;
            if (is_numeric($stat['extra'] ?? null) && (float) $stat['extra'] !== 0.0) {
                $value .= ' (' . ((float) $stat['extra'] > 0 ? '+' : '') . $stat['extra'] . ')';
            }
            $stats[] = '• ' . discord_escape($stat['name'] . ' ' . $value)
                . (!empty($stat['added']) ? ' · Ligne ajoutée' : '')
                . (!empty($stat['exceed']) ? ' · Dépassement' : '');
        }
        if ($stats) $lines[] = '**' . $label . "**\n" . implode("\n", $stats);
    }
    $stones = [];
    foreach (['magicStoneStat' => ['value', 'magicStoneSlotCount', 'Pierres de mana'],
        'godStoneStat' => ['desc', 'godStoneSlotCount', 'Pierres sacrées']] as $type => [$effect, $capacity, $label]) {
        $socketed = $detail[$type] ?? [];
        if (isset($detail[$capacity])) $stones[] = $label . ' · ' . count($socketed) . '/' . (int) $detail[$capacity];
        foreach ($socketed as $stone) {
            if (empty($stone['name'])) continue;
            $stones[] = '• ' . discord_escape($stone['name'] . (isset($stone[$effect]) ? ' · ' . $stone[$effect] : ''));
        }
    }
    if ($stones) $lines[] = "**Pierres serties**\n" . implode("\n", $stones);

    $set = $detail['set'] ?? [];
    if (!empty($set['bonuses'])) {
        $bonuses = [];
        foreach ($set['bonuses'] as $bonus) {
            $degree = $bonus['degree'] ?? null;
            if ($degree !== null) {
                $active = isset($set['equippedCount']) ? ((int) $set['equippedCount'] >= (int) $degree ? ' · Actif' : ' · Inactif') : '';
                $bonuses[] = (int) $degree . ' pièces' . $active;
            }
            foreach ($bonus['descriptions'] ?? [] as $text) {
                if (is_string($text) && $text !== '') $bonuses[] = '• ' . discord_escape($text);
            }
        }
        if ($bonuses) {
            $setName = empty($set['name']) ? '' : ' · ' . discord_escape((string) $set['name']);
            $lines[] = '**Bonus d’ensemble' . $setName . "**\n" . implode("\n", $bonuses);
        }
    }
    if (!empty($detail['desc'])) {
        $lines[] = '**Effets**' . "\n" . discord_escape((string) $detail['desc']);
    }
    $description = $lines ? implode("\n\n", $lines) : 'Aucune statistique détaillée n’est enregistrée pour cette pièce.';
    return ['type' => 4, 'data' => [
        'flags' => DISCORD_EPHEMERAL,
        'allowed_mentions' => ['parse' => []],
        'embeds' => [[
            'title' => mb_substr($item['line'], 0, 256),
            'description' => mb_strwidth($description) > 3700 ? mb_strimwidth($description, 0, 3700, '…') : $description,
            'color' => 0x6E4590,
        ]],
    ]];
}

function bot_daeva_card(array $character, array $data, array $settings, int $owner, int $id, string $view, int $page, int $expires, ?int $subjectId = null): array
{
    $boards = array_values($data['info']['daevanion']['boardList'] ?? []);
    $detailItems = in_array($view, ['stuff', 'arcanas'], true) ? bot_daeva_detail_items($data, $view) : [];
    $lastPage = $view === 'daevanion' ? count($boards) - 1 : intdiv(max(0, count($detailItems) - 1), 25);
    $page = max(0, min($page, $lastPage));
    $lines = bot_daeva_lines($data, $view, $page);
    $picture = aion_safe_portrait($character['aion_avatar'] ?? null);
    if ($picture === '') $picture = aion_safe_portrait($data['info']['profile']['profileImage'] ?? null);
    $class = (string) ($character['classe'] ?? $data['info']['profile']['className'] ?? '');
    $emblem = aion_class_emblem($class);
    $level = $character['aion_level'] ?? $data['info']['profile']['characterLevel'] ?? null;
    $server = (string) ($data['info']['profile']['serverName'] ?? aion_settings()['server_name']);
    $gs = bot_daeva_stat($data, 'ItemLevel') ?? $character['gs'] ?? null;
    $cp = $data['info']['profile']['combatPower'] ?? $character['cp'] ?? null;
    $stuffEnabled = site_feature_enabled('stuff');
    $missing = !$stuffEnabled ? 'Aucune fiche d’équipement locale n’est disponible pour ce personnage.' : ($subjectId === null
        ? 'Actualise ce personnage dans **Mon stuff** sur Legacy pour charger sa fiche.'
        : 'Ce membre n’a pas encore actualisé ce personnage dans **Mon stuff**.');
    $description = $lines ? implode("\n", $lines) : ($data ? 'Aucune donnée locale pour cette section.' : $missing);
    $embed = [
        'author' => ['name' => bot_daeva_label($view)] + ($emblem ? ['icon_url' => $emblem] : []),
        'title' => mb_substr((string) $character['character_name'], 0, 256),
        'color' => 0x6E4590,
        'description' => mb_strwidth($description) > 3700 ? mb_strimwidth($description, 0, 3700, '…') : $description,
        'fields' => [
            ['name' => 'Personnage', 'value' => ($class ?: 'Classe inconnue') . ($level ? ' · niv. ' . (int) $level : '') . ($server !== '' ? ' · ' . $server : ''), 'inline' => true],
            ['name' => 'GS · CP', 'value' => ($gs === null ? '—' : number_format((int) $gs, 0, ',', ' ')) . ' · ' . fmt_cp($cp), 'inline' => true],
        ],
        'footer' => ['text' => !empty($data['at']) ? 'Actualisé le ' . date('d/m/Y à H:i', (int) $data['at']) : 'Aucune actualisation locale terminée'],
    ];
    if ($picture !== '') $embed['thumbnail'] = ['url' => $picture];
    $subjectSuffix = $subjectId === null ? '' : ':' . $subjectId;
    $componentId = static fn(string $target, int $index = 0): string => "daeva:$owner:$id:$expires:$target:$index" . $subjectSuffix;
    $button = static fn(string $target, string $label, int $index = 0, bool $active = false): array => [
        'type' => 2, 'style' => $active ? 1 : 2, 'label' => $label,
        'custom_id' => $componentId($target, $index), 'disabled' => $active,
    ];
    $controls = [];
    foreach (['stuff', 'arcanas', 'skills', 'stigmas', 'daevanion', 'stats', 'progression'] as $target) {
        if (in_array($target === 'stigmas' ? 'skills' : $target, $settings['commands'], true)) {
            $controls[] = $button($target, bot_daeva_label($target), active: $target === $view);
        }
    }
    $controls[] = $subjectId === null
        ? bot_site_button($stuffEnabled ? 'mon_stuff.php?personnage=' . $id : 'daeva.php', 'Ouvrir sur Legacy', 'daeva:legacy')
        : bot_site_button('profile.php?id=' . $subjectId, 'Voir le profil sur Legacy', 'daeva:legacy');
    $rows = array_map(static fn(array $components): array => ['type' => 1, 'components' => $components], array_chunk($controls, 5));
    if ($detailItems) {
        $options = [];
        foreach (array_slice($detailItems, $page * 25, 25, true) as $slot => $choice) {
            $options[] = [
                'label' => mb_substr($choice['item']['line'], 0, 100),
                'value' => bot_daeva_item_value((string) $slot, $choice['item']),
                'description' => mb_substr($choice['label'], 0, 100),
            ];
        }
        $arcana = $view === 'arcanas';
        $rows[] = ['type' => 1, 'components' => [[
            'type' => 3, 'custom_id' => $componentId($view, $page) . ($arcana ? ':arcana' : ':item'),
            'placeholder' => $arcana ? 'Voir les stats d’une Arcana' : 'Voir le détail d’une pièce',
            'options' => $options,
        ]]];
        if ($lastPage > 0) {
            $navigation = [];
            if ($page > 0) $navigation[] = $button($view, 'Pièces précédentes', $page - 1);
            if ($page < $lastPage) $navigation[] = $button($view, 'Pièces suivantes', $page + 1);
            $rows[] = ['type' => 1, 'components' => $navigation];
        }
    }
    if ($view === 'daevanion' && count($boards) > 1) {
        $options = [];
        foreach (array_slice($boards, intdiv($page, 25) * 25, 25, true) as $index => $board) {
            $options[] = [
                'label' => mb_substr((string) $board['name'], 0, 100),
                'value' => (string) $board['id'], 'default' => $index === $page,
            ];
        }
        $rows[] = ['type' => 1, 'components' => [[
            'type' => 3, 'custom_id' => $componentId($view, $page) . ':board',
            'placeholder' => 'Choisir un tableau Daevanion', 'options' => $options,
        ]]];
        $navigation = [];
        if ($page > 0) $navigation[] = $button($view, 'Tableau précédent', $page - 1);
        if ($page + 1 < count($boards)) $navigation[] = $button($view, 'Tableau suivant', $page + 1);
        $rows[] = ['type' => 1, 'components' => $navigation];
    }
    $payload = ['message' => ['embeds' => [$embed], 'components' => $rows, 'allowed_mentions' => ['parse' => []], 'attachments' => []]];
    if (in_array($view, ['stuff', 'arcanas', 'skills', 'stigmas'], true) && bot_daeva_groups($data, $view)) {
        $payload['image'] = ['view' => $view];
    } elseif ($view === 'daevanion' && isset($boards[$page]['id'], $data['boards'][$boards[$page]['id']]['nodeList'][0])) {
        $payload['image'] = ['view' => $view, 'board' => (int) $boards[$page]['id'], 'label' => (string) $boards[$page]['name']];
    }
    return $payload;
}
