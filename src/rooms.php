<?php
declare(strict_types=1);

/**
 * Logique des salles (« rooms »).
 *
 * Phases d'une salle active :
 *  - open : avant la fin du délai d'inscription. On rejoint le groupe si une place est libre,
 *           sinon la réserve (liste d'attente).
 *  - late : délai passé, la salle reste ouverte pour les départs et remplacements.
 *           Un départ fait monter le premier de la réserve ; s'il n'y a personne en réserve,
 *           n'importe quel membre peut prendre la place libre (marqué « remplaçant »).
 *           La réserve n'accepte plus de nouvelles inscriptions.
 * Puis le chef de salle (ou un officier) termine la salle (clear ou non) ou l'annule.
 *
 * Places : le groupe a « capacity » places numérotées. Chaque place peut demander un rôle (Tank, Soin…)
 * ou rester ouverte à tous. Un joueur n'entre dans le groupe que sur une place de son rôle ou une place
 * ouverte ; sinon il va en réserve, et monte dès qu'une place qui lui convient se libère.
 * Le chef de salle peut déplacer librement les joueurs d'une place à l'autre (il peut forcer un rôle).
 */

final class RoomError extends UserError {}
require_once __DIR__.'/room_holds.php';

function room_by_slug(string $slug): ?array
{
    return q('SELECT r.*, m.pseudo AS leader_pseudo FROM rooms r LEFT JOIN members m ON m.id = r.leader_id WHERE r.slug = ?', [$slug])->fetch() ?: null;
}

/** Une salle liée reste identifiable même après suppression du roster. */
function room_roster_link(array $room): ?array
{
    return q('SELECT rr.*, ro.leader_id AS roster_leader FROM roster_raids rr LEFT JOIN rosters ro ON ro.id=rr.roster_id WHERE rr.room_id=?', [(int)$room['id']])->fetch() ?: null;
}

function room_visible(array $room, ?array $me): bool
{
    $link = room_roster_link($room);
    if (!$link) return true;
    if (!$me) return false;
    if (site_has_permission($me, 'manage_roster_rooms')) return true;
    if ($link['roster_id'] === null) return false;
    if ($link['visibility'] === 'recruitment') return true;
    // Les inscrits conservent leur accès après la fermeture du recrutement.
    if (q('SELECT 1 FROM room_members WHERE room_id=? AND member_id=?', [$room['id'], $me['id']])->fetchColumn()) return true;
    return (int)$link['roster_leader'] === (int)$me['id'] || (bool)q('SELECT 1 FROM roster_members WHERE roster_id=? AND member_id=?', [$link['roster_id'], $me['id']])->fetchColumn();
}

/** Raid (par défaut) ou donjon : un donjon n'a ni étape, ni objectif, ni délai d'inscription, ni clear de la semaine. */
function room_is_raid(array $room): bool
{
    return ($room['kind'] ?? 'raid') === 'raid';
}

function room_phase(array $room, ?int $now = null): string
{
    if ($room['status'] !== 'active') {
        return $room['status'];
    }
    if (!room_is_raid($room)) {
        return 'open'; // donjon : on rejoint tant que la salle n'est pas terminée
    }
    return ($now ?? time()) < (int) $room['join_until'] ? 'open' : 'late';
}

function can_manage_room(array $room, array $me): bool
{
    if (!member_has_full_access($me)) return false;
    $link = room_roster_link($room);
    if ($link) return site_has_permission($me, 'manage_roster_rooms') || ($link['roster_id'] !== null && (int)$link['roster_leader'] === (int)$me['id'] && (site_has_permission($me, 'manage_own_rosters') || site_has_permission($me, 'manage_all_rosters')));
    return site_has_permission($me, 'manage_other_rooms') || (int) $room['leader_id'] === (int) $me['id'];
}

function can_create_room(array $me): bool
{
    return member_has_full_access($me) && (cfg('room_creation') !== 'officers' || site_has_permission($me, 'create_restricted_rooms'));
}

/** Membres d'une ou plusieurs salles, titulaires d'abord puis réserve dans l'ordre d'arrivée. */
function room_members_of(array $roomIds): array
{
    $out = array_fill_keys($roomIds, []);
    if (!$roomIds) return $out;
    $in = implode(',', array_fill(0, count($roomIds), '?'));
    $rows = q("SELECT rm.room_id, rm.slot, rm.position, rm.slot_since, rm.late, rm.voluntary, rm.character_id, m.perso, m.aion_avatar, m.aion_level, m.id, m.pseudo, m.classe, m.gs, m.cp,
                      m.connaissance, m.inscription, m.clear_semaine, m.helper, m.shot_caller, m.verifie, m.is_officer, m.is_raid_lead, m.is_leader,
                      rs.role AS requested_role
               FROM room_members rm JOIN members m ON m.id = rm.member_id
               LEFT JOIN room_slots rs ON rm.slot = 'main' AND rs.room_id = rm.room_id AND rs.position = rm.position
               WHERE rm.room_id IN ($in)
               ORDER BY rm.slot, rm.position, rm.slot_since, rm.rowid", array_values($roomIds))->fetchAll();
    $byClass = [];
    foreach ($rows as $r) {
        $c=selected_character(member_by_id((int)$r['id']), (int)$r['character_id']);
        if($c) foreach(['character_name','classe','gs','cp','aion_avatar','aion_level'] as $k) $r[$k]=$c[$k]??null;
        $r['roles'] = $c ? ($byClass[$c['classe']] ??= aion_character_roles($c)) : [];
        $want = $r['requested_role'] ?: null;
        $r['role'] = $want !== null && room_slot_priority($want, $r['roles']) !== null
            ? $want : ($r['roles'][0] ?? null);
        $out[(int) $r['room_id']][] = $r;
    }
    return $out;
}

function slot_counts(array $members): array
{
    $c = ['main' => 0, 'reserve' => 0];
    foreach ($members as $m) {
        $c[$m['slot']]++;
    }
    return $c;
}

/** Rôle recherché pour chaque place du groupe (null = ouverte à tous). */
function room_slot_roles(array $room): array
{
    $roles = array_fill(0, (int) $room['capacity'], null);
    foreach (q('SELECT position, role FROM room_slots WHERE room_id = ?', [$room['id']])->fetchAll() as $r) {
        if ((int) $r['position'] < count($roles)) $roles[(int) $r['position']] = $r['role'] ?: null;
    }
    return $roles;
}

/** Joueurs du groupe par place : position => membre. */
function occupied_positions(array $members): array
{
    $occ = [];
    foreach ($members as $m) {
        if ($m['slot'] === 'main' && $m['position'] !== null) $occ[(int) $m['position']] = $m;
    }
    return $occ;
}

/** Le premier rôle actif est prioritaire. Une place ouverte vient en dernier, null signifie incompatible. */
function room_slot_priority(?string $want, array $roles): ?int
{
    if ($want === null) return count($roles);
    $rank = array_search($want, $roles, true);
    return $rank === false ? null : $rank;
}

function best_free_slot(array $slotRoles, array $occupied, array $roles): ?int
{
    $best = null;
    $priority = PHP_INT_MAX;
    foreach ($slotRoles as $pos => $want) {
        if (isset($occupied[$pos])) continue;
        $rank = room_slot_priority($want, $roles);
        if ($rank === null || $rank >= $priority) continue;
        if ($rank === 0) return $pos;
        $best = $pos;
        $priority = $rank;
    }
    return $best;
}

/** Nombre de places demandées par rôle. */
function role_needs(array $slotRoles): array
{
    $n = [];
    foreach ($slotRoles as $r) {
        if ($r !== null) $n[$r] = ($n[$r] ?? 0) + 1;
    }
    return $n;
}

function active_room_of(int $memberId, int $exceptRoomId = 0): ?array
{
    return q("SELECT r.* FROM rooms r JOIN room_members rm ON rm.room_id = r.id
              WHERE rm.member_id = ? AND r.status = 'active' AND r.id <> ? LIMIT 1", [$memberId, $exceptRoomId])->fetch() ?: null;
}

/** Archive les salles oubliées (départ passé depuis longtemps). */
function auto_archive(): void
{
    $limit = time() - (int) cfg('archive_after_hours') * 3600;
    $archived = q("UPDATE rooms SET status = 'done', closed_at = ?, version = version + 1
       WHERE status = 'active' AND MAX(COALESCE(starts_at, 0), join_until) < ?", [time(), $limit]);
    if ($archived->rowCount() || q("SELECT 1 FROM kv WHERE key GLOB 'room_hold:*' AND value NOT LIKE '%\"message\":%' AND value LIKE '%\"member\":%' LIMIT 1")->fetchColumn()) {
        room_cleanup_holds();
    }
}

/**
 * Peut-on rejoindre ? Utilisé à la fois par l'affichage (bouton ou raison) et par room_join (règle appliquée).
 * Retourne ['ok' => bool, 'reason' => string] ou ['ok' => true, 'slot' => main|reserve, 'late' => bool, 'label' => string].
 */
function room_raid_catalog(int $id): ?array {
    return q('SELECT * FROM raid_catalog WHERE id=?',[$id])->fetch() ?: null;
}
function room_catalog_troops(array $raid): int {
    $settings = json_decode($raid['settings'], true) ?: [];
    return max(1, min(8, (int)($settings['troop_count'] ?? 2)));
}
function room_troop_count(array $room): int {
    $capacity = (int)$room['capacity'];
    return room_is_raid($room) && $capacity >= 5 && $capacity % 5 === 0 ? intdiv($capacity, 5) : 0;
}
function room_raid_capacity(array $data, ?array $room = null): int {
    if (!room_is_raid($data)) return (int)$data['capacity'];
    if ($room && room_is_raid($room) && (int)$room['raid_id'] === (int)$data['raid_id']) return (int)$room['capacity'];
    $raid = room_raid_catalog((int)$data['raid_id']);
    return $raid ? room_catalog_troops($raid) * 5 : 10;
}
function room_raid_modes(array $raid): array {
    $s=json_decode($raid['settings'],true) ?: [];
    $out=[];
    foreach ($s['difficulty_ids']??[] as $i=>$id) if(isset($s['difficulties'][$i])) $out[$id]=$s['difficulties'][$i];
    return $out;
}
function room_validate_raid(array $room): void {
    if (!room_is_raid($room)) return;
    $raid=room_raid_catalog((int)($room['raid_id']??0));
    if (!$raid || !$raid['enabled'] || $raid['upcoming']) throw new RoomError('Choisis un raid actif du catalogue.');
    $modes=room_raid_modes($raid); $mode=(string)($room['difficulty_id']??'');
    if ($modes ? !isset($modes[$mode]) : $mode!=='') throw new RoomError('Choisis une difficulté valide.');
}
/** Clears communs à toutes les difficultés (case du catalogue) : une seule limite et un seul compteur par personnage. */
function raid_shared_clears(array $settings): bool {
    return !empty($settings['shared_clears']) && !empty($settings['difficulty_ids']);
}
/** Limite hebdomadaire du catalogue, y compris les raids sans difficulté ; une seule limite si les clears sont communs. */
function raid_clear_limit(array $settings, string $mode): int {
    $key = raid_shared_clears($settings) ? '' : $mode;
    return max(1,min(999,(int)($settings['clear_limits'][$key]??1)));
}
/**
 * Clears comptés pour un personnage, à partir des compteurs déjà lus :
 * $perMode = [id de difficulté => clears], $legacy = compteur d'un raid sans difficulté.
 * Clears communs : somme de toutes les difficultés.
 */
function raid_clear_tally(array $settings, string $mode, array $perMode, int $legacy): int {
    if (raid_shared_clears($settings)) return array_sum(array_map('intval', $perMode));
    return $mode !== '' ? (int)($perMode[$mode] ?? 0) : $legacy;
}
/** Clears de la semaine en cours d'un personnage pour un raid (et une difficulté). */
function raid_clear_count(int $memberId, int $cid, int $rid, string $mode, array $settings): int {
    if (raid_shared_clears($settings) || $mode !== '') {
        $perMode = [];
        foreach (q('SELECT difficulty_id, clear_count FROM raid_difficulty_clears WHERE member_id=? AND character_id=? AND raid_id=?', [$memberId,$cid,$rid])->fetchAll() as $r) $perMode[$r['difficulty_id']] = (int)$r['clear_count'];
        return raid_clear_tally($settings, $mode, $perMode, 0);
    }
    return (int) q('SELECT clear_semaine FROM raid_progress WHERE member_id=? AND character_id=? AND raid_id=?', [$memberId,$cid,$rid])->fetchColumn();
}
/**
 * La salle se joue-t-elle avant le prochain reset hebdomadaire ? Les compteurs de clears ne valent que pour
 * la semaine en cours : une salle prévue après le reset ne doit pas refuser un joueur déjà clear cette semaine.
 * Sans heure de départ, la salle est considérée comme de la semaine en cours.
 */
function room_in_current_week(array $room): bool {
    if (!weekly_reset_enabled()) return true;
    $start = (int)($room['starts_at'] ?? 0);
    return $start === 0 || $start < weekly_reset_next();
}
function room_raid_eligibility(array $room,int $memberId,int $cid): ?string {
    if (!room_is_raid($room)) return null;
    try { room_validate_raid($room); } catch (RoomError $e) { return $e->getMessage(); }
    $rid=(int)$room['raid_id']; $mode=(string)($room['difficulty_id']??'');
    if (!$room['allow_cleared'] && room_in_current_week($room)) {
        $settings=json_decode(room_raid_catalog($rid)['settings'],true)?:[];
        if (raid_clear_count($memberId,$cid,$rid,$mode,$settings) >= raid_clear_limit($settings,$mode)) return 'Ce personnage a atteint sa limite de clears cette semaine.';
    }
    return null;
}

/**
 * Un personnage qui atteint sa limite de clears de la semaine quitte les autres salles du même contenu
 * (même raid, et même difficulté sauf si les clears sont communs), qu'il y soit titulaire ou remplaçant.
 * Seules les salles actives de la semaine en cours qui refusent les joueurs déjà clear sont concernées ;
 * les salles de roster restent gérées par leur responsable. Renvoie le nombre de salles quittées.
 */
function raid_release_cleared(PDO $pdo, int $memberId, int $cid, int $rid, string $mode, array $settings, int $exceptRoomId = 0): int
{
    if (raid_clear_count($memberId, $cid, $rid, $mode, $settings) < raid_clear_limit($settings, $mode)) return 0;
    $sql = "SELECT r.*, rm.slot AS member_slot FROM room_members rm JOIN rooms r ON r.id = rm.room_id
            WHERE rm.member_id = ? AND rm.character_id = ? AND r.status = 'active' AND r.kind = 'raid'
              AND r.raid_id = ? AND r.allow_cleared = 0 AND r.id <> ?";
    $params = [$memberId, $cid, $rid, $exceptRoomId];
    if (!raid_shared_clears($settings)) { $sql .= " AND COALESCE(r.difficulty_id, '') = ?"; $params[] = $mode; }
    $member = member_by_id($memberId);
    $name = $member ? (selected_character($member, $cid)['character_name'] ?? $member['pseudo']) : 'Un joueur';
    $left = 0;
    foreach (q($sql, $params)->fetchAll() as $room) {
        if (!room_in_current_week($room) || room_roster_link($room)) continue;
        q('DELETE FROM room_members WHERE room_id = ? AND member_id = ?', [$room['id'], $memberId]);
        log_room($pdo, (int)$room['id'], $name . ' a atteint sa limite de clears de la semaine pour ce contenu et quitte la salle.');
        $left++;
    }
    return $left;
}
function room_parse_min_cp(mixed $value): ?int
{
    if ($value === null || (is_string($value) && trim($value) === '')) return null;
    $clean = is_string($value) ? preg_replace("/[\s'’]/u", '', $value) : null;
    $minimum = is_int($value) ? $value : null;
    if ($clean !== null && preg_match('/^\d{1,9}(?:[.,]\d{1,3})?k?$/iD', $clean)) {
        $minimum = parse_cp($clean);
    }
    if ($minimum === null || $minimum < 0 || $minimum > 999999999) {
        throw new RoomError('Indique un CP minimum valide, par exemple 174k ou 174000.');
    }
    return $minimum;
}

function room_catalog_min_cp(array $room): ?int
{
    if (room_is_raid($room) && !empty($room['raid_id'])) {
        $json = room_raid_catalog((int) $room['raid_id'])['settings'] ?? '{}';
    } elseif (($room['kind'] ?? '') === 'donjon' && !empty($room['dungeon_id'])) {
        $json = q('SELECT settings FROM dungeon_catalog WHERE id=?', [(int) $room['dungeon_id']])->fetchColumn() ?: '{}';
    } else {
        return null;
    }
    $value = json_decode($json, true)['min_cp'] ?? null;
    return is_int($value) && $value > 0 ? $value : null;
}

function room_character_score_error(array $room, array $character): ?string
{
    $minimum = (int) ($room['min_cp'] ?? 0);
    $cp = $character['cp'] ?? null;
    if ($minimum > 0 && (int) $cp < $minimum) {
        return 'CP minimum requis : ' . fmt_cp($minimum) . ($cp === null || $cp === ''
            ? '. Le CP de ce personnage n’est pas renseigné.'
            : ' (CP de ce personnage : ' . fmt_cp($cp) . ').');
    }
    $legacy = $room['min_gs'] ?? null;
    if (!$minimum && $legacy !== null && (int) ($character['gs'] ?? 0) < (int) $legacy) {
        return 'Cette salle utilise encore un minimum de ' . fmt_gs($legacy) . ' GS.';
    }
    return null;
}

function room_admission(array $room, array $me, array $members): array
{
    if (room_roster_link($room) && q('SELECT 1 FROM roster_raid_presence WHERE room_id=? AND member_id=?', [$room['id'],$me['id']])->fetchColumn() && !q('SELECT 1 FROM room_members WHERE room_id=? AND member_id=?', [$room['id'],$me['id']])->fetchColumn()) {
        return ['ok'=>false,'reason'=>'Ta place a été libérée. Contacte le responsable du raid.'];
    }
    $link = room_roster_link($room);
    if ($link && $link['visibility'] !== 'recruitment') return ['ok'=>false,'reason'=>'Le recrutement de ce roster est fermé.'];
    foreach ($members as $m) {
        if ((int) $m['id'] === (int) $me['id']) {
            return ['ok' => false, 'reason' => 'Tu es dans cette salle.', 'diagnostic'=>'Déjà inscrit dans cette salle'];
        }
    }
    $phase = room_phase($room);
    if ($phase !== 'open' && $phase !== 'late') {
        return ['ok' => false, 'reason' => 'Cette salle est fermée.', 'diagnostic'=>'Salle fermée'];
    }
    if (cfg('one_room_per_member') && ($other = active_room_of((int) $me['id'], (int) $room['id']))) {
        return ['ok' => false, 'reason' => 'Tu es déjà dans la salle « ' . $other['title'] . ' ». Quitte-la pour rejoindre celle-ci.', 'other' => $other['slug'], 'diagnostic'=>'Déjà inscrit dans une autre salle'];
    }
    if ($me['inscription'] === 'Indisponible') {
        return ['ok' => false, 'reason' => 'Ton statut est « Indisponible ». Change-le dans ton profil pour rejoindre une salle.'];
    }
    if ($reason=room_raid_eligibility($room,(int)$me['id'],(int)($me['character_id']??0))) return ['ok'=>false,'reason'=>$reason,'diagnostic'=>'Conditions d’accès du raid non remplies'];
    if ($reason = room_character_score_error($room, $me)) {
        return ['ok' => false, 'reason' => $reason, 'diagnostic' => 'Score du personnage insuffisant ou non renseigné'];
    }
    return ['ok'=>true];
}

function join_check(array $room, array $me, array $members, ?array $slotRoles = null): array
{
    $eligibility = room_admission($room, $me, $members);
    if (!$eligibility['ok']) return $eligibility;
    $counts = slot_counts($members);
    $phase = room_phase($room);
    $slotRoles ??= room_slot_roles($room);
    $occupied = occupied_positions($members) + ($room['holds'] ?? room_holds((int)$room['id']));
    $roles = aion_character_roles($me);
    $pos = best_free_slot($slotRoles, $occupied, $roles);
    $reserveOpen = $phase === 'open' && $counts['reserve'] < (int) $room['reserve_capacity'];
    if ($pos !== null) {
        return ['ok' => true, 'slot' => 'main', 'position' => $pos, 'roles' => $roles, 'late' => $phase === 'late', 'can_reserve' => $reserveOpen,
            'label' => $phase === 'late' ? 'Prendre la place libre' : 'Rejoindre le groupe'];
    }
    $why = count($occupied) < count($slotRoles)
        ? 'Aucune place compatible avec tes rôles (' . (implode(', ', $roles) ?: 'non renseignés') . ').'
        : 'Le groupe est complet.';
    if ($reserveOpen) {
        return ['ok' => true, 'slot' => 'reserve', 'position' => null, 'roles' => $roles, 'late' => false, 'label' => 'Rejoindre la réserve',
            'note' => $why . " Le responsable de la salle pourra t’intégrer au groupe."];
    }
    return ['ok' => false, 'diagnostic'=>'Aucune place disponible', 'reason' => $phase === 'open'
        ? $why . ' La réserve est complète.'
        : $why . " Une place se libère si quelqu'un part."];
}

function log_room(PDO $pdo, int $roomId, string $msg): void
{
    q('INSERT INTO room_log (room_id, ts, message) VALUES (?, ?, ?)', [$roomId, time(), $msg]);
    q('UPDATE rooms SET version = version + 1 WHERE id = ?', [$roomId]);
    $room = q("SELECT slug,kind FROM rooms WHERE id=? AND kind IN ('donjon','raid')", [$roomId])->fetch();
    if ($room) bot_dungeon_queue((string) $room['slug'], $room['kind'] === 'raid' ? 'raid' : 'dungeon');
}

/** Charge la salle à l'intérieur d'une transaction et vérifie les droits. */
function locked_room(string $slug, ?array $me = null, bool $manage = false, bool $mustBeActive = true): array
{
    $room = room_by_slug($slug);
    if (!$room || !room_visible($room, $me)) throw new RoomError('Salle introuvable.');
    if ($mustBeActive && $room['status'] !== 'active') throw new RoomError('Cette salle est fermée.');
    if ($manage && (!$me || !can_manage_room($room, $me))) throw new RoomError('Tu n’as pas l’autorisation de gérer cette salle.');
    return $room;
}

function room_raid_leader(array $room): int
{
    if (!room_is_raid($room)) return 0;
    return (int) q("SELECT l.member_id FROM room_troop_leaders l JOIN room_members rm ON rm.room_id=l.room_id AND rm.member_id=l.member_id WHERE l.room_id=? AND rm.slot='main' AND rm.position >= 0 AND rm.position < ?", [$room['id'],$room['capacity']])->fetchColumn();
}

function room_set_raid_leader(string $slug, int $memberId, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $memberId, $me) {
        $room = locked_room($slug, $me);
        if ((int)$room['leader_id'] !== (int)$me['id']) throw new RoomError('Seul le chef de salle peut désigner le Raid Leader.');
        if (!room_is_raid($room)) throw new RoomError('Cette salle ne permet pas de désigner un Raid Leader.');
        if ($memberId === 0) {
            q('DELETE FROM room_troop_leaders WHERE room_id=?', [$room['id']]);
            $msg = 'Raid Leader retiré de la salle';
        } else {
            $member = q("SELECT m.pseudo FROM room_members rm JOIN members m ON m.id=rm.member_id WHERE rm.room_id=? AND rm.member_id=? AND rm.slot='main' AND rm.position >= 0 AND rm.position < ?", [$room['id'],$memberId,$room['capacity']])->fetch();
            if (!$member) throw new RoomError('Ce joueur ne fait pas partie du groupe principal.');
            q('INSERT INTO room_troop_leaders(room_id,troop,member_id) VALUES(?,1,?) ON CONFLICT(room_id) DO UPDATE SET member_id=excluded.member_id', [$room['id'],$memberId]);
            $msg = $member['pseudo'].' devient Raid Leader de la salle';
        }
        log_room($pdo,(int)$room['id'],$msg.'.');
        return $msg.'.';
    });
}

function room_dungeon_groups(array $dungeon): int
{
    $settings = json_decode($dungeon['settings'], true) ?: [];
    return max(1,min(8,(int)($settings['group_count']??1)));
}

function room_dungeon_selection(array $v): array
{
    if ($v['dungeon_source']==='catalogue') {
        $d=q("SELECT d.*, o.value AS instance_label FROM dungeon_catalog d JOIN options o ON o.id=d.instance_id AND o.list='instance' AND o.active=1 WHERE d.id=? AND d.enabled=1 AND d.upcoming=0",[$v['dungeon_id']])->fetch();
        if (!$d) throw new RoomError('Choisis un donjon disponible.');
        $modes=room_raid_modes($d); $mode=$v['dungeon_mode'];
        if (($modes && !isset($modes[$mode])) || (!$modes && $mode!=='')) throw new RoomError('Choisis une difficulté valide.');
        return ['capacity'=>room_dungeon_groups($d)*5,'dungeon_id'=>(int)$d['id'],'dungeon_name'=>$d['name'],'dungeon_instance'=>$d['instance_label'],'dungeon_difficulty'=>$modes[$mode]??null,'dungeon_difficulty_id'=>$mode?:null];
    }
    $instance = q("SELECT value FROM options WHERE list='instance' AND active=1 AND id=?",[$v['dungeon_instance_id']])->fetchColumn();
    if (!$instance) throw new RoomError('Choisis une instance valide.');
    if ($v['dungeon_name']==='' || !$v['dungeon_groups']) throw new RoomError('Indique le nom du donjon et le nombre de groupes.');
    return ['capacity'=>$v['dungeon_groups']*5,'dungeon_id'=>null,'dungeon_name'=>$v['dungeon_name'],'dungeon_instance'=>$instance,'dungeon_difficulty'=>$v['dungeon_free_mode']?:null,'dungeon_difficulty_id'=>null];
}

function room_group_roles(): array
{
    return ['Tank', 'Soin', 'Support', 'DPS', 'DPS'];
}

function room_default_slot_role(array $data, int $position): ?string
{
    if (($data['kind'] ?? '') === 'abyss') {
        $role = $data['abyss_roles'][$position] ?? null;
        return is_string($role) && in_array($role, opts('role'), true) ? $role : null;
    }
    return (room_is_raid($data) || !empty($data['dungeon_name'])) ? room_group_roles()[$position % 5] : null;
}

function room_abyss_activity_selection(array $ids): array
{
    $selected = [];
    foreach ($ids as $id) {
        if ((!is_int($id) && !is_string($id)) || !ctype_digit((string)$id) || (int)$id <= 0) {
            throw new RoomError('Activité Abysses invalide.');
        }
        $id = (int)$id;
        if (isset($selected[$id])) continue;
        $activity = q('SELECT id, name FROM abyss_activities WHERE id=? AND active=1', [$id])->fetch();
        if (!$activity) throw new RoomError('Une activité Abysses est indisponible.');
        $selected[$id] = $activity;
    }
    if (!$selected) throw new RoomError('Choisis au moins une activité Abysses.');
    return array_values($selected);
}

function room_create(array $data, array $me, bool $joinSelf, int $cid=0, ?callable $guard=null): string
{
    if (($data['kind'] ?? '') === 'abyss') {
        $data['capacity'] = 20;
        $data['reserve_capacity'] = 0;
        $data['raid_id'] = $data['difficulty_id'] = $data['min_gs'] = null;
        $data['allow_cleared'] = 1;
        $data['join_until'] = null;
    }
    $slug = bin2hex(random_bytes(4));
    tx(function (PDO $pdo) use ($data, $me, $slug, $guard) {
    if ($guard) $guard();
    $actor = member_by_id((int)$me['id']);
    if (!$actor || !can_create_room($actor)) throw new RoomError('Création de salle interdite.');
    room_validate_raid($data);
    $minimum = $data['min_cp'] ?? room_catalog_min_cp($data);
    $data['min_cp'] = $minimum ?: null;
    $data['capacity'] = room_raid_capacity($data);
    $activities = ($data['kind'] === 'abyss') ? room_abyss_activity_selection($data['abyss_activities'] ?? []) : [];
    $now = time();
    q('INSERT INTO rooms (slug, kind, title, etape, objectif, leader_id, capacity, reserve_capacity, starts_at,
                          join_opened_at, join_until, min_gs, min_cp, allow_cleared, notes, created_at, raid_id, difficulty_id)
       VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)', [
        $slug, $data['kind'], $data['title'], $data['etape'], $data['objectif'], (int) $me['id'], $data['capacity'], $data['reserve_capacity'],
        $data['starts_at'], $now, $data['join_until'] ?? $now, $data['min_gs'], $data['min_cp'], $data['allow_cleared'], $data['notes'], $now, $data['raid_id'], $data['difficulty_id'],
    ]);
    $id = (int) db()->lastInsertId();
    foreach ($activities as $activity) {
        q('INSERT INTO room_abyss_activities (room_id, activity_id, activity_name) VALUES (?,?,?)', [$id, $activity['id'], $activity['name']]);
    }
    if ($data['kind'] === 'donjon' && isset($data['dungeon_name'])) {
        q('UPDATE rooms SET dungeon_id=?, dungeon_name=?, dungeon_instance=?, dungeon_difficulty=?, dungeon_difficulty_id=? WHERE id=?',[$data['dungeon_id'],$data['dungeon_name'],$data['dungeon_instance'],$data['dungeon_difficulty'],$data['dungeon_difficulty_id'],$id]);
    }
    for ($i = 0; $i < (int) $data['capacity']; $i++) {
        q('INSERT INTO room_slots (room_id, position, role) VALUES (?, ?, ?)', [$id, $i, room_default_slot_role($data,$i)]);
    }
    log_room($pdo, $id, $me['pseudo'] . ' a créé la salle.');
    });
    if ($joinSelf) {
        try {
            room_join($slug, $me, false, $cid);
        } catch (RoomError $e) {
            flash('warn', 'Salle créée, mais tu n\'as pas pu la rejoindre : ' . $e->getMessage());
        }
    }
    return $slug;
}

/**
 * Modifie les réglages d'une salle sans retirer personne. Moins de places : les titulaires des places supprimées
 * sont replacés sur des places libres (de leur rôle si possible). Plus de places : la réserve monte.
 */
function room_update(string $slug, array $data, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $data, $me) {
        $room = locked_room($slug, $me, true);
        if ($room['kind'] === 'abyss') {
            if (($data['kind'] ?? '') !== 'abyss') throw new RoomError('Le type de salle ne peut pas être modifié.');
            $activities = room_abyss_activity_selection($data['abyss_activities'] ?? []);
            $counts = slot_counts(room_members_of([(int)$room['id']])[(int)$room['id']]);
            $reserve = (int)$data['reserve_capacity'];
            if ($reserve < $counts['reserve'] || $reserve > 30) throw new RoomError('Nombre de places en réserve invalide.');
            room_clear_holds((int)$room['id'], (int)$room['capacity']);
            q('UPDATE rooms SET title=?, starts_at=?, reserve_capacity=?, notes=? WHERE id=?', [$data['title'], $data['starts_at'], $reserve, $data['notes'], $room['id']]);
            q('DELETE FROM room_abyss_activities WHERE room_id=?', [$room['id']]);
            foreach ($activities as $activity) {
                q('INSERT INTO room_abyss_activities (room_id, activity_id, activity_name) VALUES (?,?,?)', [$room['id'], $activity['id'], $activity['name']]);
            }
            log_room($pdo, (int)$room['id'], 'Paramètres Abysses modifiés par ' . $me['pseudo'] . '.');
            return 'Salle modifiée.';
        }
        if (($data['kind'] ?? '') === 'abyss') throw new RoomError('Le type de salle ne peut pas être modifié vers Abysses.');
        $members = room_members_of([(int) $room['id']])[(int) $room['id']];
        $counts = slot_counts($members);
        room_validate_raid($data);
        $linkChanged=(int)($room['raid_id']??0)!==(int)($data['raid_id']??0) || (string)($room['difficulty_id']??'')!==(string)($data['difficulty_id']??'') || $room['kind']!==$data['kind'];
        if ($linkChanged) foreach($members as $m) if($reason=room_raid_eligibility($data,(int)$m['id'],(int)$m['character_id'])) throw new RoomError($m['pseudo'].' : '.$reason);
        $cap = room_raid_capacity($data, $room);
        if (!room_is_raid($data)) q('DELETE FROM room_troop_leaders WHERE room_id=?',[$room['id']]);
        $res = (int) $data['reserve_capacity'];
        if ($cap < $counts['main']) {
            throw new RoomError('Le groupe compte ' . plural($counts['main'], 'joueur') . ' : il faut au moins ' . plural($counts['main'], 'place') . ". Passe d'abord des joueurs en réserve.");
        }
        if ($res < $counts['reserve']) {
            throw new RoomError('La réserve compte ' . plural($counts['reserve'], 'joueur') . ' : il faut au moins ' . plural($counts['reserve'], 'place') . ' en réserve.');
        }

        // Ce qui change, pour le journal
        $changes = [];
        if ($linkChanged) $changes[] = "raid ou difficulté modifié";
        if ($data['kind'] !== ($room['kind'] ?? 'raid')) $changes[] = $data['kind'] === 'donjon' ? 'devient un donjon' : 'devient un raid';
        if ($data['title'] !== $room['title']) $changes[] = 'nom « ' . $data['title'] . ' »';
        if ($data['etape'] !== $room['etape']) $changes[] = 'étape ' . ($data['etape'] ?? '—');
        if ($data['objectif'] !== $room['objectif']) $changes[] = 'objectif ' . ($data['objectif'] ?? '—');
        if ($data['starts_at'] !== ($room['starts_at'] === null ? null : (int) $room['starts_at'])) {
            $changes[] = $data['starts_at'] ? 'départ ' . fmt_when($data['starts_at']) : 'sans heure de départ';
        }
        if ($data['join_until'] !== null && $data['kind'] === 'raid') $changes[] = "inscriptions jusqu'à " . fmt_when($data['join_until']);
        if ($cap !== (int) $room['capacity']) $changes[] = "places {$room['capacity']} → $cap";
        if ($res !== (int) $room['reserve_capacity']) $changes[] = "réserve {$room['reserve_capacity']} → $res";
        if ($data['min_gs'] !== ($room['min_gs'] === null ? null : (int) $room['min_gs'])) {
            $changes[] = $data['min_gs'] ? 'GS minimum ' . fmt_gs($data['min_gs']) : 'sans GS minimum';
        }
        if ($data['min_cp'] !== ($room['min_cp'] === null ? null : (int) $room['min_cp'])) {
            $changes[] = $data['min_cp'] ? 'CP minimum ' . fmt_cp($data['min_cp']) : 'sans CP minimum';
        }
        if ((int) $data['allow_cleared'] !== (int) $room['allow_cleared']) {
            $changes[] = $data['allow_cleared'] ? 'joueurs déjà clear acceptés' : 'joueurs déjà clear refusés';
        }
        if ($data['notes'] !== $room['notes']) $changes[] = 'notes';
        $dungeonFields = ['dungeon_id','dungeon_name','dungeon_instance','dungeon_difficulty','dungeon_difficulty_id'];
        $dungeonValues = [];
        foreach ($dungeonFields as $field) {
            $dungeonValues[] = room_is_raid($data) ? null : ($data[$field] ?? null);
        }
        foreach ($dungeonFields as $i => $field) {
            if ((string)($room[$field] ?? '') !== (string)($dungeonValues[$i] ?? '')) {
                $changes[] = 'configuration du donjon';
                break;
            }
        }
        if (!$changes) return 'Rien à changer.';
        room_clear_holds((int)$room['id'], $cap);

        q('UPDATE rooms SET kind = ?, title = ?, etape = ?, objectif = ?, starts_at = ?, capacity = ?, reserve_capacity = ?,
                            min_gs = ?, min_cp = ?, allow_cleared = ?, notes = ?, raid_id=?, difficulty_id=? WHERE id = ?',
            [$data['kind'], $data['title'], $data['etape'], $data['objectif'], $data['starts_at'], $cap, $res,
             $data['min_gs'], $data['min_cp'], $data['allow_cleared'], $data['notes'], $data['raid_id'], $data['difficulty_id'], $room['id']]);
        q('UPDATE rooms SET dungeon_id=?, dungeon_name=?, dungeon_instance=?, dungeon_difficulty=?, dungeon_difficulty_id=? WHERE id=?', [...$dungeonValues, $room['id']]);
        if ($data['join_until'] !== null) {
            q('UPDATE rooms SET join_opened_at = ?, join_until = ? WHERE id = ?', [time(), $data['join_until'], $room['id']]);
        }

        // Places du groupe
        $old = (int) $room['capacity'];
        for ($i = $old; $i < $cap; $i++) {
            q('INSERT OR IGNORE INTO room_slots (room_id, position, role) VALUES (?, ?, ?)', [$room['id'], $i, room_default_slot_role($data,$i)]);
        }
        if ($cap < $old) {
            $slotRoles = array_slice(room_slot_roles($room), 0, $cap, true);
            $occupied = room_holds((int)$room['id']);
            if ($counts['main'] + count($occupied) > $cap) throw new RoomError('Libère des places réservées avant de réduire le groupe.');
            $moving = [];
            foreach ($members as $m) {
                if ($m['slot'] !== 'main') continue;
                if ((int) $m['position'] < $cap) $occupied[(int) $m['position']] = $m;
                else $moving[] = $m;
            }
            foreach ($moving as $m) {
                q('UPDATE room_members SET position = NULL WHERE room_id = ? AND member_id = ?', [$room['id'], $m['id']]);
            }
            foreach ($moving as $m) {
                if (room_raid_eligibility($room,(int)$m['id'],(int)$m['character_id'])) continue;
                $pos = best_free_slot($slotRoles, $occupied, $m['roles']);
                if ($pos === null) { // aucune place de son rôle : n'importe quelle place libre (il y en a, $cap >= titulaires)
                    for ($pos = 0; isset($occupied[$pos]); $pos++);
                }
                q('UPDATE room_members SET position = ? WHERE room_id = ? AND member_id = ?', [$pos, $room['id'], $m['id']]);
                $occupied[$pos] = $m;
            }
            q('DELETE FROM room_slots WHERE room_id = ? AND position >= ?', [$room['id'], $cap]);
        }

        log_room($pdo, (int) $room['id'], 'Salle modifiée par ' . $me['pseudo'] . ' : ' . implode(', ', $changes) . '.');
        $msg = 'Salle modifiée : ' . implode(', ', $changes) . '.';
        return $msg;
    });
}

/** $reserve = true : inscription volontaire en réserve, même s'il reste une place pour son rôle. */
function room_join(string $slug, array $me, bool $reserve = false, int $cid=0, ?int $position=null, ?callable $guard=null): string
{
    return tx(function (PDO $pdo) use ($slug, $me, $reserve, $cid, $position, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me);
        $me = selected_character(member_by_id((int) $me['id']),$cid) ?? throw new RoomError('Personnage invalide.');
        $members = room_members_of([(int) $room['id']])[(int) $room['id']];
        $slots = room_slot_roles($room);
        $room['holds'] = room_holds((int)$room['id']);
        $check = join_check($room, $me, $members, $slots);
        if (!$check['ok']) throw new RoomError($check['reason'], diagnosticReason:$check['diagnostic'] ?? 'Conditions d’inscription non remplies');

        if ($position !== null) {
            if ($reserve || $check['slot'] !== 'main' || !array_key_exists($position, $slots)
                || isset($room['holds'][$position]) || isset(occupied_positions($members)[$position]) || room_slot_priority($slots[$position], $check['roles']) === null) {
                throw new RoomError('Cet emplacement n’est plus disponible pour ce personnage.', diagnosticReason:'Place indisponible');
            }
            $check['position'] = $position;
        }

        foreach ($room['holds'] as $hold) {
            if (($hold['member'] ?? null) === (int)$me['id']) room_hold_drop($hold, 'Inscription effectuée autrement.');
        }
        if ($reserve) {
            if ($check['slot'] === 'main' && empty($check['can_reserve'])) {
                throw new RoomError(room_phase($room) === 'open' ? 'La réserve est complète.' : "La réserve n'accepte plus d'inscriptions : le délai est passé.");
            }
            q("INSERT INTO room_members (room_id, member_id, slot, position, slot_since, late, voluntary, character_id) VALUES (?, ?, 'reserve', NULL, ?, 0, 1, ?)",
                [$room['id'], $me['id'], time(), $cid]);
            log_room($pdo, (int) $room['id'], $me['pseudo'] . " s'inscrit en réserve (volontaire).");
            journal_record_activity((int) $me['id'], 'inscription');
            return "Tu es inscrit en réserve. Le responsable de la salle pourra t’intégrer au groupe.";
        }

        q('INSERT INTO room_members (room_id, member_id, slot, position, slot_since, late, character_id) VALUES (?,?,?,?,?,?,?)',
            [$room['id'], $me['id'], $check['slot'], $check['position'], time(), $check['late'] ? 1 : 0, $cid]);
        $what = $check['slot'] === 'reserve' ? 'la réserve' : ($check['late'] ? 'le groupe en remplacement' : 'le groupe');
        log_room($pdo, (int) $room['id'], $me['pseudo'] . ' a rejoint ' . $what . '.');
        journal_record_activity((int) $me['id'], 'inscription');
        return 'Tu as rejoint ' . $what . '.' . ($check['slot'] === 'reserve' && !empty($check['note']) ? ' ' . $check['note'] : '');
    });
}

/** Le joueur choisit de rester en réserve : il laisse sa place du groupe, ou arrête de monter automatiquement. */
function room_standby(string $slug, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $me) {
        $room = locked_room($slug, $me);
        $members = room_members_of([(int) $room['id']])[(int) $room['id']];
        $row = null;
        foreach ($members as $m) {
            if ((int) $m['id'] === (int) $me['id']) $row = $m;
        }
        if (!$row) throw new RoomError("Tu n'es pas dans cette salle.");
        if ($row['slot'] === 'reserve') {
            if ((int) $row['voluntary']) return 'Tu es déjà en réserve volontaire.';
            q('UPDATE room_members SET voluntary = 1 WHERE room_id = ? AND member_id = ?', [$room['id'], $me['id']]);
            log_room($pdo, (int) $room['id'], $row['pseudo'] . ' reste en réserve (volontaire).');
            return "C'est noté : tu restes en réserve et tu ne monteras pas automatiquement.";
        }
        if (slot_counts($members)['reserve'] >= (int) $room['reserve_capacity']) {
            throw new RoomError('La réserve est complète : tu ne peux pas y passer.');
        }
        q("UPDATE room_members SET slot = 'reserve', position = NULL, slot_since = ?, late = 0, voluntary = 1 WHERE room_id = ? AND member_id = ?",
            [time(), $room['id'], $me['id']]);
        log_room($pdo, (int) $room['id'], $row['pseudo'] . ' laisse sa place et passe en réserve (volontaire).');
        bot_status_changed($room, (int)$me['id'], 'main');
        $msg = 'Tu passes en réserve et ta place est libérée.';
        return $msg;
    });
}

/** Un réserviste reste sur le banc jusqu’à une action du responsable. */
function room_step_up(string $slug, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $me) {
        $room = locked_room($slug, $me);
        $row = q('SELECT rm.*, m.pseudo FROM room_members rm JOIN members m ON m.id = rm.member_id
                  WHERE rm.room_id = ? AND rm.member_id = ?', [$room['id'], $me['id']])->fetch();
        if (!$row) throw new RoomError("Tu n'es pas dans cette salle.");
        if ($row['slot'] === 'main') return 'Tu es déjà dans le groupe.';
        return "Tu restes en réserve : le responsable de la salle peut t’intégrer au groupe.";
    });
}

/** Départ volontaire ($memberId = soi) ou retrait par le chef/un officier. */
function room_leave(string $slug, int $memberId, array $me, ?callable $guard=null): string
{
    return tx(function (PDO $pdo) use ($slug, $memberId, $me, $guard) {
        if ($guard) $guard();
        $self = $memberId === (int) $me['id'];
        $room = locked_room($slug, $me, !$self);
        if ($self && q('SELECT 1 FROM roster_raid_presence WHERE room_id=? AND member_id=?', [$room['id'],$memberId])->fetchColumn()) {
            throw new RoomError('Indique ton absence plutôt que de quitter le raid du roster.');
        }
        $row = q('SELECT rm.*, m.pseudo FROM room_members rm JOIN members m ON m.id = rm.member_id
                  WHERE rm.room_id = ? AND rm.member_id = ?', [$room['id'], $memberId])->fetch();
        if (!$row) throw new RoomError($self ? "Tu n'es pas dans cette salle." : "Ce joueur n'est pas dans la salle.");

        $presence = q('SELECT status FROM roster_raid_presence WHERE room_id=? AND member_id=?', [$room['id'],$memberId])->fetchColumn();
        if ($presence !== false && $presence !== 'absent') throw new RoomError('Le titulaire doit confirmer son absence avant de libérer sa place.');
        if ($presence !== false && room_raid_leader($room) === $memberId) throw new RoomError('Désigne un autre Raid Leader avant de libérer cette place.');
        // La réponse reste enregistrée indépendamment de l’inscription.
        q('DELETE FROM room_members WHERE room_id = ? AND member_id = ?', [$room['id'], $memberId]);
        log_room($pdo, (int) $room['id'], $self ? $row['pseudo'] . ' a quitté la salle.' : $row['pseudo'] . ' a été retiré par ' . $me['pseudo'] . '.');

        $msg = $self ? 'Tu as quitté la salle.' : $row['pseudo'] . ' a été retiré de la salle.';
        return $msg;
    });
}

/**
 * Fait monter les joueurs de la réserve, dans l'ordre d'arrivée, sur les places libres de leur rôle
 * (ou ouvertes à tous). Un joueur sans place pour son rôle reste en réserve, les suivants peuvent passer.
 * Tous les réservistes sont concernés lors de cette action explicite.
 */
function fill_from_reserve(PDO $pdo, array $room): array
{
    $promoted = [];
    $slotRoles = room_slot_roles($room);
    $members = room_members_of([(int) $room['id']])[(int) $room['id']];
    $occupied = occupied_positions($members) + room_holds((int)$room['id']);
    foreach ($members as $m) {
        if ($m['slot'] !== 'reserve') continue;
        if (room_raid_eligibility($room, (int) $m['id'], (int) $m['character_id'])) continue;
        $pos = best_free_slot($slotRoles, $occupied, $m['roles']);
        if ($pos === null) continue;
        q("UPDATE room_members SET slot = 'main', position = ?, slot_since = ?, late = ?, voluntary = 0 WHERE room_id = ? AND member_id = ?",
            [$pos, time(), room_phase($room) === 'late' ? 1 : 0, $room['id'], $m['id']]);
        $occupied[$pos] = $m;
        log_room($pdo, (int) $room['id'], $m['pseudo'] . ' monte de la réserve dans le groupe' . ($slotRoles[$pos] ? ' (place ' . $slotRoles[$pos] . ')' : '') . '.');
        bot_status_changed($room, (int)$m['id'], 'reserve');
        $promoted[] = $m['pseudo'];
    }
    return $promoted;
}

function room_integrate_reserves(string $slug, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $me) {
        $room = locked_room($slug, $me, true);
        $promoted = fill_from_reserve($pdo, $room);
        if (!$promoted) return 'Aucun réserviste compatible avec les places libres.';
        return 'Réservistes intégrés : ' . implode(', ', $promoted) . '.';
    });
}

/** Le chef déplace un joueur entre groupe et réserve (pas de promotion automatique : il choisit qui monte). */
function room_move(string $slug, int $memberId, string $to, array $me, ?callable $guard=null): string
{
    if (!in_array($to, ['main', 'reserve'], true)) throw new RoomError('Destination inconnue.');
    return tx(function (PDO $pdo) use ($slug, $memberId, $to, $me, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me, true);
        $members = room_members_of([(int) $room['id']])[(int) $room['id']];
        $counts = slot_counts($members);
        $row = null;
        foreach ($members as $m) {
            if ((int) $m['id'] === $memberId) $row = $m;
        }
        if (!$row) throw new RoomError("Ce joueur n'est pas dans la salle.");
        if ($row['slot'] === $to) return 'Rien à changer.';
        if ($to === 'reserve' && $counts['reserve'] >= (int) $room['reserve_capacity']) throw new RoomError('La réserve est complète.');
        $pos = null;
        if ($to === 'main') {
            if ($reason=room_raid_eligibility($room,$memberId,(int)$row['character_id'])) throw new RoomError($reason);
            $slotRoles = room_slot_roles($room);
            $occupied = occupied_positions($members) + room_holds((int)$room['id']);
            $pos = best_free_slot($slotRoles, $occupied, $row['roles']);
            if ($pos === null) {
                throw new RoomError(count($occupied) < count($slotRoles)
                    ? 'Aucune place compatible avec ses rôles (' . (implode(', ', $row['roles']) ?: 'non renseignés') . '). Glisse-le sur une place précise pour forcer.'
                    : "Le groupe est complet : passe d'abord quelqu'un en réserve.");
            }
        }

        q('UPDATE room_members SET slot = ?, position = ?, slot_since = ?, late = 0, voluntary = 0 WHERE room_id = ? AND member_id = ?', [$to, $pos, time(), $room['id'], $memberId]);
        bot_status_changed($room, $memberId, $row['slot']);
        $label = $to === 'main' ? 'passe dans le groupe' : 'passe en réserve';
        log_room($pdo, (int) $room['id'], $row['pseudo'] . ' ' . $label . ' (' . $me['pseudo'] . ').');
        return $row['pseudo'] . ' ' . $label . '.';
    });
}

/**
 * Le chef de salle place un joueur (du groupe ou de la réserve) sur une place précise.
 * Place occupée : les deux joueurs échangent (celui qui sort du groupe passe en tête de réserve).
 * Le rôle de la place n'est pas imposé ici : le chef peut forcer.
 */
function room_place(string $slug, int $memberId, int $position, array $me, ?callable $guard=null): string
{
    return tx(function (PDO $pdo) use ($slug, $memberId, $position, $me, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me, true);
        if ($position < 0 || $position >= (int) $room['capacity']) throw new RoomError('Place inconnue.');
        room_assert_unheld($room, $position);
        $members = room_members_of([(int) $room['id']])[(int) $room['id']];
        $row = null;
        foreach ($members as $m) {
            if ((int) $m['id'] === $memberId) $row = $m;
        }
        if (!$row) throw new RoomError("Ce joueur n'est pas dans la salle.");
        if ($reason=room_raid_eligibility($room,$memberId,(int)$row['character_id'])) throw new RoomError($reason);
        $occupied = occupied_positions($members);
        $from = $row['slot'] === 'main' ? (int) $row['position'] : null;
        if ($from === $position) return 'Rien à changer.';
        $other = $occupied[$position] ?? null;
        $n = $position + 1;

        // Libère la place d'origine pour respecter l'unicité des places pendant l'échange
        q('UPDATE room_members SET position = NULL WHERE room_id = ? AND member_id = ?', [$room['id'], $memberId]);
        if ($other && $from !== null) {
            q('UPDATE room_members SET position = ? WHERE room_id = ? AND member_id = ?', [$from, $room['id'], $other['id']]);
            $msg = "{$row['pseudo']} et {$other['pseudo']} échangent leurs places";
        } elseif ($other) {
            $first = (int) q("SELECT COALESCE(MIN(slot_since), ?) FROM room_members WHERE room_id = ? AND slot = 'reserve' AND member_id <> ?",
                [time(), $room['id'], $memberId])->fetchColumn();
            q("UPDATE room_members SET slot = 'reserve', position = NULL, slot_since = ?, late = 0, voluntary = 0 WHERE room_id = ? AND member_id = ?",
                [$first - 1, $room['id'], $other['id']]);
            $msg = "{$row['pseudo']} prend la place $n, {$other['pseudo']} passe en tête de réserve";
        } else {
            $msg = "{$row['pseudo']} passe en place $n";
        }
        q("UPDATE room_members SET position = ?, slot_since = CASE WHEN slot = 'main' THEN slot_since ELSE ? END,
                                  late = CASE WHEN slot = 'main' THEN late ELSE 0 END, slot = 'main', voluntary = 0
           WHERE room_id = ? AND member_id = ?", [$position, time(), $room['id'], $memberId]);

        $want = room_slot_roles($room)[$position];
        if (room_slot_priority($want, $row['roles']) === null) {
            $msg .= " (place $want, hors rôle)";
        }
        if ($from === null) {
            bot_status_changed($room, $memberId, 'reserve');
            if ($other) bot_status_changed($room, (int)$other['id'], 'main');
        }
        log_room($pdo, (int) $room['id'], $msg . ' (' . $me['pseudo'] . ').');
        return $msg . '.';
    });
}

/** Rôle recherché pour une place (null = ouverte à tous). */
function room_set_slot_role(string $slug, int $position, ?string $role, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $position, $role, $me) {
        $room = locked_room($slug, $me, true);
        if ($position < 0 || $position >= (int) $room['capacity']) throw new RoomError('Place inconnue.');
        room_assert_unheld($room, $position);
        if ($role !== null && !in_array($role, opts('role', null, true), true)) throw new RoomError('Rôle inconnu.');
        q('INSERT INTO room_slots (room_id, position, role) VALUES (?, ?, ?)
           ON CONFLICT(room_id, position) DO UPDATE SET role = excluded.role', [$room['id'], $position, $role]);
        $n = $position + 1;
        $msg = $role ? "Place $n : $role recherché" : "Place $n : ouverte à tous les rôles";
        log_room($pdo, (int) $room['id'], $msg . ' (' . $me['pseudo'] . ').');
        return $msg . '.';
    });
}

function room_extend(string $slug, int $minutes, array $me, ?callable $guard=null): string
{
    $minutes = max(5, min(1440, $minutes));
    return tx(function (PDO $pdo) use ($slug, $minutes, $me, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me, true);
        if (!room_is_raid($room)) throw new RoomError("Un donjon n'a pas de délai d'inscription.");
        $until = max(time(), (int) $room['join_until']) + $minutes * 60;
        q('UPDATE rooms SET join_until = ? WHERE id = ?', [$until, $room['id']]);
        log_room($pdo, (int) $room['id'], 'Inscriptions prolongées jusqu\'à ' . fmt_when($until) . ' par ' . $me['pseudo'] . '.');
        return 'Inscriptions ouvertes jusqu\'à ' . fmt_when($until) . '.';
    });
}

function room_close_join(string $slug, array $me, ?callable $guard=null): string
{
    return tx(function (PDO $pdo) use ($slug, $me, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me, true);
        if (!room_is_raid($room)) throw new RoomError("Un donjon n'a pas de délai d'inscription.");
        if (room_phase($room) !== 'open') throw new RoomError('Les inscriptions sont déjà closes.');
        q('UPDATE rooms SET join_until = ? WHERE id = ?', [time(), $room['id']]);
        log_room($pdo, (int) $room['id'], 'Inscriptions closes par ' . $me['pseudo'] . '.');
        return 'Inscriptions closes. La salle reste ouverte pour les remplacements.';
    });
}

/**
 * Finalisation (terminer ou annuler) : le créateur de la salle, son Raid Leader (qui doit encore occuper une place
 * du groupe principal), les gestionnaires de la salle, ainsi que tous les officiers, raid leads et admins.
 */
function can_finalize_room(array $room, array $me): bool
{
    if ($room['status'] !== 'active' || !member_has_full_access($me)) return false;
    // Officiers, raid leads et admins (via can_manage_room, qui garde la restriction des salles de roster), créateur et Raid Leader de la salle.
    if (can_manage_room($room, $me) || (int)$room['leader_id'] === (int)$me['id']) return true;
    return room_raid_leader($room) === (int)$me['id'];
}

function can_finish_raid(array $room, array $me): bool
{
    return room_is_raid($room) && can_finalize_room($room, $me);
}

function room_finish(string $slug, bool $cleared, array $me, array $participants = [], ?callable $guard=null): string
{
    return tx(function (PDO $pdo) use ($slug, $cleared, $me, $participants, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me);
        $raidRoom = room_is_raid($room);
        if (!can_finalize_room($room,$me)) throw new RoomError('Tu ne peux pas terminer cette salle.');
        $cleared = $cleared && $raidRoom;
        $count = 0;
        $released = 0;
        if ($cleared) {
            $raid = room_raid_catalog((int)($room['raid_id']??0));
            if (!$raid) throw new RoomError('Associe la salle à un raid du catalogue avant de valider.');
            $mode = (string)($room['difficulty_id']??'');
            $modes = room_raid_modes($raid);
            if ($modes ? !isset($modes[$mode]) : $mode !== '') throw new RoomError('La difficulté de cette salle est invalide.');
            $settings = json_decode($raid['settings'],true) ?: [];
            $eligible = [];
            foreach (room_members_of([(int)$room['id']])[(int)$room['id']] as $member) {
                if ($member['slot'] !== 'main') continue;
                $eligible[$member['id'].':'.$member['character_id']] = $member;
            }
            if (!$participants) throw new RoomError('Sélectionne au moins un participant.');
            foreach (array_unique($participants,SORT_REGULAR) as $key) {
                if (!is_string($key) || !isset($eligible[$key])) throw new RoomError('La composition a changé. Actualise la salle.');
                $m = $eligible[$key]; $id=(int)$m['id']; $cid=(int)$m['character_id']; $rid=(int)$raid['id'];
                if (!selected_character(member_by_id($id),$cid)) throw new RoomError('Un personnage est introuvable.');
                if (!empty($settings['clear_semaine'])) {
                    // Clears communs : un personnage déjà à sa limite (salle « clears acceptés ») ne fait pas monter le total.
                    $atLimit = raid_shared_clears($settings) && raid_clear_count($id,$cid,$rid,$mode,$settings) >= raid_clear_limit($settings,$mode);
                    if (!$atLimit && $mode !== '') q('INSERT INTO raid_difficulty_clears(member_id,character_id,raid_id,difficulty_id,clear_count) VALUES(?,?,?,?,1) ON CONFLICT(member_id,character_id,raid_id,difficulty_id) DO UPDATE SET clear_count=MIN(clear_count+1,?)',[$id,$cid,$rid,$mode,raid_clear_limit($settings,$mode)]);
                    elseif (!$atLimit) q("INSERT INTO raid_progress(member_id,character_id,raid_id,data,clear_semaine) VALUES(?,?,?,'{}',1) ON CONFLICT(member_id,character_id,raid_id) DO UPDATE SET clear_semaine=MIN(clear_semaine+1,?)",[$id,$cid,$rid,raid_clear_limit($settings,'')]);
                    $count++;
                    // Limite atteinte : le personnage quitte ses autres groupes du même contenu cette semaine.
                    $released += raid_release_cleared($pdo,$id,$cid,$rid,$mode,$settings,(int)$room['id']);
                }
            }
        }
        room_clear_holds((int)$room['id']);
        q("UPDATE rooms SET status='done', outcome=?, closed_at=? WHERE id=?",[$cleared?'clear':'no_clear',time(),$room['id']]);
        $msg = $cleared ? 'Clear réussi — '.$count.' personnage(s) validé(s) pour le reset en cours.' : 'Salle terminée sans clear.';
        log_room($pdo,(int)$room['id'],$msg.' ('.$me['pseudo'].').');
        if ($released) $msg .= ' '.$released.' inscription(s) retirée(s) des autres salles de ce contenu cette semaine.';
        return $msg;
    });
}

/** Supprime une salle et ses données dépendantes, sans modifier la progression. */
function room_delete(string $slug, array $me): string
{
    return tx(function (PDO $pdo) use ($slug, $me) {
        $me = member_by_id((int)$me['id']);
        if (!$me || !site_has_permission($me, 'delete_rooms')) throw new RoomError('Suppression de salle interdite.');
        $room = locked_room($slug, $me, false, false);
        room_clear_holds((int)$room['id']);
        q('DELETE FROM rooms WHERE id = ?', [(int) $room['id']]);
        if ($room['kind']==='donjon') bot_dungeon_queue($slug);
        if ($room['kind']==='raid') bot_dungeon_queue($slug,'raid');
        return 'Salle supprimée définitivement.';
    });
}

function room_cancel(string $slug, array $me, ?callable $guard=null): string
{
    return tx(function (PDO $pdo) use ($slug, $me, $guard) {
        if ($guard) $guard();
        $room = locked_room($slug, $me);
        if (!can_finalize_room($room, $me)) throw new RoomError('Tu ne peux pas annuler cette salle.');
        room_clear_holds((int)$room['id']);
        q("UPDATE rooms SET status = 'cancelled', closed_at = ? WHERE id = ?", [time(), $room['id']]);
        log_room($pdo, (int) $room['id'], 'Salle annulée par ' . $me['pseudo'] . '.');
        return 'Salle annulée.';
    });
}

/** Salles actives + terminées depuis 3 jours, avec leurs membres. */
function rooms_for_index(): array
{
    $rooms = q("SELECT r.*, m.pseudo AS leader_pseudo FROM rooms r LEFT JOIN members m ON m.id = r.leader_id
                WHERE r.status = 'active' OR r.closed_at > ?
                ORDER BY r.status <> 'active', COALESCE(r.starts_at, r.join_until), r.id", [time() - max(1, (int) (cfg('recent_rooms_days') ?? 3)) * 86400])->fetchAll();
    $rooms = array_values(array_filter($rooms, fn($r) => room_visible($r, current_member())));
    $ids = array_map(fn($r) => (int) $r['id'], $rooms);
    $members = room_members_of($ids);
    $holds = $ids ? room_all_holds() : [];
    $slots = [];
    if ($ids) {
        $in = implode(',', array_fill(0, count($ids), '?'));
        foreach (q("SELECT room_id, position, role FROM room_slots WHERE room_id IN ($in)", $ids)->fetchAll() as $s) {
            $slots[(int) $s['room_id']][(int) $s['position']] = $s['role'] ?: null;
        }
    }
    foreach ($rooms as &$r) {
        $r['members'] = $members[(int) $r['id']];
        $r['holds'] = $holds[(int)$r['id']] ?? [];
        $roles = array_fill(0, (int) $r['capacity'], null);
        foreach ($slots[(int) $r['id']] ?? [] as $pos => $role) {
            if ($pos < count($roles)) $roles[$pos] = $role;
        }
        $r['slot_roles'] = $roles;
    }
    return $rooms;
}

/** Date d'une salle passée : son départ, sinon sa fermeture. */
function room_date(array $room): int
{
    return (int) ($room['starts_at'] ?: ($room['closed_at'] ?: $room['created_at']));
}

/** Salles terminées ou annulées des « history_days » derniers jours, les plus récentes d'abord, avec leurs joueurs. */
function rooms_history(): array
{
    $rooms = q("SELECT r.*, m.pseudo AS leader_pseudo FROM rooms r LEFT JOIN members m ON m.id = r.leader_id
                WHERE r.status <> 'active' AND COALESCE(r.closed_at, r.created_at) > ?",
        [time() - max(1, (int) (cfg('history_days') ?? 30)) * 86400])->fetchAll();
    $rooms = array_values(array_filter($rooms, fn($r) => room_visible($r, current_member())));
    $members = room_members_of(array_map(fn($r) => (int) $r['id'], $rooms));
    foreach ($rooms as &$r) $r['members'] = $members[(int) $r['id']];
    unset($r);
    usort($rooms, fn($a, $b) => [room_date($b), (int) $b['id']] <=> [room_date($a), (int) $a['id']]);
    return $rooms;
}

/** Signature de la liste : change dès qu'une salle bouge (sert au rafraîchissement live). */
function rooms_signature(): string
{
    $rows = q("SELECT id, version, status FROM rooms WHERE status = 'active' OR closed_at > ? ORDER BY id", [time() - 3 * 86400])->fetchAll();
    $rows = array_values(array_filter($rows, fn($r) => room_visible($r, current_member())));
    return substr(hash('sha256', json_encode($rows)), 0, 16);
}

function room_log_entries(int $roomId, int $limit = 20): array
{
    return q('SELECT * FROM room_log WHERE room_id = ? ORDER BY id DESC LIMIT ' . (int) $limit, [$roomId])->fetchAll();
}

function role_counts(array $members): array
{
    $c = array_fill_keys(opts('role'), 0);
    foreach ($members as $m) {
        if ($m['slot'] === 'main' && $m['role']) $c[$m['role']] = ($c[$m['role']] ?? 0) + 1;
    }
    return $c;
}

function avg_cp(array $members): ?int
{
    $scores = array_filter(array_map(fn($m) => $m['slot'] === 'main' ? ($m['cp'] ?? null) : null, $members), fn($score) => $score !== null);
    return $scores ? (int) round(array_sum($scores) / count($scores)) : null;
}

function room_change_character(string $slug,array $me,int $cid): string {
 return tx(function() use($slug,$me,$cid){
  $room=locked_room($slug, $me); $c=selected_character($me,$cid)??throw new RoomError('Personnage invalide.');
  if($room['starts_at'] && (int)$room['starts_at']<=time()) throw new RoomError('Le départ est passé.');
  $members=room_members_of([(int)$room['id']])[(int)$room['id']]; $mine=null;
  foreach($members as $m) if((int)$m['id']===(int)$me['id']) $mine=$m;
  if(!$mine) throw new RoomError('Tu ne participes pas à cette salle.');
  if($reason=room_raid_eligibility($room,(int)$me['id'],$cid)) throw new RoomError($reason);
  if ($reason = room_character_score_error($room, $c)) throw new RoomError($reason);
  if ($mine['slot'] === 'main') {
      $want = room_slot_roles($room)[(int) $mine['position']] ?? null;
      if (room_slot_priority($want, aion_character_roles($c)) === null) throw new RoomError('Ce personnage ne correspond pas au rôle de ta place.');
  }
  q('UPDATE room_members SET character_id=? WHERE room_id=? AND member_id=?',[$cid,$room['id'],$me['id']]);
  log_room(db(),(int)$room['id'],$me['pseudo'].' joue désormais '.$c['character_name'].'.');
  return 'Personnage modifié.';
 });
}

/** Réponse personnelle au raid : ne modifie ni la place ni le roster permanent. */
function room_set_presence(string $slug, array $me, mixed $status, ?callable $guard = null): string
{
    if (!in_array($status, ['present','uncertain','absent'], true)) throw new RoomError('Statut de présence invalide.');
    return tx(function () use ($slug, $me, $status, $guard) {
        if ($guard !== null) $guard();
        $actor = member_by_id((int)$me['id']);
        if (!$actor) throw new RoomError('Accès refusé.');
        $room = locked_room($slug, $actor);
        $id = (int)$room['id'];
        $uid = (int)$actor['id'];
        if (!room_roster_link($room) || !q('SELECT 1 FROM roster_raid_presence p JOIN room_members m ON m.room_id=p.room_id AND m.member_id=p.member_id WHERE p.room_id=? AND p.member_id=?', [$id,$uid])->fetchColumn()) {
            throw new RoomError('Tu ne peux pas confirmer ta présence dans cette salle.');
        }
        q('UPDATE roster_raid_presence SET status=?, responded_at=? WHERE room_id=? AND member_id=?', [$status,time(),$id,$uid]);
        // Rafraîchissement local, sans publication Discord.
        q('UPDATE rooms SET version=version+1 WHERE id=?', [$id]);
        return 'Ta présence a été enregistrée.';
    });
}

/** Ouvre ou ferme le recrutement sans modifier la composition ni les présences. */
function room_set_roster_visibility(string $slug, array $me, mixed $visibility): string
{
    if (!in_array($visibility, ['private', 'recruitment'], true)) throw new RoomError('Visibilité invalide.');
    return tx(function (PDO $pdo) use ($slug, $me, $visibility) {
        $actor = member_by_id((int)$me['id']);
        if (!$actor) throw new RoomError('Accès refusé.');
        $room = locked_room($slug, $actor, true);
        $link = room_roster_link($room);
        if (!$link || $link['roster_id'] === null) throw new RoomError('Roster indisponible.');
        if ($link['visibility'] === $visibility) return 'Visibilité inchangée.';
        if ($visibility === 'private') room_clear_holds((int)$room['id']);
        q('UPDATE roster_raids SET visibility=? WHERE room_id=?', [$visibility, $room['id']]);
        $message = $visibility === 'recruitment' ? 'Recrutement public ouvert' : 'Recrutement fermé : salle privée';
        log_room($pdo, (int)$room['id'], $message . ' par ' . $actor['pseudo'] . '.');
        return $message . '.';
    });
}
