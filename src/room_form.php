<?php
declare(strict_types=1);

/*
 * Formulaire de salle, partagé entre la création (room_new.php) et la modification (room_edit.php).
 * $room = null : création ; sinon la salle modifiée (les joueurs déjà dedans restent).
 */

function room_form_values(?array $room): array
{
    if (!$room) {
        return [
            'dungeon_source'=>'catalogue','dungeon_id'=>0,'dungeon_instance_id'=>0,'dungeon_name'=>'','dungeon_mode'=>'','dungeon_free_mode'=>'','dungeon_groups'=>1,'raid_id'=>0,'difficulty_id'=>'', 'kind' => 'raid', 'title' => '', 'etape' => opts('etape')[0] ?? null, 'objectif' => opts('objectif')[0] ?? null, 'starts_at' => '',
            'window' => (string) cfg('default_join_window'), 'capacity' => 10,
            'reserve_capacity' => (int) cfg('default_reserve'), 'min_cp' => '', 'allow_cleared' => 0, 'join_self' => 1, 'notes' => '',
        ];
    }
    return [
        'abyss_activities'=>array_map('strval', q('SELECT activity_id FROM room_abyss_activities WHERE room_id=? AND activity_id IS NOT NULL', [$room['id']])->fetchAll(PDO::FETCH_COLUMN)),
        'dungeon_source'=>room_is_raid($room)?'catalogue':'keep','dungeon_id'=>0,'dungeon_instance_id'=>0,'dungeon_name'=>'','dungeon_mode'=>'','dungeon_free_mode'=>'','dungeon_groups'=>max(1,min(8,(int)ceil($room['capacity']/5))),
        'raid_id'=>(int)($room['raid_id']??0),'difficulty_id'=>(string)($room['difficulty_id']??''), 'kind' => $room['kind'] ?? 'raid', 'title' => $room['title'], 'etape' => $room['etape'], 'objectif' => $room['objectif'],
        'starts_at' => $room['starts_at'] ? local_dt((int) $room['starts_at'])->format('Y-m-d\TH:i') : '',
        'window' => 'keep', 'capacity' => (int) $room['capacity'], 'reserve_capacity' => (int) $room['reserve_capacity'],
        'min_cp' => (string) ($room['min_cp'] ?? ''), 'allow_cleared' => (int) $room['allow_cleared'],
        'join_self' => 0, 'notes' => (string) $room['notes'],
    ];
}

/** Lit le formulaire envoyé. Renvoie [valeurs pour réafficher, erreurs, données prêtes pour la base]. */
function room_form_read(?array $room, ?array $input = null): array
{
    $input ??= $_POST;
    $v = [
        'raid_id'=>(int)($input['raid_id']??0), 'difficulty_id'=>in_str('difficulty_id',64, $input),
        'kind'             => in_choice('kind', ['raid', 'donjon'], 'raid', $input),
        'title'            => in_str('title', 80, $input),
        'etape'            => in_choice('etape', opts('etape', $room['etape'] ?? null), null, $input),
        'objectif'         => in_choice('objectif', opts('objectif', $room['objectif'] ?? null), null, $input),
        'starts_at'        => in_str('starts_at', 20, $input),
        'window'           => in_str('window', 10, $input),
        'capacity'         => in_int('capacity', 2, 40, $input) ?? (int) ($room['capacity'] ?? cfg('default_capacity')),
        'reserve_capacity' => in_int('reserve_capacity', 0, 30, $input) ?? 0,
        'min_cp'           => in_str('min_cp', 24, $input),
        'allow_cleared'    => in_bool('allow_cleared', $input),
        'join_self'        => !$room && !empty($input['character_id']),
        'notes'            => in_str('notes', 600, $input),
    ];
    $v += ['dungeon_source'=>in_choice('dungeon_source',['catalogue','free','keep'],'catalogue',$input), 'dungeon_id'=>(int)($input['dungeon_id']??0), 'dungeon_instance_id'=>(int)($input['dungeon_instance_id']??0), 'dungeon_name'=>in_str('dungeon_name',100, $input), 'dungeon_mode'=>in_str('dungeon_mode',64, $input), 'dungeon_free_mode'=>in_str('dungeon_free_mode',120, $input), 'dungeon_groups'=>in_int('dungeon_groups',1,8, $input)];
    $errors = [];
    $minimumCp = null;
    if (($input['kind'] ?? null) !== 'abyss') {
        try {
            $minimumCp = room_parse_min_cp($input['min_cp'] ?? null);
        } catch (RoomError $exception) {
            $errors[] = $exception->getMessage();
        }
    }
    if (($room['kind'] ?? null) === 'abyss' || (!$room && ($input['kind'] ?? null) === 'abyss')) {
        $v['kind'] = 'abyss';
        $v['abyss_activities'] = array_values(array_filter((array)($input['abyss_activities'] ?? []), fn($id) => is_string($id) && ctype_digit($id)));
        $v['abyss_groups'] = 0;
        $v['abyss_troops'] = 1;
        $allowed = opts('role');
        $posted = (array) ($input['abyss_roles'] ?? []);
        $v['abyss_roles'] = [];
        for ($i = 0; $i < 20; $i++) {
            $role = $posted[$i] ?? '';
            $v['abyss_roles'][$i] = is_string($role) && in_array($role, $allowed, true) ? $role : '';
        }
        try { room_abyss_activity_selection($v['abyss_activities']); } catch (RoomError $e) { $errors[] = $e->getMessage(); }
    }
    if ($v['title'] === '') $errors[] = 'Donne un nom à la salle.';

    $startsAt = null;
    if ($v['starts_at'] !== '') {
        $d = DateTimeImmutable::createFromFormat('!Y-m-d\TH:i', $v['starts_at'], new DateTimeZone(cfg('timezone')));
        if (!$d || $d->format('Y-m-d\TH:i') !== $v['starts_at']) $errors[] = "L'heure de départ n'est pas valide.";
        else $startsAt = $d->getTimestamp();
    }

    $joinUntil = null; // null en modification = inscriptions inchangées
    $windows = cfg('join_windows');
    $raid = $v['kind'] === 'raid';
    if (!$raid) {
        // Donjon : pas de délai. join_until sert seulement de repère pour l'archivage automatique.
        $joinUntil = ($room && !room_is_raid($room)) ? null : time();
    } elseif ($v['window'] === 'keep' && $room && !room_is_raid($room)) {
        $errors[] = "Ce donjon devient un raid : choisis une durée d'inscription.";
    } elseif ($v['window'] === 'keep' && $room) {
        $joinUntil = null;
    } elseif ($v['window'] === 'start') {
        if (!$startsAt || $startsAt <= time()) $errors[] = 'Pour fermer les inscriptions au départ, indique une heure de départ à venir.';
        else $joinUntil = $startsAt;
    } elseif (isset($windows[(int) $v['window']])) {
        $joinUntil = time() + (int) $v['window'] * 60;
    } else {
        $errors[] = "Choisis une durée d'inscription.";
    }

    $data = [
        'raid_id'=>$raid?$v['raid_id']:null,'difficulty_id'=>$raid&&$v['difficulty_id']!==''?$v['difficulty_id']:null, 'kind' => $v['kind'], 'title' => $v['title'], 'starts_at' => $startsAt, 'join_until' => $joinUntil,
        'capacity' => $v['capacity'], 'reserve_capacity' => $v['reserve_capacity'], 'notes' => $v['notes'] ?: null,
        // Réglages propres au raid : vides pour un donjon
        'etape' => $raid ? $v['etape'] : null, 'objectif' => $raid ? $v['objectif'] : null,
        'min_gs' => $raid && $minimumCp === null ? ($room['min_gs'] ?? null) : null,
        'min_cp' => $room ? ($minimumCp ?: null) : $minimumCp, 'allow_cleared' => $raid ? $v['allow_cleared'] : 0,
    ];
    if ($v['kind'] === 'abyss') {
        $data['capacity'] = 20;
        $data['reserve_capacity'] = $room ? $v['reserve_capacity'] : 0;
        $data['abyss_activities'] = $v['abyss_activities'];
        $data['abyss_roles'] = $v['abyss_roles'];
    } elseif (!$raid) {
        try {
            if ($v['dungeon_source']==='keep') {
                if (!$room || room_is_raid($room)) throw new RoomError('Choisis un donjon.');
                foreach (['capacity','dungeon_id','dungeon_name','dungeon_instance','dungeon_difficulty','dungeon_difficulty_id'] as $field) $data[$field]=$room[$field];
            } else { $data = array_merge($data, room_dungeon_selection($v)); }
        }
        catch (RoomError $e) { $errors[] = $e->getMessage(); }
    }
    try { room_validate_raid($data); $data['capacity'] = room_raid_capacity($data, $room); } catch (RoomError $e) { $errors[]=$e->getMessage(); }
    return [$v, $errors, $data];
}

/** $counts : titulaires et réservistes actuels (modification), pour borner les places. */
function room_form_render(array $v, ?array $room, array $counts = ['main' => 0, 'reserve' => 0], ?string $createToken = null, bool $rosterPreview = false): void
{
    // Les places enregistrées restent la référence lors de la modification.
    $savedRoles = $room ? room_slot_roles($room) : [];
    $roleVisual = static fn($r) => ['label'=>$r ?? 'Libre','css'=>role_class($r),'url'=>role_icon_url($r)];
    $savedVisual = e(json_encode(array_map($roleVisual, $savedRoles), JSON_THROW_ON_ERROR));
    $windowOptions = [];
    if ($room) {
        $windowOptions['keep'] = 'Ne pas changer';
    }
    foreach (cfg('join_windows') as $min => $label) $windowOptions[(string) $min] = $label;
    $windowOptions['start'] = "Jusqu'au départ";
    $minCap = max(2, (int) $counts['main']);
    $minRes = (int) $counts['reserve'];
    $raidOnly = ' data-raid-only' . ($v['kind'] !== 'raid' ? ' hidden' : '');
    ?>
<form method="post" class="form room-form<?= !$room ? ' room-create-form' : '' ?>" data-kind="<?= e($v['kind']) ?>">
  <?= csrf_field() ?>
  <?php if ($createToken !== null): ?><input type="hidden" name="room_create_token" value="<?= e($createToken) ?>"><?php endif; ?>
  <fieldset class="field">
    <legend>Type de salle</legend>
    <div class="room-kind-picker chips">
      <?php foreach ($rosterPreview ? ['raid'=>['Raid','⚔']] : (($room['kind'] ?? null)==='abyss' ? [] : ['raid'=>['Raid','⚔'], 'donjon'=>['Donjon','♜']]) as $kind=>$item): ?>
        <label class="chip-input room-kind-option room-kind-<?= e($kind) ?>"><input type="radio" name="kind" value="<?= e($kind) ?>" <?= $v['kind']===$kind?'checked':'' ?>><span><b aria-hidden="true"><?= e($item[1]) ?></b><?= e($item[0]) ?></span></label>
      <?php endforeach; ?>
      <?php if (!$rosterPreview && (!$room || $room['kind']==='abyss')): ?><label class="chip-input room-kind-option room-kind-abyss"><input type="radio" name="kind" value="abyss" <?= $v['kind']==='abyss'?'checked':'' ?>><span><b aria-hidden="true">♢</b>Abysses</span></label><?php endif; ?>
    </div>
    <p class="hint" data-donjon-only<?= $v['kind']!=='donjon'?' hidden':'' ?>>Un donjon n’a ni étape, ni objectif, ni délai d’inscription et ne compte pas pour le clear de la semaine.</p>
  </fieldset>
  <section class="room-form-section"<?= $raidOnly ?>><h2>Sélection du raid</h2><div class="field-row"><div class="field">
    <label for="f-raid">Raid du catalogue</label>
    <select name="raid_id" id="f-raid" data-room-raid>
      <option value="0">Choisir un raid</option>
      <?php foreach(q('SELECT * FROM raid_catalog WHERE enabled=1 AND upcoming=0 ORDER BY position,id')->fetchAll() as $r): ?>
        <option value="<?= (int)$r['id'] ?>" data-troops="<?= $room && room_is_raid($room) && (int)$room['raid_id']===(int)$r['id'] ? room_troop_count($room) : room_catalog_troops($r) ?>" data-modes="<?= e(json_encode(room_raid_modes($r),JSON_THROW_ON_ERROR)) ?>" <?= (int)$v['raid_id']===(int)$r['id']?'selected':'' ?>><?= e($r['name']) ?></option>
      <?php endforeach; ?>
    </select>
    </div><div class="field"><label for="f-difficulty">Difficulté</label>
    <select name="difficulty_id" id="f-difficulty" data-selected="<?= e($v['difficulty_id']) ?>">
      <option value="">Sans difficulté spécifique</option>
      <?php if($r=room_raid_catalog((int)$v['raid_id'])) foreach(room_raid_modes($r) as $id=>$label): ?>
        <option value="<?= e($id) ?>" <?= $v['difficulty_id']===$id?'selected':'' ?>><?= e($label) ?></option>
      <?php endforeach; ?>
    </select>
    </div></div>
    <div class="raid-composition" data-composition data-saved-roles="<?= $savedVisual ?>" data-saved-raid="<?= $room && room_is_raid($room) ? (int)$room['raid_id'] : 0 ?>" data-role-icons="<?= e(json_encode(array_map(fn($r) => ['label'=>$r,'css'=>role_class($r),'url'=>role_icon_url($r)], room_group_roles()), JSON_THROW_ON_ERROR)) ?>" aria-live="polite"><strong data-composition-title>Choisis un raid pour afficher sa composition.</strong><div data-composition-rows></div></div>
  </section>
  <section class="room-form-section" data-dungeon-create<?= $v['kind']!=='donjon'?' hidden':'' ?>>
    <h2>Sélection du donjon</h2>
    <fieldset class="field"><legend>Origine</legend><?= chip_group('dungeon_source',(($room && !room_is_raid($room))?['keep'=>'Conserver le donjon actuel']:[])+['catalogue'=>'Catalogue','free'=>'Choix libre'],$v['dungeon_source']) ?></fieldset>
    <?php if ($room && !room_is_raid($room)): ?><div data-dungeon-keep data-capacity="<?= (int)$room['capacity'] ?>"><p><?= e(implode(' · ',array_filter([$room['dungeon_name']??'Donjon',$room['dungeon_instance']??null,$room['dungeon_difficulty']??null]))) ?> — <?= (int)$room['capacity'] ?> places</p></div><?php endif; ?>
    <div data-dungeon-catalogue class="field-row"><div class="field"><label for="d-dungeon">Donjon du catalogue</label><select id="d-dungeon" name="dungeon_id"><option value="0">Choisir un donjon</option>
      <?php foreach(q("SELECT id,value FROM options WHERE list='instance' AND active=1 ORDER BY position,id")->fetchAll() as $instance): ?>
        <?php $dungeons=q('SELECT * FROM dungeon_catalog WHERE enabled=1 AND instance_id=? ORDER BY position,id',[(int)$instance['id']])->fetchAll(); if (!$dungeons) continue; ?>
        <optgroup label="<?= e($instance['value']) ?>">
        <?php foreach($dungeons as $d): ?><option value="<?= (int)$d['id'] ?>" data-groups="<?= room_dungeon_groups($d) ?>" data-modes="<?= e(json_encode(room_raid_modes($d),JSON_THROW_ON_ERROR)) ?>" <?= $d['upcoming']?'disabled':'' ?> <?= (int)$v['dungeon_id']===(int)$d['id']?'selected':'' ?>><?= e($d['name'].($d['upcoming']?' — Prochainement':'')) ?></option><?php endforeach; ?>
        </optgroup>
      <?php endforeach; ?>
    </select></div><div class="field"><label for="d-mode">Difficulté</label><select id="d-mode" name="dungeon_mode" data-selected="<?= e($v['dungeon_mode']) ?>"></select></div></div>
    <div data-dungeon-free hidden><div class="field-row"><div class="field"><label for="d-name">Nom du donjon</label><input id="d-name" name="dungeon_name" maxlength="100" value="<?= e($v['dungeon_name']) ?>"></div><div class="field"><label for="d-instance">Instance</label><select id="d-instance" name="dungeon_instance_id"><option value="0">Choisir une instance</option><?php foreach(q("SELECT id,value FROM options WHERE list='instance' AND active=1 ORDER BY position,id")->fetchAll() as $i): ?><option value="<?= (int)$i['id'] ?>" <?= (int)$v['dungeon_instance_id']===(int)$i['id']?'selected':'' ?>><?= e($i['value']) ?></option><?php endforeach; ?></select></div><div class="field"><label for="d-free-mode">Difficulté facultative</label><input id="d-free-mode" name="dungeon_free_mode" maxlength="120" value="<?= e($v['dungeon_free_mode']) ?>"></div></div><div class="field"><label for="d-groups">Nombre de groupes</label><select id="d-groups" name="dungeon_groups"><?php for($i=1;$i<=8;$i++): ?><option value="<?= $i ?>" <?= (int)$v['dungeon_groups']===$i?'selected':'' ?>><?= $i ?> groupe(s) — <?= $i*5 ?> joueurs</option><?php endfor; ?></select></div></div>
  </section>
  <section class="room-form-section" data-dungeon-composition-section<?= $v['kind']!=='donjon'?' hidden':'' ?>><h2>Composition des groupes</h2>
    <div class="raid-composition" data-dungeon-composition data-saved-roles="<?= $savedVisual ?>" data-role-icons="<?= e(json_encode(array_map(fn($r)=>['label'=>$r,'css'=>role_class($r),'url'=>role_icon_url($r)],room_group_roles()),JSON_THROW_ON_ERROR)) ?>" aria-live="polite"><strong data-dungeon-title></strong><div data-dungeon-rows></div></div>
  </section>
  <?php if (!$rosterPreview && (!$room || $room['kind']==='abyss')): ?>
  <section class="room-form-section abyss-activity-section" data-abyss-only<?= $v['kind']!=='abyss'?' hidden':'' ?>>
    <h2>Activités des Abysses</h2>
    <p class="hint">Choisis une ou plusieurs activités.</p>
    <?php $activities = q('SELECT id,name,description FROM abyss_activities WHERE active=1 ORDER BY position,id')->fetchAll(); ?>
    <?php if (!$activities): ?><p class="hint">Aucune activité active. Le catalogue est géré par les officiers.</p><?php endif; ?>
    <div class="abyss-activity-grid">
    <?php foreach ($activities as $activity): ?>
      <label class="abyss-activity-option"><input type="checkbox" name="abyss_activities[]" value="<?= (int)$activity['id'] ?>" <?= in_array((string)$activity['id'], $v['abyss_activities']??[], true)?'checked':'' ?> <?= $v['kind']!=='abyss'?'disabled':'' ?>><span><strong><?= e($activity['name']) ?></strong><?php if ($activity['description']!==''): ?><small><?= e($activity['description']) ?></small><?php endif; ?></span></label>
    <?php endforeach; ?>
    </div>
    <p class="hint">Choisis au moins une activité.</p>
  </section>
  <?php if (!$room): ?>
  <section class="room-form-section abyss-activity-section" data-abyss-only<?= $v['kind']!=='abyss'?' hidden':'' ?>>
    <h2>Composition des Abysses</h2>
    <?php $abyssRoles = opts('role'); ?>
    <div class="raid-composition abyss-fixed" data-abyss-composition data-role-icons="<?= e(json_encode(array_map(fn($r) => ['label'=>$r,'css'=>role_class($r),'url'=>role_icon_url($r)], $abyssRoles), JSON_THROW_ON_ERROR)) ?>">
      <strong>1 troupe · 4 groupes · 20 joueurs</strong>
      <?php for ($g=0; $g<4; $g++): ?>
        <div class="raid-composition-row abyss-fixed-row">
          <span>Groupe <?= $g+1 ?></span>
          <div class="abyss-fixed-slots">
            <?php for ($j=0; $j<5; $j++): $i=$g*5+$j; $selected=$v['abyss_roles'][$i]??''; ?>
              <label class="abyss-role-slot">
                <span class="abyss-role-visual" aria-hidden="true">♙</span>
                <select name="abyss_roles[<?= $i ?>]" aria-label="Groupe <?= $g+1 ?>, emplacement <?= $j+1 ?>" title="Libre" <?= $v['kind']!=='abyss'?'disabled':'' ?>>
                  <option value="">Libre</option>
                  <?php foreach ($abyssRoles as $r): ?><option value="<?= e($r) ?>" <?= $selected===$r?'selected':'' ?>><?= e($r) ?></option><?php endforeach; ?>
                </select>
              </label>
            <?php endfor; ?>
          </div>
        </div>
      <?php endfor; ?>
    </div>
    <p class="hint">Clique sur un emplacement pour choisir son rôle. Libre accepte tous les rôles.</p>
  </section>
  <?php endif; ?>
  <?php endif; ?>
  <section class="room-form-section room-create-half"><h2>Informations de la salle</h2>
  <div class="field">
    <label for="f-title">Nom de la salle</label>
    <input id="f-title" name="title" required maxlength="80" value="<?= e($v['title']) ?>" placeholder="Ludra mercredi soir">
  </div>
  <div class="field-row">
    <div class="field"<?= $raidOnly ?>><label for="f-etape">Étape</label><?= select_field('etape', opts('etape', $room['etape'] ?? null), $v['etape'], '—') ?></div>
    <div class="field"<?= $raidOnly ?>><label for="f-objectif">Objectif</label><?= select_field('objectif', opts('objectif', $room['objectif'] ?? null), $v['objectif'], '—') ?></div>
    <div class="field"><label for="f-starts">Départ <span class="opt">facultatif</span></label>
      <input id="f-starts" type="datetime-local" name="starts_at" value="<?= e($v['starts_at']) ?>"></div>
  </div>
  </section><section class="room-form-section room-create-half"><h2<?= $raidOnly ?>>Conditions d’inscription</h2><h2 data-donjon-only<?= $v['kind']!=='donjon'?' hidden':'' ?>>Réserve</h2><h2 data-abyss-only<?= $v['kind']!=='abyss'?' hidden':'' ?>>Réserve</h2>
  <fieldset class="field"<?= $raidOnly ?>>
    <legend><?= $room ? 'Inscriptions' : 'Les membres peuvent rejoindre pendant' ?></legend>
    <?= chip_group('window', $windowOptions, $v['window']) ?>
    <p class="hint"><?php if ($room && room_is_raid($room)): ?>
      <?= room_phase($room) === 'open'
          ? "Actuellement ouvertes jusqu'à " . e(fmt_when($room['join_until'])) . '.'
          : 'Actuellement closes depuis ' . e(fmt_when($room['join_until'])) . '.' ?>
      Une durée compte à partir de maintenant et rouvre les inscriptions si elles étaient closes.
    <?php else: ?>
      Après ce délai, la salle reste ouverte pour les départs et les remplacements. Tu pourras prolonger ou clore plus tôt.
    <?php endif; ?></p>
  </fieldset>
  <div class="field-row">

    <div class="field"><label for="f-res">Places en réserve</label><input id="f-res" type="number" name="reserve_capacity" min="<?= $minRes ?>" max="30" value="<?= (int) $v['reserve_capacity'] ?>"></div>
    <div class="field" data-non-abyss<?= $v['kind'] === 'abyss' ? ' hidden' : '' ?>><label for="f-cp">CP minimum <span class="opt">facultatif</span></label><input id="f-cp" type="text" name="min_cp" maxlength="24" value="<?= e($v['min_cp']) ?>" placeholder="174k">
      <?php if (!$room): ?><small class="hint">Vide : reprend le minimum du catalogue. 0 : aucun minimum.</small><?php elseif (!empty($room['min_gs'])): ?><small class="hint">Renseigne un CP minimum ou 0 pour retirer l’ancien seuil GS.</small><?php endif; ?>
    </div>
  </div>
  <?php if ($room): ?>
    <p class="hint form-note">Personne n'est retiré de la salle. Le groupe compte <?= (int) $counts['main'] ?> joueur<?= $counts['main'] > 1 ? 's' : '' ?> et la réserve <?= (int) $counts['reserve'] ?> : il faut au moins autant de places.
      <span<?= $raidOnly ?>>Le refus des joueurs déjà clear ne s’applique qu’aux prochaines arrivées.</span></p>
  <?php endif; ?>
  <div class="field checks">
    <label class="check"<?= $raidOnly ?>><input type="checkbox" name="allow_cleared" value="1"<?= $v['allow_cleared'] ? ' checked' : '' ?>> Accepter les joueurs déjà clear cette semaine <span class="hint">(helpers)</span></label>
  </div></section>
    <?php if (!$room):
      $characters = character_choices(current_member());
      $posted = $_POST['character_id'] ?? [];
      $selected = !is_post() ? array_key_first($characters) : null;
      if (is_post() && is_array($posted) && count($posted) === 1 && is_string($posted[0] ?? null) && ctype_digit($posted[0])) {
          $selected = (int) $posted[0];
      }
    ?><section class="room-form-section room-create-half"><h2>Ma participation</h2>
      <fieldset class="room-character-field"><legend>Choisir mon personnage</legend>
        <div class="room-character-grid">
          <?php foreach ($characters as $cid => $c): ?>
            <label class="room-character-choice">
              <input type="checkbox" name="character_id[]" value="<?= (int) $cid ?>" <?= $selected === $cid ? 'checked' : '' ?>>
              <span class="room-character-card">
                <?= character_avatar($c, 40) ?>
                <span class="room-character-info">
                  <strong><?= e($c['character_name']) ?><?= $cid === 0 ? ' ★' : '' ?></strong>
                  <span><?= e($c['classe']) ?> · <span class="<?= e(role_class($c['role'] ?? null)) ?>"><?= e($c['role'] ?? '—') ?></span></span>
                  <small>CP <?= e(fmt_cp($c['cp'] ?? null)) ?></small>
                </span>
              </span>
            </label>
          <?php endforeach; ?>
        </div>
        <p class="hint">Clique sur un personnage pour le sélectionner ou le désélectionner. Sans sélection, tu crées la salle sans y participer.</p>
      </fieldset>
    </section><?php endif; ?>
  <section class="room-form-section room-create-half"><h2>Notes complémentaires</h2><div class="field">
    <label for="f-notes">Notes <span class="opt">facultatif</span></label>
    <textarea id="f-notes" name="notes" rows="3" maxlength="600" placeholder="Vocal Discord, consommables, stratégie…"><?= e($v['notes']) ?></textarea>
  </div>
  </section>
  <p class="form-actions">
    <?php if ($rosterPreview): ?><button class="btn btn-gold" type="button" disabled>Création bientôt disponible</button><?php else: ?><button class="btn btn-gold" type="submit" data-room-submit><?= $room ? 'Enregistrer' : 'Créer la salle' ?></button><?php endif; ?>
    <?php if ($room): ?><a class="btn btn-ghost" href="room.php?r=<?= e(rawurlencode($room['slug'])) ?>">Annuler</a><?php endif; ?>
  </p>
</form>
    <?php
}


// Formulaire de planification : le roster fournit la composition, sans ressaisie.
function room_roster_preview_render(array $roster, array $values = [], string $token = ''): void
{
    ?>
    <form method="post" class="form room-create-form" data-roster-planning data-roster-name="<?= e($roster['name']) ?>">
      <?= csrf_field() ?>
      <input type="hidden" name="planning_token" value="<?= e($token) ?>">
      <section class="room-form-section"><h2>Sélection du raid</h2>
        <div class="field-row"><div class="field"><label for="rp-raid">Raid du catalogue</label>
          <select id="rp-raid" name="raid_id" required>
            <option value="">Choisir un raid</option>
            <?php foreach (q('SELECT * FROM raid_catalog WHERE enabled=1 AND upcoming=0 ORDER BY position,id')->fetchAll() as $raid): ?>
              <option value="<?= (int)$raid['id'] ?>" data-modes="<?= e(json_encode(room_raid_modes($raid), JSON_THROW_ON_ERROR)) ?>" <?= (string)$raid['id'] === ($values['raid_id'] ?? '') ? 'selected' : '' ?>><?= e($raid['name']) ?></option>
            <?php endforeach; ?>
          </select></div>
          <div class="field"><label for="rp-difficulty">Difficulté</label><select id="rp-difficulty" name="difficulty_id" data-initial="<?= e($values['difficulty_id'] ?? '') ?>" disabled><option value="">Choisir un raid</option></select></div>
        </div>
      </section>
      <section class="room-form-section"><h2>Informations du raid</h2>
        <div class="field-row">
          <div class="field"><label>Étape</label><?= select_field('etape', opts('etape'), $values['etape'] ?? (opts('etape')[0] ?? null), '—') ?></div>
          <div class="field"><label>Objectif</label><?= select_field('objectif', opts('objectif'), $values['objectif'] ?? (opts('objectif')[0] ?? null), '—') ?></div>
          <div class="field"><label for="rp-starts">Date et heure de départ</label><input id="rp-starts" name="starts_at" type="datetime-local" value="<?= e($values['starts_at'] ?? '') ?>" required></div>
        </div>
        <div class="field"><label for="rp-title">Nom automatique de la salle</label><input id="rp-title" type="text" readonly aria-live="polite" placeholder="Choisis le raid, la difficulté et la date"></div>
      </section>
      <p class="hint">Test de création privée : les membres ne sont pas encore importés.</p>
      <p class="form-actions"><button class="btn btn-gold" type="submit">Planifier le raid</button></p>
    </form>
    <?php
}
