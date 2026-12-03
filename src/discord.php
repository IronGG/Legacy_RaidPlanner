<?php
declare(strict_types=1);

/*
 * Bot Discord des wars. Il fonctionne par « interactions HTTP » : pas de programme allumé en permanence,
 * c'est Discord qui appelle public/discord.php à chaque clic (requête signée Ed25519).
 *
 *  - Le bot poste le message d'une war (compteurs par rôle, boutons de réponse) dans le salon des wars :
 *    bouton « Publier sur Discord » de la page War, ou tout seul « auto_post_hours » avant (public/cron.php).
 *  - Un clic : les interactions War utilisent uniquement un compte Discord déjà lié manuellement.
 *  - Une réponse donnée sur le site met aussi le message à jour (au plus une modification toutes les 2 s).
 *  - Annonce « compo publiée » et rappel avant la war dans le salon.
 * Réglages non secrets : 'discord' dans config.php. Jeton du bot et clé du cron : data/discord.php (bin/discord.php setup).
 */

final class DiscordError extends UserError {}
require_once __DIR__ . "/discord_credentials.php";
require_once __DIR__ . "/bot_diagnostic.php";

const DISCORD_API      = 'https://discord.com/api/v10';
const DISCORD_SYNC_GAP = 2;      // secondes minimum entre deux modifications d'un même message
const DISCORD_EPHEMERAL = 64;    // message visible seulement par la personne qui a cliqué
const DISCORD_STATUS_STYLE = ['present' => 3, 'late' => 1, 'tentative' => 2, 'bench' => 2, 'absent' => 4]; // vert, bleu, gris, gris, rouge
const DISCORD_STATUS_MARK  = ['late' => ' ⏳', 'tentative' => ' ❔'];

/** Réglage du bot (config.php > 'discord'). */
function dcfg(string $key): mixed
{
    $defaults = (array) (cfg('discord') ?? []);
    if (in_array($key, ['application_id','public_key'], true)) {
        $private = discord_secrets();
        if (isset($private[$key])) return $private[$key];
    }
    $editable = ['raid_enabled','raid_interactions','raid_create','raid_channel_id','raid_mention','raid_mention_role','local_mode','dungeon_enabled','dungeon_interactions','dungeon_create','dungeon_channel_id','dungeon_mention','dungeon_mention_role','bot_enabled','enabled','war_interactions','application_id','guild_id','war_channel_id','site_url','auto_post_hours','remind_minutes','announce_compo','post_time','reminders','compo_channel_id','war_mention','war_mention_role'];
    if (in_array($key, $editable, true)) {
        $saved = json_decode(kv_get('bot_settings', '{}'), true);
        if (is_array($saved) && array_key_exists($key, $saved)) return $saved[$key];
    }
    return $defaults[$key] ?? null;
}

/** Secrets du serveur : jeton du bot et clé du cron (data/discord.php, hors du site et de git). */
function discord_secrets(bool $reload = false): array
{
    static $s = null;
    if ($s === null || $reload) {
        $s = discord_credentials_read();
    }
    return $s;
}

/** Le bot peut poster : activé, identifiants renseignés et jeton présent. */
function bot_bot_enabled(): bool
{
    return (bool) (dcfg('bot_enabled') ?? true);
}

function discord_enabled(): bool
{
    return bot_bot_enabled() && (bool) dcfg('enabled') && (string) dcfg('application_id') !== '' && (string) dcfg('guild_id') !== ''
        && (string) dcfg('war_channel_id') !== '' && (string) (discord_secrets()['bot_token'] ?? '') !== '';
}

/** Vérifie qu'une requête vient bien de Discord (signature Ed25519 de l'horodatage + corps). */
function discord_verify(string $sigHex, string $timestamp, string $body): bool
{
    $key = (string) dcfg('public_key');
    if (!function_exists('sodium_crypto_sign_verify_detached')) return false;
    if (strlen($sigHex) !== 128 || !ctype_xdigit($sigHex) || strlen($key) !== 64 || !ctype_xdigit($key) || !ctype_digit($timestamp)) return false;
    if (abs(time() - (int) $timestamp) > 300) return false; // vieille requête rejouée
    try {
        return sodium_crypto_sign_verify_detached(hex2bin($sigHex), $timestamp . $body, hex2bin($key));
    } catch (SodiumException) {
        return false;
    }
}

/** Appel à l'API de Discord (JSON). Lance DiscordError avec un message lisible si Discord refuse. */
function discord_api(string $method, string $path, ?array $json = null, bool $auth = true): array
{
    if (!function_exists('curl_init')) throw new DiscordError("L'extension cURL de PHP manque sur ce serveur.");
    $base = rtrim((string) (dcfg('api_base') ?: DISCORD_API), '/');
    $headers = ['Accept: application/json', 'User-Agent: DiscordBot (' . (dcfg('site_url') ?: 'https://localhost') . ', 1.0)'];
    if ($auth) $headers[] = 'Authorization: Bot ' . (discord_secrets()['bot_token'] ?? '');
    $ch = curl_init($base . $path);
    curl_setopt_array($ch, [
        CURLOPT_CUSTOMREQUEST  => $method,
        CURLOPT_RETURNTRANSFER => true,
        CURLOPT_TIMEOUT        => 8,
        CURLOPT_CONNECTTIMEOUT => 4,
        CURLOPT_FOLLOWLOCATION => false,
    ]);
    if ($json !== null) {
        // La bannière locale est transmise directement à Discord, même sous Docker.
        $dungeonImage = $json['_bot_dungeon_image'] ?? null;
        unset($json['_bot_dungeon_image']);
        $banner = $json['_bot_banner'] ?? null;
        $image = $json['_bot_compo_image'] ?? null;
        unset($json['_bot_compo_image']);
        unset($json['_bot_banner']);
        if ($dungeonImage !== null) {
            $json['attachments'] = [['id'=>0,'filename'=>$dungeonImage['name']]];
            curl_setopt($ch, CURLOPT_POSTFIELDS, ['payload_json'=>json_encode($json, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'files[0]'=>new CURLFile($dungeonImage['path'],$dungeonImage['mime'],$dungeonImage['name'])]);
        } elseif ($image !== null) {
            $json['attachments'] = [['id'=>0,'filename'=>'composition.png']];
            curl_setopt($ch, CURLOPT_POSTFIELDS, ['payload_json'=>json_encode($json, JSON_UNESCAPED_UNICODE | JSON_THROW_ON_ERROR), 'files[0]'=>new CURLFile($image,'image/png','composition.png')]);
        } elseif ($banner !== null) {
            $json['attachments'] = [['id'=>0, 'filename'=>'war-army.webp']];
            curl_setopt($ch, CURLOPT_POSTFIELDS, [
                'payload_json'=>json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR),
                'files[0]'=>new CURLFile($banner, 'image/webp', 'war-army.webp'),
            ]);
        } else {
            $headers[] = 'Content-Type: application/json';
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($json, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES));
        }
    }
    curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);
    if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
        curl_setopt($ch, CURLOPT_SSL_OPTIONS, CURLSSLOPT_NATIVE_CA);
    }
    $diagStart=hrtime(true);
    $body = curl_exec($ch);
    $code = (int) curl_getinfo($ch, CURLINFO_RESPONSE_CODE);
    $err = curl_error($ch);
    bot_diag_queue('api', in_array($method,['GET','POST','PATCH','DELETE','PUT'],true)?$method:'Autre', (hrtime(true)-$diagStart)/1e6,$code,$body===false?'Transport':($code>=400?'Erreur HTTP':'Réponse'));
    unset($ch);
    if ($body === false) throw new DiscordError("Discord injoignable ($err).");
    $data = json_decode((string) $body, true);
    if ($code === 429) throw new DiscordError('Discord limite les envois pour le moment ; nouvel essai sous peu.', 429);
    if ($code === 401) throw new DiscordError('Jeton du bot refusé par Discord : refais « php bin/discord.php setup ».', 401);
    if ($code === 403 && (int)($data['code'] ?? 0) === 50007) throw new DiscordError('Discord HTTP 403 / code 50007 : impossible d’envoyer un message privé à cet utilisateur.', 403);
    if ($code === 403) throw new DiscordError('Le bot n\'a pas les droits nécessaires dans ce salon (voir, envoyer des messages, intégrer des liens).', 403);
    if ($code === 404) throw new DiscordError('Discord ne trouve pas le salon ou le message (supprimé ?).', 404);
    if ($code >= 400) throw new DiscordError('Discord a refusé la demande (' . $code . (isset($data['message']) ? ' : ' . $data['message'] : '') . ').', $code);
    return is_array($data) ? $data : [];
}

/** Adresse complète d'une page du site (liens dans les messages Discord). */
function discord_site_url(string $page): string
{
    $base = rtrim((string) dcfg('site_url'), '/');
    return $base === '' ? '' : $base . '/' . ltrim($page, '/');
}

/** Lien HTTPS du site public ; jamais le tunnel réservé aux interactions. */
function bot_public_war_url(int $id): ?string
{
    return bot_public_site_url('war.php?w='.$id);
}

/** Environnement commun à tous les modules ; local par défaut. */
function bot_local_mode(): bool
{
    return (bool) (dcfg('local_mode') ?? true);
}

function bot_public_site_url(string $page): ?string
{
    if (bot_local_mode()) return null;
    $url = discord_site_url($page);
    if (!filter_var($url, FILTER_VALIDATE_URL)) return null;
    $parts = parse_url($url);
    $host = strtolower(rtrim((string)($parts['host'] ?? ''), '.'));
    if (($parts['scheme'] ?? '') !== 'https' || isset($parts['user']) || isset($parts['pass'])
        || !str_contains($host, '.') || filter_var($host, FILTER_VALIDATE_IP)
        || preg_match('/(?:^|\.)(?:localhost|local|internal|test|invalid|example|lan|trycloudflare\.com)$/D', $host)) return null;
    return $url;
}

/** Bouton de navigation commun, indépendant des inscriptions Discord. */
function bot_site_button(string $page, string $label, string $id): array
{
    $url = bot_public_site_url($page);
    $button = ['type'=>2,'label'=>$label,'emoji'=>['name'=>'🌐']];
    return $url !== null
        ? $button + ['style'=>5,'url'=>$url]
        : $button + ['style'=>2,'custom_id'=>$id,'disabled'=>true];
}

/** Lien vers le message Discord d'une war. */
function discord_message_link(array $war): string
{
    return $war['discord_message_id']
        ? 'https://discord.com/channels/' . dcfg('guild_id') . '/' . $war['discord_channel_id'] . '/' . $war['discord_message_id'] : '';
}

/** Texte sans mise en forme Markdown involontaire (un « _ » dans un pseudo ne doit pas passer en italique). */
function discord_escape(string $s): string
{
    return preg_replace('/([\\\\*_~`|>#\[\]()-])/u', '\\\\$1', $s) ?? $s;
}

/** Liste de joueurs pour un champ du message (1024 caractères au plus par champ). */
function discord_names(array $players, bool $inline = false): string
{
    $emojis = (array) dcfg('class_emojis');
    $parts = [];
    $len = 0;
    foreach (array_values($players) as $i => $s) {
        $line = (isset($emojis[$s['classe']]) ? $emojis[$s['classe']] . ' ' : '') . discord_escape($s['pseudo'])
            . ($s['cp'] !== null && $s['cp'] !== '' && !$inline ? ' · ' . fmt_cp($s['cp']) : '') . (DISCORD_STATUS_MARK[$s['status']] ?? '');
        if ($len + mb_strlen($line) + 1 > 980) {
            $parts[] = '… et ' . (count($players) - $i) . ' autre' . (count($players) - $i > 1 ? 's' : '');
            break;
        }
        $parts[] = $line;
        $len += mb_strlen($line) + 1;
    }
    return $parts ? implode($inline ? ', ' : "\n", $parts) : '—';
}

/** Les inscriptions Discord sont indépendantes des annonces automatiques. */
function bot_war_interactions_enabled(): bool
{
    return bot_bot_enabled() && (bool) dcfg('war_interactions')
        && (string) dcfg('application_id') !== '' && (string) dcfg('guild_id') !== '';
}

/** Boutons publics ; les choix de personnage et d'horaire restent privés. */
function bot_war_preview_components(array $war): array
{
    $id = (int) $war['id'];
    $active = bot_war_interactions_enabled() && war_signup_open($war);
    $marks = ['present'=>'🟢','late'=>'🟠','tentative'=>'🟡','bench'=>'🔵','absent'=>'🔴'];
    $buttons = [];
    foreach (WAR_STATUSES as $key => $label) {
        $buttons[] = ['type'=>2,'style'=>DISCORD_STATUS_STYLE[$key], 'label'=>$label,
            'emoji'=>['name'=>$marks[$key]], 'custom_id'=>"bot:war:$id:status:$key", 'disabled'=>!$active];
    }
    $rows = [['type'=>1,'components'=>$buttons]];
    $hours = [];
    foreach (war_arrival_options($war) as $hour) {
        if (!preg_match('/^\d{2}:\d{2}$/D', $hour)) continue;
        $hours[] = ['type'=>2,'style'=>2,'label'=>str_replace(':','h',$hour),
            'emoji'=>['name'=>'🕒'],'custom_id'=>"bot:war:$id:arrival:$hour",'disabled'=>!$active];
    }
    foreach (array_chunk($hours, 5) as $chunk) $rows[] = ['type'=>1,'components'=>$chunk];
    // Le choix du personnage et la confirmation seront privés, après vérification du compte lié.
    $rows[] = ['type'=>1,'components'=>[bot_site_button('war.php?w='.$id,'Ouvrir le RaidPlanner',"bot:war:$id:site")]];
    return $rows;
}

/** Message Discord d'une war : compteurs par rôle (comme Raid-Helper) et boutons de réponse. */
function discord_war_message(array $war): array
{
    $signups = war_signups((int)$war['id']);
    $counts = war_counts($signups);
    $lines = ['📅 <t:'.$war['starts_at'].':D> · **<t:'.$war['starts_at'].':t>**', '⏳ <t:'.$war['starts_at'].':R>'];
    if ($war['cancelled']) $lines[] = '❌ **War annulée**';
    elseif (war_phase($war) === 'past') $lines[] = '**War terminée**';
    if ($war['message']) $lines[] = mb_substr((string)$war['message'],0,500);
    $marks = ['present'=>'🟢','late'=>'🟠','tentative'=>'🟡','bench'=>'🔵','absent'=>'🔴'];
    $status = [];
    foreach (WAR_STATUSES as $key=>$label) $status[] = $marks[$key].' '.$label.' : **'.$counts[$key].'**';
    $status[] = '👥 Total des réponses : **'.array_sum($counts).'**';
    $hours = array_fill_keys(war_arrival_options($war),0);
    $roles = array_fill_keys(war_roles_order(),0);
    foreach ($signups as $r) {
        if ($r['status']==='present') { $h=$r['arrival_time'] ?: 'Non précisé'; $hours[$h]=($hours[$h]??0)+1; }
        if (in_array($r['status'], ['present','late','tentative'],true)) $roles[$r['role']]=($roles[$r['role']]??0)+1;
    }
    $roleLines=[]; foreach (['Tank','Support','Soin','DPS'] as $role) if (isset($roles[$role])) $roleLines[]=$role.' — **'.$roles[$role].'**';
    $hourLines=[]; foreach ($hours as $h=>$n) $hourLines[]=$h.' — **'.$n.'**';
    $text=static fn(string $v): array => ['type'=>10,'content'=>$v];
    $sep=['type'=>14,'divider'=>true,'spacing'=>1];
    $parts=[$text("**LÉGION LEGACY • AION 2**\n# ⚔️ ".mb_substr(war_title($war),0,240)."\n".implode("\n",$lines)), $sep,
        $text("### 📋 État des inscriptions\n".implode('  ·  ',array_slice($status,0,2))."\n".implode('  ·  ',array_slice($status,2,2))."\n".implode('  ·  ',array_slice($status,4))),$sep,
        $text("### 🕒 Horaires de présence\n".implode('  ·  ',$hourLines)."\n### 🛡️ Répartition des rôles\n".implode('  ·  ',$roleLines)),$sep];
    $banner=APP_ROOT.'/public/assets/Background/war-army.webp';
    $payload=['flags'=>32768,'content'=>null,'embeds'=>[],'allowed_mentions'=>['parse'=>[]]];
    if (is_file($banner) && is_readable($banner)) { $payload['_bot_banner']=$banner; $parts[]=['type'=>12,'items'=>[['media'=>['url'=>'attachment://war-army.webp']]]]; }
    $parts[]=$text(bot_war_interactions_enabled() && war_signup_open($war) ? "**Inscription**\nChoisis ton statut ou ton horaire. La sélection du personnage est privée." : "**Inscription**\nBoutons en aperçu — inscrivez-vous sur le RaidPlanner.");
    foreach(bot_war_preview_components($war) as $row) $parts[]=$row;
    $parts[]=$text('-# Bot Discord — Dernière synchronisation <t:'.time().':t>');
    $payload['components']=[['type'=>17,'accent_color'=>$war['cancelled']?0xE46A5C:0xE3B866,'components'=>$parts]];
    $mention=kv_get('bot_war_ping_'.(int)$war['id'], '');
    if ((string)$mention!=='') array_unshift($payload['components'],['type'=>10,'content'=>$mention]);
    return $payload;
}

/* ---------------------------------------------------------------------------------------------------------
 * Liaison des comptes : l'identifiant Discord est la clé ; le pseudo ne sert qu'au tout premier clic.
 * ------------------------------------------------------------------------------------------------------- */

/** « [Legacy]Junee » → « Junee » ; « 𝕰𝖑𝖊𝖓𝖆 » → « Elena » ; garde lettres, chiffres, - et _. */
function discord_clean_name(string $s): string
{
    if (class_exists('Normalizer')) $s = Normalizer::normalize($s, Normalizer::FORM_KC) ?: $s;
    do {
        $before = $s;
        $s = preg_replace('/^\s*(?:\[[^\]]*\]|\([^)]*\)|\{[^}]*\})\s*/u', '', $s) ?? $s; // tags de guilde en tête
    } while ($s !== $before);
    return preg_replace('/[^\p{L}\p{N}_\-]+/u', '', $s) ?? '';
}

/** Pseudos possibles d'un membre Discord : pseudo du serveur, nom d'affichage, nom d'utilisateur, et leurs morceaux. */
function discord_name_candidates(array $dm): array
{
    $user = (array) ($dm['user'] ?? []);
    $out = [];
    foreach ([$dm['nick'] ?? null, $user['global_name'] ?? null, $user['username'] ?? null] as $src) {
        if (!is_string($src) || trim($src) === '') continue;
        $whole = discord_clean_name($src);
        $stripped = preg_replace('/^\s*(?:\[[^\]]*\]|\([^)]*\)|\{[^}]*\})\s*/u', '', $src) ?? $src;
        $parts = array_map('discord_clean_name', preg_split('/[|\/\\\\,;•·]+|\s+/u', $stripped) ?: []);
        foreach ([$whole, ...$parts] as $c) {
            if ($c !== '' && validate_pseudo($c) === null && !isset($out[mb_strtolower($c)])) $out[mb_strtolower($c)] = $c;
        }
    }
    return array_values($out);
}

/**
 * Membre du site pour la personne qui a cliqué. Lie ou crée le profil au premier clic si $create.
 * Renvoie [membre, note à lui montrer ou null]. Lance DiscordError (message à montrer) si c'est impossible.
 */
function discord_member_for(array $dm, bool $create = true): array
{
    $user = (array) ($dm['user'] ?? []);
    $did = (string) ($user['id'] ?? '');
    if ($did === '' || !ctype_digit($did)) throw new DiscordError('Compte Discord inconnu.');
    $required = array_map('strval', (array) dcfg('member_role_ids'));
    if ($required && !array_intersect($required, array_map('strval', (array) ($dm['roles'] ?? [])))) {
        throw new DiscordError('Réservé aux membres de la légion ' . cfg('aion_legion') . ' (il te manque le rôle Discord de la légion).');
    }
    $display = (string) ($dm['nick'] ?? $user['global_name'] ?? $user['username'] ?? '');
    return tx(function () use ($did, $display, $dm, $create) {
        $m = q('SELECT * FROM members WHERE discord_id = ?', [$did])->fetch();
        if ($m) {
            if ((string) $m['discord_name'] !== $display) q('UPDATE members SET discord_name = ? WHERE id = ?', [$display, $m['id']]);
            return [$m, null];
        }
        $cands = discord_name_candidates($dm);
        $found = [];
        foreach ($cands as $c) {
            foreach (q('SELECT * FROM members WHERE pseudo = ?', [$c])->fetchAll() as $row) $found[(int) $row['id']] = $row;
        }
        $free = array_filter($found, fn($r) => $r['discord_id'] === null);
        if (count($free) === 1) {
            $m = reset($free);
            q('UPDATE members SET discord_id = ?, discord_name = ?, updated_at = ? WHERE id = ?', [$did, $display, time(), $m['id']]);
            return [member_by_id((int) $m['id']), 'Ton compte Discord est maintenant lié au profil « ' . $m['pseudo'] . ' » du site.'];
        }
        if (count($free) > 1) {
            throw new DiscordError('Plusieurs profils du site correspondent à ton pseudo (' . names_list(array_column($free, 'pseudo')) . '). Demande à un officier de lier ton compte.');
        }
        if ($found) {
            throw new DiscordError('Le profil « ' . reset($found)['pseudo'] . ' » est déjà lié à un autre compte Discord. Demande à un officier.');
        }
        if (!$create) {
            throw new DiscordError('Ton compte Discord n\'est pas encore lié à un profil du site : réponds d\'abord à une war avec les boutons.');
        }
        $pseudo = $cands[0] ?? null;
        if ($pseudo === null) {
            throw new DiscordError('Ton pseudo Discord ne peut pas servir de pseudo sur le site (2 à 20 lettres, chiffres, - ou _). Demande à un officier.');
        }
        q('INSERT INTO members (pseudo, discord_id, discord_name, created_at, updated_at) VALUES (?, ?, ?, ?, ?)', [$pseudo, $did, $display, time(), time()]);
        return [member_by_pseudo($pseudo), 'Profil « ' . $pseudo . ' » créé sur le site et lié à ton compte Discord. Ta classe et ton CP seront lus en jeu ; un officier vérifiera tes infos.'];
    });
}

/** Lien fait par un officier depuis le profil (identifiant Discord, vide pour délier). */
function discord_set_link(array $member, string $discordId, array $me): string
{
    $discordId = trim($discordId);
    if ($discordId !== '' && (!ctype_digit($discordId) || strlen($discordId) < 15 || strlen($discordId) > 21)) {
        throw new DiscordError('Identifiant Discord invalide : 17 à 20 chiffres (mode développeur de Discord, clic droit sur la personne > Copier l\'identifiant).');
    }
    return tx(function () use ($member, $discordId) {
        if ($discordId === '') {
            q('UPDATE members SET discord_id = NULL, discord_name = NULL, updated_at = ? WHERE id = ?', [time(), $member['id']]);
            return $member['pseudo'] . ' n\'est plus lié à un compte Discord.';
        }
        $other = q('SELECT pseudo FROM members WHERE discord_id = ? AND id <> ?', [$discordId, $member['id']])->fetchColumn();
        if ($other) throw new DiscordError("Ce compte Discord est déjà lié à « $other ». Délie-le d'abord.");
        q('UPDATE members SET discord_id = ?, discord_name = NULL, updated_at = ? WHERE id = ?', [$discordId, time(), $member['id']]);
        return $member['pseudo'] . ' est lié au compte Discord ' . $discordId . '. Son nom Discord s\'affichera après son prochain clic.';
    });
}

/* ---------------------------------------------------------------------------------------------------------
 * Message de la war dans le salon : publication, mise à jour, annonces.
 * ------------------------------------------------------------------------------------------------------- */

/** Poste (ou reposte) le message d'une war dans le salon des wars. */
function bot_war_mention(): array {
    $mode=dcfg('war_mention'); $role=(string)dcfg('war_mention_role');
    if (in_array($mode,['everyone','here'],true)) return ['@'.$mode,['parse'=>['everyone']]];
    if ($mode==='role' && preg_match('/^\d{17,20}$/D',$role)) return ['<@&'.$role.'>',['parse'=>[],'roles'=>[$role]]];
    return ['', ['parse'=>[]]];
}

/** Vérifie la mention reconnue par Discord, sans exposer de secret. */
function bot_mention_result(array $msg, string $mention): string {
    $recognized = in_array($mention,['@everyone','@here'],true)
        ? !empty($msg['mention_everyone'])
        : in_array(substr($mention,3,-1),$msg['mention_roles']??[],true);
    return 'Message '.($msg['id']??'non confirmé').' · '.$mention.' · '.($recognized?'mention reconnue par Discord':'mention non confirmée par Discord');
}

function bot_test_mention(): string {
    if (!bot_bot_enabled()) throw new DiscordError('Le bot Discord est désactivé.');
    [$mention,$allowed]=bot_war_mention();
    if ($mention==='') throw new DiscordError('Enregistre une mention avant le test.');
    $msg=discord_api('POST','/channels/'.dcfg('war_channel_id').'/messages',[
        'content'=>$mention."\n✨ Bot Discord — test de notification Discord.", 'allowed_mentions'=>$allowed]);
    if (empty($msg['id'])) throw new DiscordError('Message non confirmé.');
    return bot_mention_result($msg,$mention);
}

function discord_post_war(int $warId, ?array $me = null, bool $force = false, bool $ping = false): string
{
    if (!bot_bot_enabled()) throw new DiscordError('Le bot Discord est désactivé.');
    if (!$force && !discord_enabled()) throw new DiscordError('Module War désactivé.');
    return bot_lock(function () use ($warId,$force,$ping) {
        $war=war_by_id($warId);
        if (!$war) throw new DiscordError('War introuvable.');
        $channel=(string)dcfg('war_channel_id');
        if ($war['discord_message_id']) {
            try {
                discord_api('PATCH','/channels/'.$war['discord_channel_id'].'/messages/'.$war['discord_message_id'],discord_war_message($war));
                q('UPDATE wars SET discord_synced_at=?, discord_dirty=0, discord_error=NULL WHERE id=?',[time(),$warId]);
                return 'Annonce actualisée.';
            } catch (DiscordError $e) { if ($e->getCode()!==404) throw $e; }
        }
        if ($war['cancelled'] || $war['starts_at'] <= time()) throw new DiscordError('War annulée ou déjà commencée.');
        // Une nouvelle annonce ne doit pas hériter de la mention d’un message supprimé.
        kv_set('bot_war_ping_'.$warId,'');
        $payload=discord_war_message($war);
        $mention='';
        unset($payload['content'],$payload['embeds']);
        if (!$force || $ping) {
            [$mention,$allowed]=bot_war_mention();
            if ($mention!=='') { array_unshift($payload['components'],['type'=>10,'content'=>$mention]); $payload['allowed_mentions']=$allowed; }
        }
        $payload['nonce']='war-'.$warId.'-'.bin2hex(random_bytes(5)); $payload['enforce_nonce']=true;
        $msg=discord_api('POST','/channels/'.$channel.'/messages',$payload);
        if (empty($msg['id'])) throw new DiscordError('Message non confirmé.');
        if ($mention!=='') {
            kv_set('bot_war_ping_'.$warId,$mention);
            bot_log('Mention annonce',$warId,bot_mention_result($msg,$mention));
        }
        q('UPDATE wars SET discord_channel_id=?,discord_message_id=?,discord_dirty=0,discord_synced_at=?,discord_error=NULL WHERE id=?',[$channel,$msg['id'],time(),$warId]);
        return 'Annonce publiée.';
    });
}

/**
 * Met le message Discord à jour s'il y a eu des changements depuis la dernière fois, au plus une fois toutes les
 * DISCORD_SYNC_GAP secondes. En cas d'échec, le message reste à mettre à jour et l'erreur s'affiche chez les officiers.
 */
function discord_sync_war(int $warId, bool $force = false): bool
{
    if (!$force && !discord_enabled()) return false;
    if (!bot_bot_enabled()) return false;
    return bot_lock(function () use ($warId, $force) {
    $now = time();
    $claimed = q('UPDATE wars SET discord_dirty = 0, discord_synced_at = ? WHERE id = ? AND discord_message_id IS NOT NULL
                  AND discord_dirty = 1 AND COALESCE(discord_synced_at, 0) <= ?', [$now, $warId, $now - ($force ? 0 : DISCORD_SYNC_GAP)])->rowCount();
    if (!$claimed) return false;
    $war = war_by_id($warId);
    try {
        discord_api('PATCH', '/channels/' . $war['discord_channel_id'] . '/messages/' . $war['discord_message_id'], discord_war_message($war));
        q('UPDATE wars SET discord_error = NULL WHERE id = ?', [$warId]);
        return true;
    } catch (DiscordError $e) {
        // 404 : message supprimé sur Discord, inutile d'insister (un officier peut le republier)
        q('UPDATE wars SET discord_dirty = ?, discord_error = ? WHERE id = ?', [$e->getCode() === 404 ? 0 : 1, $e->getMessage(), $warId]);
        return false;
    }
    });
}

/** Après l'envoi de la page : met à jour le message de la war (le visiteur n'attend pas). */
function discord_sync_soon(int $warId): void
{
    if (!discord_enabled()) return;
    discord_after_response(fn() => discord_sync_war($warId));
}

/** Annonce dans le salon des wars (rappel, compo publiée), avec la mention du rôle choisi. */
function discord_announce(string $text): void
{
    if (!discord_enabled()) return;
    $ping = (string) dcfg('ping_role_id');
    discord_api('POST', '/channels/' . dcfg('war_channel_id') . '/messages', [
        'content'          => ($ping !== '' ? '<@&' . $ping . '> ' : '') . $text,
        'allowed_mentions' => $ping !== '' ? ['roles' => [$ping]] : ['parse' => []],
    ]);
}

/** Annonce « compo publiée » (bouton Publier la compo du site). */
function discord_announce_compo_soon(int $warId): void
{
    try {
    // Capture la composition officielle avant toute modification ultérieure.
    $war=war_by_id($warId); if (!$war || !$war['published_at'] || $war['cancelled'] || $war['starts_at'] <= time()) return;
    $players=array_column(war_signups($warId),null,'member_id'); $troops=[];
    foreach (war_layout($warId)['troops'] as $troop) {
        $groups=[];
        foreach ($troop['groups'] as $group) {
            $slots=[];
            for ($i=0;$i<$group['size'];$i++) {
                $r=$players[$group['slots'][$i]??0]??null;
                $slots[]=$r?['name'=>(string)(($r['character_name']??'')?:($r['perso']?:$r['pseudo'])),'role'=>$r['role'],'class'=>$r['classe'],'cp'=>$r['cp'],'level'=>$r['aion_level']??null]:null;
            }
            $groups[]=['name'=>'Groupe '.$group['number'],'slots'=>$slots];
        }
        $troops[]=['name'=>$troop['name'],'groups'=>$groups];
    }
    $snapshot=json_encode(['troops'=>$troops],JSON_UNESCAPED_UNICODE|JSON_THROW_ON_ERROR);
    kv_set('bot_compo_snapshot_'.$warId,$snapshot);
    kv_set('bot_compo_pending_'.$warId,$snapshot);
    if (bot_bot_enabled()) discord_after_response(fn()=>bot_compo($warId,true));
    } catch (Throwable $e) { error_log('Bot Discord : '.$e->getMessage()); }
}

/** Exécute une tâche après l'envoi de la réponse au navigateur ou à Discord (PHP-FPM). */
function discord_after_response(callable $task): void
{
    register_shutdown_function(function () use ($task) {
        if (session_status() === PHP_SESSION_ACTIVE) session_write_close();
        if (function_exists('fastcgi_finish_request')) fastcgi_finish_request();
        try {
            $task();
        } catch (Throwable $e) {
            error_log('guildraid discord: ' . $e->getMessage());
        }
    });
}

/**
 * Tâches à heure fixe (public/cron.php, planificateur du serveur toutes les 15 min) :
 * poster les wars qui approchent, rappeler les wars qui commencent bientôt, mettre à jour les messages en retard
 * (et désactiver les boutons des wars terminées). Renvoie un résumé lisible.
 */
function discord_cron(): array
{
    $start=hrtime(true); $ok=false;
    try { $result=discord_cron_run(); $ok=true; return $result; }
    finally { bot_diag_queue('cron','Planificateur',(hrtime(true)-$start)/1e6,0,$ok?'Terminé (voir journal)':'Exception'); }
}
function discord_cron_run(): array
{
     $log=array_merge(bot_dungeon_cron(),bot_dungeon_cron('raid'),bot_roster_cron());
    if (!discord_enabled()) return array_merge($log,['Module War désactivé.']);
    $now=time();
    q('UPDATE wars SET discord_dirty=1 WHERE discord_message_id IS NOT NULL AND starts_at + ? <= ? AND COALESCE(discord_synced_at,0)<starts_at + ?',[war_length(),$now,war_length()]);
    foreach (q('SELECT * FROM wars WHERE starts_at + ? > ? OR discord_dirty=1',[war_length(),$now])->fetchAll() as $war) {
        $id=(int)$war['id'];
        try {
            $due=(new DateTimeImmutable('@'.$war['starts_at']))->setTimezone(new DateTimeZone(date_default_timezone_get()))->modify('-2 days');
            [$h,$m]=explode(':',dcfg('post_time')?:'18:00'); $due=$due->setTime((int)$h,(int)$m);
            if (!$war['discord_message_id'] && kv_get('bot_suppressed_'.$id)==='' && !$war['cancelled'] && $war['starts_at']>$now && $now >= $due->getTimestamp()) { $log[]=discord_post_war($id); bot_log('Publication automatique',$id,'OK'); }
            elseif ($war['discord_message_id'] && $war['discord_dirty']) discord_sync_war($id);
            if (!$war['cancelled'] && $war['starts_at']>$now && war_by_id($id)['discord_message_id']) {
                $remaining=$war['starts_at']-$now;
                $reminders=dcfg('reminders')??[1440,60,15]; sort($reminders);
                foreach ($reminders as $minutes) if ($remaining <= $minutes*60) { bot_reminder($id,(int)$minutes,false); break; }
            }
            if (kv_get('bot_compo_pending_'.$id)!=='') bot_compo($id);
        } catch (Throwable $e) { bot_log('Automatisation',$id,$e->getMessage(),'Bot Discord','error'); $log[]='War '.$id.' : '.$e->getMessage(); }
    }
    return $log ?: ['Rien à faire.'];
}
require_once __DIR__.'/bot.php';

require_once __DIR__.'/bot_dungeons.php';

require_once __DIR__.'/bot_rosters.php';
