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
- `abyss_activities`
- `room_abyss_activities`
- `personal_checklist_tasks`

Les anciennes installations peuvent conserver la table historique roadmap_state, qui n’est plus utilisée.

Les comptes sont dans members, les personnages secondaires dans member_characters. Les inscriptions et compositions sont liées aux activités. Les migrations sont exécutées par le moteur de base.

## Discord et portail

- `discord_jobs` : file persistante, état, tentatives et traitement des publications.
- `discord_interaction_replays` : réservation des interactions pour éviter les doubles actions.
- `portal_discord_announcements` : correspondance entre les actualités et les publications Discord.
- `portal_blocks` et `portal_media` : contenu du portail et références des médias.

Les commandes /raid et /donjon utilisent les tables de salles existantes. Les sélections sont enregistrées dans `kv` (`bot_room_commands`) et les références Discord dans `bot_commands_owned_<application>_<serveur>`. Leur protection anti-spam partage la transaction de création de salle. Aucun changement de schéma ne leur est propre.
