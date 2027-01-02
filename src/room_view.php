<?php
declare(strict_types=1);

function phase_label(array $room): string
{
    return match (room_phase($room)) {
        'open'      => 'Inscriptions ouvertes',
        'late'      => 'Remplacements',
        'done'      => $room['outcome'] === 'clear' ? 'Clear réussi' : 'Terminée',
        'cancelled' => 'Annulée',
        default     => '',
    };
}

function room_meta(array $room, bool $showImage = true): string
{
    $parts = ['<span class="kind">' . (room_is_raid($room) ? 'Raid' : ($room['kind']==='abyss'?'Abysses':'Donjon')) . '</span>'];
    if (room_is_raid($room) && ($raid=room_raid_catalog((int)($room['raid_id']??0)))) {
        $mode=room_raid_modes($raid)[$room['difficulty_id']??'']??'';
        $parts[]='<span>'.($showImage && !empty($raid['image'])?'<img src="'.e($raid['image']).'" alt="" width="32" height="24"> ':'').e($raid['name']).($mode!==''?' · '.e($mode):'').'</span>';
    }
    if (!room_is_raid($room)) {
        foreach (['dungeon_name', 'dungeon_instance', 'dungeon_difficulty'] as $field) {
            if (!empty($room[$field])) $parts[] = '<span>' . e($room[$field]) . '</span>';
        }
    }
    if ($room['kind'] === 'abyss') {
        foreach (q('SELECT activity_name FROM room_abyss_activities WHERE room_id=? ORDER BY activity_name', [(int)$room['id']])->fetchAll() as $activity) $parts[] = '<span class="abyss-activity">'.e($activity['activity_name']).'</span>';
    }
    if ($room['etape']) $parts[] = '<span>' . e($room['etape']) . '</span>';
    if ($room['objectif']) $parts[] = '<span>Objectif ' . e(mb_strtolower($room['objectif'])) . '</span>';
    if ($room['starts_at']) $parts[] = '<span>Départ ' . e(fmt_dt($room['starts_at'])) . '</span>';
    if (!empty($room['min_cp'])) $parts[] = '<span>CP ' . e(fmt_cp($room['min_cp'])) . ' min.</span>';
    $parts[] = '<span>Chef : ' . e($room['leader_pseudo'] ?? 'parti') . '</span>';
    return '<p class="meta">' . implode('', $parts) . '</p>';
}

/** Filtre de la liste des salles : 'all', 'raid' ou 'donjon'. */
const ROOM_FILTERS = ['all' => 'Toutes', 'raid' => 'Raids', 'donjon' => 'Donjons', 'abyss' => 'Abysses'];

/** Onglets de filtre (avec le nombre de salles ouvertes) puis la liste filtrée. */
function render_room_index(array $rooms, array $me, string $type): void
{
    $open = array_filter($rooms, fn($r) => $r['status'] === 'active');
    $count = ['all' => count($open), 'raid' => 0, 'donjon' => 0, 'abyss' => 0];
    foreach ($open as $r) $count[$r['kind']]++;
    echo '<nav class="rooms-dashboard' . (can_create_room($me) ? ' has-create' : '') . '" aria-label="Type de salle">';
    foreach (['all'=>'Salles ouvertes','raid'=>'Raids','donjon'=>'Donjons','abyss'=>'Abysses'] as $key=>$label) {
        $symbol = ['all'=>'♟','raid'=>'⚔','donjon'=>'♜','abyss'=>'♢'][$key];
        echo '<a class="rooms-stat" href="index.php?type='.$key.'"'.($key === $type ? ' aria-current="page"' : '').'><span class="rooms-stat-icon" aria-hidden="true">'.$symbol.'</span><span class="rooms-stat-copy"><strong>'.$count[$key].'</strong><span>'.e($label).'</span></span></a>';
    }
    if (can_create_room($me)) echo '<a class="rooms-stat rooms-create" href="room_new.php'.($type!=='all'?'?kind='.$type:'').'"><span class="rooms-stat-icon" aria-hidden="true">⊕</span><span class="rooms-stat-copy">Créer une salle</span></a>';
    echo '</nav>';
    if ($type !== 'all') {
        $rooms = array_filter($rooms, fn($r) => ($r['kind']) === $type);
    }
    render_room_list($rooms, $me, $type);
}

function render_room_list(array $rooms, array $me, string $type = 'all'): void
{
    $active = array_filter($rooms, fn($r) => $r['status'] === 'active');
    $past = array_filter($rooms, fn($r) => $r['status'] !== 'active');
    if (!$active) {
        echo '<div class="empty rooms-empty"><span class="rooms-empty-mark" aria-hidden="true">✦</span><h2>La prochaine aventure vous attend</h2><p>' . match ($type) {
            'raid'   => 'Aucun raid ouvert pour le moment.',
            'donjon' => 'Aucun donjon ouvert pour le moment.',
            default  => 'Aucune salle ouverte pour le moment.',
        } . '</p>';
        if (can_create_room($me)) {
            echo '<p><a class="btn btn-gold" href="room_new.php' . ($type !== 'all' ? '?kind='.$type : '') . '">'
                . ($type === 'donjon' ? 'Créer un donjon' : ($type === 'raid' ? 'Créer un raid' : 'Créer une salle')) . '</a></p>';
        }
        echo '</div>';
    }
    foreach ($active as $room) {
        render_room_card($room, $me);
    }
    if ($past) {
        usort($past, fn($a, $b) => [room_date($b), (int) $b['id']] <=> [room_date($a), (int) $a['id']]);
        $past = array_slice($past, 0, max(1, (int) (cfg('recent_rooms_max') ?? 10)));
        echo '<div class="rooms-history-head"><h2 class="section-title">Salles récentes</h2><span class="muted small">'.(int)cfg('history_days').' derniers jours</span></div><div class="past-list">';
        foreach ($past as $room) {
            echo past_row($room, ucfirst(fmt_dt(room_date($room))));
        }
        echo '</div>';
    }
    echo '<p class="history-link"><a class="btn btn-ghost" href="history.php' . ($type !== 'all' ? '?type=' . e($type) : '') . '">Historique complet</a>'
        . ' <span class="muted small">' . (int) cfg('history_days') . ' derniers jours</span></p>';
}

function room_row_image(array $room): string
{
    $kind = $room['kind'] ?? 'raid';
    if ($kind === 'abyss') {
        return 'assets/Background/abyss-background.webp';
    }
    $catalog = $kind === 'raid'
        ? room_raid_catalog((int) ($room['raid_id'] ?? 0))
        : q('SELECT image FROM dungeon_catalog WHERE id = ?', [(int) ($room['dungeon_id'] ?? 0)])->fetch();
    return $catalog['image'] ?? '';
}

/** Une ligne de salle passée : date, titre, étape (ou Donjon), joueurs, issue. */
function past_row(array $room, string $when, bool $withLeader = false): string
{
    $c = slot_counts($room['members']);
    $kind = $room['kind'] ?? 'raid';
    $isRaid = $kind === 'raid';
    $isAbyss = $kind === 'abyss';
    $art = '';
    if (!$withLeader) {
        $image = room_row_image($room);
        if ($image !== '') $art = '<img class="past-background" loading="lazy" src="'.e($image).'" alt="" aria-hidden="true">';
    }
    return '<a class="past-row' . ($withLeader ? ' past-row-wide' : ' past-row-illustrated past-kind-' . ($isAbyss ? 'abyss' : ($isRaid ? 'raid' : 'donjon'))) . '" href="room.php?r=' . e(rawurlencode($room['slug'])) . '">'
        . $art . '<span class="past-date muted">' . e($when) . '</span>'
        . '<span class="past-title">' . e($room['title']) . '</span>'
        . '<span class="past-etape muted">' . e($isAbyss ? 'Abysses' : ($isRaid ? ($room['etape'] ?? 'Raid') : 'Donjon')) . '</span>'
        . ($withLeader ? '<span class="past-leader muted">' . e($room['leader_pseudo'] ?? '—') . '</span>' : '')
        . '<span class="past-count muted">' . $c['main'] . '/' . (int) $room['capacity'] . '</span>'
        . '<span class="status status-' . e(room_phase($room)) . ($room['outcome'] === 'clear' ? ' status-clear' : '') . '">' . e(phase_label($room)) . '</span></a>';
}

function render_room_card(array $room, array $me): void
{
    $phase = room_phase($room);
    $members = $room['members'];
    $room['holds'] ??= $room['status'] === 'active' ? room_holds((int)$room['id']) : [];
    $holds = $room['holds'];
    $counts = slot_counts($members);
    $slotRoles = $room['slot_roles'] ?? room_slot_roles($room);
    $occupied = occupied_positions($members);
    $mine = (bool) array_filter($members, fn($m) => (int) $m['id'] === (int) $me['id']);
    $check = join_check($room, $me, $members, $slotRoles);
    $choices=room_character_checks($room,$me,$members,$slotRoles);
    if($choices) $check=reset($choices);
    $url = 'room.php?r=' . rawurlencode($room['slug']);
    $isRaid = room_is_raid($room);
    $catalog = $isRaid ? room_raid_catalog((int)($room['raid_id'] ?? 0)) : null;
    if (!$isRaid && !empty($room['dungeon_id'])) {
        $catalog = q('SELECT image FROM dungeon_catalog WHERE id=?', [(int)$room['dungeon_id']])->fetch() ?: null;
    }
    ?>
  <article class="room-card phase-<?= e($phase) ?><?= $mine ? ' is-mine' : '' ?> raid-list-card<?= $room['kind'] === 'abyss' ? ' abyss-list-card' : (!$isRaid ? ' dungeon-list-card' : '') ?>">
    <?php if (!empty($catalog['image'])): ?><img class="raid-list-art" src="<?= e($catalog['image']) ?>" alt=""><?php endif; ?>
    <div class="rc-head">
      <h2><a href="<?= e($url) ?>"><?= e($room['title']) ?></a><?= $mine ? ' <span class="badge badge-aether">Tu y es</span>' : '' ?></h2>
      <?= room_meta($room, false) ?>
    </div>
    <ol class="pips" aria-label="<?= $counts['main'] ?> joueurs sur <?= (int) $room['capacity'] ?>">
      <?php for ($i = 0; $i < (int) $room['capacity']; $i++): $m = $occupied[$i] ?? null; $want = $slotRoles[$i] ?? null; ?>
        <?php if ($m): ?>
          <li class="pip filled"><?= character_avatar($m,36) ?><span class="sr"><?= e($m['character_name']??$m['pseudo']) ?></span></li>
        <?php elseif (isset($holds[$i])): ?>
          <li class="pip pip-held" title="<?= isset($holds[$i]['member'])?'Invitation en attente':'Place réservée' ?>"><span aria-hidden="true"><?= isset($holds[$i]['member'])?'…':'🔒' ?></span></li>
        <?php else: ?>
          <li class="pip<?= $want ? ' pip-role ' . e(role_class($want)) : '' ?>" title="<?= e($want ? "Place libre : $want" : 'Place libre') ?>"><?= role_icon($want, 22) ?><span class="sr"><?= e($want ? "Place libre : $want" : 'Place libre') ?></span></li>
        <?php endif; ?>
      <?php endfor; ?>
    </ol>
    <div class="rc-side">
      <div class="rc-stat">
        <p class="rc-count"><?php if ($holds): ?><span class="hold-count"><?= count($holds) ?> <?= count($holds)===1?'bloquée':'bloquées' ?> · </span><?php endif; ?><strong><?= $counts['main'] ?></strong>/<?= (int) $room['capacity'] ?>
          <?php if ($counts['reserve']): ?><span class="muted">+<?= $counts['reserve'] ?> en réserve</span><?php endif; ?></p>
        <?php if (!room_is_raid($room)): ?>
          <p class="timer timer-late">Inscriptions ouvertes</p>
        <?php elseif ($phase === 'open'): ?>
          <div class="raid-list-timer" data-deadline="<?= (int) $room['join_until'] ?>" data-start="<?= (int) $room['join_opened_at'] ?>"><p class="timer">encore <b data-left><?= e(fmt_left((int) $room['join_until'] - time())) ?></b></p><div class="raid-list-bar"><i data-bar></i></div></div>
        <?php else: ?>
          <p class="timer timer-late">Remplacements</p>
        <?php endif; ?>
      </div>
      <a class="btn btn-ghost" href="<?= e($url) ?>">Voir la salle</a>
    </div>
  </article>
    <?php
}

/** Tout le contenu dynamique d'une salle (rechargé par le navigateur à chaque changement). */
function render_room_live(array $room, array $me): void
{
    $phase = room_phase($room);
    $members = room_members_of([(int) $room['id']])[(int) $room['id']];
    $room['holds'] ??= $room['status'] === 'active' ? room_holds((int)$room['id']) : [];
    $holds = $room['holds'];
    $counts = slot_counts($members);
    $reserve = array_values(array_filter($members, fn($m) => $m['slot'] === 'reserve'));
    $slotRoles = room_slot_roles($room);
    $occupied = occupied_positions($members);
    $needs = role_needs($slotRoles);
    $mine = null;
    foreach ($members as $m) {
        if ((int) $m['id'] === (int) $me['id']) $mine = $m;
    }
    // Les réponses des titulaires libérés restent visibles.
    $releasedPresence = [];
    $presenceLabels = ['pending'=>'En attente','present'=>'Présent','uncertain'=>'Incertain','absent'=>'Absent'];
    $presenceByMember = [];
    $presenceCounts = array_fill_keys(array_keys($presenceLabels), 0);
    $rosterLink = room_roster_link($room);
    $isRosterRoom = (bool) $rosterLink;
    $publicRecruitment = $isRosterRoom && $rosterLink['visibility'] === 'recruitment';
    if ($isRosterRoom) {
        foreach (q('SELECT p.member_id,p.status,m.member_id AS enrolled,u.pseudo FROM roster_raid_presence p JOIN members u ON u.id=p.member_id LEFT JOIN room_members m ON m.room_id=p.room_id AND m.member_id=p.member_id WHERE p.room_id=?', [(int)$room['id']])->fetchAll() as $response) {
            $status = $response['status'];
            if (!isset($presenceLabels[$status])) continue;
            $presenceByMember[(int)$response['member_id']] = $status;
            $presenceCounts[$status]++;
            if ($response['enrolled'] === null) $releasedPresence[] = $response;
        }
    }
    $presence = $mine ? ($presenceByMember[(int)$me['id']] ?? false) : false;
    $check = join_check($room, $me, $members, $slotRoles);
    $choices=room_character_checks($room,$me,$members,$slotRoles);
    if($choices) $check=reset($choices);
    $characters = character_choices($me);
    $joinable = [];
    foreach ($slotRoles as $position => $requiredRole) {
        if (isset($occupied[$position]) || isset($holds[$position])) continue;
        foreach ($choices as $id => $eligibility) {
            if ($eligibility['slot'] === 'main' && room_slot_priority($requiredRole, $eligibility['roles']) !== null) {
                $joinable[$position][] = $id;
            }
        }
    }
    $manage = can_manage_room($room, $me) && $room['status'] === 'active';
    render_room_invites($me, $room);
    $roomJournal = room_log_entries((int)$room['id']);
    $managePlaces = $manage && room_holds_allowed($room, $rosterLink);
    $invite = $managePlaces && in_array($room['kind'], ['raid','donjon','abyss'], true);
    $roles = role_counts($members);
    $avg = avg_cp($members);
    $action = 'room.php?r=' . e(rawurlencode($room['slug']));
    $isRaid = room_is_raid($room);
    $isAbyss = ($room['kind'] ?? '') === 'abyss';
    $raidLayout = true;
    $catalog = $isRaid ? room_raid_catalog((int)($room['raid_id'] ?? 0)) : null;
    if ($isAbyss) {
        $catalog = ['image' => 'assets/Background/abyss-background.webp'];
    } elseif (!$isRaid && !empty($room['dungeon_id'])) {
        $catalog = q('SELECT image FROM dungeon_catalog WHERE id=?', [(int)$room['dungeon_id']])->fetch() ?: null;
    }
    ?>
  <?php if ($raidLayout): ?><div class="raid-room<?= $isAbyss ? ' abyss-room' : '' ?>"><div class="raid-room-banner">
    <?php if (!empty($catalog['image'])): ?><img class="raid-room-art" src="<?= e($catalog['image']) ?>" alt=""><?php endif; ?>
  <?php endif; ?>
  <header class="room-head">
    <div>
      <h1><?= e($room['title']) ?></h1>
      <?= room_meta($room) ?>
      <?php if ($isRosterRoom): ?><p class="muted small"><strong><?= $publicRecruitment ? 'Roster · Recrutement public' : 'Roster · Salle privée' ?></strong></p><?php endif; ?>
      <?php if ($room['notes']): ?><p class="room-notes"><?= nl2br(e($room['notes'])) ?></p><?php endif; ?>
    </div>
  </header>

  <?php if ($phase === 'open' && !room_is_raid($room)): ?>
    <section class="phase phase-open">
      <p><strong><?= $room['kind']==='abyss'?'Abysses':'Donjon' ?></strong> On peut rejoindre tant que le chef n'a pas terminé la salle.</p>
    </section>
  <?php elseif ($phase === 'open'): ?>
    <section class="phase phase-open" data-deadline="<?= (int) $room['join_until'] ?>" data-start="<?= (int) $room['join_opened_at'] ?>">
      <p><strong>Inscriptions ouvertes</strong> encore <b data-left><?= e(fmt_left((int) $room['join_until'] - time())) ?></b>
        <span class="muted">jusqu'à <?= e(fmt_when($room['join_until'])) ?></span></p>
      <div class="bar"><i data-bar></i></div>
    </section>
  <?php elseif ($phase === 'late'): ?>
    <section class="phase phase-late">
      <p><strong>Inscriptions closes depuis <?= e(fmt_when($room['join_until'])) ?></strong>
        La salle reste ouverte : le responsable peut intégrer les réservistes compatibles ou un joueur du bon rôle peut prendre une place libre.</p>
    </section>
  <?php else: ?>
    <section class="phase phase-<?= e($phase) ?>">
      <p><strong><?= e(phase_label($room)) ?></strong> <?= $room['closed_at'] ? e(fmt_dt($room['closed_at'])) : '' ?></p>
    </section>
  <?php endif; ?>

  <?php if ($raidLayout): ?></div><?php endif; ?>
  <section class="party" aria-label="Groupe">
    <div class="party-head">
      <h2><?= $isAbyss ? 'Troupe' : 'Groupe' ?> <span class="muted"><?= $counts['main'] ?>/<?= (int) $room['capacity'] ?></span><?php if ($holds): ?> <small class="hold-count"> · <?= count($holds) ?> <?= count($holds)===1?'bloquée':'bloquées' ?> · <?= (int)$room['capacity']-count($holds)-$counts['main'] ?> dispo.</small><?php endif; ?></h2>
      <ul class="comp">
        <?php foreach ($roles as $role => $n): ?>
          <?php $need = $needs[$role] ?? 0; $missing = ($need > 0 && $n < $need) || ($n === 0 && in_array($role, required_roles(), true)); ?>
          <li class="<?= e(role_class($role)) ?><?= $missing ? ' missing' : '' ?>"><span><?php if ($raidLayout): ?><span class="raid-counter-icon"><?= role_icon($role, 32) ?></span><?php endif; ?><?= e($role) ?></span><b><?= $n ?><?= $need ? '<small>/' . $need . '</small>' : '' ?></b></li>
        <?php endforeach; ?>
        <li class="comp-gs"><span><?php if ($raidLayout): ?><span class="raid-counter-icon" aria-hidden="true"></span><?php endif; ?>CP moyen</span><b><?= e(fmt_cp($avg)) ?></b></li>
      </ul>
    </div>
    <?php if ($isRosterRoom): ?>
      <div class="roster-presence-summary" aria-label="Confirmations de présence">
        <?php foreach ($presenceLabels as $value => $label): ?>
          <span class="roster-presence-status roster-presence-<?= e($value) ?>"><span class="roster-presence-dot" aria-hidden="true"></span><?= e($label) ?> <b><?= $presenceCounts[$value] ?></b></span>
        <?php endforeach; ?>
      </div>
    <?php endif; ?>
    <?php if ($releasedPresence): ?>
      <p class="muted small">Places libérées : <?php foreach ($releasedPresence as $released): ?><span class="roster-presence-status roster-presence-<?= e($released['status']) ?>"><?= e($released['pseudo']) ?> (<?= e($presenceLabels[$released['status']]) ?>)</span> <?php endforeach; ?></p>
    <?php endif; ?>
    <?php if ($manage): ?>
      <?php foreach ($roomJournal as $event):
          if ((int)$event['ts'] < time()-300) break;
          if (!str_contains($event['message'], 'notification Discord indisponible')) continue; ?>
          <p class="flash flash-error" role="alert"><?= e($event['message']) ?></p>
      <?php break; endforeach; ?>
      <p class="hint manage-hint">Glisse un joueur sur une place (ou clique sur lui puis sur la place) pour le déplacer ; sur une place occupée, les deux échangent.
        Clique sur une place libre pour choisir le rôle recherché.</p>
    <?php endif; ?>
    <?php $troops = $isRaid ? room_troop_count($room) > 0 : (int)$room['capacity'] > 0; 
          $raidLeader = room_raid_leader($room);
          $assign = $isRaid && $room['status']==='active' && (int)$room['leader_id']===(int)$me['id']; ?>
    <?php if ($isRaid): ?>
      <div class="party-head troop-head room-raid-leader">
        <h3>♛ Raid Leader de la salle</h3>
        <?php if ($assign): ?>
          <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="raid_leader"><label>Raid Leader <select name="member_id"><option value="0">Aucun</option><?php foreach ($occupied as $p): ?><option value="<?= (int)$p['id'] ?>"<?= $raidLeader===(int)$p['id']?' selected':'' ?>><?= e($p['character_name']??$p['pseudo']) ?></option><?php endforeach; ?></select></label> <button class="mini" type="submit">Valider</button></form>
        <?php else: ?>
          <?php $leaderName = 'Raid Leader à désigner'; foreach ($occupied as $p) if ((int)$p['id']===$raidLeader) $leaderName=$p['character_name']??$p['pseudo']; ?>
          <span class="badge badge-gold"><?= e($leaderName) ?></span>
        <?php endif; ?>
      </div>
    <?php endif; ?>
    <?php for ($i = 0; $i < (int) $room['capacity']; $i++): $m = $occupied[$i] ?? null; $want = $slotRoles[$i]; ?>
        <?php if ($i===0 || ($troops && $i%5===0)): $troop=intdiv($i,5)+1; ?>
          <?php if ($i>0): ?></ol><?php if ($isAbyss): ?></section><?php endif; ?><?php endif; ?>
          <?php if ($isAbyss): ?><section class="abyss-group" aria-label="Groupe <?= $troop ?>"><?php endif; ?>
          <?php if ($troops): $group=array_filter($occupied,fn($p)=>intdiv((int)$p['position'],5)+1===$troop); $composition=role_counts(array_values($group)); ?>
            <div class="party-head troop-head"><h3><?= $isRaid ? 'Troupe' : 'Groupe' ?> <?= $troop ?> <span class="muted"><?= count($group) ?>/<?= min(5, (int)$room['capacity'] - ($troop-1)*5) ?></span></h3>
              <?php if ($isAbyss): ?><progress class="abyss-group-progress" max="5" value="<?= count($group) ?>" aria-label="Remplissage du groupe <?= $troop ?>"></progress><?php endif; ?>
              <span class="muted"><?php
                $summary = [];
                foreach ($composition as $role => $number) {
                    if ($number || isset($needs[$role])) $summary[] = $role . ' ' . $number;
                }
                echo e(implode(' · ', $summary));
              ?></span>
            </div>
          <?php endif; ?>
          <ol class="slots">
        <?php endif; ?>
        <?php if ($m): $off = $want !== null && $want !== $m['role']; ?>
          <li class="slot <?= e(role_class($m['role'])) ?><?= (int) $m['id'] === (int) $me['id'] ? ' is-me' : '' ?><?= $manage ? ' pickable' : '' ?>" data-pos="<?= $i ?>"<?= $manage ? ' data-member="' . (int) $m['id'] . '" draggable="true"' : '' ?>>
            <?php if ($isRaid ? $raidLeader === (int)$m['id'] : (int)$room['leader_id'] === (int)$m['id']): ?>
              <span class="slot-crown" title="Responsable de la salle" aria-label="Responsable de la salle">♛</span>
            <?php endif; ?>
            <div class="slot-corner">
              <span class="slot-num" aria-hidden="true"><?= $i + 1 ?></span>
              <?php if ($manage && (int)$m['id'] !== (int)$me['id'] && (!isset($presenceByMember[(int)$m['id']]) || $presenceByMember[(int)$m['id']] === 'absent')): ?>
                <form method="post" action="<?= $action ?>" data-confirm="Retirer <?= e($m['pseudo']) ?> de la salle ?"><?= csrf_field() ?><input type="hidden" name="action" value="kick"><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>"><button class="slot-remove" type="submit" title="Retirer de la salle" aria-label="Retirer de la salle">×</button></form>
              <?php endif; ?>
            </div>
            <?= character_avatar($m,$raidLayout ? 64 : 52) ?>
            <div class="slot-body">
              <p class="slot-name"><?= e($m['character_name']??$m['pseudo']) ?></p>
              <p class="slot-sub"><span class="role-tag"><?= $raidLayout ? role_icon($m['role'], 18) : '' ?><?= e($m['role'] ?? '—') ?></span> <span class="num"><?= e(fmt_cp($m['cp'] ?? null)) ?></span></p>
              <?php if (isset($presenceByMember[(int)$m['id']])): $memberPresence = $presenceByMember[(int)$m['id']]; ?>
                <span class="roster-presence-status roster-presence-<?= e($memberPresence) ?>"><span class="roster-presence-dot" aria-hidden="true"></span><?= e($presenceLabels[$memberPresence]) ?></span>
              <?php endif; ?>
              <?php if ($off || (int)$m['late']): ?><p class="slot-badges"><?= $off ? '<span class="badge badge-danger" title="Cette place demande : ' . e($want) . '">Place ' . e($want) . '</span>' : '' ?><?= (int) $m['late'] ? '<span class="badge badge-aether">Remplaçant</span>' : '' ?></p><?php endif; ?>
            </div>

          </li>
        <?php elseif (isset($holds[$i])): $hold=$holds[$i]; $pending=isset($hold['member']); ?>
          <li class="slot slot-empty slot-held<?= $pending?' slot-pending':'' ?>">
            <span class="slot-num"><?= $i+1 ?></span>
            <?php if ($pending && $manage): ?><small class="invite-status"><?= e($hold['delivery'] ?? (isset($hold['message']) ? 'MP envoyé' : 'Notification en cours…')) ?></small><?php endif; ?>
            <strong><?= $pending ? 'En attente de confirmation' : '🔒 Place réservée' ?></strong>
            <span><?= e($want ?: 'Tous rôles') ?><?= $pending && $manage ? ' · '.e($hold['name']) : '' ?></span>
            <?php if ($manage): ?>
              <form method="post" action="<?= $action ?>" class="hold-actions"><?= csrf_field() ?>
                <input type="hidden" name="position" value="<?= $i ?>">
                <input type="hidden" name="hold" value="<?= e($hold['token']) ?>">
                <button class="hold-link" name="action" value="<?= $pending?'cancel_invite':'release_place' ?>"><?= $pending?'Annuler l’invitation':'Libérer la place' ?></button>
              </form>
              <?php if (!$pending && $invite) room_invite_button($i,$want,$hold['token']); ?>
            <?php endif; ?>
          </li>
        <?php else: ?>
          <li class="slot slot-empty<?= $want ? ' slot-wants ' . e(role_class($want)) : '' ?>" data-pos="<?= $i ?>">
            <span class="slot-num" aria-hidden="true"><?= $i + 1 ?></span>
            <?php if ($raidLayout): $watermark = role_icon($want, 112); ?>
              <?php if ($watermark !== ''): ?><span class="raid-slot-watermark" aria-hidden="true"><?= $watermark ?></span><?php else: ?><span class="raid-slot-symbol" aria-hidden="true">+</span><?php endif; ?>
            <?php endif; ?>
            <?php if ($managePlaces): ?>
              <form method="post" action="<?= $action ?>" class="seat-lock"><?= csrf_field() ?>
                <input type="hidden" name="position" value="<?= $i ?>">
                <button name="action" value="hold_place" aria-label="Réserver la place <?= $i+1 ?>" title="Réserver la place">
                  <svg width="16" height="16" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.8" stroke-linecap="round" aria-hidden="true">
                    <rect x="4" y="11" width="16" height="11" rx="3"/><path d="M8 11V7a5 5 0 0 1 10 0M12 16v2"/>
                  </svg>
                </button>
              </form>
            <?php endif; ?>
            <span class="slot-need"><?= $want ? e($want) . ' recherché' : 'Tous rôles' ?></span>
            <?php if (!empty($joinable[$i])): ?>
              <button type="button" class="room-character-open" data-character-open="<?= $i ?>" data-role-label="<?= e($want ?? 'Tous rôles') ?>" data-character-ids="<?= e(implode(',', $joinable[$i])) ?>">Choisir un personnage</button>
            <?php endif; ?>
            <?php if ($manage): ?>
              <?php if ($invite) room_invite_button($i, $want, ''); ?>
              <details class="slot-role">
                <summary><?= $managePlaces ? 'Gérer la place' : 'Changer le rôle' ?></summary>
                <div class="slot-role-menu">
                  <form method="post" action="<?= $action ?>" class="slot-role-buttons"><?= csrf_field() ?><input type="hidden" name="action" value="slot_role"><input type="hidden" name="position" value="<?= $i ?>">
                    <button type="submit" name="role" value=""<?= $want === null ? ' aria-pressed="true"' : '' ?>>Tous rôles</button>
                    <?php foreach (opts('role', $want) as $r): ?>
                      <button type="submit" name="role" value="<?= e($r) ?>" class="<?= e(role_class($r)) ?>"<?= $want === $r ? ' aria-pressed="true"' : '' ?>><?= $raidLayout ? role_icon($r, 18) : '' ?><?= e($r) ?></button>
                    <?php endforeach; ?>
                  </form>
                </div>
              </details>
            <?php endif; ?>
          </li>
        <?php endif; ?>
      <?php endfor; ?>
    </ol>
    <?php if ($isAbyss): ?></section><?php endif; ?>
  </section>

  <div class="room-grid">
    <section class="reserve"<?= $manage ? ' data-reserve-drop' : '' ?>>
      <div class="party-head">
        <h2>Réserve <span class="muted"><?= $counts['reserve'] ?>/<?= (int) $room['reserve_capacity'] ?></span></h2>
        <?php if ($manage && $reserve): ?>
          <?php $canIntegrate = false; foreach ($reserve as $candidate) { if (best_free_slot($slotRoles, $occupied, $candidate['roles']) !== null) { $canIntegrate = true; break; } } ?>
          <form method="post" action="<?= $action ?>"><?= csrf_field() ?><button class="btn btn-gold" type="submit" name="action" value="integrate_reserves"<?= $canIntegrate ? '' : ' disabled' ?>>Intégrer les réservistes</button></form>
        <?php endif; ?>
      </div>
      <?php if (!$reserve): ?>
        <p class="muted"><?= $phase === 'open' ? "Personne en réserve. Les joueurs sans place libre pour leur rôle arrivent ici, ainsi que ceux qui s'y inscrivent volontairement." : 'Personne en réserve.' ?></p>
      <?php else: ?>
        <ol class="reserve-list">
          <?php foreach ($reserve as $m): ?>
            <li class="<?= (int) $m['id'] === (int) $me['id'] ? 'is-me' : '' ?><?= $manage ? ' pickable' : '' ?>"<?= $manage ? ' data-member="' . (int) $m['id'] . '" draggable="true"' : '' ?>>
              <?= character_avatar($m,30) ?>
              <span class="reserve-name"<?= (int) $m['voluntary'] ? ' title="En réserve volontairement : ne monte pas automatiquement"' : '' ?>><?= e($m['pseudo']) ?></span>
              <span class="role-tag <?= e(role_class($m['role'])) ?>"><?= $raidLayout ? role_icon($m['role'], 18) : '' ?><?= e($m['role'] ?? '—') ?></span>
              <span class="num"><?= e(fmt_cp($m['cp'] ?? null)) ?></span>
              <?php if (isset($presenceByMember[(int)$m['id']])): $memberPresence = $presenceByMember[(int)$m['id']]; ?>
                <span class="roster-presence-status roster-presence-<?= e($memberPresence) ?>"><span class="roster-presence-dot" aria-hidden="true"></span><?= e($presenceLabels[$memberPresence]) ?></span>
              <?php endif; ?>
              <?php if ($manage): ?>
                <span class="reserve-actions">
                  <?php if (count($occupied) < (int) $room['capacity']): ?>
                    <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="move"><input type="hidden" name="to" value="main"><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>"><button class="mini" type="submit">Dans le groupe</button></form>
                  <?php endif; ?>
                  <?php if ((int) $m['id'] !== (int) $me['id']): ?>
                    <form method="post" action="<?= $action ?>" data-confirm="Retirer <?= e($m['pseudo']) ?> de la salle ?"><?= csrf_field() ?><input type="hidden" name="action" value="kick"><input type="hidden" name="member_id" value="<?= (int) $m['id'] ?>"><button class="mini mini-danger" type="submit">Retirer</button></form>
                  <?php endif; ?>
                </span>
              <?php endif; ?>
            </li>
          <?php endforeach; ?>
        </ol>
      <?php endif; ?>
    </section>

    <aside class="side">
      <section class="me-box" id="character-join">
        <?php if ($raidLayout): ?><h2>Ma participation</h2><?php endif; ?>
        <?php if ($presence !== false): ?>
          <p>Statut : <strong class="roster-presence-<?= e($presence) ?>"><?= e($presenceLabels[$presence]) ?></strong></p>
          <?php if ($room['status'] === 'active'): ?>
            <p class="muted small">Confirme ta présence au raid.</p>
            <div class="roster-presence-actions">
              <?php foreach (['present'=>'Présent','uncertain'=>'Incertain','absent'=>'Absent'] as $value=>$label): ?>
                <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="presence"><input type="hidden" name="presence" value="<?= e($value) ?>"><button type="submit" class="btn roster-presence-<?= e($value) ?>" aria-pressed="<?= $presence === $value ? 'true' : 'false' ?>"><?= e($label) ?></button></form>
              <?php endforeach; ?>
            </div>
          <?php endif; ?>
        <?php elseif ($mine): $active = $room['status'] === 'active'; ?>
          <?php if ($mine['slot'] === 'main'): ?>
            <p>Tu es dans le groupe.</p>
            <?php if ($active && $counts['reserve'] < (int) $room['reserve_capacity']): ?>
              <form method="post" action="<?= $action ?>" data-confirm="Laisser ta place et passer en réserve ? Tu ne remonteras pas automatiquement."><?= csrf_field() ?><input type="hidden" name="action" value="standby"><button class="btn btn-ghost" type="submit">Passer en réserve</button></form>
            <?php endif; ?>
          <?php else: ?>
            <p>Tu es en réserve.</p>
            <p class="muted small">Le responsable de la salle peut te faire monter dans le groupe.</p>
          <?php endif; ?>
          <?php if ($active): ?>
            <form method="post" action="<?= $action ?>" data-confirm="Quitter la salle ?"><?= csrf_field() ?><input type="hidden" name="action" value="leave"><button class="btn btn-ghost" type="submit">Quitter la salle</button></form>
          <?php endif; ?>
        <?php elseif ($check['ok']): ?>
          <?php if (!empty($check['note'])): ?><p class="muted small"><?= e($check['note']) ?></p><?php endif; ?>
          <form method="post" action="<?= $action ?>"><?= csrf_field() ?><?= character_select($me,null,array_keys($choices)) ?><button class="btn btn-gold" name="action" value="join">Rejoindre la salle</button><button class="btn btn-ghost" name="action" value="join_reserve">M’inscrire en réserve</button></form>
          <?php if (!empty($check['can_reserve'])): ?>
            <p class="muted small">En réserve, tu ne prends pas de place : le chef te fait monter s'il a besoin de toi.</p>
          <?php endif; ?>
        <?php else: ?>
          <p class="muted"><?= e($check['reason']) ?></p>
          <?php if (!empty($check['other'])): ?><p><a href="room.php?r=<?= e(rawurlencode($check['other'])) ?>">Aller à ma salle</a></p><?php endif; ?>
        <?php endif; ?>
      </section>

      <?php if ($manage): ?>
        <section class="manage room-manage-panel">
          <h2><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="3"/><path d="M12 2v3m0 14v3M2 12h3m14 0h3M5 5l2 2m10 10 2 2M5 19l2-2M17 7l2-2"/></svg> Gestion de la salle</h2>
          <?php if ($isRosterRoom && $rosterLink['roster_id'] !== null): ?>
            <form class="room-manage-visibility<?= $publicRecruitment ? ' is-public' : '' ?>" method="post" action="<?= $action ?>" data-confirm="<?= $publicRecruitment ? 'Fermer le recrutement ? Les inscrits conserveront leur accès.' : 'Ouvrir cette salle aux membres de la Légion ?' ?>">
              <div class="room-manage-state"><?php if ($publicRecruitment): ?><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg><?php else: ?><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg><?php endif; ?><div><strong><?= $publicRecruitment ? 'Salle publique' : 'Salle privée' ?></strong><small><?= $publicRecruitment ? 'Recrutement ouvert à la Légion' : 'Réservée aux membres du roster et aux inscrits' ?></small></div></div>
              <?= csrf_field() ?><input type="hidden" name="action" value="roster_visibility"><input type="hidden" name="visibility" value="<?= $publicRecruitment ? 'private' : 'recruitment' ?>">
              <button class="btn <?= $publicRecruitment ? 'btn-ghost' : 'btn-gold' ?>" type="submit"><?php if ($publicRecruitment): ?><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><rect x="5" y="10" width="14" height="11" rx="2"/><path d="M8 10V7a4 4 0 0 1 8 0v3"/></svg> Repasser en privé<?php else: ?><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><ellipse cx="12" cy="12" rx="4" ry="9"/><path d="M3 12h18"/></svg> Ouvrir le recrutement<?php endif; ?></button>
            </form>
          <?php endif; ?>
          <p class="room-manage-label">Paramètres de la salle</p>
          <div class="manage-row">
            <a class="btn btn-ghost span-2" href="room_edit.php?r=<?= e(rawurlencode($room['slug'])) ?>"><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><path d="m4 16 12-12 4 4L8 20H4zM13 7l4 4"/></svg> Modifier la salle</a>
          </div>
          <?php if (room_is_raid($room)): ?>
          <div class="manage-row">
            <form<?= $phase !== 'open' ? ' class="span-2"' : '' ?> method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="extend"><input type="hidden" name="minutes" value="30"><button class="btn btn-ghost" type="submit"><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="M12 6v6l4 2"/></svg> <?= $phase === 'open' ? 'Prolonger de 30 min' : 'Rouvrir 30 min' ?></button></form>
            <?php if ($phase === 'open'): ?>
              <form method="post" action="<?= $action ?>"><?= csrf_field() ?><input type="hidden" name="action" value="close_join"><button class="btn btn-ghost" type="submit"><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="9" cy="7" r="3"/><path d="M3 20v-3a6 6 0 0 1 12 0v3m2-13 5 5m0-5-5 5"/></svg> Clore les inscriptions</button></form>
            <?php endif; ?>
          </div>
          <?php endif; ?>
          <?= room_finalize_html($room, $me, $action) ?>
        </section>
      <?php endif; ?>

      <?php if (!$manage && can_finalize_room($room, $me)): ?>
        <section class="manage room-manage-panel"><?= room_finalize_html($room, $me, $action) ?></section>
      <?php endif; ?>

      <?php if (can_finish_raid($room,$me)): ?>
        <dialog class="raid-finish-dialog" aria-labelledby="raid-finish-title">
          <div class="raid-dialog-head"><h2 id="raid-finish-title">Terminer le raid</h2><button type="button" class="btn btn-ghost" data-raid-finish-close aria-label="Fermer">×</button></div>
          <form method="post" action="<?= $action ?>" data-confirm="Confirmer le résultat du raid ? Cette action clôture la salle.">
            <?= csrf_field() ?><input type="hidden" name="action" value="finish">
            <p>Le contenu a-t-il été clear ?</p>
            <label><input type="radio" name="cleared" value="1" required> Oui</label>
            <label><input type="radio" name="cleared" value="0" required> Non</label>
            <div data-raid-finish-participants>
            <p class="muted small">En cas de clear, confirme les personnages présents. Les réservistes sont exclus.</p>
            <?php foreach ($members as $participant): if ($participant['slot'] !== 'main') continue; ?>
              <p><label><input type="checkbox" name="participants[]" value="<?= e($participant['id'].':'.$participant['character_id']) ?>" checked> <?= e($participant['character_name']??$participant['pseudo']) ?></label></p>
            <?php endforeach; ?>
            </div>
            <button class="btn btn-gold" type="submit">Confirmer la fin du raid</button>
          </form>
        </dialog>
      <?php endif; ?>

      <?php if (site_has_permission($me, 'delete_rooms')): ?>
        <section class="manage">
          <h2>Administration</h2>
          <p class="muted small">La suppression efface la salle, ses inscriptions et son journal. Les clears et la progression sont conservés.</p>
          <div class="manage-row">
            <form class="span-2" method="post" action="<?= $action ?>" data-confirm="Supprimer définitivement cette salle ? Cette action est irréversible.">
              <?= csrf_field() ?>
              <input type="hidden" name="action" value="delete">
              <button class="btn btn-danger" type="submit">Supprimer définitivement la salle</button>
            </form>
          </div>
        </section>
      <?php endif; ?>

      <section class="journal">
        <h2>Journal</h2>
        <ol>
          <?php foreach ($roomJournal as $l): ?>
            <li><time><?= e(fmt_when($l['ts'], true)) ?></time> <?= e($l['message']) ?></li>
          <?php endforeach; ?>
        </ol>
      </section>
    </aside>
  </div>
  <?php if ($invite): ?>
    <dialog class="raid-finish-dialog room-invite-dialog" aria-labelledby="room-invite-title">
      <div class="raid-dialog-head"><h2 id="room-invite-title">Inviter un personnage</h2><button type="button" class="btn btn-ghost" data-invite-close aria-label="Fermer">×</button></div>
      <form method="post" action="<?= $action ?>"><?= csrf_field() ?>
        <input type="hidden" name="action" value="invite_member"><input type="hidden" name="position"><input type="hidden" name="hold">
        <p class="hold-count" data-seat-description></p>
        <small class="muted">L’invitation apparaît dans Salles sur Legacy.<?= bot_invite_enabled($room['kind'])?' Un MP est aussi prévu si Discord est lié.':'' ?></small>
        <label>Nom du personnage<input type="search" data-invite-filter placeholder="Rechercher un personnage…" autocomplete="off"></label>
        <p class="muted" data-invite-info aria-live="polite"></p>
        <div class="roster-leader-grid" data-invite-grid role="radiogroup" aria-label="Personnage à inviter"></div>
        <div class="roster-actions">
          <button type="button" class="btn btn-ghost" data-invite-close>Annuler</button>
          <button class="btn btn-gold" type="submit" disabled>Envoyer l’invitation</button>
        </div>
      </form>
    </dialog>
  <?php endif; ?>
  <?php if ($joinable): ?>
    <dialog class="raid-finish-dialog room-character-dialog" aria-labelledby="room-character-title">
      <div class="raid-dialog-head"><h2 id="room-character-title">Choisir un personnage</h2><button type="button" class="btn btn-ghost" data-character-close aria-label="Fermer">×</button></div>
      <p class="muted" data-character-context></p>
      <form method="post" action="<?= $action ?>" data-character-form>
        <?= csrf_field() ?><input type="hidden" name="action" value="join"><input type="hidden" name="position" value="">
        <div class="room-character-list">
          <?php foreach ($choices as $id => $eligibility): $c = $characters[$id]; ?>
            <label class="room-character-card" data-character-card="<?= (int)$id ?>" hidden>
              <input type="radio" name="character_id" value="<?= (int)$id ?>" required disabled>
              <?= character_avatar($c, 64) ?>
              <span class="room-character-info"><small><?= $id === 0 ? 'Personnage principal' : 'Personnage secondaire' ?></small><strong><?= e($c['character_name']) ?></strong><span><?= e($c['classe'] ?? '—') ?> · Niveau <?= e($c['aion_level'] ?? '—') ?></span>
                <span><?php foreach ($eligibility['roles'] as $role): ?><span class="<?= e(role_class($role)) ?>"><?= e($role) ?></span> <?php endforeach; ?><?= !$eligibility['roles'] ? '—' : '' ?></span>
                <small>CP <?= e(fmt_cp($c['cp'] ?? null)) ?></small></span>
            </label>
          <?php endforeach; ?>
        </div>
        <p data-character-error role="alert" hidden></p>
        <div class="room-character-actions"><button type="button" class="btn btn-ghost" data-character-close>Annuler</button><button type="submit" class="btn btn-gold">Confirmer l’inscription</button></div>
      </form>
    </dialog>
  <?php endif; ?>
  <?php if ($raidLayout): ?></div><?php endif; ?>
    <?php
}

/** Boutons « Finalisation » (annuler, terminer) : panneau de gestion ou section à part pour les autres finaliseurs. */
function room_finalize_html(array $room, array $me, string $action): string
{
    ob_start();
    if (room_is_raid($room)): ?>
          <p class="room-manage-label room-manage-final-label">Finalisation</p>
          <div class="manage-row room-manage-final">
            <form method="post" action="<?= $action ?>" data-confirm="Annuler la salle ?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-danger" type="submit"><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 8 8 8m0-8-8 8"/></svg> Annuler la salle</button></form>
            <?php if (can_finish_raid($room,$me)): ?><button class="btn btn-gold raid-finish-button" type="button" data-raid-finish-open><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m7 12 3 3 7-7"/></svg> Terminer le raid</button><?php endif; ?>
          </div>
    <?php else: ?>
          <p class="room-manage-label room-manage-final-label">Finalisation</p>
          <div class="manage-row room-manage-final">
            <form method="post" action="<?= $action ?>" data-confirm="Terminer la salle ?"><?= csrf_field() ?><input type="hidden" name="action" value="finish"><input type="hidden" name="cleared" value="0"><button class="btn btn-gold" type="submit"><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m7 12 3 3 7-7"/></svg> <?= $room['kind'] === 'abyss' ? 'Terminer la sortie' : 'Terminer le donjon' ?></button></form>
            <form method="post" action="<?= $action ?>" data-confirm="Annuler la salle ?"><?= csrf_field() ?><input type="hidden" name="action" value="cancel"><button class="btn btn-danger" type="submit"><svg class="room-manage-icon" viewBox="0 0 24 24" fill="none" stroke="currentColor" stroke-width="1.7" stroke-linecap="round" stroke-linejoin="round" aria-hidden="true"><circle cx="12" cy="12" r="9"/><path d="m8 8 8 8m0-8-8 8"/></svg> Annuler la salle</button></form>
          </div>
    <?php endif;
    return (string) ob_get_clean();
}

function room_invite_button(int $pos, ?string $role, string $token): void
{
    ?>
    <button type="button" class="hold-link" data-invite-position="<?= $pos ?>" data-invite-role="<?= e($role ?? '') ?>" data-invite-hold="<?= e($token) ?>" aria-label="Ajouter un personnage à la place <?= $pos + 1 ?>">+ Ajouter</button>
    <?php
}

function room_invite_options(array $room, array $actor, array $members, array $holds): void
{
    $excluded = array_fill_keys(array_column($members, 'id'), true);
    foreach ($holds as $h) if (isset($h['member'])) $excluded[$h['member']] = true;
    $byClass = [];
    foreach (q("SELECT * FROM members WHERE password_hash IS NOT NULL AND password_hash<>'' ORDER BY perso COLLATE NOCASE")->fetchAll() as $member) {
        $id = (int)$member['id'];
        if (!member_has_full_access($member) || !room_visible($room, $member) || empty($member['password_hash']) || $id === (int)$actor['id'] || isset($excluded[$id])) continue;
        foreach (character_choices($member) as $cid=>$c) {
            $roles = $byClass[$c['classe'] ?? ''] ??= aion_character_roles($c);
            if (!$roles || !room_admission($room,$c,$members)['ok']) continue;
            ?>
            <label class="roster-leader-choice" data-roles="<?= e(json_encode($roles, JSON_THROW_ON_ERROR)) ?>" data-character-name="<?= e($c['character_name']) ?>">
              <input type="radio" name="candidate" required value="<?= $id.':'.(int)$cid ?>">
              <span class="roster-leader-card">
                <?= character_avatar($c, 40) ?>
                <span><strong><?= e($c['character_name']) ?></strong>
                  <small><?= $cid ? 'Secondaire' : 'Principal' ?> · <?= e($c['classe'] ?? '') ?></small>
                  <small><?= e(implode(' / ', $roles)) ?></small>
                </span>
              </span>
            </label>
            <?php
        }
    }
}

function render_room_invites(array $me, ?array $room = null): void
{
    $groups = $room ? [(int)$room['id'] => $room['holds'] ?? room_holds((int)$room['id'])] : room_all_holds();
    foreach ($groups as $id=>$items) foreach ($items as $h) {
        if (($h['member'] ?? null) !== (int)$me['id']) continue;
        $r = $room ?? q('SELECT * FROM rooms WHERE id=?', [$id])->fetch();
        if (!$r || $r['status'] !== 'active' || !room_visible($r, $me)) continue;
        $url = 'room.php?r='.rawurlencode($r['slug']);
        ?>
        <section class="legacy-seat-invite">
          <h2>Invitation individuelle · <a href="<?= e($url) ?>"><?= e($r['title']) ?></a></h2>
          <p><?= e($h['name']) ?> · <?= e($h['assigned']) ?> · Place <?= $h['position']+1 ?> · <?= $r['starts_at'] ? e(fmt_when((int)$r['starts_at'])) : 'Dès que possible' ?></p>
          <form method="post" action="<?= e($url) ?>"><?= csrf_field() ?>
            <input type="hidden" name="action" value="answer_invite">
            <input type="hidden" name="hold" value="<?= e($h['token']) ?>">
            <input type="hidden" name="position" value="<?= $h['position'] ?>">
            <button type="submit" class="btn btn-gold" name="answer" value="yes">Accepter</button>
            <button type="submit" class="btn btn-ghost" name="answer" value="no">Refuser</button>
          </form>
        </section>
        <?php
    }
}
