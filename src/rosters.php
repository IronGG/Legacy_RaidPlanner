<?php
/** Les droits de gestion sont attachés au compte, pas au personnage. */
function roster_manage(array $me, array $r): bool {
    return is_officer($me) || (is_raid_lead($me) && (int)$r['leader_id'] === (int)$me['id']);
}
function roster_list(array $me): array {
    if (is_officer($me)) return q('SELECT * FROM rosters ORDER BY name COLLATE NOCASE,id')->fetchAll();
    return q('SELECT * FROM rosters r WHERE r.leader_id=? OR EXISTS (SELECT 1 FROM roster_members m WHERE m.roster_id=r.id AND m.member_id=?) ORDER BY name COLLATE NOCASE,id', [(int)$me['id'],(int)$me['id']])->fetchAll();
}
/** Le rôle vient de la fiche du personnage, jamais du formulaire. */
function roster_character_role(array $member, int $cid, array $roles): string {
    $character = selected_character($member, $cid);
    if (!$character) throw new DomainException('Personnage introuvable.');
    $role = $character['role'] ?? '';
    return in_array($role, $roles, true) ? $role : '';
}
/** Réserve d'abord les emplacements à rôle défini, puis les places libres de rôle. */
function roster_bulk_positions(array $slots, array $characters): array {
    $positions = [];
    foreach ($characters as $memberId => $character) {
        if ($character['role'] === '') continue;
        $position = array_search($character['role'], $slots, true);
        if ($position !== false) {
            $positions[$memberId] = $position;
            unset($slots[$position]);
        }
    }
    foreach (array_diff_key($characters, $positions) as $memberId => $character) {
        $position = array_search('', $slots, true);
        if ($position === false) {
            throw new DomainException('La troupe n’a pas assez de places libres compatibles avec cette sélection.');
        }
        $positions[$memberId] = $position;
        unset($slots[$position]);
    }
    return $positions;
}

function roster_assign_bulk(int $id, array $roster, array $roles, array $post): void {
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
        if (!is_string($key) || !preg_match('/^([1-9][0-9]*):(0|[1-9][0-9]*)$/D', $key, $parts)
            || (string)(int)$parts[1] !== $parts[1] || (string)(int)$parts[2] !== $parts[2]) {
            throw new DomainException('Sélection de personnage invalide.');
        }
        $memberId = (int)$parts[1];
        $characterId = (int)$parts[2];
        if (isset($existing[$memberId]) || isset($characters[$memberId])) {
            throw new DomainException('Un compte ne peut occuper qu’une place dans le roster.');
        }
        $member = member_by_id($memberId);
        if (!$member) throw new DomainException('Personnage introuvable.');
        $characters[$memberId] = ['id' => $characterId, 'role' => roster_character_role($member, $characterId, $roles)];
    }

    foreach (roster_bulk_positions($slots, $characters) as $memberId => $position) {
        $character = $characters[$memberId];
        q('INSERT INTO roster_members(roster_id,member_id,character_id,position) VALUES (?,?,?,?)',
            [$id, $memberId, $character['id'], $position]);
        q('UPDATE roster_slots SET role=? WHERE roster_id=? AND position=?',
            [$character['role'], $id, $position]);
    }
}


function roster_write(array $me, array $roles, array $post): void {
    tx(function(PDO $pdo) use ($me,$roles,$post) {
        $actor = member_by_id((int)$me['id']);
        if (!$actor || !can_lead($actor)) throw new DomainException('Accès refusé.');
        $action = $post['action'] ?? '';
        $id = (int)($post['id'] ?? 0);
        $r = $id ? q('SELECT * FROM rosters WHERE id=?',[$id])->fetch() : null;
        if ($action !== 'create' && (!$r || !roster_manage($actor,$r))) throw new DomainException('Accès refusé.');
        if ($action === 'delete') {
            if (!is_officer($actor) || ($post['confirmation'] ?? null) !== $r['name']) throw new DomainException('Suppression non autorisée ou confirmation incorrecte.');
            q('INSERT INTO roster_audit(roster_id,roster_name,actor_id,action,created_at) VALUES (?,?,?,?,?)',[$id,$r['name'],(int)$actor['id'],'delete',time()]);
            q('DELETE FROM rosters WHERE id=?',[$id]); return;
        }
        if ($action === 'assign_bulk') {
            roster_assign_bulk($id, $r, $roles, $post);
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
                $person = member_by_id((int)$current['member_id']);
                if (!$person) throw new DomainException('Membre introuvable.');
                $movingRole = roster_character_role($person,(int)$current['character_id'],$roles);
                if ($other) {
                    $person = member_by_id((int)$other['member_id']);
                    if (!$person) throw new DomainException('Membre introuvable.');
                    $otherRole = roster_character_role($person,(int)$other['character_id'],$roles);
                    q('UPDATE roster_slots SET role=? WHERE roster_id=? AND position=?',[$otherRole,$id,$pos]);
                }
                q('UPDATE roster_slots SET role=? WHERE roster_id=? AND position=?',[$movingRole,$id,$dest]);
                q('UPDATE roster_members SET position=NULL WHERE roster_id=? AND position=?',[$id,$pos]);
                if ($other) q('UPDATE roster_members SET position=? WHERE roster_id=? AND member_id=?',[$pos,$id,$other['member_id']]);
                q('UPDATE roster_members SET position=? WHERE roster_id=? AND member_id=?',[$dest,$id,$current['member_id']]); return;
            }
            $key=$post['character']??'';
            if ($current || !is_string($key) || !preg_match('/^([1-9][0-9]*):([0-9]+)$/D',$key,$m)) throw new DomainException('Sélection invalide ou place occupée.');
            $member=member_by_id((int)$m[1]);
            if (!$member) throw new DomainException('Personnage introuvable.');
            $role = roster_character_role($member,(int)$m[2],$roles);
            if(q('SELECT 1 FROM roster_members WHERE roster_id=? AND member_id=?',[$id,(int)$m[1]])->fetchColumn()) throw new DomainException('Ce compte appartient déjà au roster.');
            q('INSERT INTO roster_members(roster_id,member_id,character_id,position) VALUES (?,?,?,?)',[$id,(int)$m[1],(int)$m[2],$pos]);
            q('UPDATE roster_slots SET role=? WHERE roster_id=? AND position=?',[$role,$id,$pos]); return;
        }
        if ($action === 'role') {
            $position = (int)($post['position'] ?? 0); $role = $post['role'] ?? null;
            if ($position<1 || $position>5*(int)$r['troops'] || !is_string($role) || ($role!=='' && !in_array($role,$roles,true))) throw new DomainException('Emplacement ou rôle invalide.');
            if (q('SELECT 1 FROM roster_members WHERE roster_id=? AND position=?',[$id,$position])->fetchColumn()) throw new DomainException('Le rôle est défini par le personnage affecté.');
            q('UPDATE roster_slots SET role=? WHERE roster_id=? AND position=?',[$role,$id,$position]); return;
        }
        if (!in_array($action,['create','edit'],true)) throw new DomainException('Action inconnue.');
        $name = trim(is_string($post['name']??null)?$post['name']:'');
        $troops = filter_var($post['troops']??null,FILTER_VALIDATE_INT);
        $leader = $post['leader']??'';
        if ($name==='' || mb_strlen($name)>60 || $troops===false || $troops<1 || $troops>8 || !is_string($leader) || !preg_match('/^([1-9][0-9]*):([0-9]+)$/D',$leader,$m)) throw new DomainException('Paramètres invalides.');
        $owner=(int)$m[1]; $cid=(int)$m[2];
        if (!is_officer($actor) && $owner!==(int)$actor['id']) throw new DomainException('Personnage non autorisé.');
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
