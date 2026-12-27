<?php
declare(strict_types=1);

function portal_upcoming_events(array $me, bool $personal = false): array
{
    $now = time();
    $rooms = q(
        "SELECT r.*, rr.visibility AS roster_visibility, rm.slot AS my_slot, p.status AS my_presence
         FROM rooms r
         LEFT JOIN roster_raids rr ON rr.room_id = r.id
         LEFT JOIN room_members rm ON rm.room_id = r.id AND rm.member_id = ?
         LEFT JOIN roster_raid_presence p ON p.room_id = r.id AND p.member_id = ?
         WHERE r.status = 'active' AND r.starts_at >= ? AND (? = 0 OR rm.slot IS NOT NULL)
         ORDER BY r.starts_at, r.id",
        [$me['id'], $me['id'], $now, (int) $personal]
    );
    $events = [];
    foreach ($rooms as $room) {
        if (!room_visible($room, $me)) {
            continue;
        }
        $status = match ($room['my_slot']) {
            'main' => 'Dans le groupe',
            'reserve' => 'En réserve',
            default => $room['my_presence'] !== null ? 'Place libérée' : 'Pas inscrit',
        };
        $type = match ($room['kind'] ?? 'raid') {
            'donjon', 'dungeon' => 'Donjon',
            'abyss' => 'Abysses',
            default => 'Raid',
        };
        $events[] = [
            'starts' => (int) $room['starts_at'],
            'type' => $type,
            'kind' => $room['kind'] ?? 'raid',
            'image' => room_row_image($room),
            'title' => $room['title'],
            'status' => $status,
            'notice' => $room['roster_visibility'] === 'private' ? 'Recrutement fermé' : '',
            'url' => 'room.php?r=' . rawurlencode($room['slug']),
        ];
        if (count($events) === 8) {
            break;
        }
    }

    $wars = q(
        "SELECT w.id, w.starts_at, s.status FROM wars w
         LEFT JOIN war_signups s ON s.war_id = w.id AND s.member_id = ?
         WHERE w.cancelled = 0 AND w.starts_at >= ? AND (? = 0 OR s.status <> 'absent')
         ORDER BY w.starts_at, w.id LIMIT 8",
        [$me['id'], $now, (int) $personal]
    );
    foreach ($wars as $war) {
        $events[] = [
            'starts' => (int) $war['starts_at'],
            'type' => 'War',
            'kind' => 'war',
            'image' => 'assets/Background/war-fortress.webp',
            'title' => 'War de légion',
            'status' => WAR_STATUSES[$war['status']] ?? 'Pas encore répondu',
            'notice' => '',
            'url' => 'war.php?w=' . (int) $war['id'],
        ];
    }
    usort($events, static fn(array $left, array $right): int => $left['starts'] <=> $right['starts']);
    return array_slice($events, 0, 8);
}
