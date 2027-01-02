<?php
require __DIR__.'/../src/bootstrap.php';
require_once __DIR__.'/../src/discord_oauth.php';
require_once __DIR__.'/../src/bot_daeva.php';
require_once __DIR__.'/../src/bot_admin_directory.php';
require_once __DIR__.'/../src/bot_commands.php';
$me=require_login();
$tabs=['overview'=>'Vue d’ensemble','wars'=>'Wars','raids'=>'Raids','dungeons'=>'Donjons','rosters'=>'Messages privés','commands'=>BOT_COMMANDS_MODULE,'daeva'=>BOT_DAEVA_MODULE,'integration'=>BOT_INTEGRATION_MODULE,'registrations'=>BOT_REGISTRATION_MODULE,'aion_news'=>'Actualités AION 2','legion_news'=>'Annonces de la légion','journal'=>'Journal d’activité','diagnostic'=>'Diagnostic','config'=>'Configuration'];
$tab=$_GET['tab']??'overview'; if (!is_string($tab)||!isset($tabs[$tab])) {
    if (is_post()) { http_response_code(403); exit('Module inconnu.'); }
    $tab='overview';
}
// Les modules sensibles et le tableau global restent réservés aux admins.
$delegatedActions = [
    'raids' => ['save_raids','test_raids'],
    'dungeons' => ['save_dungeons','test_dungeons'],
    'rosters' => ['save_invites','save_room_status','save_roster_notifications','save_roster_diagnostic','test_roster_dm','process_roster_notifications'],
    'aion_news' => ['save_portal_news','test_portal_news'],
    'legion_news' => ['save_portal_news','test_portal_news'],
];
if (!is_leader($me)) {
    $allowed = array_filter(array_keys($delegatedActions), static fn($key) => site_has_permission($me, 'bot_'.$key));
    if (!in_array($tab, $allowed, true) || (is_post() && !in_array($_POST['action'] ?? null, $delegatedActions[$tab], true))) {
        http_response_code(403); exit('Accès réservé.');
    }
    $tabs = array_intersect_key($tabs, array_flip($allowed));
}
$navigation = [
    'Vue d’ensemble' => ['overview'],
    'Communauté' => ['integration', 'registrations', 'daeva'],
    'Activités' => ['wars', 'raids', 'dungeons', 'rosters'],
    'Publications' => ['aion_news', 'legion_news'],
    'Système' => ['config', 'commands', 'diagnostic', 'journal'],
];
foreach ($navigation as $label => $items) {
    $navigation[$label] = array_values(array_intersect($items, array_keys($tabs)));
    if (!$navigation[$label]) unset($navigation[$label]);
}
$activeGroup = [];
foreach ($navigation as $items) if (in_array($tab, $items, true)) $activeGroup = $items;
if ($tab === 'daeva') {
    require_once __DIR__.'/../src/bot_daeva_admin.php';
    if (!is_post() && isset($_GET['preview']) && is_string($_GET['preview'])) {
        $previewId = filter_var($_GET['personnage'] ?? null, FILTER_VALIDATE_INT, ['options' => ['min_range'=>0]]);
        if ($previewId === false) { http_response_code(404); exit; }
        bot_daeva_preview($me, $previewId, $_GET['preview']);
    }
}
if(is_post() && $tab==='diagnostic') {
    require __DIR__.'/../src/bot_diagnostic_actions.php';
}
if(is_post()) {
    $action=(string)($_POST['action']??''); $id=(int)($_POST['war_id']??0);
    $logModule = $tab;
    try {
        if (in_array($tab, ['config', 'daeva'], true) && in_array($action, ['load_discord_directory', 'load_daeva_directory'], true)) {
            $result = bot_admin_load_discord_directory();
        } elseif ($tab === 'commands') {
            require_once __DIR__.'/../src/bot_commands_admin.php';
            $result = bot_commands_admin_action($action, $_POST);
        } elseif ($tab === 'registrations') {
            require_once __DIR__.'/../src/bot_registrations_admin.php';
            $result = bot_registration_admin_action($action, $_POST);
        } elseif ($tab === 'integration') {
            require_once __DIR__.'/../src/bot_integration_admin.php';
            $result = bot_integration_admin_action($action, $_POST, $me);
        } elseif ($tab === 'daeva') {
            $result = bot_daeva_admin_action($action, $me, $_POST);
        } elseif (isset(bot_portal_modules()[$tab]) && in_array($action, ['save_portal_news', 'test_portal_news'], true)) {
            $channel = is_string($_POST['portal_channel'] ?? null) ? trim($_POST['portal_channel']) : '';
            $enabled = isset($_POST['portal_enabled']);
            if ($channel !== '' || $enabled || $action === 'test_portal_news') {
                if (!preg_match('/^\d{17,20}$/D', $channel)) throw new UserError('Identifiant de salon invalide.');
                $discordChannel = discord_api('GET', '/channels/' . $channel);
                $guild = (string) dcfg('guild_id');
                if (empty($discordChannel['guild_id']) || !in_array($discordChannel['type'] ?? -1, [0,5], true)
                    || ($guild !== '' && $guild !== (string) $discordChannel['guild_id'])) {
                    throw new UserError('Choisis un salon textuel du serveur Discord configuré.');
                }
            }
            if ($action === 'test_portal_news') {
                if (!bot_bot_enabled()) throw new UserError('Le bot Discord est désactivé.');
                discord_api('POST', '/channels/' . $channel . '/messages', [
                    'content' => 'Legacy · Test du module ' . bot_portal_modules()[$tab],
                    'allowed_mentions' => ['parse' => []],
                ]);
                $result = 'Message de test envoyé.';
            } else {
                $mention = is_string($_POST['portal_mention'] ?? null) ? $_POST['portal_mention'] : 'none';
                $role = is_string($_POST['portal_role'] ?? null) ? trim($_POST['portal_role']) : '';
                bot_portal_save($tab, $enabled, $channel, $mention, $role);
                $result = 'Configuration des annonces enregistrée.';
            }
        } elseif ($action === 'save_roster_diagnostic' && $tab==='rosters') {
            kv_set('bot_roster_diagnostic_visible',isset($_POST['diagnostic'])?'1':'0');
            $result='Affichage du diagnostic enregistré.';
        } elseif ($action === 'save_log_preferences' && $tab==='journal') {
            kv_set('bot_log_verbose',isset($_POST['verbose'])?'1':'0');
            $result='Préférences du journal enregistrées.';
        } elseif ($action === 'clear_log' && $tab==='journal') {
            if (empty($_POST['confirm'])) throw new UserError('Confirme le nettoyage.');
            bot_log_prepare(); tx(function(){q('DELETE FROM bot_log_meta');q('DELETE FROM bot_log');});
            $result='Journal nettoyé.';
        } elseif ($action === 'save_oauth') {
            if ($tab !== 'config') throw new UserError('Action indisponible.');
            if (time() < (int)($_SESSION['bot_password_retry'] ?? 0)) throw new UserError('Patiente avant de réessayer.');
            if (!pw_verify((string)($_POST['admin_password'] ?? ''), (string)$me['password_hash'])) { $_SESSION['bot_password_retry']=time()+10; throw new UserError('Mot de passe incorrect.'); }
            $uri=trim((string)($_POST['oauth_uri']??'')); $secret=trim((string)($_POST['oauth_secret']??'')); $enabled=isset($_POST['oauth_enabled']);
            if (($uri!=='' || $enabled) && !discord_oauth_valid_uri($uri)) throw new UserError('URL de redirection invalide (HTTPS ou localhost HTTP).');
            if ($secret!=='' && !preg_match('/^[A-Za-z0-9_-]{16,250}$/D',$secret)) throw new UserError('Format du Client Secret invalide.');
            if ($enabled && ($secret==='' && discord_oauth_secret()==='')) throw new UserError('Renseigne le Client Secret.');
            if ($enabled && !preg_match('/^\d{17,20}$/D',(string)dcfg('application_id'))) throw new UserError('Application ID absent.');
            if ($secret!=='') discord_oauth_save_secret($secret);
            tx(function() use($uri,$enabled){kv_set('discord_oauth_uri',$uri);kv_set('discord_oauth_enabled',$enabled?'1':'0');});
            $result='Configuration OAuth2 enregistrée.';
        } elseif ($action === 'test_roster_dm') {
            if ($tab !== 'rosters') throw new UserError('Action indisponible.');
            if (!bot_bot_enabled()) throw new UserError('Le bot Discord est désactivé.');
            $did = (string)($me['discord_id'] ?? '');
            if (!preg_match('/^\d{17,20}$/D', $did) || (int)q('SELECT COUNT(*) FROM members WHERE discord_id=?',[$did])->fetchColumn() !== 1) throw new UserError('Ton compte Discord doit être lié de manière unique à Legacy.');
            if (empty(discord_secrets()['bot_token'])) throw new UserError('Jeton du bot absent.');
            if (time() < (int)($_SESSION['roster_dm_test_retry'] ?? 0)) throw new UserError('Attends 30 secondes entre deux tests.');
            $_SESSION['roster_dm_test_retry'] = time()+30;
            $stage = 'Création du canal privé';
            try {
                $dm = discord_api('POST','/users/@me/channels',['recipient_id'=>$did]);
                $cid = (string)($dm['id'] ?? '');
                if (!preg_match('/^\d{17,20}$/D',$cid)) throw new UserError('Identifiant de canal absent ou invalide.');
                $stage = 'Envoi du message privé';
                $msg = discord_api('POST','/channels/'.$cid.'/messages',['content'=>'✨ Bot Discord — Message privé de test depuis Légion Legacy. La connexion Discord fonctionne !','allowed_mentions'=>['parse'=>[]]]);
                if (!preg_match('/^\d{17,20}$/D',(string)($msg['id'] ?? ''))) throw new UserError('Discord n’a pas confirmé le message.');
                $result = 'Diagnostic : canal privé créé ou retrouvé, message accepté par Discord. Vérifie tes MP.';
            } catch (Throwable $err) {
                $detail = $err instanceof UserError ? $err->getMessage() : 'Erreur technique.';
                throw new UserError($stage.' : '.($err->getCode() ? 'HTTP '.$err->getCode().' — ' : '').$detail);
            }
        } elseif ($action === 'process_roster_notifications') {
            if ($tab !== 'rosters' || !bot_roster_enabled()) throw new UserError('Convocations désactivées.');
            if (time() < (int)($_SESSION['roster_process_retry'] ?? 0)) throw new UserError('Attends 30 secondes.');
            $_SESSION['roster_process_retry']=time()+30;
            $result=implode(' · ',bot_roster_cron(retryFailed:true));
        } elseif ($action === 'save_room_status' && $tab === 'rosters') {
            bot_status_save($_POST);
            $result='Notifications de changement de statut enregistrées.';
        } elseif ($action === 'save_invites' && $tab === 'rosters') {
            bot_invite_save($_POST);
            $result='Invitations individuelles enregistrées.';
        } elseif ($action === 'save_roster_notifications') {
            tx(function(){ foreach(['enabled','updates','cancel','reminder'] as $key) kv_set('bot_roster_'.$key,isset($_POST['roster_'.$key])?'1':'0'); });
            $result='Configuration des convocations enregistrée.';
        } elseif ($action === 'save_credentials') {
            if (time() < (int)($_SESSION['bot_password_retry'] ?? 0)) throw new UserError('Patiente avant de réessayer.');
            if (!pw_verify((string)($_POST['admin_password'] ?? ''), (string)$me['password_hash'])) {
                $_SESSION['bot_password_retry'] = time() + 10;
                throw new UserError('Mot de passe incorrect.');
            }
            unset($_SESSION['bot_password_retry']);
            $app = trim((string)($_POST['application_id'] ?? ''));
            $key = strtolower(trim((string)($_POST['public_key'] ?? '')));
            $token = trim((string)($_POST['bot_token'] ?? ''));
            if (!preg_match('/^\d{17,20}$/D', $app) || !preg_match('/^[a-f0-9]{64}$/D', $key)) throw new UserError('Identifiant ou clé publique invalide.');
            if ($token !== '' && !preg_match('/^[A-Za-z0-9_.-]{30,250}$/D', $token)) throw new UserError('Format du jeton invalide.');
            $changes = ['application_id'=>$app,'public_key'=>$key];
            if ($token !== '') $changes['bot_token']=$token;
            discord_credentials_save($changes);
            $result='Identifiants Discord enregistrés et jeton chiffré.';
        } elseif (in_array($action,['save_dungeons','test_dungeons'],true)) {
            $channel=trim((string)($_POST['dungeon_channel_id']??''));
            $enabled=isset($_POST['dungeon_enabled']);
            if ($channel!=='' || $enabled || $action==='test_dungeons') {
                if (!preg_match('/^\d{17,20}$/D',$channel)) throw new UserError('Salon Donjons invalide.');
                $ch=discord_api('GET','/channels/'.$channel);
                if (empty($ch['guild_id']) || !in_array($ch['type']??-1,[0,5],true)) throw new UserError('Choisis un salon textuel du serveur.');
                $guild=(string)dcfg('guild_id');
                if ($guild!=='' && $guild!==(string)$ch['guild_id']) throw new UserError('Choisis un salon du serveur Discord configuré.');
            }
            if ($action==='test_dungeons') {
                if (!bot_bot_enabled()) throw new UserError('Le bot Discord est désactivé.');
                discord_api('POST','/channels/'.$channel.'/messages',['content'=>'✨ Bot Discord — test du module Donjons.','allowed_mentions'=>['parse'=>[]]]);
                $result='Message de test envoyé dans le salon Donjons.';
            } else {
                $mode=(string)($_POST['dungeon_mention']??'none');
                $role=trim((string)($_POST['dungeon_mention_role']??''));
                if (!in_array($mode,['none','everyone','here','role'],true) || ($mode==='role' && !preg_match('/^\d{17,20}$/D',$role))) throw new UserError('Mention invalide.');
                $saved=json_decode(kv_get('bot_settings','{}'),true);
                if (!is_array($saved)) $saved=[];
                $saved=array_replace($saved,['dungeon_enabled'=>$enabled,'dungeon_channel_id'=>$channel,'dungeon_mention'=>$mode,'dungeon_mention_role'=>$mode==='role'?$role:'','dungeon_interactions'=>isset($_POST['dungeon_interactions'])]);
                kv_set('bot_settings',json_encode($saved,JSON_THROW_ON_ERROR));
                discord_after_response(fn()=>bot_dungeon_cron());
                $result='Configuration Donjons enregistrée.';
            }
            flash('ok',$result);
            redirect('bot_admin.php?tab=dungeons');
        } elseif (in_array($action,['save_raids','test_raids'],true)) {
            $channel=trim((string)($_POST['raid_channel_id']??''));
            $enabled=isset($_POST['raid_enabled']);
            if ($channel!=='' || $enabled || $action==='test_raids') {
                if (!preg_match('/^\d{17,20}$/D',$channel)) throw new UserError('Salon Raids invalide.');
                $ch=discord_api('GET','/channels/'.$channel);
                if (empty($ch['guild_id']) || !in_array($ch['type']??-1,[0,5],true)) throw new UserError('Choisis un salon textuel du serveur.');
                $guild=(string)dcfg('guild_id');
                if ($guild!=='' && $guild!==(string)$ch['guild_id']) throw new UserError('Choisis un salon du serveur Discord configuré.');
            }
            if ($action==='test_raids') {
                if (!bot_bot_enabled()) throw new UserError('Le bot Discord est désactivé.');
                discord_api('POST','/channels/'.$channel.'/messages',['content'=>'✨ Bot Discord — test du module Raids.','allowed_mentions'=>['parse'=>[]]]);
                $result='Message de test envoyé dans le salon Raids.';
            } else {
                $mode=(string)($_POST['raid_mention']??'none');
                $role=trim((string)($_POST['raid_mention_role']??''));
                if (!in_array($mode,['none','everyone','here','role'],true) || ($mode==='role' && !preg_match('/^\d{17,20}$/D',$role))) throw new UserError('Mention invalide.');
                $saved=json_decode(kv_get('bot_settings','{}'),true);
                if (!is_array($saved)) $saved=[];
                $saved=array_replace($saved,['raid_enabled'=>$enabled,'raid_channel_id'=>$channel,'raid_mention'=>$mode,'raid_mention_role'=>$mode==='role'?$role:'','raid_interactions'=>isset($_POST['raid_interactions'])]);
                kv_set('bot_settings',json_encode($saved,JSON_THROW_ON_ERROR));
                discord_after_response(fn()=>bot_dungeon_cron('raid'));
                $result='Configuration Raids enregistrée.';
            }
            flash('ok',$result);
            redirect('bot_admin.php?tab=raids');
        } else if(in_array($action,['save_general','test_connection','save_wars','test_wars'],true)) {
            $saved=json_decode(kv_get('bot_settings','{}'),true); if(!is_array($saved)) $saved=[];
            if($action==='save_general') {
                $url=rtrim(trim((string)($_POST['site_url']??'')),'/');
                if($url!==''&&(!filter_var($url,FILTER_VALIDATE_URL)||!in_array(parse_url($url,PHP_URL_SCHEME),['http','https'],true))) throw new UserError('Adresse invalide.');
                $saved['site_url']=$url;
                $saved['local_mode']=isset($_POST['local_mode']);
            } elseif($action==='test_connection') {
                $bot=discord_api('GET','/users/@me'); $result='Connexion Discord réussie : '.$bot['username'];
            } else {
                $channel=trim((string)($_POST['channel']??'')); $compo=trim((string)($_POST['compo']??''))?:$channel;
                $bot=discord_api('GET','/users/@me'); $guild='';
                foreach(array_unique([$channel,$compo]) as $cid) {
                    if(!preg_match('/^\d{17,20}$/D',$cid)) throw new UserError('Salon invalide.');
                    $ch=discord_api('GET','/channels/'.$cid);
                    if(empty($ch['guild_id'])||!in_array($ch['type']??-1,[0,5],true)||($guild!==''&&$guild!==$ch['guild_id'])) throw new UserError('Choisis des salons textuels du même serveur.');
                    $guild=$ch['guild_id'];
                }
                if($action==='test_wars') {
                    if(!bot_bot_enabled()) throw new UserError('Le bot Discord est désactivé.');
                    foreach(array_unique([$channel,$compo]) as $cid) discord_api('POST','/channels/'.$cid.'/messages',['content'=>'✨ Bot Discord — test du module Wars.','allowed_mentions'=>['parse'=>[]]]);
                    $result='Message de test envoyé dans les salons.';
                } else {
                    $hour=(string)($_POST['post_time']??'18:00'); if(!preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/D',$hour)) throw new UserError('Horaire invalide.');
                    $rem=array_values(array_intersect([1440,60,15],array_map('intval',(array)($_POST['reminders']??[]))));
                    $mode=(string)($_POST['war_mention']??'none'); $role=trim((string)($_POST['war_mention_role']??''));
                    if(!in_array($mode,['none','everyone','here','role'],true)||($mode==='role'&&!preg_match('/^\d{17,20}$/D',$role))) throw new UserError('Mention invalide.');
                    $saved['war_mention']=$mode; $saved['war_mention_role']=$role; unset($saved['war_mention_reminders']);
                    $saved=array_replace($saved,['enabled'=>isset($_POST['enabled']),'war_interactions'=>isset($_POST['war_interactions']),'application_id'=>$bot['id'],'guild_id'=>$guild,'war_channel_id'=>$channel,'compo_channel_id'=>$compo,'post_time'=>$hour,'reminders'=>$rem]);
                }
            }
            if (in_array($action, ['save_general', 'save_wars'], true)) {
                tx(static function () use ($action, $saved): void {
                    kv_set('bot_settings', json_encode($saved, JSON_THROW_ON_ERROR));
                    if ($action === 'save_general') site_save_feature('discord', isset($_POST['bot_enabled']));
                });
                $result='Configuration enregistrée.';
                if ($action==='save_general' && bot_bot_enabled()) discord_after_response(function(){ bot_dungeon_cron(); bot_dungeon_cron('raid'); });
                if ($action==='save_wars' || $action==='save_general') {
                    q('UPDATE wars SET discord_dirty=1 WHERE discord_message_id IS NOT NULL AND starts_at + ? > ?', [war_length(),time()]);
                    if (bot_bot_enabled()) discord_after_response(function () {
                        foreach (q('SELECT id FROM wars WHERE discord_dirty=1 AND discord_message_id IS NOT NULL AND starts_at + ? > ?', [war_length(),time()])->fetchAll() as $w) discord_sync_war((int)$w['id'],true);
                    });
                }
            }
        } elseif($action==='test_mention') {
            if(empty($_POST['confirm_mention'])) throw new UserError('Confirme le test de notification.');
            $result=bot_test_mention();
        } else {
            if(!bot_bot_enabled()) throw new UserError('Le bot Discord est désactivé.');
            $war=war_by_id($id); if(!$war) throw new UserError('War introuvable.');
            if ($war['cancelled'] || $war['starts_at'] <= time()) throw new UserError('Seules les Wars à venir et non annulées sont disponibles.');
            switch($action) {
                case 'compo_post':
                    if (!$war['published_at']) throw new UserError('Publie d’abord la composition sur le RaidPlanner.');
                    $snapshot=kv_get('bot_compo_snapshot_'.$id);
                    if ($snapshot==='') throw new UserError('Republie la composition depuis la War pour enregistrer sa version officielle.');
                    kv_set('bot_compo_pending_'.$id,$snapshot);
                    bot_compo($id,true,true); $result='Composition envoyée sur Discord.'; break;
                case 'post': case 'refresh': $result=discord_post_war($id,$me,true,$action==='post', $action==='post' && !empty($_POST['confirm_retry'])); break;
                case 'reminder': bot_reminder($id,0,true,true); $result='Rappel manuel envoyé.'; break;
                case 'delete':
                    if(empty($_POST['confirm'])) throw new UserError('Confirme la suppression.');
                    bot_lock(function() use($id) { $w=war_by_id($id); if($w['discord_message_id']) { try { discord_api('DELETE','/channels/'.$w['discord_channel_id'].'/messages/'.$w['discord_message_id']); } catch(DiscordError $e) { if($e->getCode()!==404) throw $e; } q('UPDATE wars SET discord_message_id=NULL,discord_channel_id=NULL,discord_dirty=0 WHERE id=?',[$id]); } kv_set('bot_suppressed_'.$id,'1'); kv_set('bot_war_ping_'.$id,''); }); $result='Annonce supprimée.'; break;
                default: throw new UserError('Action inconnue.');
            }
        }
        if (!in_array($action,['clear_log','save_roster_diagnostic','save_log_preferences'],true)) bot_log($action,$id,in_array($action, ['test_dm','send_dm'], true) ? $result : 'Action terminée.',$me['pseudo'],'success',$action==='save_oauth'?'oauth':$logModule); flash('ok',$result);
    } catch(Throwable $e) { $msg=$e instanceof UserError?$e->getMessage():'Erreur technique Discord.'; bot_log($action,$id,$msg,$me['pseudo'],'error',$logModule); flash('error',$msg); }
    redirect('bot_admin.php?tab='.$tab);
}
function bot_admin_automation_badge(bool $active): void
{
    echo '<span class="bot-state' . ($active ? ' is-active' : '') . '">'
        . ($active ? 'Automatisation active' : 'Automatisation inactive') . '</span>';
}

function bot_admin_dm_states(): array
{
    $invitations = [];
    foreach (BOT_INVITE_OPTIONS as $kind=>$name) {
        if ($kind !== 'enabled') $invitations[$name] = bot_invite_enabled($kind);
    }
    $settings = bot_status_settings();
    $enabled = bot_bot_enabled() && $settings['enabled'];
    $changes = [];
    foreach (BOT_STATUS_KINDS as $kind=>$name) {
        $changes[$name] = $enabled && $settings[$kind];
    }
    return [
        'Convocations des rosters' => [bot_roster_enabled()],
        'Invitations individuelles' => $invitations,
        'Changements de statut' => $changes,
    ];
}

$automation = [
    'wars' => discord_enabled(),
    'raids' => bot_raid_enabled(),
    'dungeons' => bot_dungeon_enabled(),
    'aion_news' => bot_portal_automation_enabled('aion_news'),
    'legion_news' => bot_portal_automation_enabled('legion_news'),
];
page_header('Bot Discord','admin'); admin_tabs('bot_admin');
?>
<header class="bunny-title bot-hero">
  <div><h1>Bot Discord</h1>
    <p class="muted"><?= $tab === 'overview' ? 'Centre de gestion et d’automatisation de Legacy.' : e($tabs[$tab]) ?></p>
  </div>
  <div class="bunny-context">
    <span class="bot-state<?= bot_bot_enabled() ? ' is-active' : '' ?>"><?= bot_bot_enabled() ? 'Bot actif' : 'Bot inactif' ?></span>
    <span class="bot-state"><?= bot_local_mode() ? 'Mode local' : 'Production' ?></span>
  </div>
</header>
<nav class="tabs bot-tabs" aria-label="Rubriques Discord">
  <?php foreach ($navigation as $label => $items): $inGroup = in_array($tab, $items, true); ?>
    <a <?= $inGroup ? 'aria-current="page"' : '' ?> href="?tab=<?= e($inGroup ? $tab : $items[0]) ?>"><?= e($label) ?></a>
  <?php endforeach; ?>
</nav>
<?php if (count($activeGroup) > 1): ?>
<nav class="tabs bot-subtabs" aria-label="Modules de la rubrique">
  <?php foreach ($activeGroup as $key): ?><a <?= $tab === $key ? 'aria-current="page"' : '' ?> href="?tab=<?= e($key) ?>"><?= e($tabs[$key]) ?></a><?php endforeach; ?>
</nav>
<?php endif; ?>
<?php if ($tab !== 'overview'): ?>
<div class="bunny-tools">
  <?php if (is_leader($me)): ?><a href="?tab=overview">← Tous les modules</a><?php endif; ?>
  <?php if (is_leader($me) && $tab !== 'journal'): ?><a href="?tab=journal<?= in_array($tab, ['diagnostic','rosters'],true) ? '' : '&amp;module='.e($tab) ?>">Journal d’activité</a><?php endif; ?>
</div>
<?php endif; ?>
<section class="bot-dashboard bot-dashboard-wars" data-bunny-module="<?= e($tab) ?>">
<?php if($tab==='overview'): ?>
<?php
$cards = array_column([
    ['Bot Discord',bot_bot_enabled(),'config','Bot, jeton, OAuth2, salons et rôles'],
    ['Wars',(bool)dcfg('enabled'),'wars','Annonces et rappels'],
    ['Raids',(bool)dcfg('raid_enabled'),'raids','Annonces des salles'],
    ['Donjons',(bool)dcfg('dungeon_enabled'),'dungeons','Annonces des salles'],
    ['Messages privés Discord',null,'rosters','Convocations, invitations et notifications'],
    [BOT_COMMANDS_MODULE,bot_bot_enabled() && (bool) bot_commands_desired(),'commands','Choix et synchronisation des commandes'],
    [BOT_DAEVA_MODULE,bot_daeva_settings()['enabled'] && bot_bot_enabled(),'daeva','Fiches de personnages et commandes Discord'],
    [BOT_INTEGRATION_MODULE,bot_integration_enabled(),'integration','Accueil et progression des nouveaux membres'],
    [BOT_REGISTRATION_MODULE,bot_registration_enabled() || bot_registration_enabled(true),'registrations','Inscriptions et suppressions · Salons privés'],
    ['Actualités AION 2',bot_portal_settings('aion_news')['enabled'],'aion_news','Flux officiels du portail'],
    ['Annonces de la légion',bot_portal_settings('legion_news')['enabled'],'legion_news','Publications des officiers'],
    ['Diagnostic',bot_diag_enabled(),'diagnostic','CRON, file et erreurs Discord'],
    ['Journal d’activité',true,'journal','Historique des actions et des envois'],
], null, 2);
$overviewIcons = ['integration'=>'user-plus','registrations'=>'users','daeva'=>'shield','wars'=>'swords','raids'=>'flag','dungeons'=>'door','rosters'=>'mail','aion_news'=>'news','legion_news'=>'megaphone','config'=>'settings','commands'=>'terminal','diagnostic'=>'activity','journal'=>'history'];
$overviewPaths = [
'user-plus'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M19 8v6 M16 11h6',
'users'=>'M16 21v-2a4 4 0 0 0-4-4H6a4 4 0 0 0-4 4v2 M9 11a4 4 0 1 0 0-8 4 4 0 0 0 0 8 M17 4a4 4 0 0 1 0 8 M22 21v-2a4 4 0 0 0-3-4',
'shield'=>'M12 22s8-4 8-11V5l-8-3-8 3v6c0 7 8 11 8 11Z M9 12l2 2 4-4',
'swords'=>'M3 3l6 2 12 12-4 4L5 9 3 3Z M21 3l-6 2-4 4 M7 13l-4 4 4 4 4-4 M14 18l4-4 M6 14l4 4',
'flag'=>'M5 22V3 M5 4c5-5 9 5 15 0v12c-6 5-10-5-15 0',
'door'=>'M4 22h16 M6 22V4h12v18 M10 13h1',
'mail'=>'M3 5h18v14H3z M3 6l9 7 9-7',
'news'=>'M4 4h16v16H4z M8 8h8 M8 12h8 M8 16h5',
'megaphone'=>'M3 9v6h5l11 5V4L8 9H3z M8 15l2 6',
'settings'=>'M12 2v3 M12 19v3 M2 12h3 M19 12h3 M5 5l2 2 M17 17l2 2 M5 19l2-2 M17 7l2-2 M12 19a7 7 0 1 0 0-14 7 7 0 0 0 0 14 M12 15a3 3 0 1 0 0-6 3 3 0 0 0 0 6',
 'terminal'=>'M3 4h18v16H3z M7 8l4 4-4 4 M13 16h4',
 'activity'=>'M2 12h5l3-8 4 16 3-8h5',
 'history'=>'M3 12a9 9 0 1 0 3-7 M3 3v6h6 M12 7v5l4 2'];
?>
<?php
$queuePending = $queueAttention = null;
$recent = null;
try {
    $summary = discord_queue_summary();
    $queuePending = $queueAttention = 0;
    foreach ($summary['counts'] as $entry) {
        if (in_array($entry['state'], ['pending','running'], true)) $queuePending += (int)$entry['total'];
        if (in_array($entry['state'], ['failed','uncertain'], true)) $queueAttention += (int)$entry['total'];
    }
} catch (Throwable $e) {}
try {
    $recent = q("SELECT l.at,l.action,COALESCE(m.status,'unknown') AS status FROM bot_log l LEFT JOIN bot_log_meta m ON m.log_id=l.id ORDER BY l.id DESC LIMIT 4")->fetchAll();
} catch (Throwable $e) {}
$activeAutomations = count(array_filter($automation));
?>
<div class="bot-summary-grid">
  <a class="bot-summary-tile" href="?tab=wars"><span><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="<?= e($overviewPaths['activity']) ?>"/></svg>Automatisations actives</span><strong><?= $activeAutomations ?> <small>/ <?= count($automation) ?></small></strong><small>Wars, raids, donjons et publications</small></a>
  <a class="bot-summary-tile" href="?tab=diagnostic#discord-queue"><span><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="<?= e($overviewPaths['history']) ?>"/></svg>Envois en attente ou en cours</span><strong><?= $queuePending === null ? '—' : $queuePending ?></strong><small>File Discord principale</small></a>
  <a class="bot-summary-tile<?= $queueAttention > 0 ? ' needs-attention' : '' ?>" href="?tab=diagnostic#discord-queue"><span><svg aria-hidden="true" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6"><path d="<?= e($overviewPaths['flag']) ?>"/></svg>Envois à vérifier</span><strong><?= $queueAttention === null ? '—' : $queueAttention ?></strong><small>Échecs et livraisons incertaines</small></a>
</div>
<div class="bot-overview-board">
<?php
foreach ($navigation as $section => $keys):
    if ($keys === ['overview']) continue;
?>
<section aria-label="<?= e($section) ?>" class="bunny-section">
  <h2><?= e($section) ?></h2>
  <div class="bot-war-grid bot-overview">
  <?php foreach ($keys as $key): [$title,$enabled,$target,$description] = $cards[$key]; ?>
<a class="bot-war-card bot-module-link" href="?tab=<?= e($target) ?>"><span class="bot-overview-icon" aria-hidden="true"><svg viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.6" stroke-linecap="round" stroke-linejoin="round"><path d="<?= e($overviewPaths[$overviewIcons[$target]]) ?>"/></svg></span><div class="bot-overview-copy"><h3><?= e($title) ?></h3><p class="muted"><?= e($description) ?></p></div>
<?php if ($target === 'rosters'): ?>
<ul class="bot-dm-states">
<?php foreach (bot_admin_dm_states() as $label=>$activities):
    $active = array_filter($activities);
    $partial = $active && count($active) < count($activities);
?>
    <li>
        <span><?= e($label) ?>
            <?php if ($partial): ?><small><?= e(implode(' · ', array_keys($active))) ?></small><?php endif; ?>
        </span>
        <span class="bot-state<?= $partial?' is-partial':($active?' is-active':'') ?>"><?= $partial?'Partiellement actif':($active?'Actif':'Inactif') ?></span>
    </li>
<?php endforeach; ?>
</ul>
<?php elseif ($target === 'registrations'): ?>
<ul class="bot-dm-states">
  <?php foreach (['Inscriptions'=>bot_registration_enabled(), 'Suppressions'=>bot_registration_enabled(true)] as $event=>$on): ?>
    <li><span><?= e($event) ?></span><span class="bot-state<?= $on?' is-active':'' ?>"><?= $on ? 'Actif' : 'Inactif' ?></span></li>
  <?php endforeach; ?>
</ul>
<?php elseif ($target === 'diagnostic'): ?><span></span><?php elseif ($target === 'journal'): ?><span class="bot-state">50 dernières actions</span>
<?php elseif (isset($automation[$target])): bot_admin_automation_badge($automation[$target]); else: ?>
<span class="bot-state <?= $enabled?'is-active':'' ?>"><?= $enabled?'Actif':'Inactif' ?></span><?php endif; ?><span class="bot-link-hint" aria-hidden="true">›</span></a>
<?php endforeach; ?>
  </div>
</section>
<?php endforeach; ?>
</div>
<section class="bot-war-card bot-recent"><div class="bot-war-heading"><h3>Activité récente</h3><a href="?tab=journal">Voir le journal →</a></div>
<?php if ($recent === null): ?><p class="muted">Journal indisponible.</p><?php elseif (!$recent): ?><p class="muted">Aucune activité enregistrée.</p><?php else: ?>
<?php foreach ($recent as $event): ?><div class="bot-recent-row"><span class="bot-log-status bot-log-<?= e($event['status']) ?>" aria-label="<?= e(['success'=>'Succès','error'=>'Erreur','warning'=>'Avertissement'][$event['status']]??'Non classé') ?>">●</span><span><?= e(['integration_dm'=>'Message privé d’intégration','integration_scan'=>'Surveillance des membres','signup_sent'=>'Notification d’inscription envoyée','save_registration'=>'Réglages des inscriptions enregistrés','test_registration'=>'Test de notification d’inscription'][$event['action']] ?? $event['action']) ?></span><time><?= e(date('d/m H:i',(int)$event['at'])) ?></time></div><?php endforeach; ?>
<?php endif; ?></section>
<section class="bot-war-card bot-overview-footer"><h3>Connexion et diagnostics</h3><p>Les états ci-dessus reflètent les réglages enregistrés, pas un test de connexion en direct. Les actions manuelles restent disponibles lorsque le module automatique est désactivé.</p><div class="bot-actions"><a class="btn btn-ghost" href="?tab=config">Configuration et test de connexion</a><a class="btn btn-ghost" href="?tab=rosters">Diagnostic des convocations</a></div></section>
<?php elseif($tab==='commands'): require __DIR__.'/../src/bot_commands_admin_view.php'; ?>
<?php elseif($tab==='daeva'): require __DIR__.'/../src/bot_daeva_admin_view.php'; ?>
<?php elseif($tab==='registrations'): require __DIR__.'/../src/bot_registrations_admin_view.php'; ?>
<?php elseif($tab==='integration'): require __DIR__.'/../src/bot_integration_admin_view.php'; ?>
<?php elseif($tab==='diagnostic'): require __DIR__.'/../src/bot_diagnostic_view.php'; ?>
<?php elseif($tab==='config'): ?>
<details class="panel admin-fold">
<summary><span>Identifiants Discord</span></summary>
<form method="post" class="bot-form admin-fold-body" autocomplete="off"><?= csrf_field() ?>
<p>Jeton : <?= empty(discord_secrets()['bot_token'])?'Absent':(isset(discord_secrets()['bot_token_encrypted'])?'Chiffré':'Ancien stockage — enregistrer pour chiffrer') ?></p>
<label>Nouveau jeton <input type="password" name="bot_token" autocomplete="new-password" maxlength="250" placeholder="Laisser vide pour conserver le jeton"></label>
<label>Application ID <input name="application_id" required inputmode="numeric" value="<?= e((string)dcfg('application_id')) ?>"></label>
<label>Clé publique <input name="public_key" required maxlength="64" value="<?= e((string)dcfg('public_key')) ?>"></label>
<label>Confirmer le mot de passe du compte <input type="password" name="admin_password" autocomplete="current-password" required></label>
<p class="muted">Le jeton enregistré ne peut pas être consulté. Sauvegarder la clé privée séparément. Configurer l’URL des interactions dans le portail Discord.</p>
<div><button class="btn btn-gold" name="action" value="save_credentials">Enregistrer les identifiants</button></div></form>
</details>
<details class="panel admin-fold">
<summary><span>Liaison Discord OAuth2</span></summary>
<form method="post" class="bot-form admin-fold-body" autocomplete="off"><?= csrf_field() ?>
<label class="ra-switch"><span><strong>Autoriser tous les membres à associer leur compte Discord</strong><small>Permet aux membres de lier leur compte depuis leur profil.</small></span><input type="checkbox" role="switch" name="oauth_enabled" <?= discord_oauth_enabled()?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<label>URL de redirection OAuth2 <input type="url" name="oauth_uri" value="<?= e(discord_oauth_uri()) ?>" placeholder="http://localhost:8080/discord_oauth.php"></label>
<p class="muted">Copier exactement cette URL dans Discord Developer Portal → OAuth2 → Redirects. Utiliser l’adresse réelle du site dans le navigateur.</p>
<label>Client Secret <input type="password" name="oauth_secret" autocomplete="new-password" maxlength="250" placeholder="Laisser vide pour conserver le secret"></label>
<p>Client Secret : <?= empty(discord_secrets()['oauth_secret_encrypted'])?'Absent':'Chiffré (masqué)' ?></p>
<label>Confirmer le mot de passe <input type="password" name="admin_password" autocomplete="current-password" required></label>
<div><button class="btn btn-gold" name="action" value="save_oauth">Enregistrer la liaison OAuth2</button></div></form>
</details>
<details class="panel admin-fold">
<summary><span>Configuration générale</span></summary>
<form method="post" class="bot-form admin-fold-body"><?= csrf_field() ?>
<p>Jeton : <?= empty(discord_secrets()['bot_token'])?'Absent':'Configuré (masqué)' ?></p>
<label class="ra-switch"><span><strong>Activer le bot Discord</strong><small>Autorise le fonctionnement général du bot.</small></span><input type="checkbox" role="switch" name="bot_enabled" <?= bot_bot_enabled()?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<label>Adresse du site <input name="site_url" type="url" value="<?= e((string)dcfg('site_url')) ?>"></label>
<section class="bot-war-card"><h3>Environnement de fonctionnement</h3>
<label class="ra-switch"><span><strong>Activer le mode local / développement</strong><small>Désactive les liens de navigation vers le site depuis Discord.</small></span><input type="checkbox" role="switch" name="local_mode" <?= bot_local_mode()?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<p class="muted">Réglage commun aux Wars, Raids et Donjons. En mode local, les liens de navigation Discord sont désactivés. Les inscriptions et les contrôles de sécurité restent indépendants.</p>
<p>Environnement : <strong><?= bot_local_mode()?'LOCAL':'PRODUCTION' ?></strong></p>
<?php if(bot_local_mode()): ?>
<p class="muted">Liens désactivés par le mode local.</p>
<?php elseif(bot_public_site_url('index.php') !== null): ?>
<p class="muted">Liens autorisés après actualisation des annonces.</p>
<?php else: ?>
<p class="muted">Liens désactivés : renseignez l’adresse HTTPS publique du RaidPlanner. Les adresses locales et les tunnels Cloudflare temporaires ne sont pas utilisables ici.</p>
<?php endif; ?>
</section>
<div><button class="btn btn-gold" name="action" value="save_general">Enregistrer</button> <button class="btn btn-ghost" name="action" value="test_connection" formnovalidate>Tester la connexion Discord</button></div></form>
</details>
<details class="panel admin-fold">
  <summary><span>Serveur Discord</span></summary>
  <div class="bot-form admin-fold-body">
    <p>Charge la liste des salons et des rôles pour les onglets du bot.</p>
    <form method="post">
      <?= csrf_field() ?>
      <button class="btn btn-ghost" name="action" value="load_discord_directory">Charger les salons et les rôles</button>
    </form>
    <p>Choisis et synchronise les commandes dans <a href="?tab=commands">Commandes Discord</a>.</p>
    <p><a href="?tab=diagnostic">Voir le diagnostic</a></p>
  </div>
</details>
<?php elseif($tab==='wars'): ?>
<div class="bot-war-heading"><div><h2>Gestion des Wars</h2><p class="muted">Annonces, inscriptions et rappels sur Discord.</p></div><?php bot_admin_automation_badge($automation[$tab]); ?></div><form method="post" class="bot-form bot-war-form"><?= csrf_field() ?>
<div class="bot-war-grid"><section class="bot-war-card"><h3>Configuration Discord</h3><?php bot_admin_channel_field('Salon des annonces War', 'channel', (string) dcfg('war_channel_id'), true); ?>
<?php bot_admin_channel_field('Salon des compositions', 'compo', (string) (dcfg('compo_channel_id') ?: dcfg('war_channel_id')), emptyLabel: 'Même salon que les annonces'); ?>
<label>Mention des annonces et rappels <select name="war_mention"><?php foreach(['none'=>'Aucune','everyone'=>'@everyone','here'=>'@here','role'=>'Rôle personnalisé'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= (dcfg('war_mention')?:'none')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
<label>Identifiant du rôle (si rôle personnalisé)<input name="war_mention_role" value="<?= e((string)dcfg('war_mention_role')) ?>"></label>
<p class="muted">Les nouvelles annonces et les rappels utilisent cette mention. Les actualisations ne notifient personne.</p>
</section><section class="bot-war-card"><h3>Automatisation</h3><label class="ra-switch"><span><strong>Activer le module War</strong><small>Active les annonces et rappels automatiques des Wars.</small></span><input type="checkbox" role="switch" name="enabled" <?= dcfg('enabled')?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label><label class="ra-switch"><span><strong>Inscriptions depuis Discord</strong><small>Autorise les réponses depuis les boutons Discord.</small></span><input type="checkbox" role="switch" name="war_interactions" <?= dcfg('war_interactions')?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label><p class="muted">Compte Legacy associé à Discord requis. Désactiver ce réglage bloque les clics côté serveur sans couper les annonces.</p><label>Publication à J-2 <input name="post_time" type="time" required value="<?= e(dcfg('post_time')?:'18:00') ?>"></label>
<?php foreach([1440=>'24 heures',60=>'1 heure',15=>'15 minutes'] as $m=>$label): ?><label><input type="checkbox" name="reminders[]" value="<?= $m ?>" <?= in_array($m,dcfg('reminders')??[1440,60,15],true)?'checked':'' ?>> Rappel <?= e($label) ?></label><?php endforeach; ?>
<p class="muted">Les inscriptions actualisent les annonces existantes sans nouvelle notification.</p></section></div><div class="bot-actions"><button class="btn btn-gold" name="action" value="save_wars">Enregistrer</button> <button class="btn btn-ghost" name="action" value="test_wars" formnovalidate>Tester les salons</button></div></form>
<section class="bot-war-card bot-manual"><h3>Gestion des annonces</h3><p>Les actions manuelles ignorent le délai automatique. Les actualisations ne notifient personne.</p>
<?php
$announcementWars = q("SELECT w.*, j.state AS discord_publication_state FROM wars w
    LEFT JOIN discord_jobs j ON j.job_key='war:publish:' || w.id
    WHERE w.cancelled=0 AND w.starts_at>? ORDER BY w.starts_at", [time()])->fetchAll();
?>
<form method="post" class="bot-form bot-war-form"><?= csrf_field() ?><label>War <select name="war_id" required>
<?php foreach ($announcementWars as $w): ?>
<option value="<?= (int) $w['id'] ?>"><?= e(date('d/m/Y H:i', (int) $w['starts_at']).' · '.($w['discord_message_id'] ? 'Publiée' : ($w['discord_publication_state'] === 'uncertain' ? 'Envoi à vérifier' : 'Non publiée'))) ?></option>
<?php endforeach; ?></select></label>
<?php if (in_array('uncertain', array_column($announcementWars, 'discord_publication_state'), true)): ?>
<label><input type="checkbox" name="confirm_retry" value="1"> J’ai vérifié le salon Discord et confirmé l’absence de l’annonce sélectionnée. Autoriser une nouvelle publication.</label>
<?php endif; ?>
<div class="bot-actions"><button class="btn btn-gold" name="action" value="post">Publier l’annonce</button><button class="btn btn-ghost" name="action" value="refresh">Actualiser l’annonce</button><button class="btn btn-ghost" name="action" value="reminder">Envoyer un rappel</button></div><div class="bot-danger"><label><input type="checkbox" name="confirm" value="1"> Confirmer la suppression de l’annonce sélectionnée</label><button class="btn btn-ghost" name="action" value="delete">Supprimer l’annonce Discord</button></div></form></section>
<section class="bot-war-card bot-manual"><h3>Compositions Discord</h3><p class="muted">Publier ou renvoyer la dernière composition officielle, sans envoyer les modifications du brouillon.</p>
<?php $compoWars=q('SELECT * FROM wars WHERE cancelled=0 AND starts_at>? AND published_at IS NOT NULL ORDER BY starts_at ASC',[time()])->fetchAll(); ?>
<?php if (!$compoWars): ?><p>Aucune composition officielle pour les Wars à venir.</p><?php else: ?>
<form method="post" class="bot-form bot-war-form"><?= csrf_field() ?><label>War <select name="war_id" required><?php foreach($compoWars as $w): ?><option value="<?= (int)$w['id'] ?>"><?= e(date('d/m/Y H:i',(int)$w['starts_at']).' · '.(kv_get('bot_compo_messages_'.$w['id'],'[]')!=='[]'?'Déjà envoyée':'À envoyer')) ?></option><?php endforeach; ?></select></label><div class="bot-actions"><button class="btn btn-gold" name="action" value="compo_post">Publier / actualiser la composition</button></div></form><?php endif; ?>
</section><details class="bot-war-card bot-diagnostic"><summary>Diagnostic Discord</summary><p class="muted">À utiliser uniquement pour vérifier les notifications. Le test peut notifier les membres.</p><form method="post" class="bot-form"><?= csrf_field() ?><label><input type="checkbox" name="confirm_mention" value="1" required> Confirmer l’envoi d’une vraie notification avec la mention enregistrée</label><div><button class="btn btn-ghost" name="action" value="test_mention">Tester la mention Discord</button></div></form>
</details>
<?php elseif($tab==='raids'): ?>
<div class="bot-war-heading"><div><h2>Gestion des Raids</h2><p class="muted">Configuration des annonces et des salles sur Discord.</p></div><?php bot_admin_automation_badge($automation[$tab]); ?></div>
<form method="post" class="bot-form bot-war-form"><?= csrf_field() ?>
<div class="bot-war-grid">
<section class="bot-war-card"><h3>Configuration Discord</h3>
<?php bot_admin_channel_field('Salon des annonces Raids', 'raid_channel_id', (string) dcfg('raid_channel_id')); ?>
<label>Mention des nouvelles annonces <select name="raid_mention"><?php foreach(['none'=>'Aucune','everyone'=>'@everyone','here'=>'@here','role'=>'Rôle personnalisé'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= (dcfg('raid_mention')?:'none')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
<label>Identifiant du rôle (si rôle personnalisé)<input name="raid_mention_role" pattern="[0-9]{17,20}" value="<?= e((string)dcfg('raid_mention_role')) ?>"></label>
<p class="muted">Le message de test ne notifie personne.</p></section>
<section class="bot-war-card"><h3>Automatisation</h3>
<label class="ra-switch"><span><strong>Activer les annonces Raids</strong><small>Publie les annonces des salles de raid.</small></span><input type="checkbox" role="switch" name="raid_enabled" <?= dcfg('raid_enabled')?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<label class="ra-switch"><span><strong>Inscriptions depuis Discord</strong><small>Autorise les inscriptions depuis Discord.</small></span><input type="checkbox" role="switch" name="raid_interactions" <?= dcfg('raid_interactions')?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<p class="muted">Active la création des salles dans <a href="?tab=commands">Commandes Discord</a>.</p>
<p class="muted">Les inscriptions, la gestion et les créations de salles suivent les permissions et les règles de Legacy.</p></section>
</div><div class="bot-actions"><button class="btn btn-gold" name="action" value="save_raids">Enregistrer</button><button class="btn btn-ghost" name="action" value="test_raids" formnovalidate>Tester le salon Discord</button></div></form>
<?php elseif($tab==='dungeons'): ?>
<div class="bot-war-heading"><div><h2>Gestion des Donjons</h2><p class="muted">Configuration des annonces et des salles sur Discord.</p></div><?php bot_admin_automation_badge($automation[$tab]); ?></div>
<form method="post" class="bot-form bot-war-form"><?= csrf_field() ?>
<div class="bot-war-grid">
<section class="bot-war-card"><h3>Configuration Discord</h3>
<?php bot_admin_channel_field('Salon des annonces Donjons', 'dungeon_channel_id', (string) dcfg('dungeon_channel_id')); ?>
<label>Mention des nouvelles annonces <select name="dungeon_mention"><?php foreach(['none'=>'Aucune','everyone'=>'@everyone','here'=>'@here','role'=>'Rôle personnalisé'] as $k=>$v): ?><option value="<?= e($k) ?>" <?= (dcfg('dungeon_mention')?:'none')===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label>
<label>Identifiant du rôle (si rôle personnalisé)<input name="dungeon_mention_role" pattern="[0-9]{17,20}" value="<?= e((string)dcfg('dungeon_mention_role')) ?>"></label>
<p class="muted">Le message de test ne notifie personne.</p></section>
<section class="bot-war-card"><h3>Automatisation</h3>
<label class="ra-switch"><span><strong>Activer les annonces Donjons</strong><small>Publie les annonces des salles de donjon.</small></span><input type="checkbox" role="switch" name="dungeon_enabled" <?= dcfg('dungeon_enabled')?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<label class="ra-switch"><span><strong>Inscriptions depuis Discord</strong><small>Autorise les inscriptions depuis Discord.</small></span><input type="checkbox" role="switch" name="dungeon_interactions" <?= dcfg('dungeon_interactions')?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<p class="muted">Active la création des salles dans <a href="?tab=commands">Commandes Discord</a>.</p>
<p class="muted">Les inscriptions, la gestion et les créations de salles suivent les permissions et les règles de Legacy.</p></section>
</div><div class="bot-actions"><button class="btn btn-gold" name="action" value="save_dungeons">Enregistrer</button><button class="btn btn-ghost" name="action" value="test_dungeons" formnovalidate>Tester le salon Discord</button></div></form>
<?php elseif(isset(bot_portal_modules()[$tab])): require __DIR__.'/../src/bot_portal_admin_view.php'; ?>
<?php elseif($tab==='rosters'): ?>
<div class="bot-war-heading"><div><h2>Messages privés des activités</h2><p class="muted">Les invitations sont gérées sur Legacy. Le bot peut aussi les notifier en privé.</p></div></div>
<div class="bot-war-grid bot-private-grid"><section class="bot-war-card">
<h2>Invitations individuelles</h2>
<p class="muted">Legacy gère les invitations dans Salles. Active les messages privés pour proposer aussi les boutons Accepter et Refuser sur Discord aux membres qui ont lié leur compte.</p>
<form method="post" class="bot-form"><?= csrf_field() ?>
<?php foreach (BOT_INVITE_OPTIONS as $key=>$label): ?>
<label class="ra-switch"><span><strong><?= e($label) ?></strong></span><input type="checkbox" role="switch" name="invite_<?= e($key) ?>" value="1" <?= kv_get('bot_invite_'.$key)==='1'?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<?php endforeach; ?>
<p class="muted">Ces interrupteurs concernent les MP et leurs boutons. Les invitations et les réponses sur Legacy restent disponibles. Le rappel à 24 h suit le réglage des convocations.</p>
<div><button class="btn btn-gold" name="action" value="save_invites">Enregistrer les invitations</button></div>
</form></section>
<?php $notice = bot_status_settings(); ?>
<section class="bot-war-card">
<h2>Changements de statut</h2>
<p class="muted">Un MP informe le joueur quand il passe titulaire ou réserviste, y compris lors de l’intégration des réservistes. Le bot général et la liaison Discord sont nécessaires.</p>
<form method="post" class="bot-form"><?= csrf_field() ?>
<?php foreach (['enabled'=>'Activer les MP de changement de statut'] + BOT_STATUS_KINDS as $key=>$label): ?>
<label class="ra-switch"><span><strong><?= e($label) ?></strong></span>
<input type="checkbox" role="switch" name="status_<?= e($key) ?>" value="1" <?= $notice[$key]?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<?php endforeach; ?>
<label>Délai avant le départ (heures)
<input type="number" name="status_hours" min="1" max="8760" step="1" required value="<?= (int)$notice['hours'] ?>"></label>
<p class="muted">La limite est incluse. Seules les salles avec une date de départ sont concernées. L’inscription initiale et les déplacements entre places du même groupe restent silencieux.</p>
<div><button class="btn btn-gold" name="action" value="save_room_status">Enregistrer les notifications de statut</button></div>
</form>
</section>
<section class="bot-war-card"><h2>Convocations des rosters</h2><h3>Notifications automatiques</h3><p class="muted">Les réglages sont appliqués après enregistrement. Aucun envoi de test automatique.</p>
<form method="post" class="bot-form"><?= csrf_field() ?>
<?php foreach(['enabled'=>'Activer les convocations privées','updates'=>'Actualiser lors des modifications','cancel'=>'Notifier les annulations','reminder'=>'Rappel aux membres sans réponse (24 h avant)'] as $key=>$label): ?>
<label class="ra-switch"><span><strong><?= e($label) ?></strong></span><input type="checkbox" role="switch" name="roster_<?= e($key) ?>" value="1" <?= kv_get('bot_roster_'.$key,in_array($key,['updates','cancel'],true)?'1':'0')==='1'?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<?php endforeach; ?><div><button class="btn btn-gold" name="action" value="save_roster_notifications">Enregistrer</button></div></form></section>
</div><section class="bot-war-card"><form method="post" class="bot-form"><?= csrf_field() ?>
<label class="ra-switch"><span><strong>Mode diagnostic</strong><small>Affiche uniquement les outils de dépannage, sans modifier les automatismes.</small></span><input type="checkbox" role="switch" name="diagnostic" <?= kv_get('bot_roster_diagnostic_visible')==='1'?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label>
<button class="btn btn-gold" name="action" value="save_roster_diagnostic">Appliquer</button></form></section>
<?php if(kv_get('bot_roster_diagnostic_visible')==='1'): ?>
<section class="bot-war-card">
<h3>Diagnostic des messages privés</h3>
<p class="muted">Test manuel vers ton propre compte Discord, indépendant du CRON et de l’activation des convocations. Aucun autre membre ne sera contacté.</p>
<p>Compte Discord : <?= preg_match('/^\d{17,20}$/D',(string)($me['discord_id']??''))?'Lié':'Non lié' ?> · Bot général : <?= bot_bot_enabled()?'Actif':'Inactif' ?></p>
<form method="post" class="bot-form"><?= csrf_field() ?><div class="bot-actions"><button class="btn btn-gold" name="action" value="test_roster_dm">Envoyer un message privé de test</button></div></form>
<p class="muted">Le résultat apparaît après le test et dans le journal d’activité.</p>
</section>
<section class="bot-war-card">
<h3>Diagnostic des convocations</h3>
<?php $diagnostic=bot_roster_diagnostic(); $last=(int)kv_get('bot_roster_last_run'); ?>
<?php $counts=array_count_values(array_column($diagnostic,'state')); ?>
<div class="bot-war-grid"><?php foreach(['En attente','Envoyée','Discord non lié','Autres états'] as $state): ?><div class="bot-state"><?= e($state) ?> : <?= $state==='Autres états'?count($diagnostic)-($counts['En attente']??0)-($counts['Envoyée']??0)-($counts['Discord non lié']??0):($counts[$state]??0) ?></div><?php endforeach; ?></div>
<p>Entrées suivies : <?= count($diagnostic) ?> · Module : <?= bot_roster_enabled()?'Actif':'Inactif' ?> · Dernier traitement : <?= $last?e(date('d/m/Y H:i:s',$last)):'Jamais' ?></p>
<?php foreach(array_slice($diagnostic,0,100) as $entry): ?><p><?= e('Sortie #'.$entry['room'].' · '.$entry['name'].' · '.$entry['state']) ?></p><?php endforeach; ?>
<?php if (!$diagnostic): ?><p>Aucune convocation enregistrée.</p><?php endif; ?>
<form method="post" class="bot-form"><?= csrf_field() ?><div class="bot-actions"><button class="btn btn-gold" name="action" value="process_roster_notifications" <?= bot_roster_enabled()?'':'disabled' ?>>Traiter les convocations en attente</button></div></form>
<p class="muted">Attention : ce traitement peut envoyer des messages réels aux destinataires en attente (cinq traitements maximum).</p>
</section>
<?php endif; ?>
<?php elseif($tab==='journal'): ?>
<?php bot_log_prepare(); bot_log_trim();
$modules=['wars'=>'Wars','raids'=>'Raids','dungeons'=>'Donjons','rosters'=>'Rosters','commands'=>BOT_COMMANDS_MODULE,'daeva'=>BOT_DAEVA_MODULE,'integration'=>BOT_INTEGRATION_MODULE,'registrations'=>BOT_REGISTRATION_MODULE,'oauth'=>'OAuth2','config'=>'Configuration','overview'=>'Vue d’ensemble','journal'=>'Journal','unknown'=>'Ancien journal'] + bot_portal_modules();
$statuses=['success'=>'Succès','error'=>'Erreur','warning'=>'Avertissement','unknown'=>'Non classé'];
$module=is_string($_GET['module']??null)&&isset($modules[$_GET['module']])?$_GET['module']:'';
$status=is_string($_GET['status']??null)&&isset($statuses[$_GET['status']])?$_GET['status']:'';
$where=[];$args=[];
if($module!==''){$where[]="COALESCE(m.module,'unknown')=?";$args[]=$module;}
if($status!==''){$where[]="COALESCE(m.status,'unknown')=?";$args[]=$status;}
$sql=' FROM bot_log l LEFT JOIN bot_log_meta m ON m.log_id=l.id'.($where?' WHERE '.implode(' AND ',$where):'');
$total=(int)q('SELECT COUNT(*)'.$sql,$args)->fetchColumn(); $pages=max(1,(int)ceil($total/10)); $page=max(1,min($pages,(int)($_GET['page']??1)));
$rows=q("SELECT l.*,COALESCE(m.module,'unknown') AS module,COALESCE(m.status,'unknown') AS status".$sql.' ORDER BY l.id DESC LIMIT 10 OFFSET ?',array_merge($args,[($page-1)*10]))->fetchAll(); ?>
<section class="bot-war-card"><h2>Journal d’activité</h2><p class="muted">50 dernières actions maximum. Les événements importants et les erreurs restent enregistrés.</p>
<form method="post" class="bot-form"><?= csrf_field() ?><label class="ra-switch"><span><strong>Journalisation détaillée</strong><small>Ajoute les événements techniques de synchronisation.</small></span><input type="checkbox" role="switch" name="verbose" <?= kv_get('bot_log_verbose')==='1'?'checked':'' ?>><span class="ra-track" aria-hidden="true"></span></label><button class="btn btn-gold" name="action" value="save_log_preferences">Appliquer</button></form></section>
<section class="bot-war-card"><h3>Historique</h3><form method="get" class="bot-form"><input type="hidden" name="tab" value="journal"><div class="bot-war-grid"><label>Module<select name="module"><option value="">Tous</option><?php foreach($modules as $k=>$v): ?><option value="<?= e($k) ?>" <?= $module===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label><label>Statut<select name="status"><option value="">Tous</option><?php foreach($statuses as $k=>$v): ?><option value="<?= e($k) ?>" <?= $status===$k?'selected':'' ?>><?= e($v) ?></option><?php endforeach; ?></select></label></div><button class="btn btn-gold">Filtrer</button></form>
<div class="bot-log"><?php foreach($rows as $r): ?><div class="bot-log-entry"><span class="bot-log-status bot-log-<?= e($r['status']) ?>"><?= e($statuses[$r['status']]??'Non classé') ?></span> <strong><?= e($modules[$r['module']]??'Autre') ?></strong><p><?= e(date('d/m/Y H:i:s',(int)$r['at']).' · '.$r['actor'].' · '.$r['action'].($r['war_id']?' · #'.$r['war_id']:'')) ?></p><p><?= e($r['status']==='unknown'?'Événement antérieur à la classification.':$r['result']) ?></p></div><?php endforeach; ?><?php if(!$rows): ?><p>Aucun événement.</p><?php endif; ?></div>
<nav class="bot-actions" aria-label="Pagination"><?php for($i=1;$i<=$pages;$i++): ?><a class="btn <?= $i===$page?'btn-gold':'btn-ghost' ?>" href="?<?= e(http_build_query(['tab'=>'journal','module'=>$module,'status'=>$status,'page'=>$i])) ?>" <?= $i===$page?'aria-current="page"':'' ?>><?= $i ?></a><?php endfor; ?></nav><p class="muted"><?= $total ?> événement(s)</p></section>
<section class="bot-war-card bot-maintenance"><h3>Maintenance du journal</h3><form method="post" class="bot-form"><?= csrf_field() ?><label><input type="checkbox" name="confirm" required> Confirmer la suppression de tout le journal</label><button class="btn btn-ghost" name="action" value="clear_log">Vider le journal</button></form></section>
<?php else: ?><h2><?= e($tabs[$tab]) ?></h2><p>À venir.</p><?php endif; ?>
</section><?php page_footer(); ?>
