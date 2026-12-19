<?php
/** Valide les choix de planification sans créer ni modifier de salle. */
function roster_planning_data(array $roster, array $post): array
{
    $read = static function (string $key) use ($post): string {
        $value = $post[$key] ?? '';
        if (!is_string($value)) throw new RoomError('Données de planification invalides.');
        return $value;
    };
    $id = $read('raid_id');
    if (!ctype_digit($id) || (int)$id <= 0) throw new RoomError('Choisis un raid actif du catalogue.');
    $raid = room_raid_catalog((int)$id);
    if (!$raid || !$raid['enabled'] || $raid['upcoming']) throw new RoomError('Choisis un raid actif du catalogue.');
    $mode = $read('difficulty_id');
    $modes = room_raid_modes($raid);
    if ($modes ? !isset($modes[$mode]) : $mode !== '') throw new RoomError('Choisis une difficulté valide.');
    $raw = $read('starts_at');
    $date = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $raw, new DateTimeZone(cfg('timezone')));
    if (!$date || $date->format('Y-m-d\TH:i') !== $raw || $date->getTimestamp() <= time()) throw new RoomError('Choisis une date et une heure de départ à venir.');
    $etape = $read('etape');
    $objectif = $read('objectif');
    if (!in_array($etape, opts('etape'), true) || !in_array($objectif, opts('objectif'), true)) throw new RoomError('Choisis une étape et un objectif valides.');
    $title = implode(' - ', [$roster['name'], $raid['name'], $modes[$mode] ?? 'Sans difficulté spécifique', $date->format('d/m/Y')]);
    return ['kind'=>'raid', 'raid_id'=>(int)$id, 'difficulty_id'=>$mode === '' ? null : $mode, 'title'=>$title, 'etape'=>$etape, 'objectif'=>$objectif, 'starts_at'=>$date->getTimestamp()];
}

/** Crée la salle et sa liaison privée dans la même transaction. */
function roster_planning_create(int $rosterId, array $me, array $post): string
{
    return tx(function (PDO $pdo) use ($rosterId, $me, $post) {
        $actor = member_by_id((int)$me['id']);
        $roster = q('SELECT * FROM rosters WHERE id=?', [$rosterId])->fetch();
        if (!$actor || !$roster || !can_create_room($actor) || !roster_manage($actor, $roster)) throw new RoomError('Accès refusé.');
        $data = roster_planning_data($roster, $post);
        $capacity = (int)$roster['troops'] * 5;
        if ($capacity !== room_raid_capacity($data)) throw new RoomError('Le nombre de troupes du roster doit correspondre à celui du raid.');
        $leader = member_by_id((int)$roster['leader_id']);
        if (!$leader) throw new RoomError('Le roster doit avoir un Raid Leader valide.');
        // Vérifie la composition avant toute écriture, sans déplacer les personnages.
        $members = q('SELECT member_id,character_id,position FROM roster_members WHERE roster_id=? ORDER BY position', [$rosterId])->fetchAll();
        $leaderPlaced = false;
        foreach ($members as $entry) {
            $position = (int)$entry['position'];
            $person = member_by_id((int)$entry['member_id']);
            if ($position < 1 || $position > $capacity || !$person || !selected_character($person, (int)$entry['character_id'])) {
                throw new RoomError('Un personnage ou emplacement du roster est invalide. Corrige la composition avant de planifier.');
            }
            if ((int)$entry['member_id'] === (int)$leader['id'] && (int)$entry['character_id'] === (int)$roster['character_id']) $leaderPlaced = true;
        }
        if (!$leaderPlaced) throw new RoomError('Place le personnage désigné comme Raid Leader dans une troupe du roster avant de planifier.');
        $slug = bin2hex(random_bytes(8));
        $now = time();
        q('INSERT INTO rooms (slug,kind,title,etape,objectif,leader_id,capacity,reserve_capacity,starts_at,join_opened_at,join_until,min_cp,allow_cleared,notes,created_at,raid_id,difficulty_id) VALUES (?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?,?)',
            [$slug,'raid',$data['title'],$data['etape'],$data['objectif'],(int)$leader['id'],$capacity,0,$data['starts_at'],$now,$data['starts_at'],room_catalog_min_cp($data),1,null,$now,$data['raid_id'],$data['difficulty_id']]);
        $id = (int)$pdo->lastInsertId();
        q('INSERT INTO roster_raids (room_id,roster_id,roster_name,visibility) VALUES (?,?,?,?)', [$id,$rosterId,$roster['name'],'private']);
        $roles = array_column(q('SELECT position,role FROM roster_slots WHERE roster_id=?',[$rosterId])->fetchAll(),'role','position');
        for ($i=0; $i<$capacity; $i++) {
            q('INSERT INTO room_slots (room_id,position,role) VALUES (?,?,?)', [$id,$i,($roles[$i+1] ?? '') ?: null]);
        }
        // Les inscriptions appartiennent à la salle, indépendamment du roster permanent.
        foreach ($members as $entry) {
            q('INSERT INTO room_members (room_id,member_id,slot,position,slot_since,late,voluntary,character_id) VALUES (?,?,?,?,?,?,?,?)',
                [$id,(int)$entry['member_id'],'main',(int)$entry['position']-1,$now,0,0,(int)$entry['character_id']]);
            q('INSERT INTO roster_raid_presence (room_id,member_id) VALUES (?,?)', [$id,(int)$entry['member_id']]);
            bot_roster_queue($id,(int)$entry['member_id']);
        }
        // Le RL doit être inscrit avant la création de cette relation (clé étrangère).
        q('INSERT INTO room_troop_leaders (room_id,troop,member_id) VALUES (?,?,?)', [$id,1,(int)$leader['id']]);
        // Journal local uniquement : aucune mise en file Discord.
        q('INSERT INTO room_log (room_id,ts,message) VALUES (?,?,?)', [$id,$now,$actor['pseudo'].' a planifié le raid privé du roster.']);
        return $slug;
    });
}
