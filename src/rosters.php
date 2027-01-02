<?php
/** Les droits de gestion sont attachés au compte, pas au personnage. */
function roster_manage(array $me, array $r): bool {
    return site_has_permission($me, 'manage_all_rosters') || (site_has_permission($me, 'manage_own_rosters') && (int)$r['leader_id'] === (int)$me['id']);
}
function roster_list(array $me): array {
    if (site_has_permission($me, 'manage_all_rosters')) return q('SELECT * FROM rosters ORDER BY name COLLATE NOCASE,id')->fetchAll();
    return q('SELECT * FROM rosters r WHERE r.leader_id=? OR EXISTS (SELECT 1 FROM roster_members m WHERE m.roster_id=r.id AND m.member_id=?) ORDER BY name COLLATE NOCASE,id', [(int)$me['id'],(int)$me['id']])->fetchAll();
}
function roster_character_key(mixed $key): array
{
    if (!is_string($key) || !preg_match('/^([1-9][0-9]*):(0|[1-9][0-9]*)$/D', $key, $parts)
        || (string)(int)$parts[1] !== $parts[1] || (string)(int)$parts[2] !== $parts[2]) {
        throw new DomainException('Sélection de personnage invalide.');
    }
    return [(int)$parts[1], (int)$parts[2]];
}

/** Relire la classe du personnage sélectionné, sans faire confiance au rôle envoyé par le navigateur. */
function roster_character_roles(int $account, int $cid): array
{
    $member = member_by_id($account);
    $character = $member ? selected_character($member, $cid) : null;
    if (!$character) throw new DomainException('Personnage introuvable.');
    return aion_character_roles($character);
}

function roster_check_slot(int $id, int $position, array $roles): void
{
    $want = q('SELECT role FROM roster_slots WHERE roster_id=? AND position=?', [$id, $position])->fetchColumn();
    if ($want === false) throw new DomainException('Emplacement introuvable.');
    if (room_slot_priority($want === '' ? null : $want, $roles) === null) {
        throw new DomainException("La place $position demande le rôle $want. Choisis un personnage compatible ou change le rôle de la place libre.");
    }
}

/** Cinq places au maximum. Comparer les répartitions complètes pour ne pas bloquer un monorôle. */
function roster_bulk_positions(array $slots, array $characters): array
{
    // À priorité égale, réserver les places définies aux personnages ayant le moins de choix.
    uasort($characters, static fn($a, $b) => count($a['roles']) <=> count($b['roles']));
    $best = null;
    $bestScore = null;
    $origin = array_key_first($slots);
    $search = static function (array $available, array $positions, int $typed, int $primary, int $cost)
        use (&$search, &$best, &$bestScore, $characters, $origin): void {
        if (count($positions) === count($characters)) {
            $score = [$typed, $primary, -$cost, (int) in_array($origin, $positions, true)];
            if ($bestScore === null || $score > $bestScore) {
                $bestScore = $score;
                $best = $positions;
            }
            return;
        }
        $account = array_key_first(array_diff_key($characters, $positions));
        $roles = $characters[$account]['roles'];
        foreach ($available as $pos => $want) {
            $rank = room_slot_priority($want === '' ? null : $want, $roles);
            if ($rank === null) continue;
            $remaining = $available;
            unset($remaining[$pos]);
            $search($remaining, $positions + [$account => $pos], $typed + (int) ($want !== ''),
                $primary + (int) ($want !== '' && $rank === 0), $cost + ($want === '' ? 0 : $rank));
        }
    };
    $search($slots, [], 0, 0, 0);
    if ($best === null) throw new DomainException('La troupe n’a pas assez de places libres compatibles avec cette sélection.');
    return $best;
}

function roster_assign_bulk(int $id, array $roster, array $post): void {
    $origin = filter_var($post['position'] ?? null, FILTER_VALIDATE_INT);
    $keys = $post['characters'] ?? null;
    if (!$origin || $origin < 1 || $origin > 5 * (int)$roster['troops']
        || !is_array($keys) || !array_is_list($keys) || count($keys) < 2 || count($keys) > 5) {
        throw new DomainException('Sélection multiple invalide.');
    }

    $start = 5 * intdiv($origin - 1, 5) + 1;
    $slots = q('SELECT s.position, s.role FROM roster_slots s
        LEFT JOIN roster_members m ON m.roster_id=s.roster_id AND m.position=s.position
        WHERE s.roster_id=? AND s.position BETWEEN ? AND ? AND m.member_id IS NULL
        ORDER BY s.position', [$id, $start, $start + 4])->fetchAll(PDO::FETCH_KEY_PAIR);
    if (!array_key_exists($origin, $slots)) {
        throw new DomainException('La place de départ n’est plus disponible.');
    }
    if (count($keys) > count($slots)) {
        throw new DomainException('La troupe n’a plus assez de places libres.');
    }
    // À compatibilité égale, privilégier la place ouverte par le RL.
    $slots = [$origin => $slots[$origin]] + $slots;
    $existing = array_fill_keys(q('SELECT member_id FROM roster_members WHERE roster_id=?', [$id])->fetchAll(PDO::FETCH_COLUMN), true);
    $characters = [];
    foreach ($keys as $key) {
        [$memberId, $characterId] = roster_character_key($key);
        if (isset($existing[$memberId]) || isset($characters[$memberId])) {
            throw new DomainException('Un compte ne peut occuper qu’une place dans le roster.');
        }
        $characters[$memberId] = ['id' => $characterId, 'roles' => roster_character_roles($memberId, $characterId)];
    }

    foreach (roster_bulk_positions($slots, $characters) as $memberId => $position) {
        $character = $characters[$memberId];
        q('INSERT INTO roster_members(roster_id,member_id,character_id,position) VALUES (?,?,?,?)',
            [$id, $memberId, $character['id'], $position]);
    }
}


function roster_write(array $me, array $roles, array $post): void {
    tx(function(PDO $pdo) use ($me,$roles,$post) {
        $actor = member_by_id((int)$me['id']);
        if (!$actor || !site_has_permission($actor, 'manage_all_rosters') && !site_has_permission($actor, 'manage_own_rosters')) throw new DomainException('Accès refusé.');
        $action = $post['action'] ?? '';
        $id = (int)($post['id'] ?? 0);
        $r = $id ? q('SELECT * FROM rosters WHERE id=?',[$id])->fetch() : null;
        if ($action !== 'create' && (!$r || !roster_manage($actor,$r))) throw new DomainException('Accès refusé.');
        if ($action === 'delete') {
            if (!site_has_permission($actor, 'delete_rosters') || ($post['confirmation'] ?? null) !== $r['name']) throw new DomainException('Suppression non autorisée ou confirmation incorrecte.');
            q('INSERT INTO roster_audit(roster_id,roster_name,actor_id,action,created_at) VALUES (?,?,?,?,?)',[$id,$r['name'],(int)$actor['id'],'delete',time()]);
            q('DELETE FROM rosters WHERE id=?',[$id]); return;
        }
        if ($action === 'assign_bulk') {
            roster_assign_bulk($id, $r, $post);
            return;
        }
        if (in_array($action,['assign','remove','move'],true)) {
            $pos=(int)($post['position']??0);
            if ($pos<1 || $pos>5*(int)$r['troops']) throw new DomainException('Emplacement invalide.');
            $current=q('SELECT * FROM roster_members WHERE roster_id=? AND position=?',[$id,$pos])->fetch();
            if ($action==='remove') { q('DELETE FROM roster_members WHERE roster_id=? AND position=?',[$id,$pos]); return; }
            if ($action==='move') {
                $dest=(int)($post['destination']??0);
                if (!$current || $dest<1 || $dest>5*(int)$r['troops'] || $dest===$pos) throw new DomainException('Déplacement invalide.');
                $other=q('SELECT * FROM roster_members WHERE roster_id=? AND position=?',[$id,$dest])->fetch();
                roster_check_slot($id, $dest, roster_character_roles((int)$current['member_id'], (int)$current['character_id']));
                if ($other) {
                    roster_check_slot($id, $pos, roster_character_roles((int)$other['member_id'], (int)$other['character_id']));
                }
                q('UPDATE roster_members SET position=NULL WHERE roster_id=? AND position=?',[$id,$pos]);
                if ($other) q('UPDATE roster_members SET position=? WHERE roster_id=? AND member_id=?',[$pos,$id,$other['member_id']]);
                q('UPDATE roster_members SET position=? WHERE roster_id=? AND member_id=?',[$dest,$id,$current['member_id']]); return;
            }
            if ($current) throw new DomainException('Place déjà occupée.');
            [$memberId, $characterId] = roster_character_key($post['character'] ?? null);
            roster_check_slot($id, $pos, roster_character_roles($memberId, $characterId));
            if(q('SELECT 1 FROM roster_members WHERE roster_id=? AND member_id=?',[$id,$memberId])->fetchColumn()) throw new DomainException('Ce compte appartient déjà au roster.');
            q('INSERT INTO roster_members(roster_id,member_id,character_id,position) VALUES (?,?,?,?)',[$id, $memberId, $characterId, $pos]);
            return;
        }
        if ($action === 'role') {
            $position = (int)($post['position'] ?? 0); $role = $post['role'] ?? null;
            if ($position<1 || $position>5*(int)$r['troops'] || !is_string($role) || ($role!=='' && !in_array($role,$roles,true))) throw new DomainException('Emplacement ou rôle invalide.');
            if (q('SELECT 1 FROM roster_members WHERE roster_id=? AND position=?',[$id,$position])->fetchColumn()) throw new DomainException('Libère la place avant de changer son rôle.');
            q('UPDATE roster_slots SET role=? WHERE roster_id=? AND position=?',[$role,$id,$position]); return;
        }
        if (!in_array($action,['create','edit'],true)) throw new DomainException('Action inconnue.');
        $name = trim(is_string($post['name']??null)?$post['name']:'');
        $troops = filter_var($post['troops']??null,FILTER_VALIDATE_INT);
        $leader = $post['leader']??'';
        if ($name==='' || mb_strlen($name)>60 || $troops===false || $troops<1 || $troops>8 || !is_string($leader) || !preg_match('/^([1-9][0-9]*):([0-9]+)$/D',$leader,$m)) throw new DomainException('Paramètres invalides.');
        $owner=(int)$m[1]; $cid=(int)$m[2];
        if (!site_has_permission($actor, 'manage_all_rosters') && $owner!==(int)$actor['id']) throw new DomainException('Personnage non autorisé.');
        $member=member_by_id($owner);
        if (!$member || !selected_character($member,$cid)) throw new DomainException('Personnage introuvable.');
        if ($action==='create') {
            q('INSERT INTO rosters(name,leader_id,character_id,troops) VALUES (?,?,?,?)',[$name,$owner,$cid,$troops]); $id=(int)$pdo->lastInsertId();
        } else {
            if(q('SELECT 1 FROM roster_members WHERE roster_id=? AND position>?',[$id,$troops*5])->fetchColumn()) throw new DomainException('Libérez les places occupées avant de réduire les troupes.');
            q('UPDATE rosters SET name=?,leader_id=?,character_id=?,troops=? WHERE id=?',[$name,$owner,$cid,$troops,$id]);
            q('DELETE FROM roster_slots WHERE roster_id=? AND position>?',[$id,$troops*5]);
        }
        for($i=1;$i<=$troops*5;$i++) q('INSERT OR IGNORE INTO roster_slots(roster_id,position) VALUES (?,?)',[$id,$i]);
    });
}
