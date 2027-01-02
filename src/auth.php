<?php
declare(strict_types=1);

require_once __DIR__ . '/site_roles.php';

const MAX_AUTH_ATTEMPTS = 20;      // par IP
const MAX_ACCOUNT_ATTEMPTS = 10;
const AUTH_WINDOW       = 15 * 60; // sur 15 minutes
const ACTIVATION_TTL    = 7 * 86400;

function is_https(): bool
{
    if (in_array(strtolower((string) ($_SERVER['HTTPS'] ?? '')), ['on', '1'], true)) {
        return true;
    }
    // Ne faire confiance qu'aux adresses de proxy explicitement configurées.
    $trusted = array_filter(array_map('trim', explode(',', (string) getenv('LEGACY_TRUSTED_PROXIES'))));
    return in_array((string) ($_SERVER['REMOTE_ADDR'] ?? ''), $trusted, true)
        && strtolower(trim((string) ($_SERVER['HTTP_X_FORWARDED_PROTO'] ?? ''))) === 'https';
}

function send_security_headers(bool $discordOAuth = false): void
{
    if (is_https()) {
        header('Strict-Transport-Security: max-age=31536000');
    }
    $formAction = $discordOAuth ? "'self' https://discord.com" : "'self'";
    header("Content-Security-Policy: default-src 'self'; script-src 'self'; style-src 'self'; img-src 'self' data: https://profileimg.plaync.com https://assets.playnccdn.com https://fizz-download.playnccdn.com; form-action {$formAction}; frame-ancestors 'none'; base-uri 'none'; object-src 'none'");
    header('X-Content-Type-Options: nosniff');
    header('Referrer-Policy: same-origin');
    header('X-Frame-Options: DENY');
}

function start_session(): void
{
    $https = is_https();
    ini_set('session.use_strict_mode', '1');
    ini_set('session.use_only_cookies', '1');
    ini_set('session.use_trans_sid', '0');
    header('Cache-Control: no-store, private');
    ini_set('session.gc_maxlifetime', (string) (30 * 86400));
    session_name('guildraid');
    session_set_cookie_params([
        'lifetime' => 30 * 86400,
        'path'     => '/',
        'httponly' => true,
        'samesite' => 'Lax',
        'secure'   => $https,
    ]);
    session_start();
}

function csrf_token(): string
{
    if (empty($_SESSION['csrf'])) {
        $_SESSION['csrf'] = bin2hex(random_bytes(32));
    }
    return $_SESSION['csrf'];
}

function csrf_field(): string
{
    return '<input type="hidden" name="_csrf" value="' . e(csrf_token()) . '">';
}

function csrf_check(): void
{
    $expected = $_SESSION['csrf'] ?? null;
    $provided = $_POST['_csrf'] ?? null;
    if (!is_string($expected) || $expected === ''
        || !is_string($provided) || $provided === ''
        || !hash_equals($expected, $provided)) {
        http_response_code(400);
        exit('Jeton de sécurité expiré. Recharge la page puis recommence.');
    }
}

/** Empreinte du mot de passe gardée en session : changer le mot de passe déconnecte les autres sessions. */
function pw_fingerprint(?string $hash): string
{
    return hash('sha256', (string) $hash);
}

function current_member(bool $refresh = false): ?array
{
    static $cache = false;
    if ($cache !== false && !$refresh) {
        return $cache;
    }
    $cache = null;
    $id = (int) ($_SESSION['mid'] ?? 0);
    if ($id > 0) {
        $m = member_by_id($id);
        if ($m && $m['password_hash'] && hash_equals((string) ($_SESSION['pwv'] ?? ''), pw_fingerprint($m['password_hash']))) {
            $now = time();
            if (PHP_SAPI !== 'cli' && $now - (int)($m['last_seen_at'] ?? 0) >= 60) {
                q('UPDATE members SET last_seen_at=? WHERE id=? AND last_seen_at<=?', [$now, $id, $now-60]);
                $m['last_seen_at'] = $now;
            }
            $cache = $m;
        } else {
            unset($_SESSION['mid'], $_SESSION['pwv']);
        }
    }
    return $cache;
}

function require_login(): array
{
    $me = current_member();
    if (!$me) {
        if (!is_post()) {
            $_SESSION['after_login'] = (string) ($_SERVER['REQUEST_URI'] ?? '');
        }
        redirect('login.php');
    }
    return $me;
}

/** Rangs historiques pour la hiérarchie. Les actions délégables sont définies dans site_roles.php. */
function is_leader(array $m): bool
{
    return (int) ($m['is_leader'] ?? 0) === 1;
}

/** Officier, ou chef de légion (qui a tous les droits d'un officier). */
function is_officer(array $m): bool
{
    return is_leader($m) || (int) ($m['is_officer'] ?? 0) === 1;
}

function is_raid_lead(array $m): bool
{
    return (int) ($m['is_raid_lead'] ?? 0) === 1;
}

/** Gérer toutes les salles et voir les profils : officiers et raid leads. */
function can_lead(array $m): bool
{
    return is_officer($m) || is_raid_lead($m);
}

/** Le rang le plus élevé du membre, pour son tag : 'leader', 'officer', 'raid_lead' ou null. */
function member_rank(array $m): ?string
{
    return is_leader($m) ? 'leader' : (is_officer($m) ? 'officer' : (is_raid_lead($m) ? 'raid_lead' : null));
}

/** Niveau du rang : 3 chef de légion, 2 officier, 1 raid lead, 0 membre. */
function rank_level(array $m): int
{
    return match (member_rank($m)) { 'leader' => 3, 'officer' => 2, 'raid_lead' => 1, default => 0 };
}

const UNVERIFIED_NOTICE = 'Tu dois encore être vérifié, contacte un officier ou chef de légion.';

/**
 * Accès à tout le site : compte vérifié par un officier. Les officiers et les admins gardent toujours l'accès,
 * car ce sont eux qui vérifient les comptes (et personne ne peut vérifier un admin depuis le site).
 */
function member_has_full_access(array $m): bool
{
    return (int) ($m['verifie'] ?? 0) === 1 || is_officer($m);
}

/**
 * Pages ouvertes à un membre connecté mais pas encore vérifié : l'accueil, son propre compte, les pages publiques
 * et les fichiers dont elles ont besoin. Toute autre page renvoie à l'accueil.
 */
function enforce_verified_access(): void
{
    $me = current_member();
    if (!$me || member_has_full_access($me)) return;
    $page = basename((string) ($_SERVER['SCRIPT_NAME'] ?? ''));
    $open = ['home.php', 'profile.php', 'account_settings.php', 'account_avatar.php', 'discord_oauth.php', 'logout.php',
        'confidentialite.php', 'reglement.php', 'annonce.php', 'journal.php', 'journal_aide.php', 'portal_media.php', 'theme.php',
        'login.php', 'register.php', 'activate.php'];
    if ($page === 'profile.php' && isset($_GET['id']) && (int) $_GET['id'] !== (int) $me['id']) $page = '';
    if (in_array($page, $open, true)) return;
    if ($page === 'api.php') {
        http_response_code(403);
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode(['error' => 'unverified']);
        exit;
    }
    redirect('home.php');
}

/** Socle historique du changement de rang. Les autres actions vérifient leur autorisation dédiée. */
function can_act_on(array $me, array $m): bool
{
    return is_officer($me) && (int) $me['id'] !== (int) $m['id'] && rank_level($me) > rank_level($m);
}

function can_delete_other_account(array $actor, array $target): bool
{
    return can_manage_member($actor, $target, 'delete_accounts');
}

/** Donner ou retirer le rang d'officier : un chef de légion. */
function can_grant_officer(array $me, array $m): bool
{
    return is_leader($me) && can_act_on($me, $m);
}

/** Nomme ce membre chef de légion. Les autres chefs gardent leur rang. */
function make_leader(array $m): void
{
    q('UPDATE members SET is_leader = 1, is_officer = 1, updated_at = ? WHERE id = ?', [time(), $m['id']]);
}

/** Retire le rang de chef de légion (le membre reste officier). Refusé s'il est le dernier chef. */
function remove_leader(array $m): bool
{
    return tx(function () use ($m) {
        if ((int) q('SELECT COUNT(*) FROM members WHERE is_leader = 1 AND id <> ?', [$m['id']])->fetchColumn() === 0) {
            return false;
        }
        q('UPDATE members SET is_leader = 0, is_officer = 1, updated_at = ? WHERE id = ?', [time(), $m['id']]);
        return true;
    });
}

function can_manage_member(array $actor, array $target, string $permission): bool
{
    if (empty($target['id']) || (int)$actor['id'] === (int)$target['id']
        || rank_level($actor) <= rank_level($target) || !site_has_permission($actor, $permission)) return false;
    // Un code d'accès peut donner le contrôle complet du compte, y compris ses rôles personnalisés.
    if (in_array($permission, ['reset_access', 'manage_discord_link'], true) || ($permission === 'verify_accounts' && empty($target['verifie']))) {
        return can_delegate_roles($actor, site_member_role_keys($target));
    }
    return true;
}

function can_delegate_roles(array $actor, array $roles): bool
{
    return !array_diff_key(site_permissions_for_roles($roles), site_effective_permissions($actor));
}

function can_open_profile(array $actor, array $target): bool
{
    if ((int)$actor['id'] === (int)$target['id'] || site_has_permission($actor, 'view_profiles')) return true;
    if (can_act_on($actor, $target) && site_has_permission($actor, 'change_rank')) return true;
    foreach (['manage_characters', 'manage_progress', 'manage_discord_link', 'verify_accounts', 'delete_accounts'] as $permission) {
        if (can_manage_member($actor, $target, $permission)) return true;
    }
    return false;
}

function can_open_progress(array $actor, array $target): bool
{
    return (int)$actor['id'] === (int)$target['id'] || site_has_permission($actor, 'view_profiles')
        || can_manage_member($actor, $target, 'manage_progress');
}

function can_open_legion_admin(array $actor): bool
{
    return is_officer($actor) || site_has_any_permission($actor, ['reset_access', 'reset_weekly_raids', 'sync_all_characters']);
}

function can_change_account_rank(array $actor, array $target, string $rank): bool
{
    if (!can_act_on($actor, $target) || !site_has_permission($actor, 'change_rank')) return false;
    if (!in_array($rank, ['member','raid_lead','officer','leader'], true)) return false;
    if (in_array($rank, ['officer','leader'], true) && !can_grant_officer($actor, $target)) return false;
    if ($rank === 'leader' && empty($target['password_hash'])) return false;
    $roles = site_member_role_keys($target);
    $roles[0] = $rank;
    return can_delegate_roles($actor, $roles);
}

function require_site_permission(string $permission): array
{
    $me = require_login();
    if (!site_has_permission($me, $permission)) { http_response_code(403); exit('Autorisation insuffisante.'); }
    return $me;
}

function require_officer(): array
{
    $me = require_login();
    if (!is_officer($me)) {
        http_response_code(403);
        page_header('Accès réservé');
        echo '<p class="empty">Cette page est réservée aux officiers de la légion.</p>';
        page_footer();
        exit;
    }
    return $me;
}

function login_member(array $m): void
{
    session_regenerate_id(true);
    $_SESSION['mid'] = (int) $m['id'];
    $_SESSION['pwv'] = pw_fingerprint($m['password_hash']);
}

function after_login_url(): string
{
    $url = (string) ($_SESSION['after_login'] ?? '');
    unset($_SESSION['after_login']);
    // Les invitations Discord pointent sur une salle précise. OAuth conserve son état et sa redirection propres.
    if (preg_match('~^/(?:[a-zA-Z0-9_-]+/)*(?:room\.php\?r=[a-zA-Z0-9_-]+(?:&[^\x00-\x20\\\\#]*)?|discord_oauth\.php(?:\?[^\x00-\x20\\\\#]*)?)$~D', $url)) {
        return $url;
    }
    return site_home_url(true);
}

/*
 * Poivre : clé secrète gardée hors de la base (data/pepper.php). Chaque mot de passe passe dans un HMAC-SHA256
 * avec cette clé avant bcrypt (password_hash, avec son sel). Une copie de la base seule ne permet donc pas de
 * tester des mots de passe. Sans ce fichier, plus personne ne peut se connecter : il faut en garder une copie.
 */
function pepper_path(): string
{
    return (string) (cfg('pepper_path') ?: __DIR__ . '/../data/pepper.php');
}

function pepper_fail(string $msg): never
{
    if (PHP_SAPI === 'cli') {
        fwrite(STDERR, $msg . "\n");
        exit(1);
    }
    http_response_code(500);
    header('Content-Type: text/plain; charset=utf-8');
    exit("Configuration incomplète : la clé de sécurité des mots de passe est introuvable ou invalide.\nUn officier doit restaurer data/pepper.php (voir le README, section Sauvegarde).");
}

/** Crée la clé si elle n'existe pas encore. Renvoie true si elle vient d'être créée. */
function pepper_ensure(): bool
{
    $path = pepper_path();
    if (is_file($path)) return false;
    // Des comptes existent déjà : une nouvelle clé les rendrait tous inutilisables. On refuse.
    if ((int) q('SELECT EXISTS(SELECT 1 FROM members WHERE password_hash IS NOT NULL OR activation_hash IS NOT NULL)')->fetchColumn()) {
        pepper_fail('Clé de poivre introuvable (' . $path . ") alors que des comptes existent déjà.\n"
            . "Restaure la copie de data/pepper.php, ou repars d'une base vide.");
    }
    if (!is_dir(dirname($path))) mkdir(dirname($path), 0700, true);
    $fh = @fopen($path, 'x'); // 'x' : échoue si une autre requête vient de la créer
    if ($fh === false) return false;
    fwrite($fh, pepper_file_content());
    fclose($fh);
    @chmod($path, 0600);
    return true;
}

/** Contenu d'un fichier de clé neuf (32 octets aléatoires, en base64). */
function pepper_file_content(): string
{
    $key = base64_encode(random_bytes(32));
    return "<?php\n// Poivre des mots de passe de GuildRaid. NE PAS MODIFIER NI SUPPRIMER : sans cette clé, plus personne\n"
        . "// ne peut se connecter. Garde-en une copie à part (gestionnaire de mots de passe), pas avec les sauvegardes.\n"
        . "// Pour en changer : php bin/pepper.php rotate\n"
        . "return '$key';\n";
}

/** Empreinte courte de la clé : sert à vérifier qu'elle n'a pas changé, sans la montrer. */
function pepper_fingerprint(): string
{
    return substr(hash('sha256', 'guildraid-pepper-id' . pepper()), 0, 12);
}

/** $reload : relit le fichier (après un changement de clé dans le même processus). */
function pepper(bool $reload = false): string
{
    static $key = null;
    if ($reload) $key = null;
    if ($key !== null) return $key;
    pepper_ensure();
    $path = pepper_path();
    $raw = is_file($path) ? (static fn(string $f): mixed => require $f)($path) : null;
    $bin = is_string($raw) ? base64_decode($raw, true) : false;
    if ($bin === false || strlen($bin) < 32) pepper_fail('Clé de poivre invalide : ' . $path);
    return $key = $bin;
}

/** Mot de passe poivré, encodé en base64 (44 caractères : sous la limite de 72 octets de bcrypt, sans octet nul). */
function pw_peppered(string $password): string
{
    return base64_encode(hash_hmac('sha256', $password, pepper(), true));
}

function pw_hash(string $password): string
{
    return password_hash(pw_peppered($password), PASSWORD_DEFAULT);
}

function pw_verify(string $password, string $hash): bool
{
    return password_verify(pw_peppered($password), $hash);
}

function attempt_login(string $pseudo, string $password): ?array
{
    $m = member_by_pseudo($pseudo);
    $hash = $m['password_hash'] ?? null;
    if (!$hash) {
        // Même coût de calcul que pour un vrai compte : ne révèle pas quels pseudos sont activés
        pw_verify($password, '$2y$10$H0uYxyI4MukluN8kJyCH9u1s9MUECUa2p48nxkH6bU3p61N1aebrO');
        return null;
    }
    if (!pw_verify($password, $hash)) return null;
    if (password_needs_rehash($hash, PASSWORD_DEFAULT)) {
        // Coût de bcrypt relevé par une version plus récente de PHP : on met l'empreinte à niveau
        q('UPDATE members SET password_hash = ? WHERE id = ?', [pw_hash($password), $m['id']]);
        $m = member_by_id((int) $m['id']);
    }
    return $m;
}

function auth_wait_seconds(string $key, int $limit, int $now): int
{
    $ts = q('SELECT ts FROM auth_attempts WHERE ip = ? AND ts > ? ORDER BY ts DESC LIMIT 1 OFFSET ?',
        [$key, $now - AUTH_WINDOW, $limit - 1])->fetchColumn();
    return $ts === false ? 0 : max(0, (int) $ts + AUTH_WINDOW - $now);
}

function rate_limited(): bool
{
    return auth_wait_seconds(client_ip(), MAX_AUTH_ATTEMPTS, time()) > 0;
}

function record_failed_attempt(): void
{
    q('INSERT INTO auth_attempts (ip, ts) VALUES (?, ?)', [client_ip(), time()]);
}

/** Le préfixe distingue les compteurs de compte des adresses IP réelles. */
function auth_account_key(string $pseudo): string
{
    $member = member_by_pseudo($pseudo);
    return 'account:' . ($member ? 'id:' . (int) $member['id'] : 'unknown:' . hash('sha256', strtolower($pseudo)));
}

function guarded_login(string $pseudo, string $password): array
{
    $pdo = db();
    // Sérialise le contrôle et l'enregistrement pour éviter les courses entre connexions.
    $pdo->exec('BEGIN IMMEDIATE');
    try {
        $now = time();
        q('DELETE FROM auth_attempts WHERE ts <= ?', [$now - AUTH_WINDOW]);
        $ip = client_ip();
        $account = auth_account_key($pseudo);
        $wait = max(auth_wait_seconds($ip, MAX_AUTH_ATTEMPTS, $now),
            auth_wait_seconds($account, MAX_ACCOUNT_ATTEMPTS, $now));
        $member = null;
        if ($wait === 0) {
            $member = attempt_login($pseudo, $password);
            if ($member) {
                q('DELETE FROM auth_attempts WHERE ip = ?', [$account]);
            } else {
                foreach ([$ip, $account] as $key) {
                    q('INSERT INTO auth_attempts (ip, ts) VALUES (?, ?)', [$key, $now]);
                }
                $wait = max(auth_wait_seconds($ip, MAX_AUTH_ATTEMPTS, $now),
                    auth_wait_seconds($account, MAX_ACCOUNT_ATTEMPTS, $now));
            }
        }
        $pdo->exec('COMMIT');
        return ['member' => $member, 'wait' => $wait];
    } catch (Throwable $e) {
        $pdo->exec('ROLLBACK');
        throw $e;
    }
}

function validate_password(string $pw): ?string
{
    if (mb_strlen($pw) < 8) return 'Le mot de passe doit faire au moins 8 caractères.';
    if (mb_strlen($pw) > 200) return 'Le mot de passe est trop long.';
    return null;
}

function validate_pseudo(string $pseudo): ?string
{
    if ($pseudo === '') return 'Indique ton pseudo en jeu.';
    if (!preg_match('/^[\p{L}\p{N}_\-]{2,20}$/u', $pseudo)) return 'Le pseudo doit faire 2 à 20 caractères (lettres, chiffres, - ou _).';
    return null;
}

/** Code d'activation à usage unique, transmis par un officier (Discord, MP…). Seule son empreinte est stockée. */
function issue_activation_code(int $memberId): string
{
    $alphabet = 'ABCDEFGHJKMNPQRSTUVWXYZ23456789';
    $code = '';
    for ($i = 0; $i < 10; $i++) {
        $code .= $alphabet[random_int(0, strlen($alphabet) - 1)];
    }
    q('UPDATE members SET password_hash = NULL, activation_hash = ?, activation_expires = ?, updated_at = ? WHERE id = ?',
        [code_hash($code), time() + ACTIVATION_TTL, time(), $memberId]);
    return substr($code, 0, 5) . '-' . substr($code, 5);
}

function check_activation_code(array $m, string $code): bool
{
    $code = strtoupper(preg_replace('/[^A-Za-z0-9]/', '', $code) ?? '');
    return $m['activation_hash'] && (int) $m['activation_expires'] > time()
        && hash_equals((string) $m['activation_hash'], code_hash($code));
}

/** Empreinte d'un code d'activation (HMAC avec le poivre : la base seule ne permet pas de les retrouver). */
function code_hash(string $code): string
{
    return hash_hmac('sha256', $code, pepper());
}
