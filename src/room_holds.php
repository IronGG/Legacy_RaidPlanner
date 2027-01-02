<?php
declare(strict_types=1);

/** Une entrée temporaire par place. Écritures exclusivement sous tx(), comme les inscriptions. */
function room_holds(int $id): array
{
    $holds = [];
    foreach (q("SELECT value FROM kv WHERE key GLOB ?", ["room_hold:$id:*"])->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $hold = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $holds[$hold['position']] = $hold;
    }
    return $holds;
}

function room_hold_key(int $id, int $pos): string
{
    return "room_hold:$id:$pos";
}

function room_hold_read(int $id, int $pos): ?array
{
    return json_decode(kv_get(room_hold_key($id, $pos), 'null'), true, flags: JSON_THROW_ON_ERROR);
}

function room_assert_unheld(array $room, int $pos): void
{
    if (room_hold_read((int)$room['id'], $pos)) {
        throw new RoomError('Libère la place ou annule l’invitation avant cette action.');
    }
}

function room_hold_drop(array $h, string $reason, bool $notify = true): bool
{
    $id = $h['room'];
    $pos = $h['position'];
    $key = room_hold_key($id, $pos);
    if ((room_hold_read($id, $pos)['token'] ?? null) !== $h['token']) return false;
    q('DELETE FROM kv WHERE key=?', [$key]);
    if ($notify && isset($h['message'])) bot_invite_close_dm($h, $reason);
    log_room(db(), $id, 'Place '.($pos + 1).' · '.$reason);
    return true;
}

/** Les conditions annoncées changent : invalider le MP, conserver les réservations manuelles valides. */
function room_clear_holds(int $id, int $keepManualBelow = 0): void
{
    foreach (room_holds($id) as $pos => $hold) {
        if (!isset($hold['member']) && $pos < $keepManualBelow) continue;
        room_hold_drop($hold, 'Place libérée après modification ou fermeture de la salle.');
    }
}

function room_invitee(int $uid): array
{
    $m = member_by_id($uid);
    if (!$m || empty($m['password_hash'])) throw new RoomError('Compte Legacy indisponible.');
    if (!member_has_full_access($m)) throw new RoomError(UNVERIFIED_NOTICE);
    return $m;
}

function room_holds_allowed(array $room, array|false|null $link = false): bool
{
    if ($link === false) $link = room_roster_link($room);
    return !$link || ($link['visibility'] === 'recruitment' && $link['roster_id'] !== null);
}

function room_hold_action(string $slug, array $me, array $post): string
{
    return tx(function () use ($slug, $me, $post) {
        $actor = member_by_id((int)$me['id']) ?? throw new RoomError('Accès refusé.');
        $room = locked_room($slug, $actor, true);
        $id = (int)$room['id'];
        $pos = filter_var($post['position'] ?? null, FILTER_VALIDATE_INT);
        if ($pos === false || $pos < 0 || $pos >= (int)$room['capacity']) throw new RoomError('Place inconnue.');
        $members = room_members_of([$id])[$id];
        $slots = room_slot_roles($room);
        if (isset(occupied_positions($members)[$pos])) throw new RoomError('Cette place est déjà occupée.');
        if (!room_holds_allowed($room)) throw new RoomError('Recrutement privé : gère les convocations du roster.');
        $holds = room_holds($id);
        $old = $holds[$pos] ?? null;
        if (($post['hold'] ?? '') !== ($old['token'] ?? '')) throw new RoomError('Cette place a changé. Actualise la salle.');
        $action = $post['action'];
        if ($action === 'release_place' || $action === 'cancel_invite') {
            if (!$old || ($action === 'cancel_invite') !== isset($old['member'])) throw new RoomError('Action indisponible.');
            $reason = isset($old['member']) ? 'Invitation annulée.' : 'Réservation libérée.';
            room_hold_drop($old, $reason.' ('.$actor['pseudo'].')');
            return $reason;
        }
        if (isset($old['member'])) throw new RoomError('Invitation déjà en attente.');
        $hold = ['room'=>$id, 'position'=>$pos, 'token'=>bin2hex(random_bytes(12)), 'role'=>$slots[$pos], 'created'=>time()];
        if ($action === 'hold_place') {
            if ($old) throw new RoomError('Place déjà réservée.');
            kv_set(room_hold_key($id, $pos), json_encode($hold, JSON_THROW_ON_ERROR));
            $message = 'Place '.($pos+1).' réservée par '.$actor['pseudo'].'.';
            log_room(db(), $id, $message);
            return $message;
        }
        if (!in_array($room['kind'], ['raid','donjon','abyss'], true)) throw new RoomError('Activité indisponible.');
        if ($action !== 'invite_member') throw new RoomError('Action inconnue.');
        if (!is_string($post['candidate'] ?? null) || !preg_match('/^([1-9]\d*):(\d+)$/D', $post['candidate'], $parts)) throw new RoomError('Choisis un personnage.');
        $uid = (int)$parts[1];
        $cid = (int)$parts[2];
        $m = room_invitee($uid);
        $c = selected_character($m, $cid) ?? throw new RoomError('Personnage introuvable.');
        if ($uid === (int)$actor['id'] || !room_visible($room, $m)) throw new RoomError('Invité non autorisé.');
        foreach ($holds as $item) {
            if (($item['member'] ?? null) === $uid) throw new RoomError('Ce membre a déjà une invitation en attente.');
        }
        $eligibility = room_admission($room, $c, $members);
        if (!$eligibility['ok']) throw new RoomError('Ce personnage ne remplit plus les conditions de la salle.');
        $roles = aion_character_roles($c);
        if (!$roles || room_slot_priority($slots[$pos], $roles) === null) throw new RoomError('Rôle incompatible avec cette place.');
        $hold += ['member'=>$uid, 'cid'=>$cid, 'name'=>$c['character_name'], 'official'=>(string)($c['aion_char_id'] ?? ''), 'recipient'=>(string)$m['discord_id'],
            'assigned'=>$slots[$pos] ?? $roles[0], 'kind'=>$room['kind']];
        $key = room_hold_key($id, $pos);
        kv_set($key, json_encode($hold, JSON_THROW_ON_ERROR));
        $sent = bot_invite_queue($key, $hold);
        log_room(db(), $id, 'Place '.($pos+1).' · invitation demandée par '.$actor['pseudo'].'.');
        return 'Invitation enregistrée sur Legacy. '.($sent ? 'Notification Discord en cours.' : 'Réponse sur le site uniquement.');
    });
}

function room_all_holds(): array
{
    $holds = [];
    foreach (q("SELECT value FROM kv WHERE key GLOB 'room_hold:*'")->fetchAll(PDO::FETCH_COLUMN) as $json) {
        $h = json_decode($json, true, flags: JSON_THROW_ON_ERROR);
        $holds[$h['room']][$h['position']] = $h;
    }
    return $holds;
}

function room_cleanup_holds(): void
{
    foreach (room_all_holds() as $id => $items) {
        $r = q('SELECT status,kind FROM rooms WHERE id=?', [$id])->fetch();
        foreach ($items as $h) {
            if ($r && $r['status'] === 'active' && (!isset($h['member']) || isset($h['message']) || isset($h['delivery'])
                || $h['created'] > time()-180)) continue;
            tx(function () use ($id, $h) {
                $room = q('SELECT * FROM rooms WHERE id=?', [$id])->fetch();
                if (!$room) {
                    q('DELETE FROM kv WHERE key=?', [room_hold_key($id, $h['position'])]);
                    return;
                }
                $fresh = room_hold_read($id, $h['position']);
                if (!$fresh || $fresh['token'] !== $h['token']) return;
                if ($room['status'] !== 'active') room_hold_drop($fresh, 'Salle fermée.');
                elseif (isset($fresh['member']) && !isset($fresh['message']) && $fresh['created'] <= time()-180) {
                    bot_invite_delivery_failed($fresh, 'délai dépassé');
                }
            });
        }
    }
}

function room_invited_character(array $h): array
{
    $member = room_invitee($h['member']);
    $character = selected_character($member, $h['cid']);
    if (!$character || (string)($character['aion_char_id'] ?? '') !== $h['official']
        || $character['character_name'] !== $h['name'] || !in_array($h['assigned'], aion_character_roles($character), true)) {
        throw new RoomError('Personnage ou rôle indisponible.');
    }
    return $character;
}

/** Les deux canaux consomment le même verrou dans la transaction d’inscription. */
function room_answer_invite(array $room, array $h, bool $accept, ?callable $discordGuard = null): string
{
    $guard = static function () use ($room, $h, $accept, $discordGuard) {
        $current = room_hold_read($h['room'], $h['position']);
        $fresh = q('SELECT * FROM rooms WHERE id=?', [$h['room']])->fetch();
        if (!$fresh || $fresh['status'] !== 'active' || $fresh['slug'] !== $room['slug'] || !$current
            || $current['token'] !== $h['token'] || ($current['member'] ?? null) !== $h['member']) {
            throw new RoomError('Cette invitation a déjà été traitée ou annulée.');
        }
        if ($discordGuard) $discordGuard();
        if ($accept) room_invited_character($current);
        room_hold_drop($current, $accept?'Invitation acceptée.':'Invitation refusée.', !$discordGuard);
    };

    if (!$accept) {
        tx($guard);
        return 'Invitation refusée · place libérée.';
    }
    room_join($room['slug'], ['id'=>$h['member']], false, $h['cid'], $h['position'], $guard);
    return 'Invitation acceptée · inscription confirmée.';
}

function room_site_answer(array $room, array $me, array $post): string
{
    $position = filter_var($post['position'] ?? null, FILTER_VALIDATE_INT);
    $answer = $post['answer'] ?? '';
    $h = $position === false ? null : room_hold_read((int)$room['id'], $position);
    if (!$h || ($h['member'] ?? null) !== (int)$me['id'] || !is_string($post['hold'] ?? null)
        || !hash_equals($h['token'], $post['hold']) || !in_array($answer, ['yes','no'], true)) {
        throw new RoomError('Invitation déjà traitée, annulée ou indisponible.');
    }
    return room_answer_invite($room, $h, $answer === 'yes');
}
