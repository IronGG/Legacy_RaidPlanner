<?php
declare(strict_types=1);

const PORTAL_LAYOUT_MEMBERS_ONLY = ['events'=>true, 'signups'=>true];

function portal_layout_labels(string $audience = 'members'): array
{
    $labels = array_diff_key(portal_labels(), ['reglement' => true]) + [
        'events' => 'Prochains événements', 'official' => 'Actualités officielles AION 2',
        'stats' => 'La Légion en chiffres', 'discord' => 'Discord', 'signups' => 'Mes inscriptions',
    ];
    return $audience === 'public' ? array_diff_key($labels, PORTAL_LAYOUT_MEMBERS_ONLY) : $labels;
}

function portal_layout_for_audience(mixed $layout, string $audience): mixed
{
    if ($audience === 'public' && is_array($layout['blocks'] ?? null)) {
        $layout['blocks'] = array_diff_key($layout['blocks'], PORTAL_LAYOUT_MEMBERS_ONLY);
    }
    return $layout;
}

function portal_layout_valid(mixed $layout, string $audience = 'members'): bool
{
    $columns = $layout['columns'] ?? null;
    $blocks = $layout['blocks'] ?? null;
    $labels = portal_layout_labels($audience);
    if (!is_int($columns) || $columns < 1 || $columns > 3 || !is_array($blocks)
        || count($blocks) !== count($labels)) {
        return false;
    }
    $occupied = [];
    foreach ($labels as $key => $label) {
        $block = $blocks[$key] ?? null;
        if (!is_array($block) || !array_is_list($block) || count($block) !== 4
            || count(array_filter($block, 'is_int')) !== 4) {
            return false;
        }
        [$column, $row, $width, $height] = $block;
        if ($column < 1 || $row < 1 || $width < 1 || $width > 2 || $height < 1 || $height > 2
            || $column + $width - 1 > $columns || $row + $height - 1 > 16) {
            return false;
        }
        for ($y = $row; $y < $row + $height; $y++) {
            for ($x = $column; $x < $column + $width; $x++) {
                if (isset($occupied[$y][$x])) {
                    return false;
                }
                $occupied[$y][$x] = true;
            }
        }
    }
    return true;
}

function portal_layout_storage_key(string $audience): string
{
    return match ($audience) {
        'public' => 'portal_layout_public',
        'members' => 'portal_layout_members',
    };
}

function portal_layout(string $audience): array
{
    $specific = json_decode(kv_get(portal_layout_storage_key($audience)), true);
    $specific = portal_layout_for_audience($specific, $audience);
    if (portal_layout_valid($specific, $audience)) {
        return $specific;
    }
    $saved = json_decode(kv_get('portal_layout'), true);
    if (isset($saved['blocks']['reglement']) && is_array($saved['blocks'])) {
        $rules = $saved['blocks']['reglement'];
        unset($saved['blocks']['reglement']);
        $presentation = $saved['blocks']['presentation'] ?? null;
        if (is_array($presentation) && $presentation[2] === 1
            && $rules === [$presentation[0] + 1, $presentation[1], 1, $presentation[3]]) {
            $saved['blocks']['presentation'][2] = 2;
        }
    }
    if (isset($saved['blocks'], $saved['columns']) && is_array($saved['blocks'])
        && is_int($saved['columns']) && $saved['columns'] >= 1 && $saved['columns'] <= 3) {
        $nextRow = 1;
        foreach ($saved['blocks'] as $placement) {
            if (is_array($placement) && is_int($placement[1] ?? null) && is_int($placement[3] ?? null)) {
                $nextRow = max($nextRow, $placement[1] + $placement[3]);
            }
        }
        $columns = $saved['columns'];
        $saved['blocks'] += [
            'signups' => [1, $nextRow, min(2, $columns), 1],
            'stats' => [$columns, $nextRow + ($columns < 3 ? 1 : 0), 1, 1],
            'discord' => [$columns, $nextRow + ($columns < 3 ? 2 : 1), 1, 1],
        ];
    }
    $saved = portal_layout_for_audience($saved, $audience);
    return portal_layout_valid($saved, $audience) ? $saved : portal_model_layout($audience);
}

function portal_model_layout(string $audience = 'members'): array
{
    return portal_layout_for_audience([
        'columns' => 3,
        'blocks' => [
            'presentation' => [1, 1, 1, 1],
            'actualites' => [1, 2, 1, 1],
            'official' => [1, 3, 1, 2],
            'events' => [2, 1, 1, 1],
            'signups' => [2, 2, 1, 1],
            'recrutement' => [3, 1, 1, 1],
            'stats' => [3, 2, 1, 1],
            'discord' => [3, 3, 1, 1],
        ],
    ], $audience);
}

function portal_layout_lanes(array $layout): array
{
    $lanes = [];
    $start = 1;
    for ($column = 1; $column <= $layout['columns']; $column++) {
        foreach ($layout['blocks'] as [$x, , $width]) {
            if ($x <= $column && $x + $width > $column + 1) {
                continue 2;
            }
        }
        $lanes[] = [$start, $column - $start + 1];
        $start = $column + 1;
    }
    return $lanes;
}
