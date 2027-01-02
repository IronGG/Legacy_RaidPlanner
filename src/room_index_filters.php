<?php
declare(strict_types=1);

const ROOM_AVAILABILITY_FILTERS = ['open' => 'Places disponibles', 'full' => 'Complètes'];

function room_index_filters(array $query): array
{
    $day = in_str('day', 10, $query);
    if (preg_match('~^([0-9]{1,2})/([0-9]{1,2})$~D', $day, $parts)
        && checkdate((int) $parts[2], (int) $parts[1], 2000)) {
        $day = sprintf('%02d/%02d', (int) $parts[1], (int) $parts[2]);
    } else {
        $day = '';
    }

    return array_filter([
        'q' => trim(in_str('q', 100, $query)),
        'availability' => in_choice('availability', array_keys(ROOM_AVAILABILITY_FILTERS), '', $query),
        'day' => $day,
    ], static fn(string $value): bool => $value !== '');
}

/** Les salles récentes restent soumises uniquement au filtre de type existant. */
function room_index_filter_active(array $rooms, array $filters): array
{
    if (!$filters) return $rooms;
    $terms = preg_split('/\s+/u', aion_fold($filters['q'] ?? ''), -1, PREG_SPLIT_NO_EMPTY) ?: [];
    $catalog = [];
    if ($terms) {
        $catalog['raid'] = q('SELECT id, name FROM raid_catalog')->fetchAll(PDO::FETCH_KEY_PAIR);
        $catalog['donjon'] = q('SELECT id, name FROM dungeon_catalog')->fetchAll(PDO::FETCH_KEY_PAIR);
    }

    return array_filter($rooms, static function (array $room) use ($filters, $terms, $catalog): bool {
        if ($room['status'] !== 'active') return true;
        if ($terms) {
            $catalogName = match ($room['kind']) {
                'raid' => $catalog['raid'][(int) ($room['raid_id'] ?? 0)] ?? '',
                'donjon' => $catalog['donjon'][(int) ($room['dungeon_id'] ?? 0)] ?? '',
                default => '',
            };
            $searchText = aion_fold($room['title'] . ' ' . $catalogName . ' ' . ($room['dungeon_name'] ?? ''));
            foreach ($terms as $term) {
                if (!str_contains($searchText, $term)) return false;
            }
        }

        if (isset($filters['day']) && (empty($room['starts_at']) || date('d/m', (int) $room['starts_at']) !== $filters['day'])) {
            return false;
        }
        if (isset($filters['availability'])) {
            $full = slot_counts($room['members'])['main'] + count($room['holds'] ?? []) >= (int) $room['capacity'];
            if ($full !== ($filters['availability'] === 'full')) return false;
        }
        return true;
    });
}

function render_filtered_room_index(array $rooms, array $me, string $type, array $filters): void
{
    $rooms = room_index_filter_active($rooms, $filters);
    if ($filters) {
        $count = count(array_filter($rooms, static fn(array $room): bool =>
            $room['status'] === 'active' && ($type === 'all' || $room['kind'] === $type)
        ));
        echo '<p class="rooms-filter-results" role="status">' .
            ($count === 0 ? 'Aucune salle ouverte ne correspond aux filtres.' : e($count . ' salle(s) ouverte(s) correspondant aux filtres.')) .
            '</p>';
    }
    render_room_index($rooms, $me, $type);
}
