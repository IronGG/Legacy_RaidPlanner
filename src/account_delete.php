<?php
declare(strict_types=1);

/** Suppression atomique ; les clés étrangères nettoient les données individuelles. */
function delete_account(int $actorId, int $targetId, string $password, string $confirmation): void
{
    $notice = null;
    $avatar = tx(function (PDO $pdo) use ($actorId, $targetId, $password, $confirmation, &$notice) {
        $actor = member_by_id($actorId);
        $target = member_by_id($targetId);
        if (!$actor || !$target || !$actor['password_hash'] || !hash_equals((string)($_SESSION['pwv'] ?? ''), pw_fingerprint($actor['password_hash']))) throw new UserError('Compte ou session invalide.');
        $self = $actorId === $targetId;
        if (!$self && !can_delete_other_account($actor, $target)) throw new UserError('Suppression non autorisée : permission et rang supérieur requis.');
        if ($confirmation !== 'SUPPRIMER') throw new UserError('Saisis SUPPRIMER pour confirmer.');
        if (is_leader($target) && !(int)q('SELECT COUNT(*) FROM members WHERE is_leader=1 AND id<>? AND password_hash IS NOT NULL', [$targetId])->fetchColumn()) throw new UserError('Impossible de supprimer le dernier administrateur actif.');
        if ($self && (strlen($password)>800 || !pw_verify($password, $actor['password_hash']))) throw new UserError('Mot de passe incorrect.');
        if ((int) ($_SESSION['mid'] ?? 0) === $actorId) {
            $notice = [$target['pseudo'], $actor['pseudo'], time()];
        }
        return erase_member_data($pdo, $target);
    });
    if ($notice !== null) bot_registration_after_delete(...$notice);
    account_avatar_remove_file($avatar);
    if ($actorId !== $targetId) error_log('Legacy account deletion: actor_id='.$actorId.' target_id='.$targetId);
}

/**
 * Efface un membre et ses données (à appeler dans une transaction) : les clés étrangères suppriment
 * personnages, inscriptions, disponibilités et progression ; les relevés « Mon stuff » de ses personnages sont
 * effacés ici ; les journaux gardent les événements sans son nom.
 * Retourne la clé de l'avatar, dont le fichier est supprimé après la transaction.
 */
function erase_member_data(PDO $pdo, array $target): string
{
    $targetId = (int) $target['id'];
    $aionIds = q('SELECT aion_char_id FROM members WHERE id=? UNION SELECT aion_char_id FROM member_characters WHERE member_id=?', [$targetId,$targetId])->fetchAll(PDO::FETCH_COLUMN);
    $rooms = q('SELECT DISTINCT r.* FROM rooms r LEFT JOIN room_members rm ON rm.room_id=r.id WHERE rm.member_id=? OR r.leader_id=?', [$targetId,$targetId])->fetchAll();
    $wars = q('SELECT war_id FROM war_signups WHERE member_id=? UNION SELECT war_id FROM war_places WHERE member_id=?', [$targetId,$targetId])->fetchAll();
    // Les anciens journaux sont du texte libre : conserver les événements, masquer les noms connus.
    $names = array_unique(array_filter(array_merge([$target['pseudo'], $target['perso'] ?? ''], array_column(q('SELECT name FROM member_characters WHERE member_id=?', [$targetId])->fetchAll(),'name'))));
    foreach (q('SELECT id,message FROM room_log')->fetchAll() as $log) {
        $message = $log['message'];
        foreach ($names as $name) $message = preg_replace('/(?<![\\p{L}\\p{N}_-])'.preg_quote($name,'/').'(?![\\p{L}\\p{N}_-])/iu', '[Compte supprimé]', $message) ?? $message;
        if ($message !== $log['message']) q('UPDATE room_log SET message=? WHERE id=?', [$message,$log['id']]);
    }
    q('UPDATE wars SET updated_by=NULL WHERE updated_by=? COLLATE NOCASE', [$target['pseudo']]);
    if ($pdo->query("SELECT 1 FROM sqlite_master WHERE type='table' AND name='bot_log'")->fetchColumn()) {
        q("UPDATE bot_log SET actor='[Compte supprimé]' WHERE actor=? COLLATE NOCASE", [$target['pseudo']]);
    }
    // SQLite peut réutiliser l'identifiant du dernier compte supprimé.
    $roles = site_custom_roles();
    foreach ($roles as $key => $role) {
        $roles[$key]['members'] = array_values(array_diff($role['members'], [$targetId]));
    }
    if ($roles) kv_set('site_custom_roles', json_encode($roles, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE));
    q('DELETE FROM members WHERE id=?', [$targetId]);
    // Relevés « Mon stuff » (kv), sauf si un autre compte utilise encore le même personnage AION 2.
    require_once __DIR__ . '/aion_equipment.php';
    foreach (array_unique(array_filter(array_map('strval', $aionIds))) as $aionId) {
        if (q('SELECT 1 FROM members WHERE aion_char_id=? UNION ALL SELECT 1 FROM member_characters WHERE aion_char_id=? LIMIT 1', [$aionId,$aionId])->fetchColumn()) continue;
        $key = aion_equipment_cache_key($aionId);
        q('DELETE FROM kv WHERE key IN (?,?,?)', [$key, $key.'_retry', $key.'_job']);
    }
    q('DELETE FROM kv WHERE key=?', ['aion_equipment_account_'.$targetId]);
    foreach ($rooms as $room) {
        $rid=(int)$room['id'];
        log_room($pdo,$rid,'Un compte a été supprimé de la légion.');
    }
    foreach ($wars as $war) war_touch((int)$war['war_id'],null);
    return (string)($target['avatar_key'] ?? '');
}
