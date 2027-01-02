<?php
declare(strict_types=1);
require_once __DIR__.'/bot_compo_fonts.php';
// Stockage isolé, sans données personnelles ni contenu Discord.
function bot_diag_path(): string { return dirname(cfg('db_path')).'/discord-diagnostic.sqlite'; }
function bot_diag_enabled(): bool { return !is_file(bot_diag_path().'.disabled'); }
function bot_diag_db(): PDO {
    $p=new PDO('sqlite:'.bot_diag_path(),null,null,[PDO::ATTR_ERRMODE=>PDO::ERRMODE_EXCEPTION]);
    $p->exec('PRAGMA busy_timeout=10');
    $p->exec('CREATE TABLE IF NOT EXISTS events(id INTEGER PRIMARY KEY, ts INTEGER, kind TEXT, module TEXT, ms REAL, code INTEGER, outcome TEXT)');
    return $p;
}
function bot_diag_reset_history(): void
{
    $pdo = bot_diag_db();
    $pdo->exec('PRAGMA busy_timeout=1000');
    $pdo->beginTransaction();
    try {
        $pdo->prepare("INSERT INTO events(ts,kind,module,ms,code,outcome) VALUES(?,'reset','Diagnostic',0,0,?)")
            ->execute([time(), 'Historique réinitialisé']);
        // Le repère empêche de réutiliser l’identifiant d’un CRON encore en cours.
        $pdo->prepare('DELETE FROM events WHERE id < ?')->execute([(int) $pdo->lastInsertId()]);
        $pdo->commit();
    } catch (Throwable $exception) {
        $pdo->rollBack();
        throw $exception;
    }
}

function bot_diag_record(string $kind,string $module,float $ms,int $code,string $outcome): void {
    try {
        if (!bot_diag_enabled()) return;
        $p=bot_diag_db();
        $p->prepare('INSERT INTO events(ts,kind,module,ms,code,outcome) VALUES(?,?,?,?,?,?)')->execute([time(),$kind,$module,$ms,$code,$outcome]);
        $p->exec('DELETE FROM events WHERE ts < '.(time()-7*86400).' OR id <= (SELECT MAX(id)-10000 FROM events)');
    } catch(Throwable $e) { /* Ne jamais interrompre le bot. */ }
}
/** Écrit avant le travail pour conserver une trace même si PHP s'arrête pendant le cron. */
function bot_diag_cron_start(string $kind, string $module): ?int
{
    try {
        if (!bot_diag_enabled()) return null;
        $p = bot_diag_db();
        $p->prepare('INSERT INTO events(ts,kind,module,ms,code,outcome) VALUES(?,?,?,0,0,?)')
            ->execute([time(), $kind, $module, 'Début enregistré · fin en attente']);
        $id = (int) $p->lastInsertId();
        if ($kind === 'cron') {
            $p->exec('DELETE FROM events WHERE ts < '.(time()-7*86400).' OR id <= (SELECT MAX(id)-10000 FROM events)');
        }
        return $id;
    } catch (Throwable $e) {
        return null;
    }
}

function bot_diag_cron_finish(?int $id, int $start, string $outcome): void
{
    if ($id === null) return;
    try {
        if (!bot_diag_enabled()) return;
        bot_diag_db()->prepare('UPDATE events SET ms=?, outcome=? WHERE id=? AND outcome=?')
            ->execute([(hrtime(true)-$start)/1e6, $outcome, $id, 'Début enregistré · fin en attente']);
    } catch (Throwable $e) { /* Ne jamais interrompre le bot. */ }
}

function bot_diag_queue(string $kind,string $module,float $ms,int $code,string $outcome): void {
    if (!bot_diag_enabled()) return;
    register_shutdown_function(static function() use($kind,$module,$ms,$code,$outcome) {
        // Ne pas fermer ici la réponse : les autres traitements existants gardent leur ordre.
        bot_diag_record($kind,$module,$ms,$code,$outcome);
    });
}
function bot_diag_module(array $in): string {
    if ((int)($in['type']??0)===1) return 'PING';
    require_once __DIR__ . '/bot_commands.php';
    if (bot_commands_matches($in)) return BOT_COMMANDS_MODULE;
    if (bot_room_command_matches($in)) return $in['data']['name'] === 'raid' ? 'Raid' : 'Donjon';
    if (bot_daeva_matches($in)) return BOT_DAEVA_MODULE;
    if (bot_integration_matches($in)) return BOT_INTEGRATION_MODULE;
    $id=(string)($in['data']['custom_id']??'');
    if (preg_match('/^(?:bot:raid:|siel:raid:|sr:)/',$id)) return 'Raid';
    if (preg_match('/^(?:bot:dungeon:|siel:dungeon:|sd:)/',$id)) return 'Donjon';
    if (preg_match('/^(?:bot:war:|siel:war:|sw:)/',$id)) return 'War';
    if (str_starts_with($id,'sielroster:')) return 'Roster';
    if (str_starts_with($id,'roomdm:')) return 'Invitation';
    return 'Autre';
}
function bot_diag_services(): array {
    $rows=[]; $add=static function($name,$ok,$detail) use (&$rows) {$rows[]=[$name,$ok,$detail];};
    $add('PHP GD',extension_loaded('gd'),'PHP web '.PHP_VERSION.' / '.PHP_SAPI);
    $ft=function_exists('imagettftext') && function_exists('imagettfbbox');
    $add('FreeType',$ft,'Fonctions de rendu TrueType');
    $fonts=bot_compo_fonts();
    $add('Police normale',$fonts!==null,$fonts[0]??'Aucune police compatible');
    $add('Police grasse',$fonts!==null,$fonts[1]??'Aucune police compatible');
    $render=false;
    if ($ft && $fonts!==null) {
        try { $im=imagecreatetruecolor(160,40); $c=imagecolorallocate($im,255,255,255); $render=@imagettftext($im,12,0,2,18,$c,$fonts[0],'Legacy')!==false && @imagettftext($im,12,0,2,36,$c,$fonts[1],'Legacy')!==false; imagedestroy($im); } catch(Throwable $e) {}
    }
    $add('Rendu texte War',$render,'Test en mémoire avec les deux polices réellement utilisées');
    require_once __DIR__ . '/bot_daeva.php';
    $daeva = bot_daeva_settings();
    $add(BOT_DAEVA_MODULE, $daeva['enabled'] ? ($render && bot_bot_enabled() && !empty($daeva['channels'])) : null,
        $daeva['enabled'] ? 'Rendu local et commandes dans les salons autorisés' : 'Module désactivé');
    require_once __DIR__ . '/bot_integration.php';
    $signup = bot_registration_settings();
    $add(BOT_REGISTRATION_MODULE, ($signup['enabled'] || $signup['deletions']) ? (
        (!$signup['enabled'] || (bot_registration_enabled() && bot_site_notification_ready('verification.php')))
        && (!$signup['deletions'] || bot_registration_enabled(true))
    ) : null,
        ($signup['enabled'] || $signup['deletions']) ? 'Salon privé des officiers · comptes Legacy' : 'Module désactivé');
    $integration = bot_integration_settings();
    $add(BOT_INTEGRATION_MODULE, $integration['enabled'] ? (bot_integration_enabled() && (bot_daeva_id($integration['channel']) || ($integration['auto_dm'] && bot_daeva_id($integration['role'])) || bot_public_site_url('journal.php') !== null)) : null,
        $integration['enabled'] ? 'Accueil et progression du Journal du Daeva' : 'Module désactivé');
    $add('cURL',function_exists('curl_init'),'Extension HTTP');
    $add('Sodium',function_exists('sodium_crypto_sign_verify_detached'),'Vérification Ed25519');
    try { $add('SQLite', (int)db()->query('SELECT 1')->fetchColumn()===1,'Lecture simple'); } catch(Throwable $e) {$add('SQLite',false,'Lecture impossible');}
    try { $add('Identifiants Discord',!empty(discord_secrets()['bot_token']) && preg_match('/^\d{17,20}$/D',(string)dcfg('application_id')) && preg_match('/^[a-f0-9]{64}$/iD',(string)dcfg('public_key')),'Présence et format locaux, pas un test réseau'); } catch(Throwable $e) {$add('Identifiants Discord',false,'Configuration inaccessible');}
    try { $add('OAuth2',discord_oauth_enabled()? (discord_oauth_valid_uri(discord_oauth_uri()) && discord_oauth_secret()!==''):null,'Contrôle local uniquement ; neutre si désactivé'); } catch(Throwable $e) {$add('OAuth2',false,'Configuration inaccessible');}
    return $rows;
}
