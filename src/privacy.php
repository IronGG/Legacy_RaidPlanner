<?php
declare(strict_types=1);

/*
 * Nettoyage quotidien lié à la protection des données (annoncé sur confidentialite.php) :
 *  - comptes sans connexion depuis « inactive_purge_days » jours supprimés avec leurs données (admins exceptés) ;
 *  - adresses IP des tentatives de connexion effacées une fois le délai anti-abus écoulé.
 * Lancé une fois par jour par les visites (background_tasks), comme les sauvegardes.
 */

/** Responsable et contact affichés sur confidentialite.php, lus dans data/privacy.php (hors de git). */
function privacy_contact(): array
{
    static $contact = null;
    if ($contact === null) {
        $path = (string) cfg('privacy_path');
        $data = $path !== '' && is_file($path) ? (require $path) : [];
        $data = is_array($data) ? $data : [];
        $contact = [
            'controller' => trim((string) ($data['controller'] ?? '')),
            'email'      => trim((string) ($data['email'] ?? '')),
        ];
    }
    return $contact;
}

function privacy_cleanup_claim(): bool
{
    $now = time();
    q("INSERT OR IGNORE INTO kv (key, value) VALUES ('privacy_cleanup_last', '0')");
    return q("UPDATE kv SET value = ? WHERE key = 'privacy_cleanup_last' AND CAST(value AS INTEGER) < ?",
        [(string) $now, $now - 86400])->rowCount() === 1;
}

function privacy_cleanup(): void
{
    q('DELETE FROM auth_attempts WHERE ts <= ?', [time() - AUTH_WINDOW]);
    purge_inactive_accounts();
}

/** Dernière activité retenue pour la purge : dernière connexion, ou création du compte s'il n'a jamais servi. */
function member_last_activity(array $m): int
{
    return max((int) ($m['last_seen_at'] ?? 0), (int) ($m['created_at'] ?? 0));
}

/** Supprime les comptes inactifs ; retourne le nombre de comptes supprimés. */
function purge_inactive_accounts(?int $now = null): int
{
    $days = (int) (cfg('inactive_purge_days') ?? 0);
    if ($days <= 0) return 0;
    $now ??= time();
    // Mise en service : personne n'est supprimé avant un délai complet, même si sa dernière visite est ancienne.
    q("INSERT OR IGNORE INTO kv (key, value) VALUES ('inactive_purge_since', ?)", [(string) $now]);
    $cutoff = $now - $days * 86400;
    if ((int) kv_get('inactive_purge_since', (string) $now) > $cutoff) return 0;

    require_once __DIR__ . '/account_delete.php';
    $ids = q('SELECT id FROM members WHERE is_leader = 0 AND MAX(COALESCE(last_seen_at, 0), created_at) < ? ORDER BY id',
        [$cutoff])->fetchAll(PDO::FETCH_COLUMN);
    $done = 0;
    foreach ($ids as $id) {
        $avatar = tx(function (PDO $pdo) use ($id, $cutoff) {
            // Revérifié dans la transaction : le membre a pu se connecter entre-temps.
            $m = member_by_id((int) $id);
            if (!$m || is_leader($m) || member_last_activity($m) >= $cutoff) return null;
            return erase_member_data($pdo, $m);
        });
        if ($avatar === null) continue;
        account_avatar_remove_file($avatar);
        $done++;
    }
    if ($done) error_log('Legacy: ' . $done . ' compte(s) supprimé(s) après ' . $days . ' jours sans connexion');
    return $done;
}
