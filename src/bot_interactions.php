<?php
declare(strict_types=1);

/** Aucun rapprochement par pseudo ni création de compte depuis Discord. */
function bot_interaction_member(array $in, string $module='war'): array
{
    if (!($module==='war' ? bot_war_interactions_enabled() : bot_room_interactions_enabled($module))) throw new DiscordError('Les inscriptions Discord sont désactivées.');
    if ((string)($in['application_id'] ?? '') !== (string)dcfg('application_id') || (string)($in['guild_id'] ?? '') !== (string)dcfg('guild_id')) throw new DiscordError('Serveur Discord non autorisé.');
    $did = (string)($in['member']['user']['id'] ?? '');
    if (!preg_match('/^\d{17,20}$/D', $did)) throw new DiscordError('Compte Discord inconnu.');
    $required = array_map('strval', (array)dcfg('member_role_ids'));
    if ($required && !array_intersect($required, array_map('strval', (array)($in['member']['roles'] ?? [])))) throw new DiscordError('Rôle Discord requis.');
    $members = q('SELECT * FROM members WHERE discord_id=?', [$did])->fetchAll();
    if (count($members)!==1 || empty($members[0]['password_hash'])) throw new DiscordError('Compte non lié ou accès au site inactif. Contacte un officier.');
    return $members[0];
}

function bot_private_menu(string $text, array $rows, bool $update=false): array
{
    $data=['content'=>$text,'components'=>$rows,'allowed_mentions'=>['parse'=>[]]];
    if (!$update) $data['flags']=DISCORD_EPHEMERAL;
    return ['type'=>$update?7:4,'data'=>$data];
}

/** Les menus privés sont liés au compte, à la War et à une durée courte. */
function bot_character_menu(array $m, string $prefix, int $page, bool $update): array
{
    $choices=character_choices($m);
    if (!$choices) throw new DiscordError('Aucun personnage disponible.');
    $pages=array_chunk($choices,25,true);
    if (!isset($pages[$page])) throw new DiscordError('Page de personnages indisponible.');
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
    if ((int)($in['type']??0)!==3) throw new DiscordError('Interaction non prise en charge.');
    $custom=(string)($in['data']['custom_id']??'');
    if (str_starts_with($custom,'sielroster:')) return bot_roster_interaction($in,$custom);
    // Accepte les annonces publiées avant le changement de nom.
    if (str_starts_with($custom, 'siel:')) $custom = 'bot:' . substr($custom, 5);
    if (str_starts_with($custom,'bot:dungeon:') || str_starts_with($custom,'sd:')) return bot_dungeon_interaction($in,$custom,'dungeon');
    if (str_starts_with($custom,'bot:raid:') || str_starts_with($custom,'sr:')) return bot_dungeon_interaction($in,$custom,'raid');
    $m=bot_interaction_member($in);
    $public=preg_match('/^bot:war:(\d+):(status|arrival):(.+)$/D',$custom,$a);
    if (!$public && !preg_match('/^sw:(\d+):(\d+):(\d+):(present|late|tentative|bench|absent):(-|\d{4}):(char|page|hour)(?::(\d+))?$/D',$custom,$a)) throw new DiscordError('Interaction inconnue.');
    $id=(int)$a[1]; $war=war_by_id($id);
    if (!$war || !war_signup_open($war) || empty($war['discord_message_id']) || (string)($in['channel_id']??'')!==(string)$war['discord_channel_id']) throw new DiscordError('Cette War n’est plus disponible.');
    if ($public) {
        if ((string)($in['message']['id']??'')!==(string)$war['discord_message_id']) throw new DiscordError('Annonce obsolète.');
        $status=$a[2]==='arrival'?'present':$a[3];
        $hour=$a[2]==='arrival'?$a[3]:null;
        if (!isset(WAR_STATUSES[$status]) || ($hour!==null && !in_array($hour,war_arrival_options($war),true))) throw new DiscordError('Choix invalide.');
        $prefix='sw:'.$id.':'.$m['id'].':'.(time()+600).':'.$status.':'.($hour===null?'-':str_replace(':','',$hour));
        return bot_character_menu($m,$prefix,0,false);
    }
    if ((int)$a[2] !== (int)$m['id'] || (int)$a[3]<time()) throw new DiscordError('Menu expiré ou non autorisé. Recommence depuis l’annonce.');
    $status=$a[4]; $hour=$a[5]==='-'?null:substr($a[5],0,2).':'.substr($a[5],2);
    $prefix=implode(':',array_slice(explode(':',$custom),0,6));
    if ($a[6]==='page') return bot_character_menu($m,$prefix,(int)($a[7]??0),true);
    $value=(string)($in['data']['values'][0]??'');
    if ($a[6]==='char') {
        if (!ctype_digit($value)) throw new DiscordError('Personnage invalide.');
        $cid=(int)$value;
        if (!selected_character($m,$cid)) throw new DiscordError('Personnage invalide.');
        if ($status==='present' && $hour===null) {
            $options=[]; foreach (war_arrival_options($war) as $h) $options[]=['label'=>$h,'value'=>$h];
            return bot_private_menu('Choisis ton horaire de présence.',[['type'=>1,'components'=>[['type'=>3,'custom_id'=>$prefix.':hour:'.$cid,'options'=>$options]]]],true);
        }
    } else {
        if ($status!=='present' || !isset($a[7])) throw new DiscordError('Choix invalide.');
        $cid=(int)$a[7]; $hour=$value;
    }
    if ($status==='present' && !in_array($hour,war_arrival_options($war),true)) throw new DiscordError('Horaire invalide.');
    $iid=(string)($in['id']??'');
    if (!preg_match('/^\d{17,20}$/D',$iid)) throw new DiscordError('Interaction invalide.');
    // Le contrôle final et la protection contre le rejeu sont dans la transaction native d'inscription.
    $guard=function () use ($in,$m,$id,$iid) {
        $fresh=bot_interaction_member($in);
        if ((int)$fresh['id']!==(int)$m['id']) throw new DiscordError('Liaison modifiée.');
        $w=war_by_id($id);
        if (!$w || empty($w['discord_message_id']) || (string)$w['discord_channel_id']!==(string)($in['channel_id']??'')) throw new DiscordError('Annonce indisponible.');
        q("DELETE FROM kv WHERE key LIKE 'bot_replay_%' AND CAST(value AS INTEGER) < ?",[time()-600]);
        if (kv_get('bot_replay_'.$iid)!=='') throw new DiscordError('Cette réponse a déjà été traitée.');
        kv_set('bot_replay_'.$iid,(string)time());
    };
    $msg=war_signup($id,$m,$status,$m,$cid,$hour,$guard);
    discord_after_response(fn()=>discord_sync_war($id,true));
    return bot_private_menu($msg.($hour!==null?' Horaire : '.$hour.'.':''),[],true);
}

/** Les inscriptions Raids et Donjons utilisent les mêmes contrôles que le site. */
function bot_dungeon_interaction(array $in, string $custom, string $module): array
{
    $m=bot_interaction_member($in,$module);
    $short=$module==='raid'?'sr':'sd';
    $kind=$module==='raid'?'raid':'donjon';
    $public=preg_match('/^bot:'.$module.':((?:[a-f0-9]{8}|[a-f0-9]{16})):(join|leave|manage)$/D',$custom,$a);
    $management = !$public && preg_match('/^'.$short.':([a-f0-9]{8}|[a-f0-9]{16}):(\d+):(\d+):manage:(extend|close|open|finish|cancel|back|no_clear|confirm_cancel|clear|confirm_clear|composition|comp_page|comp_pick|comp_dest(?::[0-9]+)?|comp_reserve|comp_remove|comp_confirm)$/D',$custom,$a);
    if (!$public && !$management && !preg_match('/^'.$short.':((?:[a-f0-9]{8}|[a-f0-9]{16})):(\d+):(\d+):(char|page)(?::(\d+))?$/D',$custom,$a)) throw new DiscordError('Interaction inconnue.');
    $slug=$a[1];
    $guard=function() use($in,$m,$slug,$public,$module,$kind) {
        $fresh=bot_interaction_member($in,$module);
        if ((int)$fresh['id']!==(int)$m['id']) throw new DiscordError('Liaison modifiée.');
        $room=room_by_slug($slug);
        $state=json_decode(kv_get('bot_'.$module.'_message_'.$slug,'{}'),true)?:[];
        $link = $room ? room_roster_link($room) : null;
        if (!$room || ($link && ($link['visibility'] !== 'recruitment' || $link['roster_id'] === null)) || $room['kind']!==$kind || $room['status']!=='active' || empty($state['message']) || (string)$state['channel']!==(string)($in['channel_id']??'') || ($public && (string)$state['message']!==(string)($in['message']['id']??''))) throw new DiscordError('Salle ou annonce indisponible.');
    };
    $guard();
    if ($public && $a[2]==='manage') {
        $room=room_by_slug($slug);
        if (!$room || !can_manage_room($room,$m)) throw new DiscordError('Tu ne disposes pas des permissions nécessaires pour gérer cette salle.');
        return bot_room_management_menu($room,$m,$short,false);
    }
    if ($management) {
        if ((int)$a[2] !== (int)$m['id'] || (int)$a[3]<time()) throw new DiscordError('Menu expiré ou non autorisé.');
        $action=explode(':',$a[4],2)[0];
        $room=room_by_slug($slug);
        if (!can_manage_room($room,$m)) throw new DiscordError('Tu ne disposes pas des permissions nécessaires pour gérer cette salle.');
        if ($action==='composition' || str_starts_with($action,'comp_')) {
            return bot_room_composition($in,$room,$m,$short,$action,$guard,$module);
        }
        if ($action==='back') return bot_room_management_menu($room,$m,$short,true);
        if (in_array($action,['finish','cancel','clear'],true)) {
            if ($action!=='cancel' && room_is_raid($room) && !can_finish_raid($room,$m)) throw new DiscordError('Tu ne peux pas terminer ce raid.');
            return bot_room_finalization_menu($room,$m,$short,$action);
        }
        $final=in_array($action,['no_clear','confirm_cancel','confirm_clear'],true);
        $participants=[];
        if ($action==='confirm_clear') {
            $participants=$in['data']['values']??[];
            if (!is_array($participants) || !$participants || count($participants)>25) throw new DiscordError('Sélectionne les participants.');
        }
        $iid=(string)($in['id']??'');
        if (!preg_match('/^\d{17,20}$/D',$iid)) throw new DiscordError('Interaction invalide.');
        // Contrôles renouvelés dans la transaction native, avant toute modification.
        $manageGuard=function() use($guard,$in,$m,$module,$slug,$action,$iid,$final) {
            $guard();
            $fresh=bot_interaction_member($in,$module);
            $room=room_by_slug($slug);
            if (!$room || !can_manage_room($room,$fresh)) throw new DiscordError('Tu ne disposes pas des permissions nécessaires pour gérer cette salle.');
            if ($final) {
                if ($action==='confirm_clear' && !room_is_raid($room)) throw new DiscordError('Clear réservé aux raids.');
                if ($action!=='confirm_cancel' && room_is_raid($room) && !can_finish_raid($room,$fresh)) throw new DiscordError('Tu ne peux pas terminer ce raid.');
            } else {
                if (!room_is_raid($room)) throw new DiscordError('Cette salle n’a pas de délai d’inscription.');
                if (($action==='open') === (room_phase($room)==='open')) throw new DiscordError('État des inscriptions modifié. Rouvre le menu de gestion.');
            }
            q("DELETE FROM kv WHERE key LIKE 'bot_replay_%' AND CAST(value AS INTEGER) < ?",[time()-600]);
            if (kv_get('bot_replay_'.$iid)!=='') throw new DiscordError('Cette réponse a déjà été traitée.');
            kv_set('bot_replay_'.$iid,(string)time());
        };
        if ($final) {
            $msg=$action==='confirm_cancel' ? room_cancel($slug,$m,$manageGuard) : room_finish($slug,$action==='confirm_clear',$m,$participants,$manageGuard);
            return bot_private_menu(discord_escape($msg),[],true);
        }
        $msg=$action==='close' ? room_close_join($slug,$m,$manageGuard) : room_extend($slug,30,$m,$manageGuard);
        return bot_room_management_menu(room_by_slug($slug),$m,$short,true,$msg);
    }
    if ($public && $a[2]==='join') return bot_character_menu($m,$short.':'.$slug.':'.$m['id'].':'.(time()+600),0,false);
    if (!$public) {
        if ((int)$a[2] !== (int)$m['id'] || (int)$a[3]<time()) throw new DiscordError('Menu expiré ou non autorisé.');
        $prefix=implode(':',array_slice(explode(':',$custom),0,4));
        if ($a[4]==='page') return bot_character_menu($m,$prefix,(int)($a[5]??0),true);
        $value=(string)($in['data']['values'][0]??'');
        if (!ctype_digit($value) || !selected_character($m,(int)$value)) throw new DiscordError('Personnage invalide.');
    }
    $iid=(string)($in['id']??'');
    if (!preg_match('/^\d{17,20}$/D',$iid)) throw new DiscordError('Interaction invalide.');
    $transactionGuard=function() use($guard,$iid) {
        $guard();
        q("DELETE FROM kv WHERE key LIKE 'bot_replay_%' AND CAST(value AS INTEGER) < ?",[time()-600]);
        if (kv_get('bot_replay_'.$iid)!=='') throw new DiscordError('Cette réponse a déjà été traitée.');
        kv_set('bot_replay_'.$iid,(string)time());
    };
    $msg=$public ? room_leave($slug,(int)$m['id'],$m,$transactionGuard) : room_join($slug,$m,false,(int)$value,null,$transactionGuard);
    return bot_private_menu($msg,[],!$public);
}

/** Menu commun : seules les salles avec délai proposent les commandes horaires. */
function bot_room_management_menu(array $room,array $m,string $short,bool $update,string $message=''): array
{
    $title=discord_escape(mb_substr((string)$room['title'],0,180));
    $prefix=$short.':'.$room['slug'].':'.$m['id'].':'.(time()+600).':manage:';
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
function bot_room_finalization_menu(array $room,array $m,string $short,string $action): array
{
    $prefix=$short.':'.$room['slug'].':'.$m['id'].':'.(time()+600).':manage:';
    $back=['type'=>2,'style'=>2,'label'=>'Retour','custom_id'=>$prefix.'back'];
    $rows=[];
    if ($action==='cancel') {
        $text='Confirmer l’annulation de la salle ?';
        $rows[]=['type'=>1,'components'=>[['type'=>2,'style'=>4,'label'=>'Confirmer l’annulation','custom_id'=>$prefix.'confirm_cancel'],$back]];
    } elseif ($action==='clear') {
        if (!room_is_raid($room)) throw new DiscordError('Clear réservé aux raids.');
        $options=[];
        foreach (room_members_of([(int)$room['id']])[(int)$room['id']] as $p) {
            if ($p['slot']!=='main') continue;
            $options[]=['label'=>mb_substr((string)($p['character_name']??$p['pseudo']),0,100),'value'=>$p['id'].':'.$p['character_id']];
        }
        if (!$options || count($options)>25) throw new DiscordError('Pour cette composition, valide le clear depuis le site.');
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
function bot_room_composition(array $in,array $room,array $m,string $short,string $action,callable $guard,string $module): array
{
    $slug=$room['slug'];
    $prefix=$short.':'.$slug.':'.$m['id'].':'.(time()+600).':manage:';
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
        if (!isset($pages[$page])) throw new DiscordError('Page indisponible.');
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
    if (!preg_match('/^(\d+):(\d+)(?::(\d+|reserve|remove))?$/D',$value,$a) || (int)$a[2]!==$version) throw new DiscordError('Composition modifiée. Rouvre le menu.');
    $id=(int)$a[1]; $target=null;
    foreach($members as $p) if((int)$p['id']===$id) $target=$p;
    if(!$target) throw new DiscordError('Participant indisponible.');
    $base=$id.':'.$version;
    if($action==='comp_pick') {
        $opts=[]; $occupied=occupied_positions($members);
        // Discord limite chaque menu à 25 choix : deux menus couvrent les salles jusqu’à 40 places.
        foreach(room_slot_roles($room) as $pos=>$role) {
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
    if (!(($action==='comp_dest' && ($dest==='reserve'||ctype_digit($dest))) || ($action==='comp_confirm' && $dest==='remove'))) throw new DiscordError('Action invalide.');
    $iid=(string)($in['id']??'');
    if(!preg_match('/^\d{17,20}$/D',$iid)) throw new DiscordError('Interaction invalide.');
    $check=function() use($guard,$in,$module,$slug,$version,$iid) {
        $guard(); $fresh=bot_interaction_member($in,$module); $r=room_by_slug($slug);
        if(!$r || !can_manage_room($r,$fresh) || (int)$r['version']!==$version) throw new DiscordError('Droits ou composition modifiés. Rouvre le menu.');
        q("DELETE FROM kv WHERE key LIKE 'bot_replay_%' AND CAST(value AS INTEGER) < ?",[time()-600]);
        if(kv_get('bot_replay_'.$iid)!=='') throw new DiscordError('Interaction déjà traitée.');
        kv_set('bot_replay_'.$iid,(string)time());
    };
    $msg=match($dest) {
        'remove'=>room_leave($slug,$id,$m,$check),
        'reserve'=>room_move($slug,$id,'reserve',$m,$check),
        default=>room_place($slug,$id,(int)$dest,$m,$check),
    };
    return bot_room_management_menu(room_by_slug($slug),$m,$short,true,$msg);
}
