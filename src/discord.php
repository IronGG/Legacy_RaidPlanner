<?php
declare(strict_types=1);

/*
 * Bot Discord des wars. Il fonctionne par « interactions HTTP » : pas de programme allumé en permanence,
 * c'est Discord qui appelle public/discord.php à chaque clic (requête signée Ed25519).
 *
 *  - Le bot poste le message d'une war (compteurs par rôle, boutons de réponse) dans le salon des wars :
 *    bouton « Publier sur Discord » de la page War, ou automatiquement à J−2 (public/cron.php).
 *  - Un clic : les interactions War utilisent uniquement un compte Discord déjà lié manuellement.
 *  - Une réponse donnée sur le site met aussi le message à jour (au plus une modification toutes les 2 s).
 *  - Annonce « compo publiée » et rappel avant la war dans le salon.
 * Réglages non secrets : 'discord' dans config.php. Jeton du bot et clé du cron : data/discord.php (bin/discord.php setup).
 */

class DiscordError extends UserError {}

final class DiscordRateLimited extends DiscordError
{
    public function __construct(public readonly int $retryAt, public readonly bool $requestSent = true)
    {
        parent::__construct('Discord limite les envois pour le moment ; nouvel essai sous peu.', 429);
    }
}

final class DiscordTransportError extends DiscordError {}
require_once __DIR__ . "/discord_credentials.php";
require_once __DIR__ . "/bot_diagnostic.php";
require_once __DIR__ . '/discord_cron.php';
require_once __DIR__ . '/discord_queue.php';
require_once __DIR__ . '/discord_replays.php';
require_once __DIR__ . '/bot_war_publication.php';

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
    $editable = ['raid_enabled','raid_interactions','raid_create','raid_channel_id','raid_mention','raid_mention_role','local_mode','dungeon_enabled','dungeon_interactions','dungeon_create','dungeon_channel_id','dungeon_mention','dungeon_mention_role','bot_enabled','enabled','war_interactions','application_id','guild_id','war_channel_id','site_url','remind_minutes','announce_compo','post_time','reminders','compo_channel_id','war_mention','war_mention_role'];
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

/** Clé partagée pour une route Discord et sa ressource principale. */
function discord_rate_limit_key(string $method, string $path): string
{
    $route = preg_replace('~(/messages)/[0-9]+(?=/|$)~', '$1/:id', explode('?', $path, 2)[0]);
    return 'discord_rate_limit_' . hash('sha256', $method . ' ' . $route);
}

function discord_rate_bucket_key(string $bucket, string $path): string
{
    preg_match('~^/(channels|guilds|webhooks)/(\d+)(?:/([^/?]+))?~', $path, $parts);
    $major = ($parts[1] ?? '').'/'.($parts[2] ?? '');
    if (($parts[1] ?? '') === 'webhooks') $major .= '/'.($parts[3] ?? '');
    return 'discord_rate_bucket_'.hash('sha256', $bucket.' '.$major);
}

function discord_retry_deadline(mixed $seconds): int
{
    $delay = is_numeric($seconds) ? (float) $seconds : 1.0;
    return (int) ceil(microtime(true) + max(0.1, $delay));
}

function discord_rate_limit_store(string $key, int $until): void
{
    q('INSERT INTO kv (key, value) VALUES (?, ?) ON CONFLICT(key) DO UPDATE SET value = excluded.value
       WHERE CAST(kv.value AS INTEGER) < CAST(excluded.value AS INTEGER)', [$key, (string) $until]);
}

/** Appel à l'API de Discord (JSON). Lance DiscordError avec un message lisible si Discord refuse. */
function discord_api(string $method, string $path, ?array $json = null, bool $auth = true): array
{
    if (!function_exists('curl_init')) throw new DiscordError("L'extension cURL de PHP manque sur ce serveur.");
    $rateKey = discord_rate_limit_key($method, $path);
    $globalKey = 'discord_rate_limit_global';
    $bucketKey = '';
    if ($auth) {
        $bucketKey = kv_get($rateKey.'_bucket');
        $blockedUntil = max((int) kv_get($globalKey), (int) kv_get($rateKey),
            $bucketKey === '' ? 0 : (int) kv_get($bucketKey));
        if ($blockedUntil > time()) throw new DiscordRateLimited($blockedUntil, false);
    }
    $rateHeaders = [];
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
        CURLOPT_HEADERFUNCTION => static function ($handle, string $line) use (&$rateHeaders): int {
            if (str_starts_with($line, 'HTTP/')) $rateHeaders = [];
            $parts = explode(':', $line, 2);
            if (count($parts) === 2) {
                $name = strtolower(trim($parts[0]));
                if (in_array($name, ['retry-after', 'x-ratelimit-reset-after', 'x-ratelimit-remaining', 'x-ratelimit-global', 'x-ratelimit-bucket'], true)) {
                    $rateHeaders[$name] = trim($parts[1]);
                }
            }
            return strlen($line);
        },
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
    if ($body === false) throw new DiscordTransportError("Discord injoignable ($err).");
    $data = json_decode((string) $body, true);
    if ($auth && !empty($rateHeaders['x-ratelimit-bucket'])) {
        $updatedBucket = discord_rate_bucket_key($rateHeaders['x-ratelimit-bucket'], $path);
        if ($updatedBucket !== $bucketKey) kv_set($rateKey.'_bucket', $updatedBucket);
        $bucketKey = $updatedBucket;
    }
    if ($code === 429) {
        $retryAfter = $data['retry_after'] ?? $rateHeaders['retry-after'] ?? $rateHeaders['x-ratelimit-reset-after'] ?? null;
        $retryAt = discord_retry_deadline($retryAfter);
        if ($auth) {
            $global = !empty($data['global']) || ($rateHeaders['x-ratelimit-global'] ?? '') === 'true';
            discord_rate_limit_store($global ? $globalKey : ($bucketKey ?: $rateKey), $retryAt);
        }
        throw new DiscordRateLimited($retryAt);
    }
    if ($auth && ($rateHeaders['x-ratelimit-remaining'] ?? '') === '0' && isset($rateHeaders['x-ratelimit-reset-after'])) {
        discord_rate_limit_store($bucketKey ?: $rateKey, discord_retry_deadline($rateHeaders['x-ratelimit-reset-after']));
    }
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

function discord_post_war(int $warId, ?array $me = null, bool $force = false, bool $ping = false, bool $confirmRetry = false): string
{
    if (!bot_bot_enabled()) throw new DiscordError('Le bot Discord est désactivé.');
    if (!$force && !discord_enabled()) throw new DiscordError('Module War désactivé.');
    return bot_lock(function () use ($warId,$force,$ping,$confirmRetry) {
        $war=war_by_id($warId);
        if (!$war) throw new DiscordError('War introuvable.');
        if ($war['discord_message_id']) {
            try {
                discord_api('PATCH','/channels/'.$war['discord_channel_id'].'/messages/'.$war['discord_message_id'],discord_war_message($war));
                q('UPDATE wars SET discord_synced_at=?, discord_dirty=CASE WHEN version=? THEN 0 ELSE 1 END, discord_error=NULL WHERE id=?',[time(),$war['version'],$warId]);
                if ($force) kv_set('bot_suppressed_'.$warId, '');
                return 'Annonce actualisée.';
            } catch (DiscordError $e) {
                if ($e->getCode() !== 404) throw $e;
                if ($war['cancelled'] || $war['starts_at'] <= time()) throw new DiscordError('War annulée ou déjà commencée.');
                q('UPDATE wars SET discord_channel_id=NULL,discord_message_id=NULL,discord_dirty=0 WHERE id=?', [$warId]);
                // Seule l'action manuelle autorise la recréation d'un message supprimé.
                kv_set('bot_suppressed_'.$warId, '1');
                $war = war_by_id($warId);
            }
        }
        if ($war['cancelled'] || $war['starts_at'] <= time()) throw new DiscordError('War annulée ou déjà commencée.');
        return bot_war_publish_manual($war, !$force || $ping, $force && $confirmRetry);
    });
}

/**
 * Met le message Discord à jour s'il y a eu des changements depuis la dernière fois, au plus une fois toutes les
 * DISCORD_SYNC_GAP secondes. En cas d'échec, le message reste à mettre à jour et l'erreur s'affiche chez les officiers.
 */
function discord_sync_war(int $warId, bool $force = false, bool $queueWorker = false): bool
{
    if (!$force && !discord_enabled()) return false;
    if (!bot_bot_enabled()) return false;
    return bot_lock(function () use ($warId, $force, $queueWorker) {
        $war = war_by_id($warId);
        if (!$war || !$war['discord_message_id'] || !$war['discord_dirty']) return false;
        if (!$force && (int) $war['discord_synced_at'] + DISCORD_SYNC_GAP > time()) return false;
        try {
            discord_api('PATCH', '/channels/' . $war['discord_channel_id'] . '/messages/' . $war['discord_message_id'], discord_war_message($war));
            q('UPDATE wars SET discord_dirty=CASE WHEN version=? THEN 0 ELSE 1 END, discord_synced_at=?, discord_error=NULL
               WHERE id=? AND discord_message_id=?', [$war['version'],time(),$warId,$war['discord_message_id']]);
            return true;
        } catch (DiscordError $e) {
            if ($e->getCode() === 404) {
                q('UPDATE wars SET discord_dirty=0, discord_error=? WHERE id=? AND discord_message_id=?',
                    [$e->getMessage(),$warId,$war['discord_message_id']]);
            } else {
                q('UPDATE wars SET discord_error=? WHERE id=? AND discord_message_id=?',
                    [$e->getMessage(),$warId,$war['discord_message_id']]);
                if ($queueWorker) throw $e;
            }
            return false;
        }
    });
}

function discord_queue_war_refresh(array $war): void
{
    if (!$war['discord_message_id'] || !$war['discord_dirty']) return;
    $id = (int) $war['id'];
    discord_queue_enqueue('war:refresh:'.$war['discord_message_id'], 'war', 'refresh', (string) $id,
        (int) $war['discord_synced_at'] + DISCORD_SYNC_GAP, coalesce:true, replaySafe:true);
}

function discord_drain_war_refreshes(int $limit, ?DiscordCronModule $progress = null): void
{
    discord_queue_drain_refreshes('war', $limit, static function (array $job): ?int {
        if (!discord_enabled()) return time() + 60;
        $war = war_by_id((int) $job['target']);
        if (!$war || !$war['discord_dirty'] || $job['job_key'] !== 'war:refresh:'.$war['discord_message_id']) return null;
        $due = (int) $war['discord_synced_at'] + DISCORD_SYNC_GAP;
        if ($due > time()) return $due;
        discord_sync_war((int) $job['target'], true, true);
        return null;
    }, $progress);
}

/** La mise à jour Discord ne bloque pas la réponse au membre. */
function discord_sync_soon(int $warId): void
{
    if (!discord_enabled()) return;
    discord_after_response(static function () use ($warId): void {
        $war = war_by_id($warId);
        if ($war && $war['discord_message_id'] && $war['discord_dirty']) discord_drain_war_refreshes(1);
    });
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
    bot_compo_enqueue($warId);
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
    $log = discord_cron_run_modules([
        'Donjons' => fn(DiscordCronModule $progress) => bot_dungeon_cron('dungeon', $progress),
        'Raids' => fn(DiscordCronModule $progress) => bot_dungeon_cron('raid', $progress),
        'Rosters' => fn(DiscordCronModule $progress) => bot_roster_cron($progress),
        'Wars' => fn(DiscordCronModule $progress) => discord_war_cron($progress),
    ]);
    try {
        discord_prune_interaction_replays(time());
        discord_queue_prune(time()-7*86400);
    }
    catch (Throwable $e) { error_log('Legacy CRON Discord · nettoyage des interactions · '.get_class($e)); }
    return $log;
}

function discord_war_cron(DiscordCronModule $progress): array
{
    if (!discord_enabled()) {
        $progress->recordDisabled();
        return ['Module War désactivé.'];
    }
    $now = time();
    wars_ensure_upcoming($now);
    $log = bot_war_publication_cron($now, $progress);
    discord_drain_war_refreshes(4, $progress);
    bot_compo_drain($progress, 1);
    q('UPDATE wars SET discord_dirty=1 WHERE discord_message_id IS NOT NULL AND starts_at + ? <= ? AND COALESCE(discord_synced_at,0)<starts_at + ?',[war_length(),$now,war_length()]);
    foreach (q('SELECT * FROM wars WHERE starts_at + ? > ? OR discord_dirty=1',[war_length(),$now])->fetchAll() as $war) {
        if (!$progress->canContinue()) break;
        $id=(int)$war['id'];
        try {
            if ($war['discord_message_id'] && $war['discord_dirty']) discord_queue_war_refresh($war);
            $minutes = bot_war_reminder_due($war, $now);
            if ($minutes !== null && kv_get('bot_reminder_'.$id.'_'.$minutes) === '') {
                $target = $id.':'.$minutes;
                discord_queue_enqueue('war:reminder:'.$target, 'war', 'reminder', $target);
            }
            if (kv_get('bot_compo_pending_'.$id)!=='') bot_compo_enqueue($id, replaceRunning:false);
        } catch (DiscordRateLimited $e) {
            $progress->recordDeferred();
            $log[] = 'War '.$id.' : travail différé par Discord.';
        } catch (Throwable $e) { $progress->recordFailure(); bot_log('Automatisation',$id,$e->getMessage(),'Bot Discord','error'); $log[]='War '.$id.' : '.$e->getMessage(); }
    }
    bot_war_drain_reminders($progress);
    discord_drain_war_refreshes(4, $progress);
    bot_compo_drain($progress, 1);
    return $log;
}
require_once __DIR__.'/bot.php';

require_once __DIR__.'/bot_dungeons.php';

require_once __DIR__.'/bot_rosters.php';
