<?php
declare(strict_types=1);

final class BotInteractionRefusal extends UserError
{
    /** Le motif est un libellé fixe du code, sans donnée de la requête. */
    public function __construct(string $diagnosticReason, string $message)
    {
        parent::__construct($message, diagnosticReason:$diagnosticReason);
    }
}

function bot_interaction_id(array $in): string
{
    $id = (string) ($in['id'] ?? '');
    if (!preg_match('/^\d{17,20}$/D', $id)) throw new BotInteractionRefusal('Interaction invalide', 'Interaction invalide.');
    return $id;
}

/** Aucun rapprochement par pseudo ni création de compte depuis Discord. */
function bot_interaction_member(array $in, string $module='war'): array
{
    if (!($module==='war' ? bot_war_interactions_enabled() : bot_room_interactions_enabled($module))) throw new BotInteractionRefusal('Inscriptions Discord désactivées', 'Les inscriptions Discord sont désactivées.');
    if ((string)($in['application_id'] ?? '') !== (string)dcfg('application_id') || (string)($in['guild_id'] ?? '') !== (string)dcfg('guild_id')) throw new BotInteractionRefusal('Serveur non autorisé', 'Serveur Discord non autorisé.');
    $did = (string)($in['member']['user']['id'] ?? '');
    if (!preg_match('/^\d{17,20}$/D', $did)) throw new BotInteractionRefusal('Compte Discord inconnu', 'Compte Discord inconnu.');
    $required = array_map('strval', (array)dcfg('member_role_ids'));
    if ($required && !array_intersect($required, array_map('strval', (array)($in['member']['roles'] ?? [])))) throw new BotInteractionRefusal('Rôle Discord manquant', 'Rôle Discord requis.');
    $members = q('SELECT * FROM members WHERE discord_id=?', [$did])->fetchAll();
    if (count($members)!==1 || empty($members[0]['password_hash'])) throw new BotInteractionRefusal('Compte non lié ou inactif', 'Compte non lié ou accès au site inactif. Contacte un officier.');
    if (!member_has_full_access($members[0])) throw new BotInteractionRefusal('Compte non vérifié', UNVERIFIED_NOTICE);
    return $members[0];
}

function bot_private_menu(string $text, array $rows, bool $update=false): array
{
    $data=['content'=>$text,'components'=>$rows,'allowed_mentions'=>['parse'=>[]]];
    if (!$update) $data['flags']=DISCORD_EPHEMERAL;
    return ['type'=>$update?7:4,'data'=>$data];
}

/** Ferme uniquement le menu privé qui vient de servir à valider la réponse. */
function bot_dismiss_war_confirmation(array $in): void
{
    $applicationId = (string) ($in['application_id'] ?? '');
    $token = $in['token'] ?? null;
    if (((int) ($in['message']['flags'] ?? 0) & DISCORD_EPHEMERAL) === 0
        || !preg_match('/^\d{17,20}$/D', $applicationId)
        || !is_string($token) || $token === '' || strlen($token) > 512) return;

    discord_after_response(static function () use ($applicationId, $token): void {
        try {
            discord_api('DELETE', '/webhooks/'.$applicationId.'/'.rawurlencode($token).'/messages/@original', auth:false);
        } catch (Throwable $e) {
            // Ne pas journaliser une erreur susceptible de contenir le jeton du webhook.
        }
    });
}

/** Les menus privés sont liés au compte, à la War et à une durée courte. */
function bot_character_menu(array $m, string $prefix, int $page, bool $update): array
{
    $choices=character_choices($m);
    if (!$choices) throw new BotInteractionRefusal('Aucun personnage disponible', 'Aucun personnage disponible.');
    $pages=array_chunk($choices,25,true);
    if (!isset($pages[$page])) throw new BotInteractionRefusal('Page de personnages indisponible', 'Page de personnages indisponible.');
    $options=[];
    foreach ($pages[$page] as $id=>$c) $options[]=['label'=>mb_substr((string)($c['character_name'] ?: $m['pseudo']),0,100),'value'=>(string)$id,'description'=>mb_substr((string)($c['classe'] ?: 'Classe non renseignée'),0,100)];
    $rows=[['type'=>1,'components'=>[['type'=>3,'custom_id'=>$prefix.':char','placeholder'=>'Choisir ton personnage','options'=>$options]]]];
    $nav=[];
    if ($page>0) $nav[]=['type'=>2,'style'=>2,'label'=>'Précédent','custom_id'=>$prefix.':page:'.($page-1)];
    if ($page+1<count($pages)) $nav[]=['type'=>2,'style'=>2,'label'=>'Suivant','custom_id'=>$prefix.':page:'.($page+1)];
    if ($nav) $rows[]=['type'=>1,'components'=>$nav];
    return bot_private_menu('Choisis ton personnage ('.($page+1).'/'.count($pages).').',$rows,$update);
}

function bot_handle_interaction(array $in): array
{
    require_once __DIR__ . '/bot_commands.php';
    if (bot_commands_matches($in)) return bot_commands_help($in);
    if (bot_room_command_matches($in)) return bot_room_command_interaction($in);
    if (bot_daeva_matches($in)) return bot_daeva_interaction($in);
    if (bot_integration_matches($in)) return bot_integration_interaction($in);
    if ((int)($in['type']??0)!==3) throw new BotInteractionRefusal('Interaction non prise en charge', 'Interaction non prise en charge.');
    $custom=(string)($in['data']['custom_id']??'');
    if (str_starts_with($custom,'roomdm:')) return bot_invite_interaction($in,$custom);
    if (str_starts_with($custom,'sielroster:')) return bot_roster_interaction($in,$custom);
    // Accepte les annonces publiées avant le changement de nom.
    if (str_starts_with($custom, 'siel:')) $custom = 'bot:' . substr($custom, 5);
    if (str_starts_with($custom,'bot:dungeon:') || str_starts_with($custom,'sd:')) return bot_dungeon_interaction($in,$custom,'dungeon');
    if (str_starts_with($custom,'bot:raid:') || str_starts_with($custom,'sr:')) return bot_dungeon_interaction($in,$custom,'raid');
    $m=bot_interaction_member($in);
    $public=preg_match('/^bot:war:(\d+):(status|arrival):(.+)$/D',$custom,$a);
    if (!$public && !preg_match('/^sw:(\d+):(\d+):(\d+):(present|late|tentative|bench|absent):(-|\d{4}):(?:(\d{17,20}):)?(char|page|hour)(?::(\d+))?$/D',$custom,$a,PREG_UNMATCHED_AS_NULL)) throw new BotInteractionRefusal('Interaction inconnue', 'Interaction inconnue.');
    $id=(int)$a[1]; $war=war_by_id($id);
    if (!$war || !war_signup_open($war) || empty($war['discord_message_id']) || (string)($in['channel_id']??'')!==(string)$war['discord_channel_id']) throw new BotInteractionRefusal('War indisponible', 'Cette War n’est plus disponible.');
    if ($public) {
        if ((string)($in['message']['id']??'')!==(string)$war['discord_message_id']) throw new BotInteractionRefusal('Annonce obsolète', 'Annonce obsolète.');
        $status=$a[2]==='arrival'?'present':$a[3];
        $hour=$a[2]==='arrival'?$a[3]:null;
        if (!isset(WAR_STATUSES[$status]) || ($hour!==null && !in_array($hour,war_arrival_options($war),true))) throw new BotInteractionRefusal('Choix invalide', 'Choix invalide.');
        $prefix='sw:'.$id.':'.$m['id'].':'.(time()+600).':'.$status.':'.($hour===null?'-':str_replace(':','',$hour)).':'.$war['discord_message_id'];
        return bot_character_menu($m,$prefix,0,false);
    }
    $expires = (int) $a[3];
    if ((int)$a[2] !== (int)$m['id'] || $expires<time()) throw new BotInteractionRefusal('Menu expiré ou non autorisé', 'Menu expiré ou non autorisé. Recommence depuis l’annonce.');
    $messageId = (string) $war['discord_message_id'];
    if ($a[6] !== null && $a[6] !== $messageId) throw new BotInteractionRefusal('Annonce obsolète', 'Annonce obsolète. Recommence depuis l’annonce actuelle.');
    $status=$a[4]; $hour=$a[5]==='-'?null:substr($a[5],0,2).':'.substr($a[5],2);
    $prefix=implode(':',array_slice(explode(':',$custom),0,$a[6] === null ? 6 : 7));
    if ($a[7]==='page') return bot_character_menu($m,$prefix,(int)($a[8]??0),true);
    $value=(string)($in['data']['values'][0]??'');
    if ($a[7]==='char') {
        if (!ctype_digit($value)) throw new BotInteractionRefusal('Personnage invalide', 'Personnage invalide.');
        $cid=(int)$value;
        if (!selected_character($m,$cid)) throw new BotInteractionRefusal('Personnage invalide', 'Personnage invalide.');
        if ($status==='present' && $hour===null) {
            $options=[]; foreach (war_arrival_options($war) as $h) $options[]=['label'=>$h,'value'=>$h];
            return bot_private_menu('Choisis ton horaire de présence.',[['type'=>1,'components'=>[['type'=>3,'custom_id'=>$prefix.':hour:'.$cid,'options'=>$options]]]],true);
        }
    } else {
        if ($status!=='present' || !isset($a[8])) throw new BotInteractionRefusal('Choix invalide', 'Choix invalide.');
        $cid=(int)$a[8]; $hour=$value;
    }
    if ($status==='present' && !in_array($hour,war_arrival_options($war),true)) throw new BotInteractionRefusal('Horaire invalide', 'Horaire invalide.');
    $iid=bot_interaction_id($in);
    // Le contrôle final et la protection contre le rejeu sont dans la transaction native d'inscription.
    $guard=function () use ($in,$m,$id,$iid,$messageId,$expires) {
        if ($expires < time()) throw new BotInteractionRefusal('Menu expiré', 'Menu expiré. Recommence depuis l’annonce.');
        $fresh=bot_interaction_member($in);
        if ((int)$fresh['id']!==(int)$m['id']) throw new BotInteractionRefusal('Liaison modifiée', 'Liaison modifiée.');
        $w=war_by_id($id);
        if (!$w || (string) $w['discord_message_id'] !== $messageId || (string)$w['discord_channel_id']!==(string)($in['channel_id']??'')) throw new BotInteractionRefusal('Annonce indisponible', 'Annonce indisponible.');
        if (!discord_reserve_interaction($iid)) throw new BotInteractionRefusal('Réponse déjà traitée', 'Cette réponse a déjà été traitée.');
    };
    $msg=war_signup($id,$m,$status,$m,$cid,$hour,$guard);
    discord_sync_soon($id);
    bot_dismiss_war_confirmation($in);
    return bot_private_menu($msg.($hour!==null?' Horaire : '.$hour.'.':''),[],true);
}

/** Les inscriptions Raids et Donjons utilisent les mêmes contrôles que le site. */
function bot_dungeon_interaction(array $in, string $custom, string $module): array
{
    $m=bot_interaction_member($in,$module);
    $short=$module==='raid'?'sr':'sd';
    $kind=$module==='raid'?'raid':'donjon';
    $public=preg_match('/^bot:'.$module.':((?:[a-f0-9]{8}|[a-f0-9]{16})):(join|leave|manage)$/D',$custom,$a);
    $management = !$public && preg_match('/^'.$short.':([a-f0-9]{8}|[a-f0-9]{16}):(\d+):(\d+):manage:(?:(\d{17,20}):)?(extend|close|open|finish|cancel|back|no_clear|confirm_cancel|clear|confirm_clear|composition|comp_page|comp_pick|comp_dest(?::[0-9]+)?|comp_reserve|comp_remove|comp_confirm)$/D',$custom,$a,PREG_UNMATCHED_AS_NULL);
    if (!$public && !$management && !preg_match('/^'.$short.':((?:[a-f0-9]{8}|[a-f0-9]{16})):(\d+):(\d+):(?:(\d{17,20}):)?(char|page)(?::(\d+))?$/D',$custom,$a,PREG_UNMATCHED_AS_NULL)) throw new BotInteractionRefusal('Interaction inconnue', 'Interaction inconnue.');
    $slug=$a[1];
    $expires = $public ? null : (int) $a[3];
    $messageId = $public ? (string) ($in['message']['id'] ?? '') : $a[4];
    $guard=function() use($in,$m,$slug,$module,$kind,$expires,&$messageId): array {
        if ($expires !== null && $expires < time()) throw new BotInteractionRefusal('Menu expiré', 'Menu expiré. Recommence depuis l’annonce.');
        $fresh=bot_interaction_member($in,$module);
        if ((int)$fresh['id']!==(int)$m['id']) throw new BotInteractionRefusal('Liaison modifiée', 'Liaison modifiée.');
        $room=room_by_slug($slug);
        $state=json_decode(kv_get('bot_'.$module.'_message_'.$slug,'{}'),true)?:[];
        $link = $room ? room_roster_link($room) : null;
        if (!$room || ($link && ($link['visibility'] !== 'recruitment' || $link['roster_id'] === null)) || $room['kind']!==$kind || $room['status']!=='active' || empty($state['message']) || (string)$state['channel']!==(string)($in['channel_id']??'') || ($messageId !== null && (string) $state['message'] !== $messageId)) throw new BotInteractionRefusal('Salle ou annonce indisponible', 'Salle ou annonce indisponible.');
        $messageId = (string) $state['message'];
        return [$fresh,$room];
    };
    [, $room] = $guard();
    if ($public && $a[2]==='manage') {
        if (!$room || !can_manage_room($room,$m)) throw new BotInteractionRefusal('Gestion de salle non autorisée', 'Tu ne disposes pas des permissions nécessaires pour gérer cette salle.');
        return bot_room_management_menu($room,$m,$short,$messageId,false);
    }
    if ($management) {
        if ((int)$a[2] !== (int)$m['id'] || (int)$a[3]<time()) throw new BotInteractionRefusal('Menu expiré ou non autorisé', 'Menu expiré ou non autorisé.');
        $action=explode(':',$a[5],2)[0];
        if (!can_manage_room($room,$m)) throw new BotInteractionRefusal('Gestion de salle non autorisée', 'Tu ne disposes pas des permissions nécessaires pour gérer cette salle.');
        if ($action==='composition' || str_starts_with($action,'comp_')) {
            return bot_room_composition($in,$room,$m,$short,$messageId,$action,$guard);
        }
        if ($action==='back') return bot_room_management_menu($room,$m,$short,$messageId,true);
        if (in_array($action,['finish','cancel','clear'],true)) {
            if ($action!=='cancel' && room_is_raid($room) && !can_finish_raid($room,$m)) throw new BotInteractionRefusal('Clôture du raid non autorisée', 'Tu ne peux pas terminer ce raid.');
            return bot_room_finalization_menu($room,$m,$short,$messageId,$action);
        }
        $final=in_array($action,['no_clear','confirm_cancel','confirm_clear'],true);
        $participants=[];
        if ($action==='confirm_clear') {
            $participants=$in['data']['values']??[];
            if (!is_array($participants) || !$participants || count($participants)>25) throw new BotInteractionRefusal('Sélection des participants invalide', 'Sélectionne les participants.');
        }
        $iid=bot_interaction_id($in);
        // Contrôles renouvelés dans la transaction native, avant toute modification.
        $manageGuard=function() use($guard,$action,$iid,$final) {
            [$fresh,$room] = $guard();
            if (!$room || !can_manage_room($room,$fresh)) throw new BotInteractionRefusal('Gestion de salle non autorisée', 'Tu ne disposes pas des permissions nécessaires pour gérer cette salle.');
            if ($final) {
                if ($action==='confirm_clear' && !room_is_raid($room)) throw new BotInteractionRefusal('Clear réservé aux raids', 'Clear réservé aux raids.');
                if ($action!=='confirm_cancel' && room_is_raid($room) && !can_finish_raid($room,$fresh)) throw new BotInteractionRefusal('Clôture du raid non autorisée', 'Tu ne peux pas terminer ce raid.');
            } else {
                if (!room_is_raid($room)) throw new BotInteractionRefusal('Délai d’inscription indisponible', 'Cette salle n’a pas de délai d’inscription.');
                if (($action==='open') === (room_phase($room)==='open')) throw new BotInteractionRefusal('État des inscriptions modifié', 'État des inscriptions modifié. Rouvre le menu de gestion.');
            }
            if (!discord_reserve_interaction($iid)) throw new BotInteractionRefusal('Réponse déjà traitée', 'Cette réponse a déjà été traitée.');
        };
        if ($final) {
            $msg=$action==='confirm_cancel' ? room_cancel($slug,$m,$manageGuard) : room_finish($slug,$action==='confirm_clear',$m,$participants,$manageGuard);
            return bot_private_menu(discord_escape($msg),[],true);
        }
        $msg=$action==='close' ? room_close_join($slug,$m,$manageGuard) : room_extend($slug,30,$m,$manageGuard);
        return bot_room_management_menu(room_by_slug($slug),$m,$short,$messageId,true,$msg);
    }
    if ($public && $a[2]==='join') return bot_character_menu($m,$short.':'.$slug.':'.$m['id'].':'.(time()+600).':'.$messageId,0,false);
    if (!$public) {
        if ((int)$a[2] !== (int)$m['id'] || (int)$a[3]<time()) throw new BotInteractionRefusal('Menu expiré ou non autorisé', 'Menu expiré ou non autorisé.');
        $prefix=implode(':',array_slice(explode(':',$custom),0,$a[4] === null ? 4 : 5));
        if ($a[5]==='page') return bot_character_menu($m,$prefix,(int)($a[6]??0),true);
        $value=(string)($in['data']['values'][0]??'');
        if (!ctype_digit($value) || !selected_character($m,(int)$value)) throw new BotInteractionRefusal('Personnage invalide', 'Personnage invalide.');
    }
    $iid=bot_interaction_id($in);
    $transactionGuard=function() use($guard,$iid) {
        $guard();
        if (!discord_reserve_interaction($iid)) throw new BotInteractionRefusal('Réponse déjà traitée', 'Cette réponse a déjà été traitée.');
    };
    $msg=$public ? room_leave($slug,(int)$m['id'],$m,$transactionGuard) : room_join($slug,$m,false,(int)$value,null,$transactionGuard);
    return bot_private_menu($msg,[],!$public);
}

/** Menu commun : seules les salles avec délai proposent les commandes horaires. */
function bot_room_management_menu(array $room,array $m,string $short,string $messageId,bool $update,string $message=''): array
{
    $title=discord_escape(mb_substr((string)$room['title'],0,180));
    $prefix=$short.':'.$room['slug'].':'.$m['id'].':'.(time()+600).':manage:'.$messageId.':';
    $rows=[['type'=>1,'components'=>[
        ['type'=>2,'style'=>2,'label'=>'Composition','custom_id'=>$prefix.'composition'],
    ]]];
    if (room_is_raid($room)) {
        $open=room_phase($room)==='open';
        $rows[]=['type'=>1,'components'=>$open ? [
            ['type'=>2,'style'=>2,'label'=>'Prolonger de 30 min','custom_id'=>$prefix.'extend'],
            ['type'=>2,'style'=>2,'label'=>'Clore les inscriptions','custom_id'=>$prefix.'close'],
        ] : [
            ['type'=>2,'style'=>2,'label'=>'Rouvrir 30 min','custom_id'=>$prefix.'open'],
        ]];
    }
    $rows[]=['type'=>1,'components'=>[
        ['type'=>2,'style'=>3,'label'=>'Terminer','custom_id'=>$prefix.'finish','disabled'=>room_is_raid($room) && !can_finish_raid($room,$m)],
        ['type'=>2,'style'=>4,'label'=>'Annuler','custom_id'=>$prefix.'cancel'],
    ]];
    return bot_private_menu("**Gestion de la salle — ".$title."**\n".($message!=='' ? discord_escape($message) : 'Sélectionne une action.'),$rows,$update);
}

/** Confirmation privée ; les clears utilisent les personnages sélectionnés comme sur le site. */
function bot_room_finalization_menu(array $room,array $m,string $short,string $messageId,string $action): array
{
    $prefix=$short.':'.$room['slug'].':'.$m['id'].':'.(time()+600).':manage:'.$messageId.':';
    $back=['type'=>2,'style'=>2,'label'=>'Retour','custom_id'=>$prefix.'back'];
    $rows=[];
    if ($action==='cancel') {
        $text='Confirmer l’annulation de la salle ?';
        $rows[]=['type'=>1,'components'=>[['type'=>2,'style'=>4,'label'=>'Confirmer l’annulation','custom_id'=>$prefix.'confirm_cancel'],$back]];
    } elseif ($action==='clear') {
        if (!room_is_raid($room)) throw new BotInteractionRefusal('Clear réservé aux raids', 'Clear réservé aux raids.');
        $options=[];
        foreach (room_members_of([(int)$room['id']])[(int)$room['id']] as $p) {
            if ($p['slot']!=='main') continue;
            $options[]=['label'=>mb_substr((string)($p['character_name']??$p['pseudo']),0,100),'value'=>$p['id'].':'.$p['character_id']];
        }
        if (!$options || count($options)>25) throw new BotInteractionRefusal('Clear à valider sur le site', 'Pour cette composition, valide le clear depuis le site.');
        $text='Sélectionne les participants ayant réussi le clear. La validation du menu termine le raid.';
        $rows[]=['type'=>1,'components'=>[['type'=>3,'custom_id'=>$prefix.'confirm_clear','placeholder'=>'Valider le clear des participants','min_values'=>1,'max_values'=>count($options),'options'=>$options]]];
        $rows[]=['type'=>1,'components'=>[$back]];
    } else {
        $text=room_is_raid($room)?'Le raid a-t-il été réussi ?':'Confirmer la finalisation de la salle ?';
        $buttons=[];
        if (room_is_raid($room)) $buttons[]=['type'=>2,'style'=>3,'label'=>'Clear réussi','custom_id'=>$prefix.'clear'];
        $buttons[]=['type'=>2,'style'=>3,'label'=>room_is_raid($room)?'Terminer sans clear':'Confirmer','custom_id'=>$prefix.'no_clear'];
        $buttons[]=$back;
        $rows[]=['type'=>1,'components'=>$buttons];
    }
    return bot_private_menu('**'.discord_escape(mb_substr((string)$room['title'],0,180))."**\n".$text,$rows,true);
}

/** Composition paginée, avec contrôle de version avant toute modification. */
function bot_room_composition(array $in,array $room,array $m,string $short,string $messageId,string $action,callable $guard): array
{
    $slug=$room['slug'];
    $prefix=$short.':'.$slug.':'.$m['id'].':'.(time()+600).':manage:'.$messageId.':';
    $members=room_members_of([(int)$room['id']])[(int)$room['id']];
    $version=(int)$room['version'];
    $value=(string)($in['data']['values'][0]??'');
    $back=['type'=>2,'style'=>2,'label'=>'Retour','custom_id'=>$prefix.'back'];
    $list=['type'=>2,'style'=>2,'label'=>'Composition','custom_id'=>$prefix.'composition'];
    $select=function(string $action,string $placeholder,array $options,string $suffix='') use($prefix) {
        return ['type'=>1,'components'=>[['type'=>3,'custom_id'=>$prefix.$action.$suffix,'placeholder'=>$placeholder,'options'=>$options]]];
    };
    $name=fn($p)=>mb_substr((string)($p['character_name']??$p['pseudo']),0,70);
    if ($action==='composition' || $action==='comp_page') {
        $page=$action==='comp_page' && ctype_digit($value)?(int)$value:0;
        $pages=array_chunk($members,20); $rows=[];
        if (!$members) return bot_private_menu('Aucun participant.',[['type'=>1,'components'=>[$back]]],true);
        if (!isset($pages[$page])) throw new BotInteractionRefusal('Page indisponible', 'Page indisponible.');
        $options=[]; $lines=[];
        foreach ($pages[$page] as $p) {
            $place=$p['slot']==='main'?'Place '.((int)$p['position']+1):'Réserve';
            $label=$place.' — '.$name($p);
            $lines[]=discord_escape(mb_substr($label,0,65));
            $options[]=['label'=>mb_substr($label,0,100),'value'=>$p['id'].':'.$version];
        }
        $rows[]=$select('comp_pick','Choisir un participant',$options);
        if(count($pages)>1) {
            $opts=[]; foreach($pages as $i=>$unused) $opts[]=['label'=>'Page '.($i+1),'value'=>(string)$i];
            $rows[]=$select('comp_page','Changer de page',$opts);
        }
        $rows[]=['type'=>1,'components'=>[$back]];
        return bot_private_menu("**Composition** — page ".($page+1).'/'.count($pages)."\n".implode("\n",$lines),$rows,true);
    }
    if (!preg_match('/^(\d+):(\d+)(?::(\d+|reserve|remove))?$/D',$value,$a) || (int)$a[2]!==$version) throw new BotInteractionRefusal('Composition modifiée', 'Composition modifiée. Rouvre le menu.');
    $id=(int)$a[1]; $target=null;
    foreach($members as $p) if((int)$p['id']===$id) $target=$p;
    if(!$target) throw new BotInteractionRefusal('Participant indisponible', 'Participant indisponible.');
    $base=$id.':'.$version;
    if($action==='comp_pick') {
        $opts=[]; $occupied=occupied_positions($members);
        // Discord limite chaque menu à 25 choix : deux menus couvrent les salles jusqu’à 40 places.
        $holds = room_holds((int)$room['id']);
        foreach(room_slot_roles($room) as $pos=>$role) {
            if (isset($holds[$pos])) continue;
            $label='Place '.($pos+1).' — '.(isset($occupied[$pos])?$name($occupied[$pos]):($role?:'Libre'));
            $opts[]=['label'=>mb_substr($label,0,100),'value'=>$base.':'.$pos];
        }
        $rows=[]; foreach(array_chunk($opts,25) as $i=>$chunk) $rows[]=$select('comp_dest','Choisir une place ('.($i+1).')',$chunk,':'.$i);
        $opts=[['label'=>'Retirer le participant','value'=>$base.':remove']];
        if($target['slot']==='main') $opts[]=['label'=>'Passer en réserve','value'=>$base.':reserve'];
        $rows[]=$select('comp_dest','Autres actions',$opts,':99');
        $rows[]=['type'=>1,'components'=>[$list,$back]];
        return bot_private_menu('**'.discord_escape($name($target)).'** — une place occupée entraîne un échange.',$rows,true);
    }
    $dest=$a[3]??'';
    if($action==='comp_dest' && $dest==='remove') {
        return bot_private_menu('Retirer **'.discord_escape($name($target)).'** de la salle ?',[$select('comp_confirm','Confirmer le retrait',[['label'=>'Confirmer le retrait','value'=>$base.':remove']]),['type'=>1,'components'=>[$list,$back]]],true);
    }
    if (!(($action==='comp_dest' && ($dest==='reserve'||ctype_digit($dest))) || ($action==='comp_confirm' && $dest==='remove'))) throw new BotInteractionRefusal('Action invalide', 'Action invalide.');
    $iid=bot_interaction_id($in);
    $check=function() use($guard,$version,$iid) {
        [$fresh,$r] = $guard();
        if(!$r || !can_manage_room($r,$fresh) || (int)$r['version']!==$version) throw new BotInteractionRefusal('Droits ou composition modifiés', 'Droits ou composition modifiés. Rouvre le menu.');
        if (!discord_reserve_interaction($iid)) throw new BotInteractionRefusal('Réponse déjà traitée', 'Interaction déjà traitée.');
    };
    $msg=match($dest) {
        'remove'=>room_leave($slug,$id,$m,$check),
        'reserve'=>room_move($slug,$id,'reserve',$m,$check),
        default=>room_place($slug,$id,(int)$dest,$m,$check),
    };
    return bot_room_management_menu(room_by_slug($slug),$m,$short,$messageId,true,$msg);
}
