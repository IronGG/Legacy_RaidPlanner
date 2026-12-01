# Base de données

SQLite : `src/db.php` contient les migrations et le schéma de référence. Ne pas modifier une base en production sans sauvegarde.

## Tables principales

- `members`
- `rooms`
- `room_members`
- `room_log`
- `auth_attempts`
- `options`
- `kv`
- `room_slots`
- `wars`
- `war_signups`
- `war_troops`
- `war_groups`
- `war_places`
- `member_characters`
- `raid_catalog`
- `raid_progress`
- `raid_weekly_signups`
- `checklist_tasks`
- `checklist_checks`
- `raid_difficulty_clears`
- `room_troop_leaders`
- `dungeon_catalog`
- `roadmap_state`
- `abyss_activities`
- `room_abyss_activities`
- `personal_checklist_tasks`

Les comptes sont dans members, les personnages secondaires dans member_characters. Les inscriptions et compositions sont liées aux activités. Les migrations sont exécutées par le moteur de base.
